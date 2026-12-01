<?php

namespace App\Libraries;

use Config\Marketplace;

/**
 * Bunny Stream helper for embed URLs, video API calls, and TUS direct uploads.
 */
class BunnyService
{
    private Marketplace $config;

    /** @var callable|null */
    private $httpTransport;

    public function __construct(?Marketplace $config = null, ?callable $httpTransport = null)
    {
        $this->config        = $config ?? config('Marketplace');
        $this->httpTransport = $httpTransport;
    }

    /**
     * Build the Bunny Stream iframe embed URL.
     * When `marketplace.bunnyEmbedTokenKey` is configured, appends `token` and `expires`
     * using Bunny's SHA256(token_security_key + video_id + expires) scheme.
     */
    public function embedUrl(string $videoId, bool $autoplay = false, int $ttlSeconds = 3600): string
    {
        $libraryId = rawurlencode($this->config->bunnyLibraryId ?: '719304');
        $vid       = rawurlencode($videoId);
        $base      = "https://player.mediadelivery.net/embed/{$libraryId}/{$vid}";

        $params = [
            'autoplay'   => $autoplay ? 'true' : 'false',
            'responsive' => 'true',
            'preload'    => 'true',
        ];

        if ($this->config->bunnyEmbedTokenKey !== '') {
            $expires           = time() + $ttlSeconds;
            $params['token']   = hash('sha256', $this->config->bunnyEmbedTokenKey . $videoId . $expires);
            $params['expires'] = (string) $expires;
        }

        return $base . '?' . http_build_query($params);
    }

    /**
     * Fetch video metadata from Bunny Stream API.
     *
     * @return array{ok: bool, data?: array, error?: string}
     */
    public function getVideo(string $videoId): array
    {
        return $this->requestBunny('GET', '/videos/' . rawurlencode($videoId));
    }

    /**
     * Create a new video object in Bunny Stream so the browser can TUS-upload into it.
     *
     * @return array{ok: bool, video_id?: string, data?: array, error?: string}
     */
    public function createVideo(string $title): array
    {
        $res = $this->requestBunny('POST', '/videos', ['title' => $title]);
        if (! $res['ok']) {
            return $res;
        }
        $guid = (string) ($res['data']['guid'] ?? '');
        if ($guid === '') {
            return ['ok' => false, 'error' => 'Bunny did not return a video guid'];
        }
        return ['ok' => true, 'video_id' => $guid, 'data' => $res['data']];
    }

    /**
     * Delete a video from Bunny Stream.
     *
     * @return array{ok: bool, error?: string}
     */
    public function deleteVideo(string $videoId): array
    {
        if (trim($videoId) === '') {
            return ['ok' => true];
        }
        return $this->requestBunny('DELETE', '/videos/' . rawurlencode($videoId));
    }

    /**
     * Generate Bunny TUS presigned upload headers.
     * Signature = SHA256(library_id + api_key + expiration_time + video_id).
     *
     * @return array{endpoint: string, library_id: string, video_id: string, expiration: int, signature: string}
     */
    public function tusUploadParams(string $videoId, int $ttlSeconds = 3600): array
    {
        $libraryId  = $this->config->bunnyLibraryId ?: '719304';
        $expiration = time() + $ttlSeconds;
        $signature  = hash('sha256', $libraryId . $this->config->bunnyApiKey . $expiration . $videoId);

        return [
            'endpoint'   => 'https://video.bunnycdn.com/tusupload',
            'library_id' => $libraryId,
            'video_id'   => $videoId,
            'expiration' => $expiration,
            'signature'  => $signature,
        ];
    }

    /**
     * Map Bunny numeric status code to app bunny_status string.
     * Bunny status codes: 0=created, 1=uploaded, 2=processing, 3=finished/encoded, 4=resolution_finished, 5=failed, 6=presigned_upload_started, etc.
     */
    public static function mapStatus(int $bunnyStatusCode): string
    {
        if ($bunnyStatusCode === 3 || $bunnyStatusCode === 4) {
            return 'encoded';
        }
        if ($bunnyStatusCode === 5) {
            return 'unavailable';
        }
        return 'processing';
    }

    /**
     * @return array{ok: bool, data?: array, error?: string}
     */
    private function requestBunny(string $method, string $path, array $body = []): array
    {
        $libraryId = $this->config->bunnyLibraryId ?: '719304';

        if ($this->httpTransport !== null) {
            return ($this->httpTransport)($method, '/library/' . $libraryId . $path, $body);
        }

        $apiKey = $this->config->bunnyApiKey;
        if ($apiKey === '') {
            return ['ok' => false, 'error' => 'BUNNY_API_KEY not configured'];
        }

        $url = 'https://video.bunnycdn.com/library/' . rawurlencode($libraryId) . $path;
        $ch  = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => [
                'AccessKey: ' . $apiKey,
                'Accept: application/json',
                'Content-Type: application/json',
            ],
            CURLOPT_TIMEOUT => 20,
        ];
        if ($method === 'POST' || $method === 'PUT') {
            $opts[CURLOPT_POSTFIELDS] = json_encode($body);
        }
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err) {
            return ['ok' => false, 'error' => 'cURL error: ' . $err];
        }
        $decoded = $resp ? json_decode((string) $resp, true) : [];
        if ($code < 200 || $code >= 300) {
            return ['ok' => false, 'error' => 'HTTP ' . $code];
        }

        return ['ok' => true, 'data' => is_array($decoded) ? $decoded : []];
    }
}
