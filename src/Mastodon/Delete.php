<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Mastodon;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Deletable;
use Core\Plug\Response;

/**
 * Mastodon status deletion.
 */
class Delete implements Deletable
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

    public function delete(string $id): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()
            ->withToken($this->accessToken())
            ->delete("{$this->instanceUrl}/api/v1/statuses/{$id}");

        return $this->fromHttp($response, fn ($data) => [
            'deleted' => true,
            'text' => $data['text'] ?? null,
        ]);
    }
}
