<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AnalyzeGeocodeDeduplication extends Command
{
    protected $signature = 'events:geocode-dedup
        {--rate=1 : Nominatim requests per second used for the time estimates}';

    protected $description = 'Measure how many unique coordinates remain after rounding, and estimate the Nominatim backfill time at each precision.';

    /**
     * Rounding precisions to evaluate, with the approximate cell size each
     * one represents on the ground.
     */
    private const PRECISIONS = [
        ['label' => 'exact', 'decimals' => null, 'cell' => '—'],
        ['label' => '4 decimals', 'decimals' => 4, 'cell' => '~11 m'],
        ['label' => '3 decimals', 'decimals' => 3, 'cell' => '~110 m'],
        ['label' => '2 decimals', 'decimals' => 2, 'cell' => '~1.1 km'],
        ['label' => '1 decimal', 'decimals' => 1, 'cell' => '~11 km'],
    ];

    public function handle(): int
    {
        $rate = max(0.001, (float) $this->option('rate'));

        $pending = (int) DB::table('events')
            ->whereNull('geocoded_at')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->count();

        if ($pending === 0) {
            $this->info('No events require geocoding.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Analyzing %s pending event(s) at %s request(s)/second.',
            number_format($pending),
            rtrim(rtrim(number_format($rate, 3), '0'), '.'),
        ));

        $rows = [];

        foreach (self::PRECISIONS as $precision) {
            $unique = $this->uniqueCoordinateCount($precision['decimals']);

            $rows[] = [
                $precision['label'],
                $precision['cell'],
                number_format($unique),
                sprintf('%.1f%%', (1 - $unique / $pending) * 100),
                $this->formatDuration($unique / $rate),
            ];
        }

        $this->table(
            ['Precision', 'Cell size', 'Unique coordinates', 'Requests saved', sprintf('Backfill @ %s req/s', rtrim(rtrim(number_format($rate, 3), '0'), '.'))],
            $rows,
        );

        return self::SUCCESS;
    }

    private function uniqueCoordinateCount(?int $decimals): int
    {
        $expression = $decimals === null
            ? 'latitude, longitude'
            : sprintf('ROUND(latitude, %1$d), ROUND(longitude, %1$d)', $decimals);

        return (int) DB::table('events')
            ->whereNull('geocoded_at')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->selectRaw("COUNT(DISTINCT {$expression}) AS unique_count")
            ->value('unique_count');
    }

    private function formatDuration(float $seconds): string
    {
        if ($seconds < 3600) {
            return sprintf('%.0f min', $seconds / 60);
        }

        if ($seconds < 172800) {
            return sprintf('%.1f hours', $seconds / 3600);
        }

        return sprintf('%.1f days', $seconds / 86400);
    }
}
