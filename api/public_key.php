<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../core/key_store.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
$key = rx_public_key_pem();

echo json_encode([
'ok' => true,
'algorithm' => 'RSA-OAEP-SHA1+A256GCM',
'public_key' => $key
], JSON_UNESCAPED_SLASHES);

} catch (Throwable $e) {
error_log('Public key endpoint: ' . $e->getMessage());

http_response_code(503);
echo json_encode([
'ok' => false,
'error' => 'key_unavailable'
]);
}
