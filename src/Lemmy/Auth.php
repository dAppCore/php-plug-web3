<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Lemmy;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Authenticable;
use Core\Plug\Response;

/**
 * Lemmy authentication.
 *
 * Uses username/password for JWT token.
 * Federated - requires instance URL.
 */
class Auth implements Authenticable
{
    use BuildsResponse;
    use UsesHttp;

    private string $instanceUrl = '';

    public function __construct(string $instanceUrl = '')
    {
        $this->instanceUrl = rtrim($instanceUrl, '/');
    }

    public static function identifier(): string
    {
        return 'lemmy';
    }

    public static function name(): string
    {
        return 'Lemmy';
    }

    /**
     * Set the instance URL.
     */
    public function forInstance(string $instanceUrl): self
    {
        $this->instanceUrl = rtrim($instanceUrl, '/');

        return $this;
    }

    /**
     * No OAuth URL for Lemmy - direct login.
     */
    public function getAuthUrl(): string
    {
        return $this->instanceUrl.'/login';
    }

    /**
     * Login with username/password.
     *
     * @param  array  $params  ['username' => string, 'password' => string, 'totp_2fa_token' => optional]
     */
    public function requestAccessToken(array $params): array
    {
        if (! $this->instanceUrl) {
            return ['error' => 'Instance URL is required'];
        }

        $response = $this->http()->post($this->instanceUrl.'/api/v3/user/login', array_filter([
            'username_or_email' => $params['username'] ?? $params['email'] ?? null,
            'password' => $params['password'] ?? null,
            'totp_2fa_token' => $params['totp_2fa_token'] ?? null,
        ]));

        if (! $response->successful()) {
            return [
                'error' => $response->json('error') ?? 'Login failed',
            ];
        }

        $data = $response->json();

        return [
            'jwt' => $data['jwt'],
            'instance_url' => $this->instanceUrl,
            'registration_created' => $data['registration_created'] ?? false,
            'verify_email_sent' => $data['verify_email_sent'] ?? false,
        ];
    }

    /**
     * Register a new account.
     */
    public function register(array $params): array
    {
        if (! $this->instanceUrl) {
            return ['error' => 'Instance URL is required'];
        }

        $response = $this->http()->post($this->instanceUrl.'/api/v3/user/register', array_filter([
            'username' => $params['username'],
            'password' => $params['password'],
            'password_verify' => $params['password'],
            'email' => $params['email'] ?? null,
            'show_nsfw' => $params['show_nsfw'] ?? false,
            'captcha_uuid' => $params['captcha_uuid'] ?? null,
            'captcha_answer' => $params['captcha_answer'] ?? null,
            'honeypot' => $params['honeypot'] ?? null,
            'answer' => $params['answer'] ?? null, // Application answer
        ]));

        if (! $response->successful()) {
            return [
                'error' => $response->json('error') ?? 'Registration failed',
            ];
        }

        return $response->json();
    }

    public function getAccount(): Response
    {
        return $this->error('Use Read::me() with JWT token');
    }

    /**
     * Get site info (useful for checking instance).
     */
    public function getSite(): Response
    {
        if (! $this->instanceUrl) {
            return $this->error('Instance URL is required');
        }

        $response = $this->http()->get($this->instanceUrl.'/api/v3/site');

        return $this->fromHttp($response, fn ($data) => [
            'name' => $data['site_view']['site']['name'] ?? null,
            'description' => $data['site_view']['site']['description'] ?? null,
            'version' => $data['version'] ?? null,
            'admins' => array_map(fn ($a) => $a['person']['name'], $data['admins'] ?? []),
        ]);
    }
}
