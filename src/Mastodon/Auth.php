<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Mastodon;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Authenticable;
use Core\Plug\Response;

/**
 * Mastodon OAuth 2.0 authentication.
 *
 * Federated - requires instance URL.
 */
class Auth implements Authenticable
{
    use BuildsResponse;
    use UsesHttp;

    private string $instanceUrl;

    private string $clientId;

    private string $clientSecret;

    private string $redirectUri;

    public function __construct(
        string $instanceUrl = '',
        string $clientId = '',
        string $clientSecret = '',
        string $redirectUri = ''
    ) {
        $this->instanceUrl = rtrim($instanceUrl, '/');
        $this->clientId = $clientId;
        $this->clientSecret = $clientSecret;
        $this->redirectUri = $redirectUri;
    }

    public static function identifier(): string
    {
        return 'mastodon';
    }

    public static function name(): string
    {
        return 'Mastodon';
    }

    /**
     * Register an application with a Mastodon instance.
     */
    public function registerApp(string $instanceUrl, string $appName, string $redirectUri): array
    {
        $response = $this->http()->post(rtrim($instanceUrl, '/').'/api/v1/apps', [
            'client_name' => $appName,
            'redirect_uris' => $redirectUri,
            'scopes' => 'read write follow',
            'website' => config('app.url'),
        ]);

        if (! $response->successful()) {
            return [
                'error' => $response->json('error') ?? 'Failed to register app',
            ];
        }

        $data = $response->json();

        return [
            'client_id' => $data['client_id'],
            'client_secret' => $data['client_secret'],
            'instance_url' => rtrim($instanceUrl, '/'),
        ];
    }

    public function getAuthUrl(): string
    {
        $params = http_build_query([
            'client_id' => $this->clientId,
            'scope' => 'read write follow',
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
        ]);

        return "{$this->instanceUrl}/oauth/authorize?{$params}";
    }

    public function requestAccessToken(array $params): array
    {
        $code = $params['code'] ?? null;

        if (! $code) {
            return ['error' => 'Authorization code is required'];
        }

        $response = $this->http()->post("{$this->instanceUrl}/oauth/token", [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $this->redirectUri,
            'grant_type' => 'authorization_code',
            'code' => $code,
            'scope' => 'read write follow',
        ]);

        if (! $response->successful()) {
            return [
                'error' => $response->json('error') ?? 'Token exchange failed',
                'error_description' => $response->json('error_description') ?? '',
            ];
        }

        $data = $response->json();

        return [
            'access_token' => $data['access_token'],
            'token_type' => $data['token_type'] ?? 'Bearer',
            'scope' => $data['scope'] ?? '',
            'created_at' => $data['created_at'] ?? time(),
            'instance_url' => $this->instanceUrl,
        ];
    }

    public function getAccount(): Response
    {
        return $this->error('Use Read::me() with access token');
    }

    /**
     * Verify credentials and get account info.
     */
    public function verifyCredentials(string $accessToken): Response
    {
        $response = $this->http()
            ->withToken($accessToken)
            ->get("{$this->instanceUrl}/api/v1/accounts/verify_credentials");

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['id'],
            'username' => $data['username'],
            'acct' => $data['acct'],
            'display_name' => $data['display_name'],
            'avatar' => $data['avatar'],
            'instance_url' => $this->instanceUrl,
        ]);
    }
}
