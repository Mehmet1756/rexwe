<?php
declare(strict_types=1);

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_check(): void {
    $given = $_POST['csrf'] ?? '';
    if (!is_string($given) ||
        !hash_equals($_SESSION['csrf'] ?? '', $given)) {
        http_response_code(403);
        exit('CSRF doğrulaması başarısız.');
    }
}