<?php

namespace App\Jobs;

use App\Models\Listing;
use App\Models\ListingImage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class DownloadListingImagesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    private const USER_AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    public function __construct(
        public readonly int $listingId,
    ) {
        $this->onQueue('crawling');
    }

    public function handle(): void
    {
        $listing = Listing::find($this->listingId);

        if (! $listing) {
            return;
        }

        $images = $listing->raw_data['images'] ?? [];

        if (empty($images)) {
            return;
        }

        // Delete existing images so a re-crawl replaces them cleanly
        foreach ($listing->images as $existing) {
            if ($existing->local_path) {
                Storage::delete($existing->local_path);
            }
        }
        $listing->images()->delete();

        foreach ($images as $index => $image) {
            $url = $this->pickUrl($image['resources'] ?? []);

            if (! $url) {
                continue;
            }

            $extension = $this->guessExtension($url);
            $localPath = "listings/{$listing->source}/{$listing->external_id}/{$index}-{$image['description']}.{$extension}";
            $localPath = $this->sanitizePath($localPath);

            try {
                $response = Http::timeout(30)
                    ->withHeaders(['User-Agent' => self::USER_AGENT])
                    ->get($url);

                if ($response->failed()) {
                    Log::warning('Failed to download listing image', [
                        'listing_id' => $listing->id,
                        'url' => $url,
                        'status' => $response->status(),
                    ]);
                    continue;
                }

                Storage::put($localPath, $response->body());

                ListingImage::create([
                    'listing_id' => $listing->id,
                    'url' => $url,
                    'local_path' => $localPath,
                    'description' => $image['description'] ?? null,
                    'type' => $image['type'] ?? 'image',
                    'sort_order' => $index,
                ]);
            } catch (\Throwable $e) {
                Log::warning('Exception downloading listing image', [
                    'listing_id' => $listing->id,
                    'url' => $url,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::info('Downloaded listing images', [
            'listing_id' => $listing->id,
            'count' => $listing->images()->count(),
        ]);
    }

    /**
     * Prefer 'l' size, fall back to 'original', then first available.
     */
    private function pickUrl(array $resources): ?string
    {
        $bySize = array_column($resources, 'url', 'size');

        return $bySize['l'] ?? $bySize['original'] ?? array_values($bySize)[0] ?? null;
    }

    private function guessExtension(string $url): string
    {
        if (str_contains($url, 'webp=true')) {
            return 'webp';
        }

        $path = parse_url($url, PHP_URL_PATH) ?? '';
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp']) ? $ext : 'jpg';
    }

    private function sanitizePath(string $path): string
    {
        // Replace any characters not safe for file paths
        return preg_replace('/[^\w\-\/.]/', '_', $path);
    }
}