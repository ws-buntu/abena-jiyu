<?php
class TokenEncryptor {
    private static $cipher = 'aes-256-gcm';

    private static function getKey(): string {
        $key = $_ENV['ENCRYPTION_KEY'] ?? getenv('ENCRYPTION_KEY');
        if (empty($key)) {
            throw new Exception("ENCRYPTION_KEY is missing from environment configuration.");
        }
        return hash('sha256', $key, true);
    }

    public static function encrypt(?string $plaintext): ?string {
        if (empty($plaintext)) return null;

        $iv_length = openssl_cipher_iv_length(self::$cipher);
        $iv = random_bytes($iv_length);
        $tag = "";

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::$cipher,
            self::getKey(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            "",
            16
        );

        if ($ciphertext === false) {
            throw new Exception("Token encryption failed.");
        }

        return base64_encode($iv . $tag . $ciphertext);
    }

    public static function decrypt(?string $encoded): ?string {
        if (empty($encoded)) return null;

        $raw = base64_decode($encoded, true);
        if ($raw === false) {
            throw new Exception("Invalid base64 payload.");
        }

        $iv_length = openssl_cipher_iv_length(self::$cipher);
        $iv = substr($raw, 0, $iv_length);
        $tag = substr($raw, $iv_length, 16);
        $ciphertext = substr($raw, $iv_length + 16);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::$cipher,
            self::getKey(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            throw new Exception("Token decryption failed or payload was tampered with.");
        }

        return $plaintext;
    }
}
