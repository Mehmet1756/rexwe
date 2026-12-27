<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$path = __DIR__ . '/../config/keys/server_public.pem';
$key = @file_get_contents($path);

if (!$key) {
    http_response_code(503);
    echo json_encode(['ok'=>false,'error'=>'key_unavailable']);
    exit;
}

echo json_encode([
    'ok' => true,
    'algorithm' => 'RSA-OAEP-SHA1+A256GCM',
    'public_key' => $key
], JSON_UNESCAPED_SLASHES);