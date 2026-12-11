<?php
declare(strict_types=1);

namespace VT\Core;

/** Verschlüsselung sensibler Zugangsdaten (libsodium secretbox, Schlüssel aus storage/config.php). */
final class Crypto
{
    private static function key(): string
    {
        $k = (string)Config::get('app_key', '');
        $raw = base64_decode($k, true);
        if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) throw new \RuntimeException('Ungültiger app_key');
        return $raw;
    }

    public static function generateKey(): string
    {
        return base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES));
    }

    public static function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'v1:' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
    }

    public static function decrypt(string $enc): ?string
    {
        if (!str_starts_with($enc, 'v1:')) return null;
        $raw = base64_decode(substr($enc, 3), true);
        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) return null;
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $r = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, self::key());
        return $r === false ? null : $r;
    }
}
