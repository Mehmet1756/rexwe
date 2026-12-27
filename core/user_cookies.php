<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

if (!defined('RX_COOKIE_SECRET')) {
    throw new RuntimeException('RX_COOKIE_SECRET tanımlı değil! config/secret.php dosyasını kontrol edin.');
}

function rx_set_user_cookies(int $userId): void {
    if ($userId <= 0 || headers_sent()) return;

    $token = $userId . '.' . bin2hex(random_bytes(16));
    $sig   = hash_hmac('sha256', $token, RX_COOKIE_SECRET);

    $opts = [
        'expires'  => time() + (86400 * 7),
        'path'     => '/',
        'secure'   => rx_is_https(),
        'httponly' => true,
        'samesite' => 'Strict',
    ];

    setcookie('rx_user', $token, $opts);
    setcookie('rx_user_sig', $sig, $opts);

    $_COOKIE['rx_user'] = $token;
    $_COOKIE['rx_user_sig'] = $sig;
}

function rx_verify_user_cookies(int $expectedUserId): bool {
    $token = (string)($_COOKIE['rx_user'] ?? '');
    $sig   = (string)($_COOKIE['rx_user_sig'] ?? '');

    if ($token === '' || $sig === '') {
        return false;
    }

    $expectedSig = hash_hmac('sha256', $token, RX_COOKIE_SECRET);
    if (!hash_equals($expectedSig, $sig)) {
        return false;
    }

    $parts = explode('.', $token, 2);
    if (count($parts) !== 2 || (int)$parts[0] !== $expectedUserId) {
        return false;
    }

    return true;
}

function rx_clear_user_cookies(): void {
    if (headers_sent()) return;
    $opts = [
        'expires'  => time() - 3600,
        'path'     => '/',
        'secure'   => rx_is_https(),
        'httponly' => true,
        'samesite' => 'Strict',
    ];
    setcookie('rx_user', '', $opts);
    setcookie('rx_user_sig', '', $opts);
}
