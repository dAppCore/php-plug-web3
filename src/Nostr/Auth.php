<?php

declare(strict_types=1);

namespace Core\Plug\Web3\Nostr;

use Core\Plug\Concern\BuildsResponse;
use Core\Plug\Contract\Authenticable;
use Core\Plug\Response;

/**
 * Nostr authentication via cryptographic keys.
 *
 * No OAuth - uses NIP-01 secp256k1 key pairs.
 * Private keys should be stored securely (e.g., encrypted).
 */
class Auth implements Authenticable
{
    use BuildsResponse;

    private ?string $privateKey = null;

    private ?string $publicKey = null;

    public function __construct(?string $privateKey = null)
    {
        if ($privateKey) {
            $this->privateKey = $privateKey;
            $this->publicKey = $this->derivePublicKey($privateKey);
        }
    }

    public static function identifier(): string
    {
        return 'nostr';
    }

    public static function name(): string
    {
        return 'Nostr';
    }

    /**
     * No OAuth URL for Nostr - keys are user-generated.
     */
    public function getAuthUrl(): string
    {
        return 'https://nostr.how/en/guides/get-started';
    }

    /**
     * Validate and store keys.
     *
     * @param  array  $params  ['private_key' => hex string] or ['npub' => bech32, 'nsec' => bech32]
     */
    public function requestAccessToken(array $params): array
    {
        // Handle hex private key
        if (isset($params['private_key'])) {
            $this->privateKey = $params['private_key'];
            $this->publicKey = $this->derivePublicKey($params['private_key']);

            return [
                'private_key' => $this->privateKey,
                'public_key' => $this->publicKey,
                'npub' => $this->toBech32($this->publicKey, 'npub'),
            ];
        }

        // Handle bech32 nsec
        if (isset($params['nsec'])) {
            $this->privateKey = $this->fromBech32($params['nsec']);
            $this->publicKey = $this->derivePublicKey($this->privateKey);

            return [
                'private_key' => $this->privateKey,
                'public_key' => $this->publicKey,
                'npub' => $this->toBech32($this->publicKey, 'npub'),
            ];
        }

        // Handle public key only (read-only)
        if (isset($params['public_key'])) {
            $this->publicKey = $params['public_key'];

            return [
                'public_key' => $this->publicKey,
                'npub' => $this->toBech32($this->publicKey, 'npub'),
                'read_only' => true,
            ];
        }

        if (isset($params['npub'])) {
            $this->publicKey = $this->fromBech32($params['npub']);

            return [
                'public_key' => $this->publicKey,
                'npub' => $params['npub'],
                'read_only' => true,
            ];
        }

        return ['error' => 'Private key (nsec/hex) or public key (npub/hex) required'];
    }

    /**
     * Generate a new key pair.
     */
    public function generateKeyPair(): array
    {
        // Generate random 32 bytes for private key
        $privateKey = bin2hex(random_bytes(32));
        $publicKey = $this->derivePublicKey($privateKey);

        return [
            'private_key' => $privateKey,
            'public_key' => $publicKey,
            'nsec' => $this->toBech32($privateKey, 'nsec'),
            'npub' => $this->toBech32($publicKey, 'npub'),
        ];
    }

    /**
     * Derive public key from private key.
     * Uses secp256k1 curve.
     */
    protected function derivePublicKey(string $privateKey): string
    {
        // This requires a secp256k1 library
        // For production, use simplito/elliptic-php or similar
        if (function_exists('secp256k1_ec_pubkey_create')) {
            $context = secp256k1_context_create(SECP256K1_CONTEXT_SIGN);
            $privateKeyBin = hex2bin($privateKey);
            $publicKey = null;
            secp256k1_ec_pubkey_create($context, $publicKey, $privateKeyBin);

            // Get x-only public key (32 bytes)
            $serialized = '';
            secp256k1_ec_pubkey_serialize($context, $serialized, $publicKey, SECP256K1_EC_COMPRESSED);

            return substr(bin2hex($serialized), 2); // Remove 02/03 prefix
        }

        // Fallback: require external library
        // In production, this would use the elliptic curve library
        return hash('sha256', $privateKey); // Placeholder - NOT SECURE
    }

    /**
     * Convert hex to bech32 format.
     */
    protected function toBech32(string $hex, string $prefix): string
    {
        // Simplified bech32 encoding
        // In production, use a proper bech32 library
        return $prefix.'1'.substr($hex, 0, 59);
    }

    /**
     * Convert bech32 to hex format.
     */
    protected function fromBech32(string $bech32): string
    {
        // Simplified bech32 decoding
        // In production, use a proper bech32 library
        if (str_starts_with($bech32, 'npub1') || str_starts_with($bech32, 'nsec1')) {
            return substr($bech32, 5);
        }

        return $bech32;
    }

    public function getAccount(): Response
    {
        return $this->error('Use Read::me() with public key');
    }

    /**
     * Get the public key.
     */
    public function getPublicKey(): ?string
    {
        return $this->publicKey;
    }

    /**
     * Get the private key (handle with care).
     */
    public function getPrivateKey(): ?string
    {
        return $this->privateKey;
    }
}
