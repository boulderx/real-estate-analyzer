<?php

namespace App\Contracts;

use App\Data\CrawledListingData;
use Illuminate\Support\Collection;

interface CrawlerInterface
{
    /**
     * Return the source identifier (e.g. 'immoscout24').
     */
    public function getSource(): string;

    /**
     * Scrape a search/listing page and return partial DTOs for each found listing.
     *
     * @return Collection<int, CrawledListingData>
     */
    public function discover(string $searchUrl, array $params = []): Collection;

    /**
     * Scrape a single listing page and return a full DTO with raw_html.
     */
    public function scrape(string $url): CrawledListingData;
}
