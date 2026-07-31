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
        try {
            $event['sig'] = $this->signEvent($event['id']);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage());
        }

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
     * Sign event with private key. Schnorr signature over secp256k1.
     *
     * @throws \RuntimeException  Always. There is no secp256k1 implementation
     *                            wired in — no PHP core function does this.
     *                            There is deliberately no fallback: an HMAC
     *                            is not a Schnorr signature, so relays would
     *                            reject the event (or worse, a relay that
     *                            doesn't check would accept an event that
     *                            isn't actually signed by this key). Wire in
     *                            a real secp256k1 library (e.g.
     *                            kornrunner/secp256k1) before publishing.
     */
    protected function signEvent(string $eventId): string
    {
        throw new \RuntimeException(
            'No secp256k1 implementation available. Nostr event signing requires a real secp256k1 library.'
        );
    }

    /**
     * Publish event to relays.
     *
     * There is no WebSocket client here, so this goes through nostr.wine's
     * HTTP-to-relay bridge rather than connecting to $relays directly. The
     * configured relay list is forwarded as a hint for the bridge to
     * broadcast to (previously it was collected via withRelays() and then
     * silently dropped — PHPStan's "written, never read" caught it).
     */
    protected function publishToRelays(array $event): array
    {
        $results = [];

        // Use nostr.wine HTTP API as fallback
        $response = $this->http()->post('https://nostr.wine/api/v1/events', [
            'event' => $event,
            'relays' => $this->relays,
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
