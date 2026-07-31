<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Mastodon;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Postable;
use Core\Plug\Response;
use Illuminate\Support\Collection;

/**
 * Mastodon status publishing.
 *
 * Creates toots/statuses on the fediverse.
 */
class Post implements Postable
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

    public function publish(string $text, Collection $media, array $params = []): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $postData = [
            'status' => $text,
            'visibility' => $params['visibility'] ?? 'public', // public, unlisted, private, direct
        ];

        // Handle media
        if ($media->isNotEmpty()) {
            $mediaUploader = (new Media())
                ->withToken($this->getToken())
                ->forInstance($this->instanceUrl);

            $mediaIds = [];
            foreach ($media->take(4) as $item) {
                $uploadResult = $mediaUploader->upload($item);

                if ($uploadResult->hasError()) {
                    return $uploadResult;
                }

                $mediaIds[] = $uploadResult->get('id');
            }

            $postData['media_ids'] = $mediaIds;
        }

        // Handle reply
        if (isset($params['in_reply_to_id'])) {
            $postData['in_reply_to_id'] = $params['in_reply_to_id'];
        }

        // Handle content warning / spoiler
        if (isset($params['spoiler_text'])) {
            $postData['spoiler_text'] = $params['spoiler_text'];
            $postData['sensitive'] = true;
        }

        if (isset($params['sensitive'])) {
            $postData['sensitive'] = $params['sensitive'];
        }

        // Handle language
        if (isset($params['language'])) {
            $postData['language'] = $params['language'];
        }

        // Handle scheduled publishing
        if (isset($params['scheduled_at'])) {
            $postData['scheduled_at'] = $params['scheduled_at'];
        }

        // Handle poll
        if (isset($params['poll'])) {
            $postData['poll'] = $params['poll'];
        }

        $response = $this->http()
            ->withToken($this->accessToken())
            ->post("{$this->instanceUrl}/api/v1/statuses", $postData);

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['id'],
            'uri' => $data['uri'],
            'url' => $data['url'],
            'visibility' => $data['visibility'],
            'created_at' => $data['created_at'],
        ]);
    }

    /**
     * Get external URL to a status.
     */
    public static function externalPostUrl(string $instanceUrl, string $username, string $statusId): string
    {
        return rtrim($instanceUrl, '/')."/@{$username}/{$statusId}";
    }

    /**
     * Get external URL to a profile.
     */
    public static function externalAccountUrl(string $instanceUrl, string $username): string
    {
        return rtrim($instanceUrl, '/')."/@{$username}";
    }
}
