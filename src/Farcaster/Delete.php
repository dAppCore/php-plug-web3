<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Farcaster;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\ManagesTokens;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Deletable;
use Core\Plug\Response;

/**
 * Farcaster cast deletion.
 */
class Delete implements Deletable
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

    public function delete(string $id): Response
    {
        if (! $this->signerUuid) {
            return $this->error('Signer UUID is required');
        }

        $response = $this->http()
            ->withHeaders(['api_key' => $this->apiKey])
            ->delete(self::NEYNAR_API.'/cast', [
                'signer_uuid' => $this->signerUuid,
                'target_hash' => $id,
            ]);

        return $this->fromHttp($response, fn () => [
            'deleted' => true,
        ]);
    }
}
