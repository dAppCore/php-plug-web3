<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Bluesky;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\MediaUploadable;
use Core\Plug\Response;

/**
 * Bluesky media upload.
 *
 * Uploads blobs to the AT Protocol for embedding in posts.
 */
class Media implements MediaUploadable
{
    use BuildsResponse;
    use ManagesTokens;
    use UsesHttp;

    private const API_URL = 'https://bsky.social/xrpc';

    private const MAX_SIZE = 1_000_000; // 1MB limit

    private ?string $pdsUrl = null;

    /**
     * Set custom PDS URL.
     */
    public function withPds(string $pdsUrl): self
    {
        $this->pdsUrl = rtrim($pdsUrl, '/');

        return $this;
    }

    protected function baseUrl(): string
    {
        return $this->pdsUrl ?? self::API_URL;
    }

    public function upload(array $item): Response
    {
        $path = $item['path'] ?? null;

        if (! $path || ! file_exists($path)) {
            return $this->error('File not found');
        }

        $fileSize = filesize($path);

        if ($fileSize > self::MAX_SIZE) {
            return $this->error('File too large. Maximum size is 1MB.');
        }

        $mimeType = mime_content_type($path);

        // Bluesky only supports JPEG and PNG
        if (! in_array($mimeType, ['image/jpeg', 'image/png'])) {
            return $this->error('Unsupported image type. Use JPEG or PNG.');
        }

        $response = $this->http()
            ->withToken($this->accessToken())
            ->withHeaders([
                'Content-Type' => $mimeType,
            ])
            ->withBody(file_get_contents($path), $mimeType)
            ->post($this->baseUrl().'/com.atproto.repo.uploadBlob');

        return $this->fromHttp($response, fn ($data) => [
            'blob' => $data['blob'],
            'size' => $data['blob']['size'] ?? $fileSize,
            'mime_type' => $data['blob']['mimeType'] ?? $mimeType,
        ]);
    }
}
