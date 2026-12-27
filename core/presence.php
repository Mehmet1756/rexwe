<?php
declare(strict_types=1);
require_once __DIR__ . '/database.php';

const ONLINE_WINDOW = 120; // saniye
const TYPING_WINDOW = 4;   // saniye

/** Sayfa yüklemesinde: kullanıcının son görülme zamanını günceller. */
function touch_presence(int $uid): void {
    static $done = false;
    if ($done) return;      // istek başına tek yazma
    $done = true;
    try {
        db()->prepare("UPDATE users SET last_seen = ? WHERE id = ?")
            ->execute([time(), $uid]);
    } catch (PDOException $e) {
        // Sütun yoksa siteyi düşürme, sessizce geç
    }
}

function is_online(array $user): bool {
    return (time() - (int)($user['last_seen'] ?? 0)) < ONLINE_WINDOW;
}

function last_seen_text(array $user): string {
    if (is_online($user)) return 'çevrimiçi';
    $diff = time() - (int)($user['last_seen'] ?? 0);
    if ($diff < 0)    return 'çevrimiçi';
    if ($diff < 60)   return 'az önce';
    if ($diff < 3600) return floor($diff / 60) . ' dk önce';
    if ($diff < 86400) return floor($diff / 3600) . ' sa önce';
    if ($diff < 604800) return floor($diff / 86400) . ' gün önce';
    return date('d.m.Y', (int)$user['last_seen']);
}

function online_users(int $limit = 20): array {
    try {
        $s = db()->prepare(
            "SELECT id, username, role, last_seen
               FROM users
              WHERE active = 1 AND last_seen > ?
              ORDER BY last_seen DESC
              LIMIT ?"
        );
        $s->bindValue(1, time() - ONLINE_WINDOW, PDO::PARAM_INT);
        $s->bindValue(2, $limit, PDO::PARAM_INT);
        $s->execute();
        return $s->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

function online_count(): int {
    try {
        $s = db()->prepare("SELECT COUNT(*) FROM users WHERE active = 1 AND last_seen > ?");
        $s->execute([time() - ONLINE_WINDOW]);
        return (int)$s->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

/* ---- "yazıyor..." göstergesi ---- */
function set_typing(int $uid): void {
    try {
        db()->prepare("UPDATE users SET typing_until = ? WHERE id = ?")
            ->execute([time() + TYPING_WINDOW, $uid]);
    } catch (PDOException $e) {}
}

function is_typing(array $user): bool {
    return (int)($user['typing_until'] ?? 0) > time();
}

function typing_users(int $limit = 10): array {
    try {
        $s = db()->prepare(
            "SELECT id, username FROM users
              WHERE typing_until > ? ORDER BY typing_until DESC LIMIT ?"
        );
        $s->bindValue(1, time(), PDO::PARAM_INT);
        $s->bindValue(2, $limit, PDO::PARAM_INT);
        $s->execute();
        return $s->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}
