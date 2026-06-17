<?php

namespace App\Console\Commands;

use App\Jobs\CrawlListingJob;
use App\Jobs\DiscoverListingsJob;
use App\Services\CrawlerManager;
use Illuminate\Console\Command;

class CrawlCommand extends Command
{
    protected $signature = 'crawl:run
                            {source? : The crawler source to run (e.g. sparkasse)}
                            {--url= : Scrape a single listing URL instead of discovering}
                            {--location= : Filter by location name (e.g. München, Hamburg)}
                            {--radius=25 : Search radius in km (1, 2, 3, 5, 10, 25, 50)}
                            {--all : Run discovery for all registered sources}';

    protected $description = 'Run crawlers to discover and scrape real estate listings';

    public function handle(CrawlerManager $manager): int
    {
        if ($this->option('all')) {
            return $this->discoverAll($manager);
        }

        $source = $this->argument('source');

        if (! $source) {
            return $this->listSources($manager);
        }

        if ($url = $this->option('url')) {
            return $this->scrapeSingle($manager, $source, $url);
        }

        return $this->discoverSource($manager, $source);
    }

    private function buildParams(): array
    {
        $params = [];

        if ($location = $this->option('location')) {
            $params['location'] = $location;
            $params['radius'] = (int) $this->option('radius');
        }

        return $params;
    }

    private function listSources(CrawlerManager $manager): int
    {
        $sources = $manager->sources();

        if (empty($sources)) {
            $this->info('No crawlers registered. Add sources in config/crawlers.php');

            return self::SUCCESS;
        }

        $this->info('Available sources:');
        foreach ($sources as $source) {
            $searchUrl = $manager->getSearchUrl($source) ?? '(no default search URL)';
            $locations = $manager->getLocations($source);
            $locationNames = array_map(fn ($l) => $l['name'] ?? $l, $locations);
            $locationInfo = ! empty($locationNames) ? ' ['.implode(', ', $locationNames).']' : '';
            $this->line("  - {$source}: {$searchUrl}{$locationInfo}");
        }

        return self::SUCCESS;
    }

    private function discoverSource(CrawlerManager $manager, string $source): int
    {
        $searchUrl = $manager->getSearchUrl($source);

        if (! $searchUrl) {
            $this->error("No default search URL configured for [{$source}]. Use --url to specify one.");

            return self::FAILURE;
        }

        $filters = $manager->getFilters($source);
        $maxPrice = $manager->getMaxPrice($source);
        $params = $this->buildParams();

        if (! empty($filters)) {
            $params['filters'] = $filters;
        }

        if ($maxPrice !== null) {
            $params['max_price'] = $maxPrice;
        }

        // If a specific location was given, dispatch a single job for it
        if (isset($params['location'])) {
            DiscoverListingsJob::dispatch($source, $searchUrl, $params);
            $this->info("Dispatched discovery job for [{$source}] location [{$params['location']}]");

            return self::SUCCESS;
        }

        // Otherwise, dispatch one job per configured default location
        $locations = $manager->getLocations($source);

        if (! empty($locations)) {
            foreach ($locations as $locationConfig) {
                $locationParams = array_merge($params, [
                    'location' => $locationConfig['name'],
                    'area_id' => $locationConfig['area_id'] ?? null,
                    'radius' => $locationConfig['radius'] ?? (int) $this->option('radius'),
                ]);
                DiscoverListingsJob::dispatch($source, $searchUrl, $locationParams);
                $this->info("Dispatched discovery job for [{$source}] location [{$locationConfig['name']}]");
            }

            return self::SUCCESS;
        }

        // No locations configured — discover without location filter
        DiscoverListingsJob::dispatch($source, $searchUrl, $params);
        $this->info("Dispatched discovery job for [{$source}]: {$searchUrl}");

        return self::SUCCESS;
    }

    private function discoverAll(CrawlerManager $manager): int
    {
        $sources = $manager->sources();

        if (empty($sources)) {
            $this->info('No crawlers registered. Add sources in config/crawlers.php');

            return self::SUCCESS;
        }

        $params = $this->buildParams();

        foreach ($sources as $source) {
            $searchUrl = $manager->getSearchUrl($source);

            if (! $searchUrl) {
                $this->warn("Skipping [{$source}]: no default search URL configured.");

                continue;
            }

            $filters = $manager->getFilters($source);
            $maxPrice = $manager->getMaxPrice($source);
            $sourceParams = $params;

            if (! empty($filters)) {
                $sourceParams['filters'] = $filters;
            }

            if ($maxPrice !== null) {
                $sourceParams['max_price'] = $maxPrice;
            }

            if (isset($sourceParams['location'])) {
                DiscoverListingsJob::dispatch($source, $searchUrl, $sourceParams);
                $this->info("Dispatched discovery job for [{$source}] location [{$sourceParams['location']}]");
            } else {
                $locations = $manager->getLocations($source);

                if (! empty($locations)) {
                    foreach ($locations as $locationConfig) {
                        $locationParams = array_merge($sourceParams, [
                            'location' => $locationConfig['name'],
                            'area_id' => $locationConfig['area_id'] ?? null,
                            'radius' => $locationConfig['radius'] ?? (int) $this->option('radius'),
                        ]);
                        DiscoverListingsJob::dispatch($source, $searchUrl, $locationParams);
                        $this->info("Dispatched discovery job for [{$source}] location [{$locationConfig['name']}]");
                    }
                } else {
                    DiscoverListingsJob::dispatch($source, $searchUrl, $sourceParams);
                    $this->info("Dispatched discovery job for [{$source}]: {$searchUrl}");
                }
            }
        }

        return self::SUCCESS;
    }

    private function scrapeSingle(CrawlerManager $manager, string $source, string $url): int
    {
        // Validate the source exists in config
        if (! in_array($source, $manager->sources())) {
            $this->error("Unknown source [{$source}]. Check config/crawlers.php");

            return self::FAILURE;
        }

        // Use URL as a temporary external ID - the actual scrape will resolve it
        $externalId = md5($url);

        CrawlListingJob::dispatch($source, $url, $externalId);
        $this->info("Dispatched crawl job for [{$source}]: {$url}");

        return self::SUCCESS;
    }
}
