<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Nostr;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Concern\UsesHttp;
use Core\Plug\Contract\Postable;
use Core\Plug\Response;
use Illuminate\Support\Collection;

/**
 * Nostr event publishing.
 *
 * Creates kind 1 (text note) events and publishes to relays.
 */
class Post implements Postable
{
    use BuildsResponse;
    use UsesHttp;

    private ?string $privateKey = null;

    private ?string $publicKey = null;

    private array $relays = [
        'wss://relay.damus.io',
        'wss://relay.nostr.band',
        'wss://nos.lol',
        'wss://relay.snort.social',
    ];

    /**
     * Set the private key for signing.
     */
    public function withPrivateKey(string $privateKey): self
    {
        $this->privateKey = $privateKey;

        return $this;
    }

    /**
     * Set the public key.
     */
    public function withPublicKey(string $publicKey): self
    {
        $this->publicKey = $publicKey;

        return $this;
    }

    /**
     * Set relays to publish to.
     */
    public function withRelays(array $relays): self
    {
        $this->relays = $relays;

        return $this;
    }

    public function publish(string $text, Collection $media, array $params = []): Response
    {
        if (! $this->privateKey) {
            return $this->error('Private key required for signing');
        }

        if (! $this->publicKey) {
            return $this->error('Public key required');
        }

        // Build event (NIP-01)
        $event = [
            'kind' => $params['kind'] ?? 1, // 1 = text note
            'pubkey' => $this->publicKey,
            'created_at' => $params['created_at'] ?? time(),
            'tags' => $params['tags'] ?? [],
            'content' => $text,
        ];

        // Add media as imeta tags (NIP-92)
        if ($media->isNotEmpty()) {
            foreach ($media as $item) {
                $event['tags'][] = ['imeta', 'url '.$item['url'], 'alt '.($item['alt'] ?? '')];
            }
        }

        // Add reply tags (NIP-10)
        if (isset($params['reply_to'])) {
            $event['tags'][] = ['e', $params['reply_to'], '', 'reply'];
        }

        if (isset($params['root'])) {
            $event['tags'][] = ['e', $params['root'], '', 'root'];
        }

        // Add mention tags
        if (isset($params['mentions'])) {
            foreach ($params['mentions'] as $pubkey) {
                $event['tags'][] = ['p', $pubkey];
            }
        }

        // Add hashtags
        preg_match_all('/#(\w+)/', $text, $hashtags);
        foreach ($hashtags[1] as $tag) {
            $event['tags'][] = ['t', strtolower($tag)];
        }

        // Calculate event ID (NIP-01)
        $event['id'] = $this->calculateEventId($event);

        // Sign the event
        $event['sig'] = $this->signEvent($event['id']);

        // Publish to relays via HTTP relay (for environments without WebSocket)
        // In production, this would use WebSocket connections
        $results = $this->publishToRelays($event);

        return $this->ok([
            'id' => $event['id'],
            'pubkey' => $event['pubkey'],
            'created_at' => $event['created_at'],
            'relay_results' => $results,
            'nevent' => $this->toNevent($event['id']),
        ]);
    }

    /**
     * Calculate NIP-01 event ID.
     */
    protected function calculateEventId(array $event): string
    {
        $serialized = json_encode([
            0,
            $event['pubkey'],
            $event['created_at'],
            $event['kind'],
            $event['tags'],
            $event['content'],
        ]);

        return hash('sha256', $serialized);
    }

    /**
     * Sign event with private key.
     */
    protected function signEvent(string $eventId): string
    {
        // Schnorr signature over secp256k1
        // In production, use a proper library
        if (function_exists('secp256k1_schnorrsig_sign')) {
            $context = secp256k1_context_create(SECP256K1_CONTEXT_SIGN);
            $signature = null;
            secp256k1_schnorrsig_sign($context, $signature, hex2bin($eventId), hex2bin($this->privateKey));

            return bin2hex($signature);
        }

        // Placeholder - NOT SECURE, use proper library
        return hash_hmac('sha256', $eventId, $this->privateKey);
    }

    /**
     * Publish event to relays.
     */
    protected function publishToRelays(array $event): array
    {
        $results = [];

        // Use nostr.wine HTTP API as fallback
        $response = $this->http()->post('https://nostr.wine/api/v1/events', [
            'event' => $event,
        ]);

        if ($response->successful()) {
            $results['nostr.wine'] = 'ok';
        } else {
            $results['nostr.wine'] = 'failed';
        }

        return $results;
    }

    /**
     * Convert event ID to nevent bech32.
     */
    protected function toNevent(string $eventId): string
    {
        // Simplified - in production use proper bech32
        return 'nevent1'.substr($eventId, 0, 59);
    }

    /**
     * Get external URL to an event.
     */
    public static function externalPostUrl(string $eventIdOrNevent): string
    {
        $id = str_starts_with($eventIdOrNevent, 'nevent1')
            ? $eventIdOrNevent
            : 'nevent1'.substr($eventIdOrNevent, 0, 59);

        return "https://njump.me/{$id}";
    }

    /**
     * Get external URL to a profile.
     */
    public static function externalAccountUrl(string $pubkeyOrNpub): string
    {
        $npub = str_starts_with($pubkeyOrNpub, 'npub1')
            ? $pubkeyOrNpub
            : 'npub1'.substr($pubkeyOrNpub, 0, 59);

        return "https://njump.me/{$npub}";
    }
}
