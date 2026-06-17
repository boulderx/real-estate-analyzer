# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Development Environment

This project uses Laravel Sail (Docker). All commands should be prefixed with `sail` unless you're inside the container.

```bash
sail up -d                  # Start Docker containers
sail artisan migrate        # Run migrations
sail artisan config:clear   # Required after changing config/crawlers.php
```

Frontend (React + Vite + Tailwind):
```bash
npm install && npm run dev  # Local Vite dev server
npm run build               # Production build
```

Horizon dashboard: `http://localhost/horizon/dashboard`

## Running Tests

```bash
composer test                        # Clear config + run all PHPUnit tests
sail php vendor/bin/phpunit --filter TestName  # Run a single test
```

## Running Crawlers

```bash
# Run with queue (production-like)
sail artisan crawl:run sparkasse
sail artisan crawl:run infranken
sail artisan crawl:run immobilien_agentur_franken

# Run synchronously (no queue, useful for debugging)
sail exec laravel.test bash -c 'QUEUE_CONNECTION=sync php artisan crawl:run sparkasse'

# Run for a specific location/radius
sail artisan crawl:run sparkasse --location=München --radius=10

# Scrape a single listing URL
sail artisan crawl:run sparkasse --url=https://...
```

All 3 crawlers are scheduled via `routes/console.php` to run daily at 19:00.

## Architecture

### Crawler Pipeline

```
crawl:run (CrawlCommand)
  └─ CrawlerManager::resolve(source)
       └─ DiscoverListingsJob::dispatch(crawler, searchUrl, params)
            └─ [foreach listing] CrawlListingJob::dispatch(crawler, url, externalId)
                 └─ DownloadListingImagesJob::dispatch(listing)
```

**Key design decisions:**
- `CrawlListingJob` always calls `scrape()` — discovery data alone is never sufficient
- The upsert key in `CrawlListingJob` is `$data->externalId` (from `scrape()` result), NOT `$this->externalId` — the constructor arg may be `md5($url)` when dispatched via `--url` flag
- `is_incomplete` is always written to DB (even when `false`) so re-crawling resets the flag

### CrawlerInterface

All crawlers implement `App\Contracts\CrawlerInterface`:
- `getSource(): string` — returns the source key (e.g. `'sparkasse'`)
- `discover(string $searchUrl, array $params): Collection<CrawledListingData>` — paginated search, returns partial DTOs
- `scrape(string $url): CrawledListingData` — full single listing scrape with `rawHtml`/`rawData`

### CrawledListingData DTO

Fields: `externalId`, `url`, `source`, `title`, `askingPrice`, `rawHtml`, `rawData`, `isIncomplete`

`toListingAttributes()` uses `array_filter(...) + ['is_incomplete' => $this->isIncomplete]` — the `is_incomplete` field is always included even when false.

### Crawler Implementations

**SparkasseCrawler** (`immobilien.sparkasse.de`):
- Next.js SPA — data lives in `__NEXT_DATA__` JSON and a JSON API
- Discovery via `GET /api/immobilien-api/estates` — server only respects `offerType`, `latitude`, `longitude`, `radius`, `page`, `size`; all other filters (`estateType`, `priceFrom`, etc.) are client-side only
- Location resolution: `GET /api/immobilien-api/autocomplete?term=...` → lat/lng
- Client-side filtering via `matchesFilters()` — AND between fields, OR within arrays
- Expose pages require a browser `User-Agent` header or the server returns `isNotFound: true`
- IDs are in `FID-F12-xxx-xxx` format

**InfrankenCrawler** (`immo.infranken.de`):
- Server-rendered HTML; two passes (apartment + house) with deduplication
- Prices in `dataLayer[0]` are in **cents** — divide by 100
- Syndicated listings: `dataLayer[0].origin.feed_id` starting with `ext_` → set `is_incomplete = true`

**ImmobilienAgenturFrankenCrawler** (`portal.immobilienscout24.de`):
- Plain HTML ImmoScout24 portal embed, no JS needed
- Pagination via `/ergebnisliste/{portalId}/{page}`
- Property type from second `<p>` tag in each result `<li>`

### Configuration (`config/crawlers.php`)

Each source has:
- `class` — crawler implementation
- `search_url` — default discovery URL
- `locations` — array of `{name, radius}` (+ `area_id` for infranken)
- `filters` — client-side filter values (applied in `matchesFilters()`)
- `max_price` — price cap applied after `matchesFilters()` in `discover()`

**Always run `sail artisan config:clear` after editing this file.**

### Models

- `Listing` — main listing model; `is_incomplete` cast to boolean
- `ListingImage` — related via `hasMany`; images stored at `storage/app/listings/{source}/{external_id}/`

The `is_active` boolean acts as a soft-delete equivalent for crawler use; `is_incomplete` marks partially-scraped or syndicated listings.