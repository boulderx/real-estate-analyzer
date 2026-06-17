<?php

namespace App\Jobs;

use App\Data\CrawledListingData;
use App\Models\Listing;
use App\Services\CrawlerManager;
use App\Jobs\DownloadListingImagesJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CrawlListingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public readonly string $source,
        public readonly string $url,
        public readonly string $externalId,
        public readonly ?CrawledListingData $discoveryData = null,
    ) {
        $this->onQueue('crawling');
    }

    public function handle(CrawlerManager $manager): void
    {
        if ($this->discoveryData?->rawData !== null) {
            $data = $this->discoveryData;
        } else {
            $crawler = $manager->resolve($this->source);
            $data = $crawler->scrape($this->url);
        }

        $listing = Listing::updateOrCreate(
            [
                'source' => $this->source,
                'external_id' => $data->externalId,
            ],
            $data->toListingAttributes(),
        );

        if (! $listing->wasRecentlyCreated) {
            $listing->increment('crawl_count');
        }

        $listing->update(['last_seen_at' => now()]);

        if (! empty($data->rawData['images'])) {
            DownloadListingImagesJob::dispatch($listing->id);
        }
    }
}
