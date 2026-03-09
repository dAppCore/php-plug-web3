<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Mastodon;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Readable;
use Core\Plug\Response;

/**
 * Mastodon account and status reading.
 */
class Read implements Readable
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

    /**
     * Get a specific status by ID.
     */
    public function get(string $id): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->withToken($this->accessToken())
            ->get("{$this->instanceUrl}/api/v1/statuses/{$id}");

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['id'],
            'uri' => $data['uri'],
            'url' => $data['url'],
            'content' => $data['content'],
            'text' => strip_tags($data['content']),
            'visibility' => $data['visibility'],
            'created_at' => $data['created_at'],
            'author' => [
                'id' => $data['account']['id'],
                'username' => $data['account']['username'],
                'acct' => $data['account']['acct'],
                'display_name' => $data['account']['display_name'],
                'avatar' => $data['account']['avatar'],
            ],
            'replies_count' => $data['replies_count'] ?? 0,
            'reblogs_count' => $data['reblogs_count'] ?? 0,
            'favourites_count' => $data['favourites_count'] ?? 0,
        ]);
    }

    /**
     * Get the authenticated user's account.
     */
    public function me(): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->withToken($this->accessToken())
            ->get("{$this->instanceUrl}/api/v1/accounts/verify_credentials");

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['id'],
            'username' => $data['username'],
            'name' => $data['display_name'] ?: $data['username'],
            'acct' => $data['acct'],
            'image' => $data['avatar'],
            'header' => $data['header'],
            'bio' => $data['note'] ? strip_tags($data['note']) : null,
            'url' => $data['url'],
            'followers_count' => $data['followers_count'] ?? 0,
            'following_count' => $data['following_count'] ?? 0,
            'statuses_count' => $data['statuses_count'] ?? 0,
            'instance_url' => $this->instanceUrl,
        ]);
    }

    /**
     * Get statuses from an account.
     */
    public function list(array $params = []): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $accountId = $params['account_id'] ?? null;

        if (! $accountId) {
            return $this->error('account_id is required');
        }

        $queryParams = [
            'limit' => $params['limit'] ?? 20,
            'max_id' => $params['max_id'] ?? null,
            'since_id' => $params['since_id'] ?? null,
            'min_id' => $params['min_id'] ?? null,
            'exclude_replies' => $params['exclude_replies'] ?? false,
            'exclude_reblogs' => $params['exclude_reblogs'] ?? false,
            'only_media' => $params['only_media'] ?? false,
            'pinned' => $params['pinned'] ?? false,
        ];

        $response = $this->http()
            ->withToken($this->accessToken())
            ->get("{$this->instanceUrl}/api/v1/accounts/{$accountId}/statuses", array_filter($queryParams));

        return $this->fromHttp($response, fn ($data) => [
            'statuses' => array_map(fn ($status) => [
                'id' => $status['id'],
                'url' => $status['url'],
                'content' => $status['content'],
                'visibility' => $status['visibility'],
                'created_at' => $status['created_at'],
                'replies_count' => $status['replies_count'] ?? 0,
                'reblogs_count' => $status['reblogs_count'] ?? 0,
                'favourites_count' => $status['favourites_count'] ?? 0,
            ], $data),
        ]);
    }

    /**
     * Get an account by ID.
     */
    public function account(string $accountId): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->withToken($this->accessToken())
            ->get("{$this->instanceUrl}/api/v1/accounts/{$accountId}");

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['id'],
            'username' => $data['username'],
            'acct' => $data['acct'],
            'display_name' => $data['display_name'],
            'avatar' => $data['avatar'],
            'header' => $data['header'],
            'note' => $data['note'],
            'url' => $data['url'],
            'followers_count' => $data['followers_count'] ?? 0,
            'following_count' => $data['following_count'] ?? 0,
            'statuses_count' => $data['statuses_count'] ?? 0,
        ]);
    }

    /**
     * Lookup account by webfinger address.
     */
    public function lookup(string $acct): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->get("{$this->instanceUrl}/api/v1/accounts/lookup", [
                'acct' => $acct,
            ]);

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['id'],
            'username' => $data['username'],
            'acct' => $data['acct'],
            'display_name' => $data['display_name'],
            'avatar' => $data['avatar'],
            'url' => $data['url'],
        ]);
    }

    /**
     * Get home timeline.
     */
    public function timeline(array $params = []): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->withToken($this->accessToken())
            ->get("{$this->instanceUrl}/api/v1/timelines/home", [
                'limit' => $params['limit'] ?? 20,
                'max_id' => $params['max_id'] ?? null,
                'since_id' => $params['since_id'] ?? null,
            ]);

        return $this->fromHttp($response, fn ($data) => [
            'statuses' => array_map(fn ($status) => [
                'id' => $status['id'],
                'url' => $status['url'],
                'content' => $status['content'],
                'author' => [
                    'username' => $status['account']['username'],
                    'acct' => $status['account']['acct'],
                    'avatar' => $status['account']['avatar'],
                ],
                'created_at' => $status['created_at'],
            ], $data),
        ]);
    }
}
