<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Threads;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Postable;
use Core\Plug\Response;
use Illuminate\Support\Collection;

/**
 * Threads post publishing.
 *
 * Two-step process: create container, then publish.
 */
class Post implements Postable
{
    use BuildsResponse;
    use ManagesTokens;
    use UsesHttp;

    private const API_URL = 'https://graph.threads.net/v1.0';

    private ?string $userId = null;

    /**
     * Set the user ID for posting (required).
     */
    public function forUser(string $userId): self
    {
        $this->userId = $userId;

        return $this;
    }

    public function publish(string $text, Collection $media, array $params = []): Response
    {
        $userId = $params['user_id'] ?? $this->userId;

        if (! $userId) {
            return $this->error('User ID is required for posting');
        }

        // Step 1: Create media container
        $containerData = [
            'media_type' => 'TEXT',
            'text' => $text,
            'access_token' => $this->accessToken(),
        ];

        // Handle single image
        if ($media->isNotEmpty() && $media->count() === 1) {
            $item = $media->first();
            $containerData['media_type'] = 'IMAGE';
            $containerData['image_url'] = $item['url'] ?? $this->uploadToPublicUrl($item);
            unset($containerData['text']);
            if ($text) {
                $containerData['text'] = $text; // Caption
            }
        }

        // Handle video
        if (isset($params['video_url'])) {
            $containerData['media_type'] = 'VIDEO';
            $containerData['video_url'] = $params['video_url'];
        }

        // Handle carousel (multiple images)
        if ($media->count() > 1) {
            $children = [];
            foreach ($media->take(10) as $item) {
                $childResponse = $this->http()->post(self::API_URL."/{$userId}/threads", [
                    'media_type' => 'IMAGE',
                    'image_url' => $item['url'] ?? $this->uploadToPublicUrl($item),
                    'is_carousel_item' => true,
                    'access_token' => $this->accessToken(),
                ]);

                if (! $childResponse->successful()) {
                    return $this->fromHttp($childResponse);
                }

                $children[] = $childResponse->json('id');
            }

            $containerData = [
                'media_type' => 'CAROUSEL',
                'children' => implode(',', $children),
                'text' => $text,
                'access_token' => $this->accessToken(),
            ];
        }

        // Handle reply
        if (isset($params['reply_to_id'])) {
            $containerData['reply_to_id'] = $params['reply_to_id'];
        }

        // Handle quote post
        if (isset($params['quote_post_id'])) {
            $containerData['quote_post_id'] = $params['quote_post_id'];
        }

        // Handle link attachment
        if (isset($params['link_attachment'])) {
            $containerData['link_attachment'] = $params['link_attachment'];
        }

        // Create container
        $containerResponse = $this->http()->post(self::API_URL."/{$userId}/threads", $containerData);

        if (! $containerResponse->successful()) {
            return $this->fromHttp($containerResponse);
        }

        $containerId = $containerResponse->json('id');

        // Step 2: Publish the container
        $publishResponse = $this->http()->post(self::API_URL."/{$userId}/threads_publish", [
            'creation_id' => $containerId,
            'access_token' => $this->accessToken(),
        ]);

        return $this->fromHttp($publishResponse, fn ($data) => [
            'id' => $data['id'],
            'url' => "https://www.threads.net/post/{$data['id']}",
        ]);
    }

    /**
     * Upload media to a publicly accessible URL.
     * Threads requires public URLs for media.
     */
    protected function uploadToPublicUrl(array $item): string
    {
        // This would need implementation based on storage strategy
        // For now, require pre-uploaded URL
        return $item['url'] ?? '';
    }

    /**
     * Get external URL to a post.
     */
    public static function externalPostUrl(string $postId): string
    {
        return "https://www.threads.net/post/{$postId}";
    }

    /**
     * Get external URL to a profile.
     */
    public static function externalAccountUrl(string $username): string
    {
        return "https://www.threads.net/@{$username}";
    }
}
