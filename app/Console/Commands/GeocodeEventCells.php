<?php

namespace App\Console\Commands;

use App\Services\Geocoding\NominatimGeocoder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class GeocodeEventCells extends Command
{
    protected $signature = 'events:geocode-cells
        {--limit= : Maximum number of cells to process this run}
        {--dry-run : Report the pending cells and estimated duration without calling Nominatim}';

    protected $description = 'Backfill city/country by reverse-geocoding events grouped into 0.1-degree coordinate cells (one Nominatim request per cell, address is left null).';

    /** Nominatim zoom level: 10 = city. Street-level detail is meaningless at cell precision. */
    private const ZOOM = 10;

    /** Abort the run if this many cells fail in a row (network down, rate-limit ban). */
    private const MAX_CONSECUTIVE_FAILURES = 20;

    public function handle(NominatimGeocoder $geocoder): int
    {
        $limit = $this->option('limit') !== null ? max(0, (int) $this->option('limit')) : null;
        $rate = (float) config('services.nominatim.rate_per_second', 0);

        $cells = DB::table('events')
            ->selectRaw('FLOOR(latitude * 10) AS lat10, FLOOR(longitude * 10) AS lng10, COUNT(*) AS pending')
            ->whereNull('geocoded_at')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->groupBy('lat10', 'lng10')
            ->orderByDesc('pending')
            ->when($limit !== null, fn ($query) => $query->limit($limit))
            ->get();

        if ($cells->isEmpty()) {
            $this->info('No events require geocoding.');

            return self::SUCCESS;
        }

        $pendingEvents = $cells->sum('pending');
        $estimate = $rate > 0 ? $this->formatDuration($cells->count() / $rate) : 'unthrottled';

        $this->info(sprintf(
            '%d cell(s) covering %s pending event(s); estimated duration %s.',
            $cells->count(),
            number_format($pendingEvents),
            $estimate,
        ));

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $processed = 0;
        $failed = 0;
        $updated = 0;
        $consecutiveFailures = 0;

        foreach ($cells as $cell) {
            $started = microtime(true);

            $lat10 = (int) $cell->lat10;
            $lng10 = (int) $cell->lng10;

            $address = $geocoder->reverse(($lat10 + 0.5) / 10, ($lng10 + 0.5) / 10, self::ZOOM);

            if ($address === null || ($address->city === null && $address->country === null)) {
                $failed++;
                $consecutiveFailures++;

                if ($consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
                    $this->error(sprintf(
                        'Aborting after %d consecutive failures (%d cells processed). Re-run to resume.',
                        $consecutiveFailures,
                        $processed,
                    ));

                    return self::FAILURE;
                }
            } else {
                $consecutiveFailures = 0;

                $updated += DB::update(
                    'UPDATE events SET city = ?, country = ?, geocoded_at = ? '
                    .'WHERE geocoded_at IS NULL '
                    .'AND latitude >= ? AND latitude < ? '
                    .'AND longitude >= ? AND longitude < ?',
                    [
                        $address->city,
                        $address->country,
                        Carbon::now()->toDateTimeString(),
                        $lat10 / 10,
                        ($lat10 + 1) / 10,
                        $lng10 / 10,
                        ($lng10 + 1) / 10,
                    ],
                );
            }

            $processed++;

            if ($processed % 250 === 0 || $processed === $cells->count()) {
                $this->line(sprintf(
                    '[%s] %d/%d cells, %s events updated, %d cells failed.',
                    Carbon::now()->format('H:i:s'),
                    $processed,
                    $cells->count(),
                    number_format($updated),
                    $failed,
                ));
            }

            $this->throttle($rate, $started);
        }

        $this->newLine();
        $this->info(sprintf(
            'Done: %d cell(s) processed, %s event(s) updated, %d cell(s) failed (left for a later run).',
            $processed,
            number_format($updated),
            $failed,
        ));

        return self::SUCCESS;
    }

    /**
     * Pace the loop so requests stay under the configured rate, counting the
     * request + database write toward each interval.
     */
    private function throttle(float $rate, float $startedAt): void
    {
        if ($rate <= 0) {
            return;
        }

        $remaining = (1 / $rate) - (microtime(true) - $startedAt);

        if ($remaining > 0) {
            usleep((int) round($remaining * 1_000_000));
        }
    }

    private function formatDuration(float $seconds): string
    {
        if ($seconds < 3600) {
            return sprintf('%.0f min', $seconds / 60);
        }

        return sprintf('%.1f hours', $seconds / 3600);
    }
}
