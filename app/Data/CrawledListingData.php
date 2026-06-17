<?php

namespace App\Data;

class CrawledListingData
{
    public function __construct(
        public readonly string $externalId,
        public readonly string $url,
        public readonly string $source,
        public readonly ?string $title = null,
        public readonly ?float $askingPrice = null,
        public readonly ?string $rawHtml = null,
        public readonly ?array $rawData = null,
        public readonly bool $isIncomplete = false,
    ) {}

    public function toListingAttributes(): array
    {
        return array_filter([
            'source' => $this->source,
            'external_id' => $this->externalId,
            'url' => $this->url,
            'title' => $this->title,
            'asking_price' => $this->askingPrice,
            'raw_html' => $this->rawHtml,
            'raw_data' => $this->rawData,
        ], fn ($value) => $value !== null) + ['is_incomplete' => $this->isIncomplete];
    }
}
