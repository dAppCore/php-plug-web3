<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Nostr;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Readable;
use Core\Plug\Response;

/**
 * Nostr profile and event reading.
 *
 * Queries relays via HTTP API (nostr.band, etc.).
 */
class Read implements Readable
{
    use BuildsResponse;
    use UsesHttp;

    private const NOSTR_BAND_API = 'https://api.nostr.band/v0';

    private ?string $publicKey = null;

    /**
     * Set the public key for user operations.
     */
    public function withPublicKey(string $publicKey): self
    {
        $this->publicKey = $publicKey;

        return $this;
    }

    /**
     * Get a specific event by ID.
     */
    public function get(string $id): Response
    {
        // Use nostr.band API for event lookup
        $response = $this->http()->get(self::NOSTR_BAND_API.'/event/'.$id);

        return $this->fromHttp($response, fn ($data) => [
            'id' => $data['id'] ?? $id,
            'pubkey' => $data['pubkey'] ?? null,
            'kind' => $data['kind'] ?? null,
            'content' => $data['content'] ?? '',
            'tags' => $data['tags'] ?? [],
            'created_at' => $data['created_at'] ?? null,
            'sig' => $data['sig'] ?? null,
        ]);
    }

    /**
     * Get profile for the configured public key.
     */
    public function me(): Response
    {
        if (! $this->publicKey) {
            return $this->error('Public key is required');
        }

        return $this->profile($this->publicKey);
    }

    /**
     * Get profile by public key (kind 0 metadata).
     */
    public function profile(string $pubkey): Response
    {
        $response = $this->http()->get(self::NOSTR_BAND_API.'/profile/'.$pubkey);

        return $this->fromHttp($response, function ($data) use ($pubkey) {
            $profile = $data['content'] ?? $data;

            if (is_string($profile)) {
                $profile = json_decode($profile, true) ?? [];
            }

            return [
                'pubkey' => $pubkey,
                'npub' => 'npub1'.substr($pubkey, 0, 59),
                'name' => $profile['name'] ?? $profile['display_name'] ?? null,
                'username' => $profile['name'] ?? null,
                'display_name' => $profile['display_name'] ?? null,
                'image' => $profile['picture'] ?? null,
                'banner' => $profile['banner'] ?? null,
                'bio' => $profile['about'] ?? null,
                'nip05' => $profile['nip05'] ?? null,
                'lud16' => $profile['lud16'] ?? null, // Lightning address
                'website' => $profile['website'] ?? null,
            ];
        });
    }

    /**
     * Get events from a pubkey.
     */
    public function list(array $params = []): Response
    {
        $pubkey = $params['pubkey'] ?? $this->publicKey;

        if (! $pubkey) {
            return $this->error('Public key is required');
        }

        $kind = $params['kind'] ?? 1; // Default to text notes
        $limit = $params['limit'] ?? 20;

        $response = $this->http()->get(self::NOSTR_BAND_API.'/events', [
            'pubkey' => $pubkey,
            'kind' => $kind,
            'limit' => $limit,
        ]);

        return $this->fromHttp($response, fn ($data) => [
            'events' => array_map(fn ($event) => [
                'id' => $event['id'],
                'content' => $event['content'],
                'kind' => $event['kind'],
                'created_at' => $event['created_at'],
                'tags' => $event['tags'] ?? [],
            ], $data['events'] ?? $data ?? []),
        ]);
    }

    /**
     * Search for notes.
     */
    public function search(string $query, array $params = []): Response
    {
        $response = $this->http()->get(self::NOSTR_BAND_API.'/search', [
            'q' => $query,
            'kind' => $params['kind'] ?? 1,
            'limit' => $params['limit'] ?? 20,
        ]);

        return $this->fromHttp($response, fn ($data) => [
            'events' => array_map(fn ($event) => [
                'id' => $event['id'],
                'content' => $event['content'],
                'pubkey' => $event['pubkey'],
                'created_at' => $event['created_at'],
            ], $data['events'] ?? $data ?? []),
        ]);
    }

    /**
     * Get trending notes.
     */
    public function trending(array $params = []): Response
    {
        $response = $this->http()->get(self::NOSTR_BAND_API.'/trending/notes', [
            'limit' => $params['limit'] ?? 20,
        ]);

        return $this->fromHttp($response, fn ($data) => [
            'events' => array_map(fn ($item) => [
                'id' => $item['event']['id'] ?? $item['id'],
                'content' => $item['event']['content'] ?? $item['content'],
                'pubkey' => $item['event']['pubkey'] ?? $item['pubkey'],
                'created_at' => $item['event']['created_at'] ?? $item['created_at'],
            ], $data['notes'] ?? $data ?? []),
        ]);
    }

    /**
     * Verify NIP-05 identifier.
     */
    public function verifyNip05(string $nip05): Response
    {
        // Split identifier: name@domain.com
        $parts = explode('@', $nip05);
        if (count($parts) !== 2) {
            return $this->error('Invalid NIP-05 format');
        }

        [$name, $domain] = $parts;

        $response = $this->http()->get("https://{$domain}/.well-known/nostr.json", [
            'name' => $name,
        ]);

        return $this->fromHttp($response, function ($data) use ($name) {
            $pubkey = $data['names'][$name] ?? null;

            if (! $pubkey) {
                return ['error' => 'NIP-05 identifier not found'];
            }

            return [
                'pubkey' => $pubkey,
                'npub' => 'npub1'.substr($pubkey, 0, 59),
                'relays' => $data['relays'][$pubkey] ?? [],
            ];
        });
    }
}
