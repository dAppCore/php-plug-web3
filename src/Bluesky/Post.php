<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Bluesky;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Postable;
use Core\Plug\Response;
use Illuminate\Support\Collection;

/**
 * Bluesky post publishing.
 *
 * Creates app.bsky.feed.post records in the AT Protocol.
 */
class Post implements Postable
{
    use BuildsResponse;
    use ManagesTokens;
    use UsesHttp;

    private const API_URL = 'https://bsky.social/xrpc';

    private ?string $pdsUrl = null;

    private ?string $did = null;

    /**
     * Set custom PDS URL.
     */
    public function withPds(string $pdsUrl): self
    {
        $this->pdsUrl = rtrim($pdsUrl, '/');

        return $this;
    }

    /**
     * Set the DID for posting (required).
     */
    public function forDid(string $did): self
    {
        $this->did = $did;

        return $this;
    }

    protected function baseUrl(): string
    {
        return $this->pdsUrl ?? self::API_URL;
    }

    public function publish(string $text, Collection $media, array $params = []): Response
    {
        $did = $params['did'] ?? $this->did;

        if (! $did) {
            return $this->error('DID is required for posting');
        }

        $record = [
            '$type' => 'app.bsky.feed.post',
            'text' => $text,
            'createdAt' => now()->toIso8601String(),
        ];

        // Handle facets (mentions, links, hashtags)
        if (! empty($params['facets'])) {
            $record['facets'] = $params['facets'];
        } else {
            // Auto-detect facets
            $record['facets'] = $this->detectFacets($text);
        }

        // Handle media embeds
        if ($media->isNotEmpty()) {
            $mediaUploader = (new Media())->withToken($this->getToken());

            if ($this->pdsUrl) {
                $mediaUploader->withPds($this->pdsUrl);
            }

            $images = [];
            foreach ($media->take(4) as $item) {
                $uploadResult = $mediaUploader->upload($item);

                if ($uploadResult->hasError()) {
                    return $uploadResult;
                }

                $images[] = [
                    'alt' => $item['alt'] ?? '',
                    'image' => $uploadResult->get('blob'),
                ];
            }

            $record['embed'] = [
                '$type' => 'app.bsky.embed.images',
                'images' => $images,
            ];
        }

        // Handle external embed (link card)
        if (isset($params['external'])) {
            $record['embed'] = [
                '$type' => 'app.bsky.embed.external',
                'external' => $params['external'],
            ];
        }

        // Handle reply
        if (isset($params['reply_to'])) {
            $record['reply'] = $params['reply_to'];
        }

        // Handle quote post
        if (isset($params['quote'])) {
            $record['embed'] = [
                '$type' => 'app.bsky.embed.record',
                'record' => $params['quote'],
            ];
        }

        // Handle labels (self-labeling)
        if (! empty($params['labels'])) {
            $record['labels'] = [
                '$type' => 'com.atproto.label.defs#selfLabels',
                'values' => array_map(fn ($l) => ['val' => $l], $params['labels']),
            ];
        }

        $response = $this->http()
            ->withToken($this->accessToken())
            ->post($this->baseUrl().'/com.atproto.repo.createRecord', [
                'repo' => $did,
                'collection' => 'app.bsky.feed.post',
                'record' => $record,
            ]);

        return $this->fromHttp($response, fn ($data) => [
            'uri' => $data['uri'],
            'cid' => $data['cid'],
            'url' => $this->postUrl($data['uri']),
        ]);
    }

    /**
     * Detect facets (links, mentions, hashtags) in text.
     */
    protected function detectFacets(string $text): array
    {
        $facets = [];
        $bytes = $text;

        // Detect URLs
        preg_match_all('/https?:\/\/[^\s]+/', $text, $urlMatches, PREG_OFFSET_CAPTURE);
        foreach ($urlMatches[0] as $match) {
            $facets[] = [
                'index' => [
                    'byteStart' => $match[1],
                    'byteEnd' => $match[1] + strlen($match[0]),
                ],
                'features' => [[
                    '$type' => 'app.bsky.richtext.facet#link',
                    'uri' => $match[0],
                ]],
            ];
        }

        // Detect mentions (@handle.bsky.social)
        preg_match_all('/@([a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?/', $text, $mentionMatches, PREG_OFFSET_CAPTURE);
        foreach ($mentionMatches[0] as $match) {
            $handle = ltrim($match[0], '@');
            $facets[] = [
                'index' => [
                    'byteStart' => $match[1],
                    'byteEnd' => $match[1] + strlen($match[0]),
                ],
                'features' => [[
                    '$type' => 'app.bsky.richtext.facet#mention',
                    'did' => '', // Would need to resolve handle to DID
                ]],
            ];
        }

        // Detect hashtags
        preg_match_all('/#[a-zA-Z][a-zA-Z0-9_]*/', $text, $tagMatches, PREG_OFFSET_CAPTURE);
        foreach ($tagMatches[0] as $match) {
            $facets[] = [
                'index' => [
                    'byteStart' => $match[1],
                    'byteEnd' => $match[1] + strlen($match[0]),
                ],
                'features' => [[
                    '$type' => 'app.bsky.richtext.facet#tag',
                    'tag' => ltrim($match[0], '#'),
                ]],
            ];
        }

        return $facets;
    }

    /**
     * Convert AT URI to web URL.
     */
    protected function postUrl(string $uri): string
    {
        // at://did:plc:xxx/app.bsky.feed.post/rkey
        if (preg_match('/at:\/\/(did:[^\/]+)\/app\.bsky\.feed\.post\/(.+)/', $uri, $matches)) {
            return "https://bsky.app/profile/{$matches[1]}/post/{$matches[2]}";
        }

        return $uri;
    }

    /**
     * Get external URL to a post.
     */
    public static function externalPostUrl(string $handle, string $rkey): string
    {
        return "https://bsky.app/profile/{$handle}/post/{$rkey}";
    }

    /**
     * Get external URL to a profile.
     */
    public static function externalAccountUrl(string $handle): string
    {
        return "https://bsky.app/profile/{$handle}";
    }
}
