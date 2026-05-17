<?php
declare(strict_types=1);

final class Encryption
{
    private string $key;

    public function __construct(string $configuredKey)
    {
        if ($configuredKey === '') {
            throw new RuntimeException('Falta ENCRYPTION_KEY en .env');
        }

        $raw = $configuredKey;
        if (str_starts_with($configuredKey, 'base64:')) {
            $raw = substr($configuredKey, 7);
            $decoded = base64_decode($raw, true);
            if ($decoded === false) {
                throw new RuntimeException('ENCRYPTION_KEY base64 invalida');
            }
            $raw = $decoded;
        }

        $this->key = strlen($raw) === 32 ? $raw : hash('sha256', $raw, true);
    }

    public function encrypt(string $plainText): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipherText = openssl_encrypt(
            $plainText,
            'aes-256-gcm',
            $this->key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($cipherText === false) {
            throw new RuntimeException('No se pudo cifrar el dato.');
        }

        return base64_encode($iv . $tag . $cipherText);
    }

    public function decrypt(?string $encoded): string
    {
        if ($encoded === null || $encoded === '') {
            return '';
        }

        $payload = base64_decode($encoded, true);
        if ($payload === false || strlen($payload) < 29) {
            return '';
        }

        $iv = substr($payload, 0, 12);
        $tag = substr($payload, 12, 16);
        $cipherText = substr($payload, 28);

        $plainText = openssl_decrypt(
            $cipherText,
            'aes-256-gcm',
            $this->key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        return $plainText === false ? '' : $plainText;
    }
}
