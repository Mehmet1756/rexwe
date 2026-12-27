<?php
declare(strict_types=1);

/*
 * REXWE SHIELD
 * Central PHP Request Gateway
 */

$root = realpath(__DIR__);
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH);

if (!$root || !is_string($path)) {
    http_response_code(404);
    exit;
}

$path = rawurldecode($path);

header('X-Rexwe-Shield: active');
header('X-Content-Type-Options: nosniff');

// 1. Hassas dosya ve klasör koruması
$sensitive = [
    '~^/\.env(?:/|$)~i',
    '~^/\.git(?:/|$)~i',
    '~^/data(?:/|$)~i',
    '~^/storage(?:/|$)~i',
    '~^/config(?:/|$)~i',
    '~^/core(?:/|$)~i',
    '~^/vendor(?:/|$)~i',
    '~^/tests(?:/|$)~i',
    '~^/backup(?:/|$)~i',
];

foreach ($sensitive as $pattern) {
    if (preg_match($pattern, $path)) {
        header('Cache-Control: no-store');
        header('Location: /', true, 302);
        exit;
    }
}

// 2. Şüpheli yol kontrolü
if (
    str_contains($path, "\0") ||
    str_contains($path, '\\') ||
    preg_match('~(?:^|/)\.\.?(/|$)~', $path) ||
    preg_match('~(?:^|/)\.~', $path)
) {
    http_response_code(404);
    exit;
}

// 3. Ana sayfa
if ($path === '/') {
    $path = '/index.php';
}

// 4. Gerçek dosya kontrolü
$file = realpath($root . $path);

if (
    !$file ||
    !str_starts_with($file, $root . DIRECTORY_SEPARATOR) ||
    !is_file($file)
) {
    http_response_code(404);
    exit;
}

$relative = substr($file, strlen($root));

// 5. PHP izin listesi
$allowedPhp = [
    '/index.php',
    '/login.php',
    '/logout.php',
    '/register.php',
    '/profile.php',
    '/redeem.php',
    '/luhn.php',
    '/2fa.php',
    '/api.php',
    '/telegram_bot.php',
    '/api/public_key.php',

    '/admin/index.php',
    '/admin/backup.php',
    '/admin/bans.php',
    '/admin/checker_rate.php',
    '/admin/licenses.php',
    '/admin/logs.php',
    '/admin/menus.php',
    '/admin/promos.php',
    '/admin/roles.php',
    '/admin/settings.php',
    '/admin/user_detail.php',
    '/admin/users.php',
];

$extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

// PHP dosyaları sadece izin listesinden çalıştırılır.
if ($extension === 'php') {
    if (!in_array($relative, $allowedPhp, true)) {
        http_response_code(404);
        exit;
    }

    return false;
}

// 6. Statik dosya izin listesi
$mime = [
    'css'   => 'text/css; charset=utf-8',
    'js'    => 'application/javascript; charset=utf-8',
    'png'   => 'image/png',
    'jpg'   => 'image/jpeg',
    'jpeg'  => 'image/jpeg',
    'webp'  => 'image/webp',
    'gif'   => 'image/gif',
    'svg'   => 'image/svg+xml',
    'ico'   => 'image/x-icon',
    'woff'  => 'font/woff',
    'woff2' => 'font/woff2',
    'json'  => 'application/json; charset=utf-8',
];

$rootFiles = [
    '/manifest.json',
    '/sw.js',
    '/favicon.ico',
];

$isAsset = str_starts_with($relative, '/assets/');

$isUpload = str_starts_with($relative, '/uploads/')
    && in_array($extension, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true);

$isRootFile = in_array($relative, $rootFiles, true);

if (
    !isset($mime[$extension]) ||
    (!$isAsset && !$isUpload && !$isRootFile)
) {
    http_response_code(404);
    exit;
}

// 7. Statik dosyayı güvenli şekilde gönder
header('Content-Type: ' . $mime[$extension]);
header('Cache-Control: public, max-age=3600');

readfile($file);
exit;
