<?php
declare(strict_types=1);

$root = realpath(__DIR__);
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$uriPath = parse_url($uri, PHP_URL_PATH);

if (!$root || !is_string($uriPath)) {
    http_response_code(404);
    exit;
}

$path = rawurldecode($uriPath);

header('X-Rexwe-Router: active');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

if (
    str_contains($path, "\0") ||
    str_contains($path, '\\') ||
    preg_match('~(?:^|/)\.\.?(/|$)~', $path) ||
    preg_match('~(?:^|/)\.[^/]*~', $path)
) {
    http_response_code(404);
    exit;
}

// Hassas klasörleri engelle
$blockedDirectories = [
    '/.git',
    '/data',
    '/storage',
    '/config',
    '/core',
    '/vendor',
    '/tests',
    '/backup',
    '/backups',
    '/private',
    '/secrets',
];

$lowerPath = strtolower($path);

foreach ($blockedDirectories as $directory) {
    if (
        $lowerPath === $directory ||
        str_starts_with($lowerPath, $directory . '/')
    ) {
        http_response_code(404);
        header('Cache-Control: no-store');
        exit;
    }
}

// Hassas dosya uzantılarını engelle
$blockedExtensions = [
    'env', 'pem', 'key', 'log', 'sqlite',
    'sqlite3', 'db', 'sql', 'bak', 'old',
    'ini', 'conf', 'yaml', 'yml', 'dump'
];

$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

if (in_array($extension, $blockedExtensions, true)) {
    http_response_code(404);
    header('Cache-Control: no-store');
    exit;
}

if ($path === '/') {
    $path = '/index.php';
}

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

// İzin verilen PHP dosyaları
$allowedPhp = [
    '/index.php',
    '/login.php',
    '/logout.php',
    '/register.php',
    '/profile.php',
    '/redeem.php',
    '/luhn.php',
    '/checker.php',
    '/api/checker.php',
    '/admin/checker_settings.php',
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

if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'php') {
    if (!in_array($relative, $allowedPhp, true)) {
        http_response_code(404);
        exit;
    }

    header('Cache-Control: no-store');
    return false;
}

// İzin verilen statik dosya türleri
$mimeMap = [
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

$allowedRootFiles = [
    '/manifest.json',
    '/sw.js',
    '/favicon.ico',
];

$isAsset = str_starts_with($relative, '/assets/');

$isUploadImage = str_starts_with($relative, '/uploads/')
    && in_array($extension, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true);

$isRootFile = in_array($relative, $allowedRootFiles, true);

if (
    !isset($mimeMap[$extension]) ||
    (!$isAsset && !$isUploadImage && !$isRootFile)
) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $mimeMap[$extension]);
header('Cache-Control: public, max-age=3600');

readfile($file);
exit;
