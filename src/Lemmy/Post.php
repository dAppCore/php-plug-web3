<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Lemmy;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Postable;
use Core\Plug\Response;
use Illuminate\Support\Collection;

/**
 * Lemmy post publishing.
 */
class Post implements Postable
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

    public function publish(string $text, Collection $media, array $params = []): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $communityId = $params['community_id'] ?? null;

        if (! $communityId) {
            return $this->error('community_id is required');
        }

        $postData = [
            'community_id' => (int) $communityId,
            'name' => $params['title'] ?? $params['name'] ?? substr($text, 0, 200),
            'body' => $text,
            'nsfw' => $params['nsfw'] ?? false,
        ];

        // Handle URL post
        if (isset($params['url'])) {
            $postData['url'] = $params['url'];
        }

        // Handle image - use first media URL
        if ($media->isNotEmpty() && ! isset($params['url'])) {
            $firstMedia = $media->first();
            $postData['url'] = $firstMedia['url'] ?? null;
        }

        // Handle honeypot (anti-spam)
        if (isset($params['honeypot'])) {
            $postData['honeypot'] = $params['honeypot'];
        }

        // Language
        if (isset($params['language_id'])) {
            $postData['language_id'] = $params['language_id'];
        }

        $response = $this->http()
            ->withHeaders(['Authorization' => 'Bearer '.$this->accessToken()])
            ->post($this->instanceUrl.'/api/v3/post', $postData);

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['post_view']['post']['id'],
            'name' => $data['post_view']['post']['name'],
            'url' => $data['post_view']['post']['ap_id'],
            'local_url' => $this->instanceUrl.'/post/'.$data['post_view']['post']['id'],
            'community' => $data['post_view']['community']['name'] ?? null,
        ]);
    }

    /**
     * Get external URL to a post.
     */
    public static function externalPostUrl(string $instanceUrl, int $postId): string
    {
        return rtrim($instanceUrl, '/').'/post/'.$postId;
    }

    /**
     * Get external URL to a community.
     */
    public static function externalCommunityUrl(string $instanceUrl, string $communityName): string
    {
        return rtrim($instanceUrl, '/').'/c/'.$communityName;
    }

    /**
     * Get external URL to a profile.
     */
    public static function externalAccountUrl(string $instanceUrl, string $username): string
    {
        return rtrim($instanceUrl, '/').'/u/'.$username;
    }
}
