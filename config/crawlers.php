<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Registered Crawlers
    |--------------------------------------------------------------------------
    |
    | Each key is the source name used throughout the application. The 'class'
    | value must implement App\Contracts\CrawlerInterface. The 'search_url'
    | is the default URL used when running discovery without --url.
    |
    */

    'sources' => [
        'sparkasse' => [
            'class' => \App\Crawlers\SparkasseCrawler::class,
            'search_url' => 'https://immobilien.sparkasse.de/api/immobilien-api/estates?offerType=2&page=1&size=20',
            'locations' => [
                ['name' => 'Erlangen', 'radius' => 10],
            ],
            'max_price' => 600_000,
            'filters' => [
                // 403 = Wohnung, 396 = Haus, 397 = Grundstück, 398 = Anlageobjekt, 404 = Gewerbe
                'estateTypeGroupingId' => [403, 396],
                // 68 = Mehrfamilienhaus, 59 = Einfamilienhaus, 111 = Etagenwohnung, etc.
                // 'estateSubTypeId' => [68],
                // Always buy
                'marketingType' => 'buy',
            ],
        ],
        'infranken' => [
            'class' => \App\Crawlers\InfrankenCrawler::class,
            'search_url' => 'https://immo.infranken.de/kaufen',
            'locations' => [
                ['name' => 'Erlangen', 'area_id' => 'de.erlangen', 'radius' => 10],
            ],
            'max_price' => 600_000,
            'filters' => [
                // 'apartment' = Wohnung, 'house' = Haus (maps to t= URL param)
                'estate_types' => ['apartment', 'house'],
            ],
        ],
        'immobilien_agentur_franken' => [
            'class' => \App\Crawlers\ImmobilienAgenturFrankenCrawler::class,
            'search_url' => 'https://portal.immobilienscout24.de/ergebnisliste/88282137',
            'filters' => [
                // Only flats and houses; excludes "Grundstück/Kauf", "Gewerbe/Kauf" etc.
                'property_types' => ['Wohnung zum Kauf', 'Haus zum Kauf'],
            ],
        ],
        // 'immoscout24' => [
        //     'class' => \App\Crawlers\ImmoScout24Crawler::class,
        //     'search_url' => 'https://www.immobilienscout24.de/Suche/de/bayern/muenchen/wohnung-kaufen',
        // ],
        // 'immowelt' => [
        //     'class' => \App\Crawlers\ImmoweltCrawler::class,
        //     'search_url' => 'https://www.immowelt.de/suche/muenchen/wohnungen/kaufen',
        // ],
    ],

];
