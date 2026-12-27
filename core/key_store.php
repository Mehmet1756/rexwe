<?php
declare(strict_types=1);

function rx_key_from_env(string $name): ?string {
    $value = getenv($name);

    if ($value === false || $value === '') {
        return null;
    }

    $decoded = base64_decode($value, true);

    if ($decoded === false || trim($decoded) === '') {
        throw new RuntimeException('Invalid key environment variable');
    }

    return $decoded;
}

function rx_private_key_pem(): string {
    $pem = rx_key_from_env('RX_PRIVATE_KEY_B64');

    if ($pem === null) {
        $pem = @file_get_contents(__DIR__ . '/../config/keys/server_private.pem');
    }

    if (!$pem || !openssl_pkey_get_private($pem)) {
        throw new RuntimeException('Server private key unavailable or invalid');
    }

    return $pem;
}

function rx_public_key_pem(): string {
    $pem = rx_key_from_env('RX_PUBLIC_KEY_B64');

    if ($pem === null) {
        $pem = @file_get_contents(__DIR__ . '/../config/keys/server_public.pem');
    }

    if (!$pem || !openssl_pkey_get_public($pem)) {
        throw new RuntimeException('Server public key unavailable or invalid');
    }

    return $pem;
}
