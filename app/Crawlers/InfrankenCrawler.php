<?php

namespace App\Crawlers;

use App\Contracts\CrawlerInterface;
use App\Data\CrawledListingData;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class InfrankenCrawler implements CrawlerInterface
{
    private const BASE_URL = 'https://immo.infranken.de';

    private const PAGE_SIZE = 20;

    private const MAX_PAGES = 100;

    private const USER_AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    public function getSource(): string
    {
        return 'infranken';
    }

    public function discover(string $searchUrl, array $params = []): Collection
    {
        $location = $params['location'] ?? null;
        $areaId = $params['area_id'] ?? null;
        $radius = isset($params['radius']) ? (int) $params['radius'] : null;
        $maxPrice = $params['max_price'] ?? null;
        $estateTypes = $params['filters']['estate_types'] ?? ['apartment', 'house'];

        if (! $location || ! $areaId) {
            Log::warning('InfrankenCrawler: location and area_id are required', $params);

            return collect();
        }

        $seen = [];
        $allListings = collect();

        foreach ($estateTypes as $estateType) {
            $page = 1;

            do {
                $query = array_filter([
                    't' => "{$estateType}:sale:living",
                    'priceto' => $maxPrice,
                    'l' => $location,
                    'a' => $areaId,
                    'r' => $radius ? "{$radius}km" : null,
                    'page' => $page,
                ]);

                $response = Http::timeout(30)
                    ->withHeaders(['User-Agent' => self::USER_AGENT])
                    ->get($searchUrl, $query);

                if ($response->failed()) {
                    Log::warning('InfrankenCrawler: search request failed', [
                        'status' => $response->status(),
                        'type' => $estateType,
                        'page' => $page,
                    ]);
                    break;
                }

                $html = $response->body();
                $totalResults = $this->extractTotalResults($html);
                $ids = $this->extractListingIds($html);
                $newIds = array_filter($ids, fn ($id) => ! isset($seen[$id]));

                foreach ($newIds as $id) {
                    $seen[$id] = true;
                    $allListings->push(new CrawledListingData(
                        externalId: $id,
                        url: self::BASE_URL."/immobilien/{$id}",
                        source: $this->getSource(),
                    ));
                }

                Log::info('InfrankenCrawler discover page processed', [
                    'type' => $estateType,
                    'page' => $page,
                    'found' => count($ids),
                    'new' => count($newIds),
                    'total' => $allListings->count(),
                ]);

                if (empty($ids) || ($totalResults !== null && $page >= ceil($totalResults / self::PAGE_SIZE))) {
                    break;
                }

                $page++;
            } while ($page <= self::MAX_PAGES);
        }

        return $allListings;
    }

    public function scrape(string $url): CrawledListingData
    {
        $response = Http::timeout(30)
            ->withHeaders(['User-Agent' => self::USER_AGENT])
            ->get($url);

        if ($response->failed()) {
            throw new \RuntimeException("Failed to fetch listing: {$url} (HTTP {$response->status()})");
        }

        $html = $response->body();
        $data = $this->parseListing($html);

        $id = $data['listing_id'] ?? $this->extractIdFromUrl($url);
        $price = $data['price_eur'] ?? null;

        return new CrawledListingData(
            externalId: $id,
            url: $url,
            source: $this->getSource(),
            title: $data['title'] ?? null,
            askingPrice: $price,
            rawHtml: $html,
            rawData: $data,
            isIncomplete: ! empty($data['is_syndicated']),
        );
    }

    private function parseListing(string $html): array
    {
        $data = [];

        // dataLayer — basic structured data
        if (preg_match('/dataLayer\s*=\s*(\[.*?\]);/s', $html, $m)) {
            try {
                $layer = json_decode($m[1], true)[0] ?? [];
                $data['listing_id'] = $layer['listing_id'] ?? null;

                // Detect third-party backfill (syndicated listings)
                $feedId = $layer['origin']['feed_id'] ?? '';
                if (str_starts_with($feedId, 'ext_')) {
                    $data['is_syndicated'] = true;
                    $data['syndicated_from'] = $feedId;
                }
                $data['property_type'] = $layer['property_types'] ?? null;
                $data['locality'] = $layer['locality'] ?? null;
                $data['postal_code'] = $layer['postal_code'] ?? null;
                $data['rooms_raw'] = $layer['rooms'] ?? null;
                $data['area_raw'] = $layer['area'] ?? null;
                // price in cents → EUR
                if (isset($layer['property_price']) && $layer['property_price'] > 0) {
                    $data['price_eur'] = $layer['property_price'] / 100;
                }
            } catch (\Throwable) {
            }
        }

        // Title
        if (preg_match('/<h1[^>]*class="[^"]*expose-property-title[^"]*"[^>]*>\s*(.*?)\s*<\/h1>/s', $html, $m)) {
            $data['title'] = $this->decodeHtml(trim($m[1]));
        }

        // Address from location badge
        if (preg_match('/<div[^>]*class="[^"]*eps-item-location[^"]*"[^>]*>(.*?)<\/div>/s', $html, $m)) {
            $data['address'] = trim($this->decodeHtml(strip_tags($m[1])));
        }

        // All eac-data-* key-value sections
        preg_match_all('/id="(eac-data-[^"]+)"(.*?)(?=id="eac-data-|<\/section>)/s', $html, $sectionMatches);
        foreach ($sectionMatches[1] as $i => $sectionId) {
            $key = str_replace('eac-data-', '', $sectionId);
            $content = $sectionMatches[2][$i];

            // Key-value rows
            $kvRows = [];
            preg_match_all('/col-label[^>]*>(.*?)<\/div>.*?col-value[^>]*>(.*?)<\/div>/s', $content, $rows);
            foreach ($rows[1] as $j => $k) {
                $k = rtrim($this->decodeHtml(strip_tags($k)), ':');
                $v = $this->decodeHtml(strip_tags($rows[2][$j]));
                $k = trim($k);
                $v = trim($v);
                if ($k !== '') {
                    $kvRows[$k] = $v;
                }
            }

            // Description text blocks (eac-data-descriptions)
            if ($key === 'descriptions') {
                $data['descriptions'] = $this->parseDescriptionSection($content);
            } elseif (! empty($kvRows)) {
                $data[$key] = $kvRows;
            }
        }

        // Images — extract unique base tokens from srcset
        $data['images'] = $this->extractImages($html);

        return $data;
    }

    private function parseDescriptionSection(string $html): array
    {
        $descriptions = [];

        // Try to find labeled blocks (h3 + text)
        preg_match_all('/<h3[^>]*>\s*(.*?)\s*<\/h3>(.*?)(?=<h3|$)/s', $html, $blocks);
        foreach ($blocks[1] as $i => $heading) {
            $heading = $this->decodeHtml(strip_tags($heading));
            $text = str_replace(['<br>', '<br/>', '<br />'], "\n", $blocks[2][$i]);
            $text = trim($this->decodeHtml(strip_tags($text)));
            if ($heading && $text) {
                $descriptions[$heading] = $text;
            }
        }

        // Fallback: grab all text if no labeled blocks found
        if (empty($descriptions)) {
            $text = str_replace(['<br>', '<br/>', '<br />'], "\n", $html);
            $text = trim($this->decodeHtml(strip_tags($text)));
            if ($text) {
                $descriptions['text'] = preg_replace('/\s*\n\s*\n\s*/', "\n\n", $text);
            }
        }

        return $descriptions;
    }

    private function extractImages(string $html): array
    {
        $images = [];
        $seenTokens = [];

        // Find all <img> tags with cmcdn img-service URLs
        preg_match_all('/<img[^>]+src="(https:\/\/cmcdn\.de\/img-service\/([^;"\s]+))[^"]*"[^>]*>/s', $html, $imgMatches);

        foreach ($imgMatches[2] as $i => $token) {
            // Skip logo/site images (short tokens or paths starting with 'a/')
            if (str_starts_with($token, 'a/') || isset($seenTokens[$token])) {
                continue;
            }
            $seenTokens[$token] = true;

            $baseUrl = 'https://cmcdn.de/img-service/' . $token;

            $images[] = [
                'type' => 'image',
                'description' => '',
                'resources' => [
                    ['size' => 'm', 'url' => $baseUrl . ';scale=569x427,crop=569x427'],
                    ['size' => 'l', 'url' => $baseUrl . ';scale=961x721,crop=961x721'],
                ],
            ];
        }

        return $images;
    }

    private function extractTotalResults(string $html): ?int
    {
        if (preg_match('/cmTracking\s*=\s*(\{[^\n]+\})/', $html, $m)) {
            try {
                $data = json_decode($m[1], true);
                $total = $data['total_results'] ?? null;

                return $total !== null ? (int) $total : null;
            } catch (\Throwable) {
            }
        }

        return null;
    }

    private function extractListingIds(string $html): array
    {
        // Listing URLs end with a 6-char alphanumeric ID: /immobilien/{slug}-{ID}
        preg_match_all('/href="\/immobilien\/[^"?]+-([A-Z0-9]{6})"/', $html, $matches);

        return array_values(array_unique($matches[1] ?? []));
    }

    private function extractIdFromUrl(string $url): string
    {
        if (preg_match('/([A-Z0-9]{6})$/', rtrim($url, '/'), $m)) {
            return $m[1];
        }

        return md5($url);
    }

    private function decodeHtml(string $html): string
    {
        return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}