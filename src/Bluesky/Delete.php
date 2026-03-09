<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Bluesky;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Deletable;
use Core\Plug\Response;

/**
 * Bluesky post deletion.
 *
 * Deletes app.bsky.feed.post records from the AT Protocol.
 */
class Delete implements Deletable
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
     * Set the DID for deletion (required).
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

    /**
     * Delete a post by its rkey or full AT URI.
     *
     * @param  string  $id  Either rkey (e.g., "3k2yihcrp6f2x") or full AT URI
     */
    public function delete(string $id): Response
    {
        if (! $this->did) {
            return $this->error('DID is required for deletion');
        }

        // Extract rkey from AT URI if full URI provided
        $rkey = $id;
        if (str_starts_with($id, 'at://')) {
            if (preg_match('/at:\/\/[^\/]+\/app\.bsky\.feed\.post\/(.+)/', $id, $matches)) {
                $rkey = $matches[1];
            }
        }

        $response = $this->http()
            ->withToken($this->accessToken())
            ->post($this->baseUrl().'/com.atproto.repo.deleteRecord', [
                'repo' => $this->did,
                'collection' => 'app.bsky.feed.post',
                'rkey' => $rkey,
            ]);

        return $this->fromHttp($response, fn () => [
            'deleted' => true,
        ]);
    }
}
