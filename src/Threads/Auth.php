<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Threads;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Authenticable;
use Core\Plug\Response;

/**
 * Threads OAuth 2.0 authentication.
 *
 * Uses Instagram/Meta OAuth flow.
 */
class Auth implements Authenticable
{
    use BuildsResponse;
    use UsesHttp;

    private const AUTH_URL = 'https://threads.net/oauth/authorize';

    private const TOKEN_URL = 'https://graph.threads.net/oauth/access_token';

    private const API_URL = 'https://graph.threads.net/v1.0';

    private string $clientId;

    private string $clientSecret;

    private string $redirectUri;

    public function __construct(
        string $clientId = '',
        string $clientSecret = '',
        string $redirectUri = ''
    ) {
        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;
        $this->redirectUri = $redirectUri;
    }

    public static function identifier(): string
    {
        return 'threads';
    }

    public static function name(): string
    {
        return 'Threads';
    }

    public function getAuthUrl(): string
    {
        $params = http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'scope' => 'threads_basic,threads_content_publish,threads_manage_insights,threads_manage_replies,threads_read_replies',
            'response_type' => 'code',
        ]);

        return self::AUTH_URL.'?'.$params;
    }

    public function requestAccessToken(array $params): array
    {
        $code = $params['code'] ?? null;

        if (! $code) {
            return ['error' => 'Authorization code is required'];
        }

        // Exchange code for short-lived token
        $response = $this->http()->post(self::TOKEN_URL, [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->redirectUri,
            'code' => $code,
        ]);

        if (! $response->successful()) {
            return [
                'error' => $response->json('error_message') ?? 'Token exchange failed',
            ];
        }

        $data = $response->json();

        // Exchange for long-lived token
        return $this->exchangeLongLivedToken($data['access_token']);
    }

    /**
     * Exchange short-lived token for long-lived token.
     */
    public function exchangeLongLivedToken(string $shortToken): array
    {
        $response = $this->http()->get(self::API_URL.'/access_token', [
            'grant_type' => 'th_exchange_token',
            'client_secret' => $this->clientSecret,
            'access_token' => $shortToken,
        ]);

        if (! $response->successful()) {
            return [
                'error' => $response->json('error_message') ?? 'Token exchange failed',
            ];
        }

        $data = $response->json();

        return [
            'access_token' => $data['access_token'],
            'token_type' => 'Bearer',
            'expires_in' => $data['expires_in'] ?? 5184000, // 60 days
        ];
    }

    /**
     * Refresh a long-lived token.
     */
    public function refreshToken(string $token): array
    {
        $response = $this->http()->get(self::API_URL.'/refresh_access_token', [
            'grant_type' => 'th_refresh_token',
            'access_token' => $token,
        ]);

        if (! $response->successful()) {
            return [
                'error' => $response->json('error_message') ?? 'Refresh failed',
            ];
        }

        $data = $response->json();

        return [
            'access_token' => $data['access_token'],
            'token_type' => 'Bearer',
            'expires_in' => $data['expires_in'] ?? 5184000,
        ];
    }

    public function getAccount(): Response
    {
        return $this->error('Use Read::me() with access token');
    }
}
