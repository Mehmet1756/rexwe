<?php
declare(strict_types=1);

const AXIOM_NAME = 'REXWE SYSTEM';
const DB_PATH = __DIR__ . '/../data/axiom.sqlite';

const ACCESS_TTL = 900;
const REFRESH_TTL = 2592000;

const PUBLIC_REGISTRATION = true;
const DAILY_DEFAULT_LIMIT = 500;

/*
 * Sadece kendi kontrolünüzdeki reverse proxy / Cloudflare IP'lerini ekleyin.
 * Bu liste dışından gelen X-Forwarded-For / CF-Connecting-IP başlıklarına güvenilmez.
 */
const TRUSTED_PROXIES = ['127.0.0.1', '::1'];

/*
 * Sadece HTTPS arkasında çalışıyorsanız true yapın.
 */
const FORCE_SECURE_COOKIE = false;

const SESSION_NAME = 'rexw-token';

date_default_timezone_set('Europe/Istanbul');

if (file_exists(__DIR__ . '/secret.php')) {
    require_once __DIR__ . '/secret.php';
}

// Canlı ortamda kullanıcıya teknik hata/dosya yolu göstermeyi kapat
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../data/php_errors.log');

function rx_is_trusted_proxy(): bool {
    $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    return in_array($remote, TRUSTED_PROXIES, true);
}

function rx_is_https(): bool {
    if (FORCE_SECURE_COOKIE) return true;
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
    if (rx_is_trusted_proxy() && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    return false;
}

if (PHP_SAPI !== 'cli') {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'secure'   => rx_is_https(),
        'samesite' => 'Strict',
    ]);

    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
}
