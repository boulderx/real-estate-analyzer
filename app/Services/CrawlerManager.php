<?php

namespace App\Services;

use App\Contracts\CrawlerInterface;
use InvalidArgumentException;

class CrawlerManager
{
    /** @var array<string, CrawlerInterface> */
    private array $resolved = [];

    /**
     * Resolve a crawler instance by source name.
     */
    public function resolve(string $source): CrawlerInterface
    {
        if (isset($this->resolved[$source])) {
            return $this->resolved[$source];
        }

        $config = config("crawlers.sources.{$source}");

        if (! $config) {
            throw new InvalidArgumentException("No crawler configured for source [{$source}].");
        }

        $crawler = app($config['class']);

        if (! $crawler instanceof CrawlerInterface) {
            throw new InvalidArgumentException(
                "Crawler [{$config['class']}] must implement " . CrawlerInterface::class
            );
        }

        return $this->resolved[$source] = $crawler;
    }

    /**
     * Get the default search URL for a source.
     */
    public function getSearchUrl(string $source): ?string
    {
        return config("crawlers.sources.{$source}.search_url");
    }

    /**
     * Get the default locations for a source.
     *
     * @return array<int, array{name: string, radius?: int}>
     */
    public function getLocations(string $source): array
    {
        return config("crawlers.sources.{$source}.locations", []);
    }

    /**
     * Get the client-side filters for a source.
     */
    public function getFilters(string $source): array
    {
        return config("crawlers.sources.{$source}.filters", []);
    }

    /**
     * Get the max price filter for a source.
     */
    public function getMaxPrice(string $source): ?int
    {
        return config("crawlers.sources.{$source}.max_price");
    }

    /**
     * Get all registered source names.
     *
     * @return array<string>
     */
    public function sources(): array
    {
        return array_keys(config('crawlers.sources', []));
    }
}
