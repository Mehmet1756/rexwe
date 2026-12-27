<?php
declare(strict_types=1);

/**
 * Verilen menü URL'si için (ör. /luhn.php) admin'in ayarladığı rate limit süresini döndürür.
 */
function rx_get_menu_rate_limit(string $menuUrl): float {
    $url = '/' . ltrim(parse_url($menuUrl, PHP_URL_PATH) ?: $menuUrl, '/');
    try {
        $st = db()->prepare("SELECT rate_limit FROM menus WHERE url = ? LIMIT 1");
        $st->execute([$url]);
        $val = $st->fetchColumn();
        if ($val !== false && is_numeric($val)) {
            return max(0.0, min(60.0, (float)$val));
        }
    } catch (Throwable $e) {}
    return 2.0; // Varsayılan
}

/**
 * Kullanıcının belirli bir menüde (ör. /luhn.php) istek atıp atamayacağını kontrol eder.
 * Atabiliyorsa true döner ve son istek zamanını günceller.
 */
function rx_check_menu_rate_limit(int $userId, ?string $menuUrl = null, ?float &$waitSec = null): bool {
    if ($menuUrl === null || $menuUrl === '') {
        $menuUrl = (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php');
    }
    $url = '/' . ltrim(parse_url($menuUrl, PHP_URL_PATH) ?: $menuUrl, '/');
    $limit = rx_get_menu_rate_limit($url);

    if ($limit <= 0.0 || $userId <= 0) {
        $waitSec = 0.0;
        return true;
    }

    $db = db();
    $now = microtime(true);

    $st = $db->prepare("SELECT last_req FROM rx_menu_rate_limits WHERE user_id = ? AND menu_url = ? LIMIT 1");
    $st->execute([$userId, $url]);
    $last = $st->fetchColumn();

    if ($last !== false) {
        $elapsed = $now - (float)$last;
        if ($elapsed < $limit) {
            $waitSec = round($limit - $elapsed, 2);
            return false;
        }
    }

    $db->prepare("INSERT INTO rx_menu_rate_limits (user_id, menu_url, last_req) VALUES (?, ?, ?)
                  ON CONFLICT(user_id, menu_url) DO UPDATE SET last_req = excluded.last_req")
       ->execute([$userId, $url, $now]);

    $waitSec = 0.0;
    return true;
}

/**
 * API için anahtar bazlı kalıcı rate limit.
 */
function rate_limit(string $key, int $max, int $seconds): bool {
    if ($max <= 0 || $seconds <= 0) {
        return true;
    }

    $db = db();
    $now = time();

    $db->exec("
        CREATE TABLE IF NOT EXISTS rx_api_rate_limits (
            rate_key TEXT PRIMARY KEY,
            window_start INTEGER NOT NULL,
            attempts INTEGER NOT NULL
        )
    ");

    $db->beginTransaction();

    try {
        $st = $db->prepare(
            "SELECT window_start, attempts
             FROM rx_api_rate_limits
             WHERE rate_key = ?"
        );
        $st->execute([$key]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        if (!$row || ($now - (int)$row['window_start']) >= $seconds) {
            $st = $db->prepare("
                INSERT INTO rx_api_rate_limits
                    (rate_key, window_start, attempts)
                VALUES (?, ?, 1)
                ON CONFLICT(rate_key) DO UPDATE SET
                    window_start = excluded.window_start,
                    attempts = 1
            ");
            $st->execute([$key, $now]);
            $allowed = true;
        } elseif ((int)$row['attempts'] >= $max) {
            $allowed = false;
        } else {
            $st = $db->prepare(
                "UPDATE rx_api_rate_limits
                 SET attempts = attempts + 1
                 WHERE rate_key = ?"
            );
            $st->execute([$key]);
            $allowed = true;
        }

        $db->commit();
        return $allowed;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}
