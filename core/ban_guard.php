<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/security.php';

function rx_detect_device(string $ua): string {
    $u = strtolower($ua);
    $os = 'Bilinmeyen Cihaz';
    if (str_contains($u, 'android')) $os = 'Android';
    elseif (str_contains($u, 'iphone')) $os = 'iPhone';
    elseif (str_contains($u, 'ipad')) $os = 'iPad';
    elseif (str_contains($u, 'windows')) $os = 'Windows PC';
    elseif (str_contains($u, 'mac os') || str_contains($u, 'macintosh')) $os = 'Mac';
    elseif (str_contains($u, 'linux')) $os = 'Linux PC';

    $br = '';
    if (str_contains($u, 'edg/')) $br = 'Edge';
    elseif (str_contains($u, 'chrome/')) $br = 'Chrome';
    elseif (str_contains($u, 'firefox/')) $br = 'Firefox';
    elseif (str_contains($u, 'safari/') && !str_contains($u, 'chrome/')) $br = 'Safari';

    return trim($os . ($br ? ' / ' . $br : ''));
}

function rx_show_maintenance(): void {
    $reqMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $reqUri = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    if ($reqMethod === 'POST' || str_contains(strtolower($reqUri), 'api')) { return; }
    http_response_code(503);
    $sup = defined('TG_SUPPORT_USER') ? TG_SUPPORT_USER : 'Rexwexxl';
    echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Bakım Modu — REXWE</title>'
       . '<style>*{box-sizing:border-box;margin:0;padding:0}body{min-height:100vh;background:#09090b;color:#f4f4f5;font-family:system-ui,-apple-system,sans-serif;display:grid;place-items:center;padding:20px;text-align:center}'
       . '.box{max-width:440px;width:100%;background:#121216;border:1px solid #27272f;border-radius:16px;padding:34px 26px;box-shadow:0 10px 40px rgba(0,0,0,.5)}'
       . 'h1{font-size:24px;color:#fcd34d;margin-bottom:10px}p{color:#a1a1aa;font-size:14px;line-height:1.6;margin-bottom:22px}'
       . '.btn{display:inline-block;padding:12px 24px;border-radius:10px;background:#34d399;color:#052e16;font-weight:700;text-decoration:none;font-size:14px}'
       . '.btn:hover{background:#10b981}.sup{display:block;margin-top:16px;font-size:12px;color:#71717a}.sup a{color:#34d399;text-decoration:none}</style></head>'
       . '<body><div class="box"><h1>Sistem Bakımda</h1>'
       . '<p>REXWE şu anda bakım çalışması nedeniyle geçici olarak kapalıdır. Lütfen daha sonra tekrar deneyin.</p>'
       . '<form method="post" action="/logout.php" style="margin:0;"><input type="hidden" name="csrf" value="' . htmlspecialchars((string)($_SESSION['csrf'] ?? ''), ENT_QUOTES, 'UTF-8') . '"><button type="submit" class="btn" style="border:0;cursor:pointer;">Admin Giriş</button></form>'
       . '<span class="sup">Destek: <a href="https://t.me/' . htmlspecialchars($sup, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener">@' . htmlspecialchars($sup, ENT_QUOTES, 'UTF-8') . '</a></span>'
       . '</div></body></html>';
    exit;
}

function rx_ban_check_and_log(): void {
    if (PHP_SAPI === 'cli') return;

    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    // Statik dosyaları (CSS/JS/görsel) ve logout'u atla
    if ($uri === '/logout.php' || preg_match('/\.(css|js|png|jpg|jpeg|webp|gif|woff2|ico|svg|json)$/i', $uri)) {
        return;
    }

    $ip     = get_client_ip();
    $fp     = trim((string)($_COOKIE['rx_fp'] ?? ''));
    $ua     = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $device = rx_detect_device($ua);

    try {
        $db = db();
    } catch (Throwable $e) {
        error_log('[ban_guard] DB hatasi: ' . $e->getMessage());
        return;
    }

    $uid = (int)($_SESSION['user_id'] ?? $_SESSION['uid'] ?? $_SESSION['user']['id'] ?? 0);
    $isOwnerSession = false;
    $isAdminSession = (($_SESSION['role'] ?? '') === 'admin');

    if ($uid > 0) {
        $oSt = $db->prepare("SELECT role, is_owner, active, frozen_reason, frozen_until FROM users WHERE id = ? LIMIT 1");
        $oSt->execute([$uid]);
        $uRow = $oSt->fetch();

        if ($uRow) {
            $isOwnerSession = (int)($uRow['is_owner'] ?? 0) === 1;
            $isAdminSession = $isOwnerSession || (($uRow['role'] ?? '') === 'admin');

            $db->prepare("UPDATE users SET last_ip = ?, last_device = ?, last_fp = ? WHERE id = ?")
               ->execute([$ip, $device, $fp, $uid]);
            $db->prepare("INSERT INTO user_devices (user_id, ip, device_name, fingerprint, user_agent, last_seen)
                          VALUES (?, ?, ?, ?, ?, datetime('now','localtime'))
                          ON CONFLICT(user_id, ip, fingerprint) DO UPDATE SET device_name = excluded.device_name, last_seen = datetime('now','localtime')")
               ->execute([$uid, $ip, $device, $fp, substr($ua, 0, 250)]);

            $frozenUntil = (int)($uRow['frozen_until'] ?? 0);
            if (!$isOwnerSession && empty($uRow['active']) && $frozenUntil > 0 && $frozenUntil <= time()) {
                $db->prepare("UPDATE users SET active = 1, frozen_until = 0, frozen_reason = '' WHERE id = ?")
                   ->execute([$uid]);
                $uRow['active'] = 1;
                $frozenUntil = 0;
            }

            if (!$isOwnerSession && empty($uRow['active'])) {
                $untilText = $frozenUntil > time()
                    ? '<p style="color:#fcd34d;margin-top:8px;">Açılış Zamanı: <strong>' . date('d.m.Y H:i', $frozenUntil) . '</strong></p>'
                    : '';
                http_response_code(403);
                echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Hesap Donduruldu</title></head><body style="background:#09090b;color:#f4f4f5;font-family:sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;padding:20px;text-align:center;"><div><h1 style="color:#fb7185;margin-bottom:8px;">Hesabınız Donduruldu</h1><p style="color:#a1a1aa;">' . htmlspecialchars((string)($uRow['frozen_reason'] ?: 'Yönetici tarafından geçici olarak erişime kapatıldı.'), ENT_QUOTES, 'UTF-8') . '</p>' . $untilText . '<a href="/logout.php" style="color:#34d399;display:inline-block;margin-top:14px;">Çıkış yap</a></div></body></html>';
                exit;
            }
        }
    }

    // 1) BAKIM MODU: Admin/Kurucu hariç her isteği doğrudan bakım ekranına al
    $maintOn = false;
    try {
        $mSt = $db->prepare("SELECT v FROM rx_settings WHERE k = 'maintenance_mode' LIMIT 1");
        $mSt->execute();
        $maintOn = ((string)$mSt->fetchColumn() === '1');
    } catch (Throwable $e) {
        $maintOn = false;
    }

    if ($maintOn && !$isAdminSession) {
        $allowPaths = ['/login.php', '/2fa.php', '/logout.php'];
        if (!in_array($uri, $allowPaths, true) && !str_starts_with($uri, '/api/')) {
            rx_show_maintenance();
        }
    }

    if ($isOwnerSession) return;

    // 2) IP / Parmak İzi Ban Kontrolü
    $check = $db->prepare("SELECT type, reason FROM banned_identifiers WHERE (type = 'ip' AND value = ?) OR (type = 'fp' AND value = ? AND value != '') LIMIT 1");
    $check->execute([$ip, $fp]);
    $ban = $check->fetch();

    if ($ban) {
        http_response_code(403);
        echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Erişim Engellendi</title></head><body style="background:#09090b;color:#f4f4f5;font-family:sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;padding:20px;text-align:center;"><div><h1 style="color:#fb7185;margin-bottom:8px;">Erişim Engellendi</h1><p style="color:#a1a1aa;">Cihazınız veya IP adresiniz sistemden engellenmiştir.</p></div></body></html>';
        exit;
    }
}

rx_ban_check_and_log();
