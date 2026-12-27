<?php
declare(strict_types=1);

function axiom_private_key(): OpenSSLAsymmetricKey {
    $path = __DIR__ . '/../config/keys/server_private.pem';
    $pem = @file_get_contents($path);
    if (!$pem) throw new RuntimeException('Server key unavailable');

    $key = openssl_pkey_get_private($pem);
    if (!$key) throw new RuntimeException('Invalid server private key');
    return $key;
}

function axiom_decrypt_envelope(array $envelope): array {
    $wrapped = base64_decode((string)($envelope['key'] ?? ''), true);
    $iv = base64_decode((string)($envelope['iv'] ?? ''), true);
    $data = base64_decode((string)($envelope['data'] ?? ''), true);

    if ($wrapped === false || $iv === false || $data === false ||
        strlen($iv) !== 12 || strlen($data) < 17) {
        throw new RuntimeException('Invalid encrypted envelope');
    }

    $key = '';
    if (!openssl_private_decrypt(
        $wrapped,
        $key,
        axiom_private_key(),
        OPENSSL_PKCS1_OAEP_PADDING
    )) {
        throw new RuntimeException('Key decryption failed');
    }

    if (strlen($key) !== 32) {
        throw new RuntimeException('Invalid AES key');
    }

    $tag = substr($data, -16);
    $ciphertext = substr($data, 0, -16);

    $plain = openssl_decrypt(
        $ciphertext,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag
    );

    if ($plain === false) {
        throw new RuntimeException('GCM authentication failed');
    }

    $fingerprint = hash('sha256', $wrapped . $iv . $data);
    $db = db();

    try {
        $s = $db->prepare(
            'INSERT INTO api_nonces(fingerprint,created_at) VALUES(?,?)'
        );
        $s->execute([$fingerprint, time()]);
    } catch (PDOException $e) {
        throw new RuntimeException('Request replay rejected');
    }

    $db->prepare('DELETE FROM api_nonces WHERE created_at < ?')
        ->execute([time() - 86400]);

    $decoded = json_decode($plain, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Invalid JSON payload');
    }

    return [$decoded, $key];
}

function axiom_encrypt_response(array $payload, string $key): array {
    $iv = random_bytes(12);
    $tag = '';

    $plain = json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    $cipher = openssl_encrypt(
        $plain,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $iv,
        $tag,
        '',
        16
    );

    if ($cipher === false) {
        throw new RuntimeException('Response encryption failed');
    }

    return [
        'iv' => base64_encode($iv),
        'data' => base64_encode($cipher . $tag)
    ];
}