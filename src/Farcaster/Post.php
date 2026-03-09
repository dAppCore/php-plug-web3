<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Farcaster;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Postable;
use Core\Plug\Response;
use Illuminate\Support\Collection;

/**
 * Farcaster cast publishing.
 *
 * Uses Neynar API for managed signers.
 */
class Post implements Postable
{
    use BuildsResponse;
    use ManagesTokens;
    use UsesHttp;

    private const NEYNAR_API = 'https://api.neynar.com/v2/farcaster';

    private string $apiKey = '';

    private ?string $signerUuid = null;

    /**
     * Set the Neynar API key.
     */
    public function withApiKey(string $apiKey): self
    {
        $this->apiKey = $apiKey;

        return $this;
    }

    /**
     * Set the signer UUID.
     */
    public function withSigner(string $signerUuid): self
    {
        $this->signerUuid = $signerUuid;

        return $this;
    }

    public function publish(string $text, Collection $media, array $params = []): Response
    {
        $signerUuid = $params['signer_uuid'] ?? $this->signerUuid;

        if (! $signerUuid) {
            return $this->error('Signer UUID is required');
        }

        $castData = [
            'signer_uuid' => $signerUuid,
            'text' => $text,
        ];

        // Handle media embeds
        if ($media->isNotEmpty()) {
            $embeds = [];
            foreach ($media->take(2) as $item) {
                $embeds[] = ['url' => $item['url']];
            }
            $castData['embeds'] = $embeds;
        }

        // Handle URL embeds
        if (isset($params['embeds'])) {
            $castData['embeds'] = array_map(fn ($url) => ['url' => $url], $params['embeds']);
        }

        // Handle reply
        if (isset($params['parent'])) {
            $castData['parent'] = $params['parent']; // Cast hash
        }

        if (isset($params['parent_url'])) {
            $castData['parent_url'] = $params['parent_url']; // Channel URL
        }

        // Handle channel
        if (isset($params['channel_id'])) {
            $castData['channel_id'] = $params['channel_id'];
        }

        // Handle idempotency
        if (isset($params['idem'])) {
            $castData['idem'] = $params['idem'];
        }

        $response = $this->http()
            ->withHeaders(['api_key' => $this->apiKey])
            ->post(self::NEYNAR_API.'/cast', $castData);

        return $this->fromHttp($response, fn ($data) => [
            'hash' => $data['cast']['hash'] ?? null,
            'author' => [
                'fid' => $data['cast']['author']['fid'] ?? null,
                'username' => $data['cast']['author']['username'] ?? null,
            ],
            'text' => $data['cast']['text'] ?? $text,
            'url' => isset($data['cast']['hash']) ? $this->castUrl($data['cast']['author']['username'] ?? '', $data['cast']['hash']) : null,
        ]);
    }

    /**
     * Generate Warpcast URL for a cast.
     */
    protected function castUrl(string $username, string $hash): string
    {
        // Shorten hash to first 10 chars for URL
        $shortHash = substr($hash, 0, 10);

        return "https://warpcast.com/{$username}/{$shortHash}";
    }

    /**
     * Get external URL to a cast.
     */
    public static function externalPostUrl(string $username, string $hash): string
    {
        return "https://warpcast.com/{$username}/".substr($hash, 0, 10);
    }

    /**
     * Get external URL to a profile.
     */
    public static function externalAccountUrl(string $username): string
    {
        return "https://warpcast.com/{$username}";
    }
}
