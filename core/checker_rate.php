<?php
declare(strict_types=1);

function rx_checker_rate_get(): float {
    try {
        $v = db()->query("SELECT v FROM rx_settings WHERE k = 'checker_rate_sec' LIMIT 1")->fetchColumn();
        return ($v !== false && is_numeric($v)) ? max(0.0, min(60.0, (float)$v)) : 2.0;
    } catch (Throwable $e) {
        return 2.0;
    }
}

function rx_checker_rate_set(float $sec): void {
    $sec = max(0.0, min(60.0, $sec));
    db()->prepare("INSERT INTO rx_settings (k, v) VALUES ('checker_rate_sec', ?)
                   ON CONFLICT(k) DO UPDATE SET v = excluded.v")
        ->execute([number_format($sec, 2, '.', '')]);
}

function rx_checker_rate_allow(int $userId, ?float &$waitSec = null): bool {
    $limit = rx_checker_rate_get();
    if ($limit <= 0.0 || $userId <= 0) {
        $waitSec = 0.0;
        return true;
    }

    $db = db();
    $now = microtime(true);
    $st = $db->prepare("SELECT last_req FROM rx_checker_rl WHERE user_id = ? LIMIT 1");
    $st->execute([$userId]);
    $last = $st->fetchColumn();

    if ($last !== false) {
        $elapsed = $now - (float)$last;
        if ($elapsed < $limit) {
            $waitSec = round($limit - $elapsed, 2);
            return false;
        }
    }

    $db->prepare("INSERT INTO rx_checker_rl (user_id, last_req) VALUES (?, ?)
                  ON CONFLICT(user_id) DO UPDATE SET last_req = excluded.last_req")
       ->execute([$userId, $now]);

    $waitSec = 0.0;
    return true;
}
