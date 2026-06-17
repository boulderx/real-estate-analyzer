<?php

namespace App\Jobs;

use App\Services\CrawlerManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DiscoverListingsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public readonly string $source,
        public readonly string $searchUrl,
        public readonly array $params = [],
    ) {
        $this->onQueue('crawling');
    }

    public function handle(CrawlerManager $manager): void
    {
        $crawler = $manager->resolve($this->source);
        $listings = $crawler->discover($this->searchUrl, $this->params);

        foreach ($listings as $listing) {
            CrawlListingJob::dispatch(
                $listing->source,
                $listing->url,
                $listing->externalId,
            );
        }
    }
}
