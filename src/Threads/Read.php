<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Threads;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Readable;
use Core\Plug\Response;

/**
 * Threads profile and post reading.
 */
class Read implements Readable
{
    use BuildsResponse;
    use ManagesTokens;
    use UsesHttp;

    private const API_URL = 'https://graph.threads.net/v1.0';

    /**
     * Get a specific thread by ID.
     */
    public function get(string $id): Response
    {
        $response = $this->http()->get(self::API_URL."/{$id}", [
            'fields' => 'id,media_product_type,media_type,media_url,permalink,owner,username,text,timestamp,shortcode,thumbnail_url,children,is_quote_post',
            'access_token' => $this->accessToken(),
        ]);

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['id'],
            'text' => $data['text'] ?? '',
            'media_type' => $data['media_type'] ?? 'TEXT',
            'media_url' => $data['media_url'] ?? null,
            'permalink' => $data['permalink'] ?? null,
            'username' => $data['username'] ?? null,
            'timestamp' => $data['timestamp'] ?? null,
            'is_quote_post' => $data['is_quote_post'] ?? false,
        ]);
    }

    /**
     * Get the authenticated user's profile.
     */
    public function me(): Response
    {
        $response = $this->http()->get(self::API_URL.'/me', [
            'fields' => 'id,username,threads_profile_picture_url,threads_biography',
            'access_token' => $this->accessToken(),
        ]);

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['id'],
            'username' => $data['username'],
            'name' => $data['username'],
            'image' => $data['threads_profile_picture_url'] ?? null,
            'bio' => $data['threads_biography'] ?? null,
        ]);
    }

    /**
     * Get user's threads.
     */
    public function list(array $params = []): Response
    {
        $userId = $params['user_id'] ?? 'me';

        $response = $this->http()->get(self::API_URL."/{$userId}/threads", [
            'fields' => 'id,media_product_type,media_type,media_url,permalink,username,text,timestamp,shortcode,is_quote_post',
            'limit' => $params['limit'] ?? 25,
            'since' => $params['since'] ?? null,
            'until' => $params['until'] ?? null,
            'access_token' => $this->accessToken(),
        ]);

        return $this->fromHttp($response, fn ($data) => [
            'threads' => array_map(fn ($thread) => [
                'id' => $thread['id'],
                'text' => $thread['text'] ?? '',
                'media_type' => $thread['media_type'] ?? 'TEXT',
                'permalink' => $thread['permalink'] ?? null,
                'timestamp' => $thread['timestamp'] ?? null,
            ], $data['data'] ?? []),
            'paging' => $data['paging'] ?? null,
        ]);
    }

    /**
     * Get replies to a thread.
     */
    public function replies(string $threadId, array $params = []): Response
    {
        $response = $this->http()->get(self::API_URL."/{$threadId}/replies", [
            'fields' => 'id,text,username,permalink,timestamp,media_type,media_url,hide_status,reply_audience',
            'access_token' => $this->accessToken(),
        ]);

        return $this->fromHttp($response, fn ($data) => [
            'replies' => array_map(fn ($reply) => [
                'id' => $reply['id'],
                'text' => $reply['text'] ?? '',
                'username' => $reply['username'] ?? null,
                'permalink' => $reply['permalink'] ?? null,
                'timestamp' => $reply['timestamp'] ?? null,
                'hide_status' => $reply['hide_status'] ?? 'NOT_HUSHED',
            ], $data['data'] ?? []),
        ]);
    }

    /**
     * Get user insights.
     */
    public function insights(string $userId, array $metrics = []): Response
    {
        $defaultMetrics = ['views', 'likes', 'replies', 'reposts', 'quotes', 'followers_count'];

        $response = $this->http()->get(self::API_URL."/{$userId}/threads_insights", [
            'metric' => implode(',', $metrics ?: $defaultMetrics),
            'access_token' => $this->accessToken(),
        ]);

        return $this->fromHttp($response, fn ($data) => [
            'insights' => array_map(fn ($metric) => [
                'name' => $metric['name'],
                'period' => $metric['period'] ?? 'lifetime',
                'values' => $metric['values'] ?? [],
                'title' => $metric['title'] ?? $metric['name'],
            ], $data['data'] ?? []),
        ]);
    }
}
