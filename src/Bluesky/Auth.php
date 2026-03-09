<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Bluesky;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Authenticable;
use Core\Plug\Response;

/**
 * Bluesky AT Protocol authentication.
 *
 * Uses app passwords (recommended) or OAuth 2.0.
 */
class Auth implements Authenticable
{
    use BuildsResponse;
    use UsesHttp;

    private const API_URL = 'https://bsky.social/xrpc';

    private string $identifier;

    private string $appPassword;

    private ?string $pdsUrl = null;

    public function __construct(string $identifier = '', string $appPassword = '')
    {
        $this->identifier = $identifier;
        $this->appPassword = $appPassword;
    }

    public static function identifier(): string
    {
        return 'bluesky';
    }

    public static function name(): string
    {
        return 'Bluesky';
    }

    /**
     * Set custom PDS URL for self-hosted instances.
     */
    public function withPds(string $pdsUrl): self
    {
        $this->pdsUrl = rtrim($pdsUrl, '/');

        return $this;
    }

    protected function baseUrl(): string
    {
        return $this->pdsUrl ?? self::API_URL;
    }

    /**
     * Bluesky uses app passwords - no OAuth redirect needed.
     */
    public function getAuthUrl(): string
    {
        return 'https://bsky.app/settings/app-passwords';
    }

    /**
     * Create session with app password.
     *
     * @param  array  $params  ['identifier' => handle/DID, 'password' => app password]
     */
    public function requestAccessToken(array $params): array
    {
        $identifier = $params['identifier'] ?? $this->identifier;
        $password = $params['password'] ?? $this->appPassword;

        $response = $this->http()->post($this->baseUrl().'/com.atproto.server.createSession', [
            'identifier' => $identifier,
            'password' => $password,
        ]);

        if (! $response->successful()) {
            return [
                'error' => $response->json('error') ?? 'Authentication failed',
                'message' => $response->json('message') ?? '',
            ];
        }

        $data = $response->json();

        return [
            'access_token' => $data['accessJwt'],
            'refresh_token' => $data['refreshJwt'],
            'did' => $data['did'],
            'handle' => $data['handle'],
            'email' => $data['email'] ?? null,
        ];
    }

    /**
     * Refresh session token.
     */
    public function refresh(string $refreshToken): array
    {
        $response = $this->http()
            ->withToken($refreshToken)
            ->post($this->baseUrl().'/com.atproto.server.refreshSession');

        if (! $response->successful()) {
            return [
                'error' => $response->json('error') ?? 'Refresh failed',
            ];
        }

        $data = $response->json();

        return [
            'access_token' => $data['accessJwt'],
            'refresh_token' => $data['refreshJwt'],
            'did' => $data['did'],
            'handle' => $data['handle'],
        ];
    }

    public function getAccount(): Response
    {
        return $this->error('Use Read::me() with access token');
    }

    /**
     * Get the current account info.
     */
    public function me(string $accessToken): Response
    {
        $response = $this->http()
            ->withToken($accessToken)
            ->get($this->baseUrl().'/com.atproto.server.getSession');

        return $this->fromHttp($response, fn ($data) => [
            'did' => $data['did'],
            'handle' => $data['handle'],
            'email' => $data['email'] ?? null,
        ]);
    }
}
