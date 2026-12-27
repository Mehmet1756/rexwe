<?php
declare(strict_types=1);

if (!function_exists('rx_load_env')) {
    function rx_load_env(string $envPath): void
    {
        if (!is_readable($envPath)) {
            return;
        }
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $val] = explode('=', $line, 2);
            $key = trim($key);
            $val = trim($val);
            if (strlen($val) >= 2 && (
                ($val[0] === '"' && $val[-1] === '"') ||
                ($val[0] === "'" && $val[-1] === "'")
            )) {
                $val = substr($val, 1, -1);
            }
            if ($key !== '' && getenv($key) === false) {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
            }
        }
    }
}

rx_load_env(dirname(__DIR__) . '/.env');

if (!function_exists('rx_env')) {
    function rx_env(string $key, string $default = ''): string
    {
        $val = getenv($key);
        if ($val !== false) {
            return $val;
        }
        return $_ENV[$key] ?? $default;
    }
}

if (!defined('RX_COOKIE_SECRET')) {
    define('RX_COOKIE_SECRET', rx_env('RX_COOKIE_SECRET'));
}
if (!defined('TG_BOT_TOKEN')) {
    define('TG_BOT_TOKEN', rx_env('TG_BOT_TOKEN'));
}
if (!defined('TG_CHAT_ID')) {
    define('TG_CHAT_ID', rx_env('TG_CHAT_ID'));
}

if (!defined('TG_ADMIN_ID')) {
    define('TG_ADMIN_ID', rx_env('TG_ADMIN_ID', TG_CHAT_ID));
}
