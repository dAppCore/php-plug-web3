<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Lemmy;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Readable;
use Core\Plug\Response;

/**
 * Lemmy post and profile reading.
 */
class Read implements Readable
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
     * Get a specific post by ID.
     */
    public function get(string $id): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->withHeaders($this->authHeaders())
            ->get($this->instanceUrl.'/api/v3/post', [
                'id' => (int) $id,
            ]);

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['post_view']['post']['id'],
            'name' => $data['post_view']['post']['name'],
            'body' => $data['post_view']['post']['body'] ?? null,
            'url' => $data['post_view']['post']['url'] ?? null,
            'ap_id' => $data['post_view']['post']['ap_id'],
            'author' => [
                'id' => $data['post_view']['creator']['id'],
                'name' => $data['post_view']['creator']['name'],
                'avatar' => $data['post_view']['creator']['avatar'] ?? null,
            ],
            'community' => [
                'id' => $data['post_view']['community']['id'],
                'name' => $data['post_view']['community']['name'],
            ],
            'counts' => [
                'upvotes' => $data['post_view']['counts']['upvotes'] ?? 0,
                'downvotes' => $data['post_view']['counts']['downvotes'] ?? 0,
                'comments' => $data['post_view']['counts']['comments'] ?? 0,
            ],
            'published' => $data['post_view']['post']['published'] ?? null,
        ]);
    }

    /**
     * Get the authenticated user's profile.
     */
    public function me(): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->withHeaders($this->authHeaders())
            ->get($this->instanceUrl.'/api/v3/site');

        return $this->fromHttp($response, function ($data) {
            $person = $data['my_user']['local_user_view']['person'] ?? null;

            if (! $person) {
                return ['error' => 'Not authenticated'];
            }

            return [
                'id' => $person['id'],
                'name' => $person['name'],
                'username' => $person['name'],
                'display_name' => $person['display_name'] ?? $person['name'],
                'image' => $person['avatar'] ?? null,
                'banner' => $person['banner'] ?? null,
                'bio' => $person['bio'] ?? null,
                'instance_url' => $this->instanceUrl,
            ];
        });
    }

    /**
     * Get posts from a community or feed.
     */
    public function list(array $params = []): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $queryParams = [
            'sort' => $params['sort'] ?? 'Active', // Active, Hot, New, Old, TopDay, etc.
            'limit' => $params['limit'] ?? 20,
            'page' => $params['page'] ?? 1,
            'type_' => $params['type'] ?? 'All', // All, Local, Subscribed
        ];

        if (isset($params['community_id'])) {
            $queryParams['community_id'] = $params['community_id'];
        }

        if (isset($params['community_name'])) {
            $queryParams['community_name'] = $params['community_name'];
        }

        $response = $this->http()
            ->withHeaders($this->authHeaders())
            ->get($this->instanceUrl.'/api/v3/post/list', $queryParams);

        return $this->fromHttp($response, fn ($data) => [
            'posts' => array_map(fn ($item) => [
                'id' => $item['post']['id'],
                'name' => $item['post']['name'],
                'body' => $item['post']['body'] ?? null,
                'url' => $item['post']['url'] ?? null,
                'community' => $item['community']['name'],
                'author' => $item['creator']['name'],
                'upvotes' => $item['counts']['upvotes'] ?? 0,
                'comments' => $item['counts']['comments'] ?? 0,
                'published' => $item['post']['published'] ?? null,
            ], $data['posts'] ?? []),
        ]);
    }

    /**
     * Get user profile by username.
     */
    public function person(string $username): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->withHeaders($this->authHeaders())
            ->get($this->instanceUrl.'/api/v3/user', [
                'username' => $username,
            ]);

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['person_view']['person']['id'],
            'name' => $data['person_view']['person']['name'],
            'display_name' => $data['person_view']['person']['display_name'] ?? null,
            'avatar' => $data['person_view']['person']['avatar'] ?? null,
            'banner' => $data['person_view']['person']['banner'] ?? null,
            'bio' => $data['person_view']['person']['bio'] ?? null,
            'post_count' => $data['person_view']['counts']['post_count'] ?? 0,
            'comment_count' => $data['person_view']['counts']['comment_count'] ?? 0,
        ]);
    }

    /**
     * Search communities.
     */
    public function searchCommunities(string $query, array $params = []): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->withHeaders($this->authHeaders())
            ->get($this->instanceUrl.'/api/v3/search', [
                'q' => $query,
                'type_' => 'Communities',
                'limit' => $params['limit'] ?? 20,
                'page' => $params['page'] ?? 1,
            ]);

        return $this->fromHttp($response, fn ($data) => [
            'communities' => array_map(fn ($item) => [
                'id' => $item['community']['id'],
                'name' => $item['community']['name'],
                'title' => $item['community']['title'],
                'description' => $item['community']['description'] ?? null,
                'subscribers' => $item['counts']['subscribers'] ?? 0,
            ], $data['communities'] ?? []),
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
