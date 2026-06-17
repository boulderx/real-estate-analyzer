<?php

namespace Tests\Unit\Crawlers;

use App\Crawlers\SparkasseCrawler;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SparkasseCrawlerTest extends TestCase
{
    private SparkasseCrawler $crawler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crawler = new SparkasseCrawler;
    }

    public function test_get_source_returns_sparkasse(): void
    {
        $this->assertEquals('sparkasse', $this->crawler->getSource());
    }

    public function test_discover_returns_listings_from_api(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/api/immobilien-api/estates*' => Http::response([
                'estates' => [
                    [
                        'id' => 'FIO-123456',
                        'title' => 'Test Wohnung in München',
                        'subtitle' => 'München',
                        'images' => [],
                        'priceData' => [
                            'label' => 'Kaufpreis',
                            'value' => '350.000 €',
                            'numeric' => 350000,
                        ],
                        'price' => '350.000 €',
                        'mainFacts' => [
                            ['label' => 'Wohnfläche', 'value' => '75 m²'],
                            ['label' => 'Zimmer', 'value' => '3'],
                        ],
                        'lat' => 48.137,
                        'lng' => 11.576,
                    ],
                    [
                        'id' => '90091272-789',
                        'title' => 'Haus in Hamburg',
                        'subtitle' => 'Hamburg',
                        'images' => [],
                        'priceData' => [
                            'label' => 'Kaufpreis',
                            'value' => '550.000 €',
                        ],
                        'price' => '550.000 €',
                        'mainFacts' => [],
                        'lat' => 53.551,
                        'lng' => 9.993,
                    ],
                ],
                'totalItems' => 2,
                'pageCount' => 1,
                'page' => 1,
            ]),
        ]);

        $listings = $this->crawler->discover(
            'https://immobilien.sparkasse.de/api/immobilien-api/estates?offerType=2&page=1&size=20'
        );

        $this->assertCount(2, $listings);

        $first = $listings->first();
        $this->assertEquals('FIO-123456', $first->externalId);
        $this->assertEquals('https://immobilien.sparkasse.de/expose/FIO-123456.html', $first->url);
        $this->assertEquals('sparkasse', $first->source);
        $this->assertEquals('Test Wohnung in München', $first->title);
        $this->assertEquals(350000.0, $first->askingPrice);

        $second = $listings->last();
        $this->assertEquals('90091272-789', $second->externalId);
        $this->assertEquals(550000.0, $second->askingPrice);
    }

    public function test_discover_handles_pagination(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/api/immobilien-api/estates*' => Http::sequence()
                ->push([
                    'estates' => [
                        ['id' => 'page1-1', 'title' => 'Listing 1', 'price' => '100.000 €'],
                    ],
                    'totalItems' => 2,
                    'pageCount' => 2,
                    'page' => 1,
                ])
                ->push([
                    'estates' => [
                        ['id' => 'page2-1', 'title' => 'Listing 2', 'price' => '200.000 €'],
                    ],
                    'totalItems' => 2,
                    'pageCount' => 2,
                    'page' => 2,
                ]),
        ]);

        $listings = $this->crawler->discover(
            'https://immobilien.sparkasse.de/api/immobilien-api/estates?page=1&size=1'
        );

        $this->assertCount(2, $listings);
        $this->assertEquals('page1-1', $listings->first()->externalId);
        $this->assertEquals('page2-1', $listings->last()->externalId);
    }

    public function test_discover_stops_on_api_failure(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/api/immobilien-api/estates*' => Http::response(null, 500),
        ]);

        $listings = $this->crawler->discover(
            'https://immobilien.sparkasse.de/api/immobilien-api/estates?page=1&size=20'
        );

        $this->assertCount(0, $listings);
    }

    public function test_scrape_extracts_data_from_expose_page(): void
    {
        $nextData = json_encode([
            'props' => [
                'pageProps' => [
                    'estate' => [
                        'id' => 'FIO-10917024470',
                        'title' => 'Gepflegte 3,5-Zimmer-Wohnung',
                        'priceNumeric' => 560000,
                        'mainFacts' => [
                            ['label' => 'Kaufpreis', 'value' => '560.000 €'],
                            ['label' => 'Wohnfläche', 'value' => '85 m²'],
                        ],
                        'frontendItems' => [
                            [
                                'name' => 'priceData',
                                'contents' => [
                                    [
                                        'type' => 'attributeTable',
                                        'data' => [
                                            ['label' => 'Kaufpreis', 'value' => '560.000 €'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'address' => [
                            'city' => 'München',
                            'zip' => '81673',
                        ],
                        'broker' => [
                            'fullSalutation' => 'Frau Belma Melzner',
                            'phone' => '089 2167 595 66',
                            'email' => 'test@example.com',
                        ],
                        'lat' => 48.12747,
                        'lng' => 11.62192,
                    ],
                ],
            ],
        ]);

        $html = '<html><head><script id="__NEXT_DATA__" type="application/json">'.$nextData.'</script></head><body>Expose content</body></html>';

        Http::fake([
            'immobilien.sparkasse.de/expose/*' => Http::response($html),
        ]);

        $listing = $this->crawler->scrape('https://immobilien.sparkasse.de/expose/FIO-10917024470.html');

        $this->assertEquals('FIO-10917024470', $listing->externalId);
        $this->assertEquals('sparkasse', $listing->source);
        $this->assertEquals('Gepflegte 3,5-Zimmer-Wohnung', $listing->title);
        $this->assertEquals(560000.0, $listing->askingPrice);
        $this->assertNotNull($listing->rawHtml);
        $this->assertNotNull($listing->rawData);
        $this->assertEquals('München', $listing->rawData['address']['city']);
    }

    public function test_scrape_throws_on_http_failure(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/expose/*' => Http::response(null, 404),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to fetch expose page');

        $this->crawler->scrape('https://immobilien.sparkasse.de/expose/nonexistent.html');
    }

    public function test_scrape_throws_when_no_next_data(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/expose/*' => Http::response('<html><body>No data</body></html>'),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Could not extract estate data');

        $this->crawler->scrape('https://immobilien.sparkasse.de/expose/FIO-123.html');
    }

    public function test_resolve_location_returns_coordinates(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/api/immobilien-api/autocomplete*' => Http::response([
                [
                    'label' => 'München',
                    'latitude' => 48.1351,
                    'longitude' => 11.582,
                ],
                [
                    'label' => 'München-Flughafen',
                    'latitude' => 48.3537,
                    'longitude' => 11.7861,
                ],
            ]),
        ]);

        $result = $this->crawler->resolveLocation('München');

        $this->assertNotNull($result);
        $this->assertEquals(48.1351, $result['latitude']);
        $this->assertEquals(11.582, $result['longitude']);
        $this->assertEquals('München', $result['label']);
    }

    public function test_resolve_location_returns_null_on_empty_results(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/api/immobilien-api/autocomplete*' => Http::response([]),
        ]);

        $result = $this->crawler->resolveLocation('nonexistent-place-xyz');

        $this->assertNull($result);
    }

    public function test_resolve_location_returns_null_on_api_failure(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/api/immobilien-api/autocomplete*' => Http::response(null, 500),
        ]);

        $result = $this->crawler->resolveLocation('München');

        $this->assertNull($result);
    }

    public function test_discover_with_location_passes_coordinates_to_api(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/api/immobilien-api/autocomplete*' => Http::response([
                [
                    'label' => 'München',
                    'latitude' => 48.1351,
                    'longitude' => 11.582,
                ],
            ]),
            'immobilien.sparkasse.de/api/immobilien-api/estates*' => Http::response([
                'estates' => [
                    [
                        'id' => 'FIO-999',
                        'title' => 'Wohnung in München',
                        'priceData' => ['numeric' => 400000],
                    ],
                ],
                'totalItems' => 1,
                'pageCount' => 1,
                'page' => 1,
            ]),
        ]);

        $listings = $this->crawler->discover(
            'https://immobilien.sparkasse.de/api/immobilien-api/estates?offerType=2&page=1&size=20',
            ['location' => 'München', 'radius' => 10]
        );

        $this->assertCount(1, $listings);
        $this->assertEquals('FIO-999', $listings->first()->externalId);

        // Verify the estates API was called with lat/lng/radius
        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/api/immobilien-api/estates')) {
                return false;
            }

            return str_contains($request->url(), 'latitude=48.1351')
                && str_contains($request->url(), 'longitude=11.582')
                && str_contains($request->url(), 'radius=10');
        });
    }

    public function test_discover_without_location_does_not_add_coordinates(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/api/immobilien-api/estates*' => Http::response([
                'estates' => [],
                'totalItems' => 0,
                'pageCount' => 0,
                'page' => 1,
            ]),
        ]);

        $this->crawler->discover(
            'https://immobilien.sparkasse.de/api/immobilien-api/estates?offerType=2&page=1&size=20'
        );

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/api/immobilien-api/estates')) {
                return false;
            }

            return ! str_contains($request->url(), 'latitude')
                && ! str_contains($request->url(), 'longitude');
        });
    }

    public function test_discover_filters_by_estate_type_grouping_id(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/api/immobilien-api/estates*' => Http::response([
                'estates' => [
                    [
                        'id' => 'wohnung-1',
                        'title' => 'Wohnung',
                        'priceData' => ['numeric' => 300000],
                        'estateTypeGroupingId' => 403,
                        'marketingType' => 'buy',
                    ],
                    [
                        'id' => 'grundstueck-1',
                        'title' => 'Grundstück',
                        'priceData' => ['numeric' => 200000],
                        'estateTypeGroupingId' => 397,
                        'marketingType' => 'buy',
                    ],
                    [
                        'id' => 'haus-1',
                        'title' => 'Haus',
                        'priceData' => ['numeric' => 500000],
                        'estateTypeGroupingId' => 396,
                        'marketingType' => 'buy',
                    ],
                ],
                'totalItems' => 3,
                'pageCount' => 1,
                'page' => 1,
            ]),
        ]);

        $listings = $this->crawler->discover(
            'https://immobilien.sparkasse.de/api/immobilien-api/estates?offerType=2&page=1&size=20',
            ['filters' => ['estateTypeGroupingId' => [403, 396]]]
        );

        $this->assertCount(2, $listings);
        $this->assertEquals('wohnung-1', $listings->first()->externalId);
        $this->assertEquals('haus-1', $listings->last()->externalId);
    }

    public function test_discover_filters_by_marketing_type(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/api/immobilien-api/estates*' => Http::response([
                'estates' => [
                    [
                        'id' => 'buy-1',
                        'title' => 'Kaufobjekt',
                        'priceData' => ['numeric' => 300000],
                        'marketingType' => 'buy',
                        'estateTypeGroupingId' => 403,
                    ],
                    [
                        'id' => 'rent-1',
                        'title' => 'Mietobjekt',
                        'priceData' => ['numeric' => 1200],
                        'marketingType' => 'rent',
                        'estateTypeGroupingId' => 403,
                    ],
                ],
                'totalItems' => 2,
                'pageCount' => 1,
                'page' => 1,
            ]),
        ]);

        $listings = $this->crawler->discover(
            'https://immobilien.sparkasse.de/api/immobilien-api/estates?offerType=2&page=1&size=20',
            ['filters' => ['marketingType' => 'buy']]
        );

        $this->assertCount(1, $listings);
        $this->assertEquals('buy-1', $listings->first()->externalId);
    }

    public function test_discover_filters_by_sub_type_id(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/api/immobilien-api/estates*' => Http::response([
                'estates' => [
                    [
                        'id' => 'mfh-1',
                        'title' => 'Mehrfamilienhaus',
                        'priceData' => ['numeric' => 800000],
                        'estateTypeGroupingId' => 396,
                        'estateSubTypeId' => 68,
                        'marketingType' => 'buy',
                    ],
                    [
                        'id' => 'efh-1',
                        'title' => 'Einfamilienhaus',
                        'priceData' => ['numeric' => 600000],
                        'estateTypeGroupingId' => 396,
                        'estateSubTypeId' => 59,
                        'marketingType' => 'buy',
                    ],
                ],
                'totalItems' => 2,
                'pageCount' => 1,
                'page' => 1,
            ]),
        ]);

        $listings = $this->crawler->discover(
            'https://immobilien.sparkasse.de/api/immobilien-api/estates?offerType=2&page=1&size=20',
            ['filters' => ['estateSubTypeId' => [68]]]
        );

        $this->assertCount(1, $listings);
        $this->assertEquals('mfh-1', $listings->first()->externalId);
    }

    public function test_discover_combines_multiple_filters(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/api/immobilien-api/estates*' => Http::response([
                'estates' => [
                    [
                        'id' => 'match',
                        'title' => 'Mehrfamilienhaus zum Kauf',
                        'priceData' => ['numeric' => 800000],
                        'estateTypeGroupingId' => 396,
                        'estateSubTypeId' => 68,
                        'marketingType' => 'buy',
                    ],
                    [
                        'id' => 'wrong-type',
                        'title' => 'Wohnung zum Kauf',
                        'priceData' => ['numeric' => 300000],
                        'estateTypeGroupingId' => 403,
                        'estateSubTypeId' => 111,
                        'marketingType' => 'buy',
                    ],
                    [
                        'id' => 'wrong-marketing',
                        'title' => 'Mehrfamilienhaus zur Miete',
                        'priceData' => ['numeric' => 5000],
                        'estateTypeGroupingId' => 396,
                        'estateSubTypeId' => 68,
                        'marketingType' => 'rent',
                    ],
                ],
                'totalItems' => 3,
                'pageCount' => 1,
                'page' => 1,
            ]),
        ]);

        $listings = $this->crawler->discover(
            'https://immobilien.sparkasse.de/api/immobilien-api/estates?offerType=2&page=1&size=20',
            [
                'filters' => [
                    'estateTypeGroupingId' => [396],
                    'estateSubTypeId' => [68],
                    'marketingType' => 'buy',
                ],
            ]
        );

        $this->assertCount(1, $listings);
        $this->assertEquals('match', $listings->first()->externalId);
    }

    public function test_discover_without_filters_returns_all(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/api/immobilien-api/estates*' => Http::response([
                'estates' => [
                    [
                        'id' => 'a',
                        'title' => 'A',
                        'priceData' => ['numeric' => 100000],
                        'estateTypeGroupingId' => 403,
                        'marketingType' => 'buy',
                    ],
                    [
                        'id' => 'b',
                        'title' => 'B',
                        'priceData' => ['numeric' => 200000],
                        'estateTypeGroupingId' => 397,
                        'marketingType' => 'rent',
                    ],
                ],
                'totalItems' => 2,
                'pageCount' => 1,
                'page' => 1,
            ]),
        ]);

        $listings = $this->crawler->discover(
            'https://immobilien.sparkasse.de/api/immobilien-api/estates?offerType=2&page=1&size=20'
        );

        $this->assertCount(2, $listings);
    }

    public function test_discover_parses_price_without_numeric_field(): void
    {
        Http::fake([
            'immobilien.sparkasse.de/api/immobilien-api/estates*' => Http::response([
                'estates' => [
                    [
                        'id' => 'test-1',
                        'title' => 'Test',
                        'priceData' => [
                            'label' => 'Kaufpreis',
                            'value' => '1.250.000 €',
                        ],
                        'price' => '1.250.000 €',
                    ],
                ],
                'totalItems' => 1,
                'pageCount' => 1,
                'page' => 1,
            ]),
        ]);

        $listings = $this->crawler->discover(
            'https://immobilien.sparkasse.de/api/immobilien-api/estates?page=1&size=20'
        );

        $this->assertEquals(1250000.0, $listings->first()->askingPrice);
    }
}