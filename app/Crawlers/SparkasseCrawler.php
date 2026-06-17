<?php

namespace App\Crawlers;

use App\Contracts\CrawlerInterface;
use App\Data\CrawledListingData;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SparkasseCrawler implements CrawlerInterface
{
    private const BASE_URL = 'https://immobilien.sparkasse.de';

    private const DEFAULT_PAGE_SIZE = 20;

    private const MAX_PAGES = 50;

    private const DEFAULT_RADIUS = 25;

    private const VALID_RADII = [1, 2, 3, 5, 10, 25, 50];

    private const USER_AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    public function getSource(): string
    {
        return 'sparkasse';
    }

    public function discover(string $searchUrl, array $params = []): Collection
    {
        $queryParams = $this->parseSearchUrl($searchUrl);
        $page = (int) ($queryParams['page'] ?? 1);
        $size = (int) ($queryParams['size'] ?? self::DEFAULT_PAGE_SIZE);
        $maxPages = (int) ($params['max_pages'] ?? self::MAX_PAGES);

        if (isset($params['location'])) {
            $location = $this->resolveLocation($params['location']);

            if ($location) {
                $queryParams['latitude'] = $location['latitude'];
                $queryParams['longitude'] = $location['longitude'];
                $queryParams['radius'] = $this->normalizeRadius((int) ($params['radius'] ?? self::DEFAULT_RADIUS));

                Log::info('Sparkasse discover using location', [
                    'term' => $params['location'],
                    'resolved' => $location['label'],
                    'radius' => $queryParams['radius'],
                ]);
            } else {
                Log::warning('Sparkasse location could not be resolved', [
                    'term' => $params['location'],
                ]);
            }
        }

        $allListings = collect();

        do {
            $queryParams['page'] = $page;
            $queryParams['size'] = $size;

            $response = Http::acceptJson()
                ->timeout(30)
                ->withHeaders(['User-Agent' => self::USER_AGENT])
                ->get(self::BASE_URL.'/api/immobilien-api/estates', $queryParams);

            if ($response->failed()) {
                Log::warning('Sparkasse API request failed', [
                    'status' => $response->status(),
                    'page' => $page,
                ]);
                break;
            }

            $data = $response->json();
            $estates = $data['estates'] ?? [];
            $pageCount = $data['pageCount'] ?? 0;

            $filters = $params['filters'] ?? [];
            $maxPrice = $params['max_price'] ?? null;

            foreach ($estates as $estate) {
                if (! empty($filters) && ! $this->matchesFilters($estate, $filters)) {
                    continue;
                }

                if ($maxPrice !== null) {
                    $price = isset($estate['priceData']['numeric'])
                        ? (float) $estate['priceData']['numeric']
                        : (isset($estate['price']) ? $this->parsePriceString($estate['price']) : null);

                    if ($price !== null && $price > $maxPrice) {
                        continue;
                    }
                }

                $allListings->push($this->mapDiscoveredEstate($estate));
            }

            Log::info('Sparkasse discover page processed', [
                'page' => $page,
                'found' => count($estates),
                'matched' => $allListings->count(),
                'totalAvailable' => $data['totalItems'] ?? 0,
            ]);

            $page++;
        } while ($page <= min($pageCount, $maxPages) && count($estates) > 0);

        return $allListings;
    }

    public function scrape(string $url): CrawledListingData
    {
        $response = Http::timeout(30)
            ->withHeaders(['User-Agent' => self::USER_AGENT])
            ->get($url);

        if ($response->failed()) {
            throw new \RuntimeException("Failed to fetch expose page: {$url} (HTTP {$response->status()})");
        }

        $html = $response->body();
        $estateData = $this->extractNextData($html);

        if (! $estateData) {
            throw new \RuntimeException("Could not extract estate data from: {$url}");
        }

        if ($estateData['isNotFound'] ?? false) {
            throw new \RuntimeException("Expose page returned isNotFound for: {$url}");
        }

        $estate = $estateData['estate'] ?? [];
        $id = $estate['id'] ?? $this->extractIdFromUrl($url);
        $price = $this->extractPrice($estate);

        return new CrawledListingData(
            externalId: $id,
            url: $url,
            source: $this->getSource(),
            title: $estate['title'] ?? null,
            askingPrice: $price,
            rawHtml: $html,
            rawData: $estate,
        );
    }

    public function resolveLocation(string $term): ?array
    {
        $response = Http::acceptJson()
            ->timeout(15)
            ->withHeaders(['User-Agent' => self::USER_AGENT])
            ->get(self::BASE_URL.'/api/immobilien-api/autocomplete', ['term' => $term]);

        if ($response->failed()) {
            Log::warning('Sparkasse autocomplete request failed', [
                'term' => $term,
                'status' => $response->status(),
            ]);

            return null;
        }

        $results = $response->json();

        if (empty($results) || ! is_array($results)) {
            return null;
        }

        $first = $results[0];

        if (! isset($first['latitude'], $first['longitude'])) {
            return null;
        }

        return [
            'latitude' => (float) $first['latitude'],
            'longitude' => (float) $first['longitude'],
            'label' => $first['label'] ?? $term,
        ];
    }

    private function normalizeRadius(int $radius): int
    {
        // Snap to the closest valid radius the API supports
        $closest = self::DEFAULT_RADIUS;
        $minDiff = PHP_INT_MAX;

        foreach (self::VALID_RADII as $valid) {
            $diff = abs($radius - $valid);
            if ($diff < $minDiff) {
                $minDiff = $diff;
                $closest = $valid;
            }
        }

        return $closest;
    }

    private function matchesFilters(array $estate, array $filters): bool
    {
        foreach ($filters as $field => $expected) {
            $actual = $estate[$field] ?? null;

            if ($actual === null) {
                return false;
            }

            if (is_array($expected)) {
                // OR match: actual value must be in the allowed list
                if (! in_array($actual, $expected, false)) {
                    return false;
                }
            } else {
                // Exact match
                if ($actual != $expected) {
                    return false;
                }
            }
        }

        return true;
    }

    private function parseSearchUrl(string $searchUrl): array
    {
        $parsed = parse_url($searchUrl);
        $query = [];

        if (isset($parsed['query'])) {
            parse_str($parsed['query'], $query);
        }

        return $query;
    }

    private function mapDiscoveredEstate(array $estate): CrawledListingData
    {
        $id = $estate['id'] ?? '';
        $price = null;

        if (isset($estate['priceData']['numeric'])) {
            $price = (float) $estate['priceData']['numeric'];
        } elseif (isset($estate['price'])) {
            $price = $this->parsePriceString($estate['price']);
        }

        return new CrawledListingData(
            externalId: $id,
            url: self::BASE_URL."/expose/{$id}.html",
            source: $this->getSource(),
            title: $estate['title'] ?? null,
            askingPrice: $price,
            rawData: $estate,
        );
    }

    private function extractNextData(string $html): ?array
    {
        if (! preg_match('/<script[^>]*id="__NEXT_DATA__"[^>]*>(.*?)<\/script>/s', $html, $matches)) {
            return null;
        }

        $json = json_decode($matches[1], true);

        return $json['props']['pageProps'] ?? null;
    }

    private function extractPrice(array $estate): ?float
    {
        if (isset($estate['priceNumeric'])) {
            return (float) $estate['priceNumeric'];
        }

        $frontendItems = $estate['frontendItems'] ?? [];
        foreach ($frontendItems as $section) {
            if (($section['name'] ?? '') !== 'priceData') {
                continue;
            }
            foreach ($section['contents'] ?? [] as $content) {
                foreach ($content['data'] ?? [] as $item) {
                    if (($item['label'] ?? '') === 'Kaufpreis') {
                        return $this->parsePriceString($item['value'] ?? '');
                    }
                }
            }
        }

        $mainFacts = $estate['mainFacts'] ?? [];
        foreach ($mainFacts as $fact) {
            if (($fact['label'] ?? '') === 'Kaufpreis') {
                return $this->parsePriceString($fact['value'] ?? '');
            }
        }

        return null;
    }

    private function parsePriceString(string $price): ?float
    {
        $cleaned = preg_replace('/[^\d,.]/', '', $price);
        $cleaned = str_replace('.', '', $cleaned);
        $cleaned = str_replace(',', '.', $cleaned);

        $value = (float) $cleaned;

        return $value > 0 ? $value : null;
    }

    private function extractIdFromUrl(string $url): string
    {
        if (preg_match('/\/expose\/([^.\/]+)/', $url, $matches)) {
            return $matches[1];
        }

        return md5($url);
    }
}