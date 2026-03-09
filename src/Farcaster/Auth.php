<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Farcaster;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Authenticable;
use Core\Plug\Response;

/**
 * Farcaster authentication.
 *
 * Uses Signer keys tied to custody addresses.
 * For simplicity, we use Neynar API for managed signers.
 */
class Auth implements Authenticable
{
    use BuildsResponse;
    use UsesHttp;

    private const NEYNAR_API = 'https://api.neynar.com/v2/farcaster';

    private string $apiKey;

    private ?string $clientId = null;

    public function __construct(string $apiKey = '', ?string $clientId = null)
    {
        $this->apiKey = $apiKey;
        $this->clientId = $clientId;
    }

    public static function identifier(): string
    {
        return 'farcaster';
    }

    public static function name(): string
    {
        return 'Farcaster';
    }

    /**
     * Get the Neynar Sign In With Farcaster URL.
     */
    public function getAuthUrl(): string
    {
        if (! $this->clientId) {
            return 'https://warpcast.com/~/settings/connected-apps';
        }

        return "https://app.neynar.com/login?client_id={$this->clientId}";
    }

    /**
     * Complete SIWF authentication and get signer UUID.
     *
     * @param  array  $params  ['fid' => int, 'signer_uuid' => string] or SIWF callback
     */
    public function requestAccessToken(array $params): array
    {
        // If we have a signer_uuid from SIWF callback
        if (isset($params['signer_uuid'])) {
            return [
                'signer_uuid' => $params['signer_uuid'],
                'fid' => $params['fid'] ?? null,
            ];
        }

        // Look up user by FID
        if (isset($params['fid'])) {
            $response = $this->http()
                ->withHeaders(['api_key' => $this->apiKey])
                ->get(self::NEYNAR_API.'/user/bulk', [
                    'fids' => $params['fid'],
                ]);

            if ($response->successful()) {
                $user = $response->json('users.0');

                return [
                    'fid' => $params['fid'],
                    'username' => $user['username'] ?? null,
                    'custody_address' => $user['custody_address'] ?? null,
                ];
            }
        }

        return ['error' => 'Signer UUID or FID required'];
    }

    /**
     * Create a new managed signer for a user.
     */
    public function createSigner(): array
    {
        $response = $this->http()
            ->withHeaders(['api_key' => $this->apiKey])
            ->post(self::NEYNAR_API.'/signer');

        if (! $response->successful()) {
            return [
                'error' => $response->json('message') ?? 'Failed to create signer',
            ];
        }

        return $response->json();
    }

    /**
     * Get signer status.
     */
    public function getSignerStatus(string $signerUuid): array
    {
        $response = $this->http()
            ->withHeaders(['api_key' => $this->apiKey])
            ->get(self::NEYNAR_API.'/signer', [
                'signer_uuid' => $signerUuid,
            ]);

        if (! $response->successful()) {
            return [
                'error' => $response->json('message') ?? 'Failed to get signer',
            ];
        }

        return $response->json();
    }

    public function getAccount(): Response
    {
        return $this->error('Use Read::me() with signer UUID');
    }
}
