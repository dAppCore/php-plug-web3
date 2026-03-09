<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Mastodon;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\MediaUploadable;
use Core\Plug\Response;

/**
 * Mastodon media upload.
 *
 * Supports images, video, and audio.
 */
class Media implements MediaUploadable
{
    use BuildsResponse;
    use ManagesTokens;
    use UsesHttp;

    private string $instanceUrl = '';

    /**
     * Set the instance URL (required).
     */
    public function forInstance(string $instanceUrl): self
    {
        $this->instanceUrl = rtrim($instanceUrl, '/');

        return $this;
    }

    public function upload(array $item): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $path = $item['path'] ?? null;

        if (! $path || ! file_exists($path)) {
            return $this->error('File not found');
        }

        $response = $this->http()
            ->withToken($this->accessToken())
            ->attach('file', file_get_contents($path), $item['name'] ?? basename($path))
            ->post("{$this->instanceUrl}/api/v2/media", array_filter([
                'description' => $item['alt'] ?? $item['description'] ?? null,
                'focus' => $item['focus'] ?? null, // "x,y" focal point
            ]));

        // V2 API may return 202 for async processing
        if ($response->status() === 202) {
            $data = $response->json();

            // Poll until ready
            return $this->waitForProcessing($data['id']);
        }

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['id'],
            'type' => $data['type'],
            'url' => $data['url'],
            'preview_url' => $data['preview_url'],
        ]);
    }

    /**
     * Wait for async media processing to complete.
     */
    protected function waitForProcessing(string $mediaId, int $maxAttempts = 10): Response
    {
        for ($i = 0; $i < $maxAttempts; $i++) {
            usleep(500_000); // 500ms

            $response = $this->http()
                ->withToken($this->accessToken())
                ->get("{$this->instanceUrl}/api/v1/media/{$mediaId}");

            if ($response->successful()) {
                $data = $response->json();

                if ($data['url'] !== null) {
                    return $this->ok([
                        'id' => $data['id'],
                        'type' => $data['type'],
                        'url' => $data['url'],
                        'preview_url' => $data['preview_url'],
                    ]);
                }
            }
        }

        return $this->error('Media processing timed out');
    }

    /**
     * Update media description/focus point.
     */
    public function update(string $mediaId, array $data): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->withToken($this->accessToken())
            ->put("{$this->instanceUrl}/api/v1/media/{$mediaId}", array_filter([
                'description' => $data['description'] ?? null,
                'focus' => $data['focus'] ?? null,
            ]));

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['id'],
            'type' => $data['type'],
            'url' => $data['url'],
        ]);
    }
}
