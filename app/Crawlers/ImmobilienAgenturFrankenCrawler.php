<?php

namespace App\Crawlers;

use App\Contracts\CrawlerInterface;
use App\Data\CrawledListingData;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ImmobilienAgenturFrankenCrawler implements CrawlerInterface
{
    private const BASE_URL = 'https://portal.immobilienscout24.de';

    private const MAX_PAGES = 20;

    private const USER_AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    public function getSource(): string
    {
        return 'immobilien_agentur_franken';
    }

    public function discover(string $searchUrl, array $params = []): Collection
    {
        if (! preg_match('/ergebnisliste\/(\d+)/', $searchUrl, $m)) {
            Log::warning('ImmobilienAgenturFrankenCrawler: could not extract portal ID from search URL', ['url' => $searchUrl]);

            return collect();
        }

        $portalId = $m[1];
        $allListings = collect();
        $page = 1;

        do {
            $pageUrl = self::BASE_URL."/ergebnisliste/{$portalId}/{$page}";
            $response = Http::timeout(30)
                ->withHeaders(['User-Agent' => self::USER_AGENT])
                ->get($pageUrl);

            if ($response->failed()) {
                Log::warning('ImmobilienAgenturFrankenCrawler: result list request failed', [
                    'url' => $pageUrl,
                    'status' => $response->status(),
                ]);
                break;
            }

            $items = $this->extractListingItems($response->body(), $portalId);

            if (empty($items)) {
                break;
            }

            $allowedTypes = $params['filters']['property_types'] ?? null;
            $matched = 0;

            foreach ($items as $item) {
                if ($allowedTypes !== null && ! in_array($item['type'], $allowedTypes, true)) {
                    continue;
                }

                $allListings->push(new CrawledListingData(
                    externalId: $item['id'],
                    url: self::BASE_URL."/expose/{$portalId}/{$item['id']}/1/1",
                    source: $this->getSource(),
                ));
                $matched++;
            }

            Log::info('ImmobilienAgenturFrankenCrawler discover page processed', [
                'page' => $page,
                'found' => count($items),
                'matched' => $matched,
                'total' => $allListings->count(),
            ]);

            $page++;
        } while ($page <= self::MAX_PAGES);

        return $allListings;
    }

    public function scrape(string $url): CrawledListingData
    {
        $response = Http::timeout(30)
            ->withHeaders(['User-Agent' => self::USER_AGENT])
            ->get($url);

        if ($response->failed()) {
            throw new \RuntimeException("Failed to fetch expose: {$url} (HTTP {$response->status()})");
        }

        $html = $response->body();
        $data = $this->parseExpose($html);

        $id = $data['scout_id'] ?? $this->extractIdFromUrl($url);

        $priceString = $data['costs']['Kaufpreis']
            ?? $data['main_criteria']['Kaufpreis']
            ?? null;
        $price = $priceString ? $this->parsePriceString($priceString) : null;

        return new CrawledListingData(
            externalId: $id,
            url: $url,
            source: $this->getSource(),
            title: $data['title'] ?? null,
            askingPrice: $price,
            rawHtml: $html,
            rawData: $data,
        );
    }

    /**
     * @return array<int, array{id: string, type: string}>
     */
    private function extractListingItems(string $html, string $portalId): array
    {
        preg_match_all('/<li class="result__list--element">(.*?)<\/li>/s', $html, $liMatches);

        $seen = [];
        $items = [];

        foreach ($liMatches[1] as $item) {
            if (! preg_match('/href="\/expose\/' . preg_quote($portalId, '/') . '\/(\d+)\//', $item, $idMatch)) {
                continue;
            }

            $id = $idMatch[1];

            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;

            // Second <p> in each item contains the property type e.g. "Wohnung zum Kauf"
            preg_match_all('/<p>(.*?)<\/p>/s', $item, $pMatches);
            $type = isset($pMatches[1][1])
                ? trim(html_entity_decode(strip_tags($pMatches[1][1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
                : '';

            $items[] = ['id' => $id, 'type' => $type];
        }

        return $items;
    }

    private function parseExpose(string $html): array
    {
        $data = [];

        // Title: the one expose--text div that contains only an <h4> (no list/paragraph)
        if (preg_match('/<div class="expose--text">\s*<h4>([^<]+)<\/h4>\s*<\/div>/s', $html, $m)) {
            $data['title'] = $this->decodeHtml(trim($m[1]));
        }

        // Address
        if (preg_match('/<div class="expose--text expose--text__address">(.*?)<\/div>/s', $html, $m)) {
            $data['address'] = trim(preg_replace('/\s+/', ' ', strip_tags($this->decodeHtml($m[1]))));
        }

        // Scout ID
        if (preg_match('/Scout-Objekt-ID:\s*(\d+)/', $html, $m)) {
            $data['scout_id'] = $m[1];
        }

        // Key-value sections
        foreach (['main_criteria' => 'Hauptkriterien', 'further_data' => 'Weitere Daten', 'costs' => 'Kosten'] as $key => $label) {
            if (preg_match('/<h4>' . preg_quote($label, '/') . '<\/h4>\s*<ul>(.*?)<\/ul>/s', $html, $m)) {
                $data[$key] = $this->parseKeyValueList($m[1]);
            }
        }

        // Text sections (Objektbeschreibung, Ausstattung, Lage, Sonstiges)
        foreach (['Objektbeschreibung', 'Ausstattung', 'Lage', 'Sonstiges'] as $section) {
            if (preg_match('/<h4>' . preg_quote($section, '/') . '<\/h4>\s*<p>(.*?)<\/p>\s*<\/div>/s', $html, $m)) {
                $text = str_replace(['<br>', '<br/>', '<br />', '<br/>'], "\n", $m[1]);
                $data['texts'][strtolower($section)] = trim($this->decodeHtml(strip_tags($text)));
            }
        }

        // Images — extract per slide to pair data-src with description
        preg_match_all('/<div class="sp-slide">(.*?)<\/div>\s*/s', $html, $slides);
        $images = [];

        foreach ($slides[1] as $i => $slide) {
            // large URL from href (strip /dummy/... suffix and ?sid=...)
            $largeUrl = null;
            if (preg_match('/href="(\/\/pictures\.immobilienscout24\.de\/listings\/[^"]+?\.jpg\/ORIG\/resize\/\d+x\d+[^"]*?)"/', $slide, $hm)) {
                $largeUrl = 'https:' . preg_replace('/\/dummy\/.*$/', '', $hm[1]);
            }

            // medium URL from data-src
            $mediumUrl = null;
            if (preg_match('/data-src="(\/\/pictures\.immobilienscout24\.de\/listings\/[^"]+)"/', $slide, $sm)) {
                $mediumUrl = 'https:' . $sm[1];
            }

            if (! $largeUrl && ! $mediumUrl) {
                continue;
            }

            // description from <h3>
            $description = '';
            if (preg_match('/<h3[^>]*>([^<]*)<\/h3>/', $slide, $dm)) {
                $description = trim($dm[1]);
            }

            $resources = [];
            if ($mediumUrl) {
                $resources[] = ['size' => 'm', 'url' => $mediumUrl];
            }
            if ($largeUrl) {
                $resources[] = ['size' => 'l', 'url' => $largeUrl];
            }

            $images[] = [
                'type' => 'image',
                'description' => $description,
                'resources' => $resources,
            ];
        }

        $data['images'] = $images;

        return $data;
    }

    private function parseKeyValueList(string $html): array
    {
        $result = [];
        preg_match_all('/<li>\s*<p>([^<]+)<\/p>\s*<p>(.*?)<\/p>\s*<\/li>/s', $html, $matches);

        foreach ($matches[1] as $i => $key) {
            $key = rtrim(trim(strip_tags($key)), ':');
            $value = trim(strip_tags($this->decodeHtml($matches[2][$i])));
            if ($key !== '') {
                $result[$key] = $value;
            }
        }

        return $result;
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
        if (preg_match('/\/expose\/\d+\/(\d+)\//', $url, $m)) {
            return $m[1];
        }

        return md5($url);
    }

    private function decodeHtml(string $html): string
    {
        return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}