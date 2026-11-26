<?php

namespace App\Support;

use RuntimeException;

/**
 * Ed25519 signatures over a release's tag and the SHA-256 of its application ZIP.
 * Binding the tag stops a signed older release being served as a newer one.
 */
class ReleaseSignature
{
    public static function message(string $tag, string $sha256): string
    {
        return "WorkflowCraft release\n{$tag}\n".strtolower($sha256)."\n";
    }

    public static function sign(string $tag, string $sha256, string $secretKeyBase64): string
    {
        self::requireSodium();
        $secret = base64_decode($secretKeyBase64, true);
        if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException('The signing key is not a base64 Ed25519 secret key.');
        }

        return base64_encode(sodium_crypto_sign_detached(self::message($tag, $sha256), $secret));
    }

    /** @param list<string> $publicKeys */
    public static function verify(string $tag, string $sha256, string $signatureBase64, array $publicKeys): bool
    {
        self::requireSodium();
        $signature = base64_decode(trim($signatureBase64), true);
        if ($signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES || ! preg_match('/^[a-f0-9]{64}$/D', strtolower($sha256))) {
            return false;
        }

        foreach ($publicKeys as $key) {
            $public = base64_decode((string) $key, true);
            if ($public !== false && strlen($public) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
                && sodium_crypto_sign_verify_detached($signature, self::message($tag, $sha256), $public)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{public: string, secret: string} */
    public static function generate(): array
    {
        self::requireSodium();
        $pair = sodium_crypto_sign_keypair();

        return [
            'public' => base64_encode(sodium_crypto_sign_publickey($pair)),
            'secret' => base64_encode(sodium_crypto_sign_secretkey($pair)),
        ];
    }

    private static function requireSodium(): void
    {
        if (! function_exists('sodium_crypto_sign_detached')) {
            throw new RuntimeException('Enable the PHP sodium extension to sign or verify releases.');
        }
    }
}
