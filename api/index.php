<?php
declare(strict_types=1);

require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/csrf.php';
require_once __DIR__ . '/../core/rate_limit.php';
require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../core/encryption.php';
require_once __DIR__ . '/../core/logger.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/users.php';
require_once __DIR__ . '/menus.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Pragma: no-cache');

$GLOBALS['REXWE_RESPONSE_KEY'] = null;

function api_reply(array $data, int $status = 200): never {
    http_response_code($status);
    $key = $GLOBALS['REXWE_RESPONSE_KEY'] ?? null;

    if (is_string($key) && strlen($key) === 32) {
        try {
            echo json_encode(axiom_encrypt_response($data, $key));
        } catch (Throwable $e) {
            error_log('REXWE response encryption error: ' . $e->getMessage());
            http_response_code(500);
            echo '{"ok":false,"error":"response_encryption_failed"}';
        }
    } else {
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    api_reply(['ok' => false, 'error' => 'post_required'], 405);
}

$raw = file_get_contents('php://input') ?: '';
if (strlen($raw) > 100000) {
    api_reply(['ok' => false, 'error' => 'payload_too_large'], 413);
}

$envelope = json_decode($raw, true);
if (!is_array($envelope) || !isset($envelope['key'], $envelope['iv'], $envelope['data'])) {
    api_reply(['ok' => false, 'error' => 'encrypted_envelope_required'], 400);
}

try {
    [$input, $responseKey] = axiom_decrypt_envelope($envelope);
    $GLOBALS['REXWE_RESPONSE_KEY'] = $responseKey;

    $action = (string)($input['action'] ?? '');

    match ($action) {
        'login'       => api_login($input),
            'verify_2fa'  => api_verify_2fa($input),
        'web_session' => api_web_session($input),
        'register'    => api_register($input),
        'refresh'     => api_refresh($input),
        'logout'      => api_logout(),
        'ping'        => api_ping(),
        'me'          => api_me(),
        'users'       => api_users(),
        'menus'       => api_menus(),
        'luhn_check'  => api_luhn_check($input),
        default       => api_reply(['ok' => false, 'error' => 'unknown_action'], 404)
    };
} catch (Throwable $e) {
    $logDir = __DIR__ . '/../storage/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0700, true);
    }

    $detail = sprintf(
        "[%s] %s in %s:%d\\n",
        date('Y-m-d H:i:s'),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine()
    );

    @file_put_contents(
        $logDir . '/api-debug.log',
        $detail,
        FILE_APPEND | LOCK_EX
    );

    error_log('REXWE encrypted API error: ' . $e->getMessage());
    api_reply(['ok' => false, 'error' => 'invalid_encrypted_request'], 400);
}
