<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

function axiom_sec_ip(): string {
    $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

    // Sadece güvenilir proxy arkasından geliyorsa yönlendirilen IP başlığını kabul et
    if (function_exists('rx_is_trusted_proxy') && rx_is_trusted_proxy()) {
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $cfIp = trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']);
            if (filter_var($cfIp, FILTER_VALIDATE_IP)) {
                return $cfIp;
            }
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts = explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']);
            $first = trim($parts[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }
    }

    return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
}

if (!function_exists('get_client_ip')) {
    function get_client_ip(): string {
        return axiom_sec_ip();
    }
}

function axiom_sec_user(): string {
    if (!empty($_SESSION['username'])) {
        return (string)$_SESSION['username'];
    }
    if (!empty($_SESSION['uid'])) {
        return 'UID:' . (string)$_SESSION['uid'];
    }
    return 'MISAFIR';
}

function axiom_sec_write_log(string $filename, string $line): void {
    $dir = __DIR__ . '/../data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    @file_put_contents($dir . '/' . $filename, $line . "\n", FILE_APPEND | LOCK_EX);
}

/**
 * Şüpheli IP'yi banned_identifiers tablosuna kalıcı olarak ekler.
 * Localhost ve kurucu oturumlarını asla banlamaz.
 */
function axiom_auto_ban_ip(string $ip, string $reason): bool {
    if ($ip === '' || $ip === '0.0.0.0' || $ip === '127.0.0.1' || $ip === '::1') {
        return false;
    }

    try {
        require_once __DIR__ . '/database.php';
        $db = db();

        // Kurucu oturumunu asla otomatik banlama
        $uid = (int)($_SESSION['uid'] ?? $_SESSION['user_id'] ?? 0);
        if ($uid > 0) {
            $oSt = $db->prepare("SELECT is_owner FROM users WHERE id = ? LIMIT 1");
            $oSt->execute([$uid]);
            if ((int)$oSt->fetchColumn() === 1) {
                return false;
            }
        }

        $st = $db->prepare(
            "INSERT INTO banned_identifiers (type, value, reason, banned_by)
             VALUES ('ip', ?, ?, 0)
             ON CONFLICT(type, value) DO NOTHING"
        );
        $st->execute([$ip, substr($reason, 0, 200)]);
        return true;
    } catch (Throwable $e) {
        error_log('[axiom_auto_ban_ip] ' . $e->getMessage());
        return false;
    }
}

// 0) Zafiyet / Webshell Tarayıcı Tuzağı (Yakalandığı anda kalıcı IP ban)
// 1) Basit Flood Koruması (Otomatik eski dosya temizliği ile)
function axiom_ddos_guard(int $maxRequests = 25, int $windowSeconds = 10): void {
    $ip  = axiom_sec_ip();
    $dir = __DIR__ . '/../data/ratelimit';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    // %2 ihtimalle 1 saatten eski rate-limit dosyalarını temizle
    if (mt_rand(1, 50) === 1) {
        $expireBefore = time() - 3600;
        foreach (glob($dir . '/*.json') ?: [] as $oldFile) {
            if (@filemtime($oldFile) < $expireBefore) {
                @unlink($oldFile);
            }
        }
    }

    $file = $dir . '/' . hash('sha256', $ip) . '.json';
    $now  = time();
    $data = ['count' => 0, 'start' => $now];

    if (is_file($file)) {
        $raw = @file_get_contents($file);
        $decoded = $raw ? json_decode($raw, true) : null;
        if (is_array($decoded) && ($now - (int)($decoded['start'] ?? 0)) < $windowSeconds) {
            $data = $decoded;
        }
    }

    $data['count'] = (int)$data['count'] + 1;
    @file_put_contents($file, json_encode($data), LOCK_EX);

    if ($data['count'] > $maxRequests) {
        $user = axiom_sec_user();
        $uri  = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $date = date('Y-m-d H:i:s');
        axiom_sec_write_log(
            'ddos_logs.txt',
            "{$date} | IP: {$ip} | HESAP: {$user} | ISTEK: {$data['count']}/{$windowSeconds}sn | URL: {$uri}"
        );
        http_response_code(429);
        header('Retry-After: ' . $windowSeconds);
        exit('Çok fazla istek gönderdiniz. Lütfen biraz bekleyip tekrar deneyin.');
    }
}

// 2) Ek SQL Enjeksiyon (SQLi) Algılama Katmanı (Asıl koruma PDO Prepared Statements)
function axiom_sqli_guard(): void {
    $patterns = [
        '/\bunion\b\s+(?:all\s+)?\bselect\b/i',
        '/\bselect\b.+\bfrom\b/is',
        '/\b(?:drop|alter|truncate)\b\s+\btable\b/i',
        '/\binsert\b\s+\binto\b/i',
        '/\bdelete\b\s+\bfrom\b/i',
        '/\bupdate\b\s+\w+\s+\bset\b/i',
        '/\b(?:or|and)\b\s+["\']?\d+["\']?\s*=\s*["\']?\d+/i',
        '/\b(?:sleep|benchmark)\s*\(/i',
        '/\binformation_schema\b/i',
    ];

    $scanValue = null;
    $scanValue = function (mixed $val, string $source) use (&$scanValue, $patterns): void {
        if (is_array($val)) {
            foreach ($val as $k => $v) {
                $scanValue($v, $source . '[' . $k . ']');
            }
            return;
        }
        if (!is_string($val) || $val === '') {
            return;
        }
        foreach ($patterns as $regex) {
            if (preg_match($regex, $val)) {
                $ip    = axiom_sec_ip();
                $user  = axiom_sec_user();
                $uri   = (string)($_SERVER['REQUEST_URI'] ?? '/');
                $date  = date('Y-m-d H:i:s');
                $clean = preg_replace('/[\r\n\t]+/', ' ', substr($val, 0, 200));

                axiom_sec_write_log(
                    'sqli_logs.txt',
                    "{$date} | IP: {$ip} | HESAP: {$user} | ALAN: {$source} | URL: {$uri} | VERI: {$clean}"
                );
                http_response_code(403);
                exit('Güvenlik engeli: Şüpheli istek algılandı ve kaydedildi.');
            }
        }
    };

    $scanValue($_GET, 'GET');
    $scanValue($_POST, 'POST');
    $scanValue($_COOKIE, 'COOKIE');
}

if (PHP_SAPI !== 'cli') {
axiom_ddos_guard(25, 10);
    axiom_sqli_guard();
}
