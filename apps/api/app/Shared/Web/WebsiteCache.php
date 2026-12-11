<?php

declare(strict_types=1);

namespace App\Shared\Web;

use App\Shared\I18n\Locale;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Tells the website that ads changed, so their pages do not wait for the caches to expire
 * (K-3-18, 10 §6 "Ad pages purged on edit, sold, removal"), in this order:
 *
 *   1. every website server forgets the ads (`config/website.php` hooks): its cached copy of the
 *      ad's data, and of its page's status (K-3-17). The request is signed: an HMAC-SHA256 of
 *      "<timestamp>.<body>" with the shared secret, sent with the timestamp;
 *   2. then the edge drops the ads' pages, `/{lang}/ad/{slug}-{id}` in the three languages, so
 *      that the next visitor's request reaches a server that has already forgotten them.
 *
 * Each step is skipped when it is not configured. A server or the edge that does not answer is
 * logged and the rest carries on: the caches still expire on their own (a minute, five).
 */
final class WebsiteCache
{
    /**
     * @param  list<array{id: string, slug: string}>  $ads
     * @param  list<string>  $sellers  the public ids of their sellers, whose profiles list them (K-2-13)
     */
    public function forgetAds(array $ads, array $sellers = []): void
    {
        if ($ads === []) {
            return;
        }

        foreach (array_chunk($ads, max(1, (int) config('website.ads_per_hook'))) as $i => $chunk) {
            // The sellers once, with the first ads.
            $this->tellServers(['event' => 'ads.changed', 'ads' => $chunk, ...($i === 0 && $sellers !== [] ? ['sellers' => $sellers] : [])]);
        }
        $this->purgeEdge([...$this->pages($ads), ...$this->profiles($sellers)]);
    }

    /**
     * The signature a website server checks: hex HMAC-SHA256 of "<timestamp>.<body>".
     */
    public static function signature(string $body, int $timestamp, string $secret): string
    {
        return hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function tellServers(array $payload): void
    {
        $secret = config('website.hook_secret');
        $hooks = (array) config('website.hooks');
        if (! is_string($secret) || $secret === '' || $hooks === []) {
            return;
        }

        $body = (string) json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = now()->getTimestamp();
        foreach ($hooks as $url) {
            try {
                $response = Http::timeout((int) config('website.hook_timeout'))
                    ->withHeaders([
                        'X-Marketeka-Timestamp' => (string) $timestamp,
                        'X-Marketeka-Signature' => 'sha256='.self::signature($body, $timestamp, $secret),
                    ])
                    ->withBody($body, 'application/json')
                    ->post((string) $url);
                if ($response->failed()) {
                    Log::warning('A website server did not forget the changed ads', ['hook' => $url, 'status' => $response->status()]);
                }
            } catch (ConnectionException $e) {
                Log::warning('A website server could not be told of the changed ads', ['hook' => $url, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * @param  list<string>  $urls
     */
    private function purgeEdge(array $urls): void
    {
        $zone = config('website.cloudflare.zone');
        $token = config('website.cloudflare.token');
        if (config('website.edge') !== 'cloudflare' || ! is_string($zone) || $zone === '' || ! is_string($token) || $token === '') {
            return;
        }

        foreach (array_chunk($urls, max(1, (int) config('website.cloudflare.urls_per_purge'))) as $files) {
            try {
                $response = Http::timeout(10)->withToken($token)->acceptJson()
                    ->post("https://api.cloudflare.com/client/v4/zones/{$zone}/purge_cache", ['files' => $files]);
                if ($response->failed() || $response->json('success') !== true) {
                    Log::warning('The edge did not drop the pages of changed ads', ['status' => $response->status(), 'errors' => $response->json('errors')]);
                }
            } catch (ConnectionException $e) {
                Log::warning('The edge could not be asked to drop the pages of changed ads', ['error' => $e->getMessage()]);
            }
        }
    }

    /**
     * The first page of each seller's profile, in every language: the one that lists their newest ads.
     *
     * @param  list<string>  $sellers
     * @return list<string>
     */
    private function profiles(array $sellers): array
    {
        $site = (string) config('website.url');
        $urls = [];
        foreach ($sellers as $id) {
            foreach (Locale::cases() as $locale) {
                $urls[] = "{$site}/{$locale->value}/seller/".rawurlencode($id);
            }
        }

        return $urls;
    }

    /**
     * The public addresses of the ads' pages, in every language.
     *
     * @param  list<array{id: string, slug: string}>  $ads
     * @return list<string>
     */
    private function pages(array $ads): array
    {
        $site = (string) config('website.url');
        $urls = [];
        foreach ($ads as $ad) {
            foreach (Locale::cases() as $locale) {
                $urls[] = "{$site}/{$locale->value}/ad/".rawurlencode("{$ad['slug']}-{$ad['id']}");
            }
        }

        return $urls;
    }
}
