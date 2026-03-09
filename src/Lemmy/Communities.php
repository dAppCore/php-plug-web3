<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Lemmy;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Listable;
use Core\Plug\Response;

/**
 * Lemmy communities listing.
 */
class Communities implements Listable
{
    use BuildsResponse;
    use ManagesTokens;
    use UsesHttp;

    private string $instanceUrl = '';

    /**
     * Set the instance URL.
     */
    public function forInstance(string $instanceUrl): self
    {
        $this->instanceUrl = rtrim($instanceUrl, '/');

        return $this;
    }

    /**
     * List communities the user is subscribed to or local communities.
     */
    public function listEntities(): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        // Return subscribed communities if authenticated, otherwise local
        $type = $this->accessToken() ? 'Subscribed' : 'Local';

        $response = $this->http()
            ->withHeaders($this->authHeaders())
            ->get($this->instanceUrl.'/api/v3/community/list', [
                'sort' => 'Active',
                'limit' => 50,
                'type_' => $type,
            ]);

        return $this->fromHttp($response, fn ($data) => [
            'communities' => array_map(fn ($item) => [
                'id' => $item['community']['id'],
                'name' => $item['community']['name'],
                'title' => $item['community']['title'],
                'description' => $item['community']['description'] ?? null,
                'icon' => $item['community']['icon'] ?? null,
                'banner' => $item['community']['banner'] ?? null,
                'subscribers' => $item['counts']['subscribers'] ?? 0,
                'posts' => $item['counts']['posts'] ?? 0,
                'comments' => $item['counts']['comments'] ?? 0,
                'nsfw' => $item['community']['nsfw'] ?? false,
            ], $data['communities'] ?? []),
        ]);
    }

    /**
     * List communities with custom parameters.
     */
    public function list(array $params = []): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->withHeaders($this->authHeaders())
            ->get($this->instanceUrl.'/api/v3/community/list', [
                'sort' => $params['sort'] ?? 'Active',
                'limit' => $params['limit'] ?? 20,
                'page' => $params['page'] ?? 1,
                'type_' => $params['type'] ?? 'All',
            ]);

        return $this->fromHttp($response, fn ($data) => [
            'communities' => array_map(fn ($item) => [
                'id' => $item['community']['id'],
                'name' => $item['community']['name'],
                'title' => $item['community']['title'],
                'description' => $item['community']['description'] ?? null,
                'icon' => $item['community']['icon'] ?? null,
                'banner' => $item['community']['banner'] ?? null,
                'subscribers' => $item['counts']['subscribers'] ?? 0,
                'posts' => $item['counts']['posts'] ?? 0,
                'comments' => $item['counts']['comments'] ?? 0,
                'nsfw' => $item['community']['nsfw'] ?? false,
            ], $data['communities'] ?? []),
        ]);
    }

    /**
     * Get a specific community.
     */
    public function get(int $communityId): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->withHeaders($this->authHeaders())
            ->get($this->instanceUrl.'/api/v3/community', [
                'id' => $communityId,
            ]);

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['community_view']['community']['id'],
            'name' => $data['community_view']['community']['name'],
            'title' => $data['community_view']['community']['title'],
            'description' => $data['community_view']['community']['description'] ?? null,
            'icon' => $data['community_view']['community']['icon'] ?? null,
            'banner' => $data['community_view']['community']['banner'] ?? null,
            'subscribers' => $data['community_view']['counts']['subscribers'] ?? 0,
            'posts' => $data['community_view']['counts']['posts'] ?? 0,
            'comments' => $data['community_view']['counts']['comments'] ?? 0,
            'moderators' => array_map(
                fn ($m) => $m['moderator']['name'],
                $data['moderators'] ?? []
            ),
        ]);
    }

    /**
     * Get community by name.
     */
    public function getByName(string $name): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->withHeaders($this->authHeaders())
            ->get($this->instanceUrl.'/api/v3/community', [
                'name' => $name,
            ]);

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['community_view']['community']['id'],
            'name' => $data['community_view']['community']['name'],
            'title' => $data['community_view']['community']['title'],
            'description' => $data['community_view']['community']['description'] ?? null,
            'subscribers' => $data['community_view']['counts']['subscribers'] ?? 0,
        ]);
    }

    /**
     * Subscribe/unsubscribe to a community.
     */
    public function follow(int $communityId, bool $follow = true): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->withHeaders(['Authorization' => 'Bearer '.$this->accessToken()])
            ->post($this->instanceUrl.'/api/v3/community/follow', [
                'community_id' => $communityId,
                'follow' => $follow,
            ]);

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['community_view']['community']['id'],
            'name' => $data['community_view']['community']['name'],
            'subscribed' => $data['community_view']['subscribed'] ?? 'NotSubscribed',
        ]);
    }

    /**
     * Get auth headers if token is available.
     */
    protected function authHeaders(): array
    {
        $token = $this->accessToken();

        return $token ? ['Authorization' => 'Bearer '.$token] : [];
    }
}
