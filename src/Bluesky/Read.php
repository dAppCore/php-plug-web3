<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Bluesky;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Readable;
use Core\Plug\Response;

/**
 * Bluesky profile and post reading.
 */
class Read implements Readable
{
    use BuildsResponse;
    use ManagesTokens;
    use UsesHttp;

    private const API_URL = 'https://bsky.social/xrpc';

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

    /**
     * Get a specific post by AT URI.
     */
    public function get(string $id): Response
    {
        // If rkey provided, need DID to construct URI
        if (! str_starts_with($id, 'at://')) {
            return $this->error('Full AT URI required (at://did/collection/rkey)');
        }

        $response = $this->http()
            ->withToken($this->accessToken())
            ->get($this->baseUrl().'/app.bsky.feed.getPosts', [
                'uris' => [$id],
            ]);

        return $this->fromHttp($response, function ($data) {
            $post = $data['posts'][0] ?? null;

            if (! $post) {
                return ['error' => 'Post not found'];
            }

            return [
                'uri' => $post['uri'],
                'cid' => $post['cid'],
                'text' => $post['record']['text'] ?? '',
                'created_at' => $post['record']['createdAt'] ?? null,
                'author' => [
                    'did' => $post['author']['did'],
                    'handle' => $post['author']['handle'],
                    'display_name' => $post['author']['displayName'] ?? null,
                    'avatar' => $post['author']['avatar'] ?? null,
                ],
                'reply_count' => $post['replyCount'] ?? 0,
                'repost_count' => $post['repostCount'] ?? 0,
                'like_count' => $post['likeCount'] ?? 0,
            ];
        });
    }

    /**
     * Get the authenticated user's profile.
     */
    public function me(): Response
    {
        $response = $this->http()
            ->withToken($this->accessToken())
            ->get($this->baseUrl().'/com.atproto.server.getSession');

        if (! $response->successful()) {
            return $this->fromHttp($response);
        }

        $session = $response->json();

        // Get full profile
        $profileResponse = $this->http()
            ->withToken($this->accessToken())
            ->get($this->baseUrl().'/app.bsky.actor.getProfile', [
                'actor' => $session['did'],
            ]);

        return $this->fromHttp($profileResponse, fn ($data) => [
            'did' => $data['did'],
            'handle' => $data['handle'],
            'name' => $data['displayName'] ?? $data['handle'],
            'username' => $data['handle'],
            'image' => $data['avatar'] ?? null,
            'banner' => $data['banner'] ?? null,
            'bio' => $data['description'] ?? null,
            'followers_count' => $data['followersCount'] ?? 0,
            'following_count' => $data['followsCount'] ?? 0,
            'posts_count' => $data['postsCount'] ?? 0,
        ]);
    }

    /**
     * Get posts from a user's feed.
     */
    public function list(array $params = []): Response
    {
        $actor = $params['actor'] ?? $params['did'] ?? $params['handle'] ?? null;

        if (! $actor) {
            return $this->error('Actor (DID or handle) is required');
        }

        $response = $this->http()
            ->withToken($this->accessToken())
            ->get($this->baseUrl().'/app.bsky.feed.getAuthorFeed', [
                'actor' => $actor,
                'limit' => $params['limit'] ?? 50,
                'cursor' => $params['cursor'] ?? null,
            ]);

        return $this->fromHttp($response, fn ($data) => [
            'posts' => array_map(fn ($item) => [
                'uri' => $item['post']['uri'],
                'cid' => $item['post']['cid'],
                'text' => $item['post']['record']['text'] ?? '',
                'created_at' => $item['post']['record']['createdAt'] ?? null,
                'reply_count' => $item['post']['replyCount'] ?? 0,
                'repost_count' => $item['post']['repostCount'] ?? 0,
                'like_count' => $item['post']['likeCount'] ?? 0,
            ], $data['feed'] ?? []),
            'cursor' => $data['cursor'] ?? null,
        ]);
    }

    /**
     * Resolve a handle to DID.
     */
    public function resolveHandle(string $handle): Response
    {
        $response = $this->http()
            ->get($this->baseUrl().'/com.atproto.identity.resolveHandle', [
                'handle' => $handle,
            ]);

        return $this->fromHttp($response, fn ($data) => [
            'did' => $data['did'],
            'handle' => $handle,
        ]);
    }

    /**
     * Get profile by actor (DID or handle).
     */
    public function profile(string $actor): Response
    {
        $response = $this->http()
            ->withToken($this->accessToken())
            ->get($this->baseUrl().'/app.bsky.actor.getProfile', [
                'actor' => $actor,
            ]);

        return $this->fromHttp($response, fn ($data) => [
            'did' => $data['did'],
            'handle' => $data['handle'],
            'name' => $data['displayName'] ?? $data['handle'],
            'image' => $data['avatar'] ?? null,
            'bio' => $data['description'] ?? null,
            'followers_count' => $data['followersCount'] ?? 0,
            'following_count' => $data['followsCount'] ?? 0,
            'posts_count' => $data['postsCount'] ?? 0,
        ]);
    }
}
