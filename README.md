# Event Visuals

Laravel 13 + Inertia/React app for browsing events. Uses SQLite by default.

## Requirements

- PHP 8.3+ with the usual Laravel extensions
- Composer
- Node 20+ and npm

## Setup

```bash
composer setup
```

This installs PHP/JS deps, copies `.env`, generates the app key, runs migrations, and builds assets.

## Seed & prepare data

```bash
php artisan db:seed                 # seeds events (set SEED_ROWS to use fewer, e.g. SEED_ROWS=5000)
php artisan events:extract-payload  # fills name/start_at/end_at/price from JSON payload
php artisan events:geocode-cells    # backfills city/country from lat/lng (see Geocoding below)
```

The default seed is large (~1.25M events). For local dev, prefer a smaller set:

```bash
SEED_ROWS=5000 php artisan db:seed
```

## Run

```bash
composer dev
```

Starts the PHP server, queue worker, log tailer, and Vite together. Open http://localhost:8000.

Emails use the `log` mailer by default (`MAIL_MAILER=log`), so confirmations/reminders are written to `storage/logs/laravel.log`.

### Attendees & reminders

- **Registration:** Map and timeline views POST to `/events/{event}/attendees` (name + email). Duplicate emails for the same event are idempotent — no second confirmation is sent.
- **Confirmation:** Queued immediately when someone joins the list.
- **Reminders:** `events:send-attendee-reminders` runs hourly (scheduled in `routes/console.php`). It sends two kinds of email — **3 days** and **24 hours** before `start_at` — using a ±1 hour window so hourly runs don't miss anyone. Sent timestamps on `event_attendees` prevent duplicates.

To exercise reminders locally:

```bash
php artisan events:send-attendee-reminders
```

## Decisions

### Geocoding

The seed data has ~1.25M events with coordinates but no address fields. Backfilling them against the public [Nominatim](https://nominatim.org/) API naively is not feasible: its [usage policy](https://operations.osmfoundation.org/policies/nominatim/) caps traffic at 1 request/second (single thread) and discourages bulk jobs, which puts a request-per-event backfill at ~14 days. Deduplicating exact coordinates barely helps — the coordinates are almost all unique (1.24M distinct pairs, a 0.8% saving).

Instead, `events:geocode-cells` trades street-level precision for feasibility:

- Events are grouped into **0.1° × 0.1° cells** (~11 km); the 1.25M events collapse into ~8,900 cells.
- Each cell makes **one** reverse-geocode request at its center with `zoom=10` (city level), and the result fans out to every pending event in the cell via a single indexed `UPDATE`.
- Only `city` and `country` are written. `address` is left `null` on purpose — a street address resolved up to ~8 km from the event's real point would be confidently wrong. Points near a cell edge may occasionally get a neighboring town as `city`; `country` is reliable.
- The full backfill is ~8,900 requests ≈ **2.5 hours** at 1 req/s, a one-off batch small enough to be reasonable on the public API (identify yourself via `NOMINATIM_USER_AGENT`).

The command is safe to interrupt and re-run: it only touches rows where `geocoded_at IS NULL`, retries previously failed cells (e.g. ocean cells, network blips) on the next run, and aborts after 20 consecutive failures so an outage or rate-limit ban doesn't burn the queue. `--dry-run` prints the remaining cells and ETA; `--limit=N` bounds a run. The `events_geocode_backfill_index` migration exists solely to make the per-cell fan-out updates index scans; it can be dropped once the backfill is done.

Supporting commands:

- `events:geocode-dedup` — analysis: unique coordinate counts at each rounding precision with time estimates.
- `events:geocode` — the original request-per-event backfill with full street addresses. Only viable against a self-hosted Nominatim or a commercial geocoder (LocationIQ is Nominatim-compatible); point `NOMINATIM_BASE_URL` at it and set `NOMINATIM_RATE_PER_SECOND=0` to unthrottle.

### Date & time / timezones

- **Storage:** `start_at` / `end_at` are UTC instants (ISO-8601 over the API). Laravel app timezone is `UTC`; seed data uses `gmdate`.
- **Display:** We resolve the venue IANA zone from coordinates (`tz-lookup`) and format date/time in that zone via `Intl`. A concert at 19:30 in Berlin shows as 19:30 CET, not shifted by the viewer's browser clock.
- **Viewer hint:** When the browser timezone differs from the venue, detail views add a secondary line like `(2:30 PM your time)`.
- **Filtering:** Date-range filters are sent as calendar dates and matched against UTC day boundaries on the server. That is a deliberate trade-off for a simple indexed query; edge cases around midnight in far-flung zones may appear on the adjacent calendar day in filters. A production follow-up would store `timezone` + `start_date_local` at ingest time and filter on the local date column.


```bash
composer test   # pint + phpstan + pest
```
