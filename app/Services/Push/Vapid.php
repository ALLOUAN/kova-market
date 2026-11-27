<?php

namespace App\Services\Push;

use RuntimeException;

/**
 * VAPID (RFC 8292): the key pair that identifies the shop to the browsers' push services, and the signed token sent
 * with each push. P-256 keys with PHP's OpenSSL only: the public key as the browsers want it (uncompressed point,
 * base64url), the private key as base64 of its PEM (one line, for .env).
 */
final class Vapid
{
    /**
     * @return array{public: string, private: string}
     */
    public static function generate(): array
    {
        [$options, $config] = self::options();

        try {
            $key = openssl_pkey_new($options) ?: throw new RuntimeException('Clé VAPID impossible à créer : '.openssl_error_string());
            openssl_pkey_export($key, $pem, null, $options);
            $ec = openssl_pkey_get_details($key)['ec'];
        } finally {
            @unlink($config);
        }

        return [
            'public' => self::base64Url("\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)),
            'private' => base64_encode($pem),
        ];
    }

    /**
     * The Authorization header of a push to $endpoint: "vapid t=<JWT ES256>, k=<public key>".
     */
    public static function authorization(string $endpoint, string $publicKey, string $privateKey, string $subject, int $ttl = 43200): string
    {
        $parts = parse_url($endpoint);
        $header = self::base64Url(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::base64Url(json_encode(['aud' => $parts['scheme'].'://'.$parts['host'], 'exp' => time() + $ttl, 'sub' => $subject]));

        if (! openssl_sign("{$header}.{$claims}", $der, base64_decode($privateKey), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Signature VAPID impossible : vérifiez VAPID_PRIVATE_KEY.');
        }

        return "vapid t={$header}.{$claims}.".self::base64Url(self::rawSignature($der)).", k={$publicKey}";
    }

    public static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /**
     * OpenSSL signs in DER (SEQUENCE of two INTEGERs); JWT wants r and s side by side, 32 bytes each.
     */
    private static function rawSignature(string $der): string
    {
        $offset = 2 + (ord($der[1]) & 0x80 ? ord($der[1]) & 0x7F : 0);
        $raw = '';

        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $integer = ltrim(substr($der, $offset + 2, $length), "\0");
            $raw .= str_pad($integer, 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $raw;
    }

    /**
     * Key options, with a minimal OpenSSL configuration: PHP builds without one (Windows) cannot create keys.
     *
     * @return array{0: array<string, mixed>, 1: string}
     */
    private static function options(): array
    {
        $config = tempnam(sys_get_temp_dir(), 'vapid');
        file_put_contents($config, "[ req ]\ndistinguished_name = dn\n[ dn ]\n");

        return [['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC, 'config' => $config], $config];
    }
}
