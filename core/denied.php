<?php
declare(strict_types=1);

require_once __DIR__ . '/error_page.php';

if (!function_exists('rexwe_denied')) {
    function rexwe_denied(int $code = 403, string $title = '', string $message = ''): void
    {
        rexwe_render_error($code, $title, $message);
    }
}

// Dosya doğrudan çağrılırsa 403 sayfasını göster
if (basename((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'denied.php') {
    rexwe_render_error(403);
}
