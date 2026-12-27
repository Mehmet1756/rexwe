<?php
declare(strict_types=1);

// 1) Doğru başlatma sırası: önce DB ve güvenlik, en son ban_guard
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/user_cookies.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/presence.php';
require_once __DIR__ . '/ban_guard.php';
require_once __DIR__ . '/denied.php';
require_once __DIR__ . '/telegram.php';

function h(mixed $v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

function log_event(?int $uid, string $event, string $detail = ''): void {
    $s = db()->prepare("INSERT INTO logs(user_id, event, detail) VALUES(?, ?, ?)");
    $s->execute([$uid, $event, substr($detail, 0, 500)]);
}

function current_user(): ?array {
    if (empty($_SESSION['uid']) || empty($_SESSION['token_id'])) {
        return null;
    }

    $s = db()->prepare(
        "SELECT u.* FROM users u
         JOIN tokens t ON t.user_id = u.id
         WHERE u.id = ? AND u.active = 1 AND t.id = ?
         AND t.revoked_at IS NULL AND t.refresh_expires_at > ?
         LIMIT 1"
    );
    $s->execute([
        $_SESSION['uid'],
        $_SESSION['token_id'],
        time()
    ]);
    $row = $s->fetch() ?: null;
    if ($row) {
        touch_presence((int)$row['id']);
    }
    return $row;
}

function require_login(): array {
    $u = current_user();
    if (!$u) redirect("/login.php");

    $path = parse_url($_SERVER["REQUEST_URI"] ?? "/", PHP_URL_PATH) ?: "/";
    if ($path === "/2fa.php" || $path === "/logout.php") {
        return $u;
    }

    $verifiedUid = (int)($_SESSION["tg_2fa_verified_uid"] ?? 0);
    if ($verifiedUid !== (int)$u["id"]) {
        $isPriv = (($u["role"] ?? "") === "admin") || is_owner_user($u);

        // Admin / Kurucu: rx_settings icindeki tg_2fa_enabled=1 ise 2fa.php ekranina at
        if ($isPriv && is_file(__DIR__ . "/telegram.php")) {
            require_once __DIR__ . "/telegram.php";
            if (rx_setting_get("tg_2fa_enabled", "0") === "1" && defined("TG_ADMIN_ID")) {
                redirect("/2fa.php");
            }
        }

        // Normal kullanici: kendi hesabindaki tg_2fa_enabled ve tg_chat_id doluysa 2fa.php ekranina at
        if (!$isPriv && !empty($u["tg_2fa_enabled"]) && !empty($u["tg_chat_id"])) {
            redirect("/2fa.php");
        }
    }

    return $u;
}

function require_admin(): array {
    $u = require_login();
    if ($u['role'] !== 'admin' && !is_owner_user($u)) {
        rx_show_denied(403, '404', 'YETKİSİZ ERİŞİM');
    }
    return $u;
}

function is_owner_user(?array $user): bool {
    if (!$user) return false;
    return (int)($user['is_owner'] ?? 0) === 1;
}

function has_perm(?array $user, string $perm): bool {
    if (!$user) return false;
    if (is_owner_user($user)) return true;
    if (($user['role'] ?? '') !== 'admin') return false;
    $raw = (string)($user['permissions'] ?? '');
    if ($raw === '*') return true;
    $list = array_filter(array_map('trim', explode(',', $raw)));
    return in_array($perm, $list, true);
}

function require_perm(string $perm): array {
    $u = require_login();
    if (!has_perm($u, $perm)) {
        rx_show_denied(403, '404', 'YETKİSİZ ERİŞİM');
    }
    return $u;
}

function is_vip_active(?array $user): bool {
    if (!$user) return false;
    if (is_owner_user($user)) return true;
    $until = (int)($user['vip_until'] ?? 0);
    return $until === -1 || $until > time();
}

function log_user_ip(string $username, string $status = 'OK'): void {
    $ip        = get_client_ip();
    $date      = date('Y-m-d H:i:s');
    $cleanUser = preg_replace('/[\r\n\t]+/', ' ', trim($username)) ?: 'UNKNOWN';
    $line      = "{$cleanUser} | {$ip} | {$status} | {$date}\n";
    @file_put_contents(__DIR__ . '/../data/ip_logs.txt', $line, FILE_APPEND | LOCK_EX);
}

function rx_auto_log_device(?array $user): void {
    if (empty($user['id'])) return;
    static $alreadyLogged = false;
    if ($alreadyLogged) return;
    $alreadyLogged = true;
    $uid = (int)$user['id'];

    if (function_exists('rx_verify_user_cookies') && !rx_verify_user_cookies($uid)) {
        rx_set_user_cookies($uid);
    }

    $curIp  = get_client_ip();
    $curFp  = trim((string)($_COOKIE['rx_fp'] ?? ''));
    $curUa  = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $curDev = function_exists('rx_detect_device') ? rx_detect_device($curUa) : 'Bilinmeyen Cihaz';

    try {
        $db = db();
        $db->prepare("UPDATE users SET last_ip = ?, last_device = ?, last_fp = ? WHERE id = ?")
           ->execute([$curIp, $curDev, $curFp, $uid]);
        $db->prepare("INSERT INTO user_devices (user_id, ip, device_name, fingerprint, user_agent, last_seen)
                      VALUES (?, ?, ?, ?, ?, datetime('now','localtime'))
                      ON CONFLICT(user_id, ip, fingerprint) DO UPDATE SET device_name = excluded.device_name, last_seen = datetime('now','localtime')")
           ->execute([$uid, $curIp, $curDev, $curFp, substr($curUa, 0, 250)]);
    } catch (Throwable $e) {
        error_log('[rx_auto_log_device] ' . $e->getMessage());
    }
}

function page_header(string $title, array $user): void {
    $GLOBALS['RX_IS_PRIVILEGED'] = in_array(($user['role'] ?? ''), ['admin', 'owner'], true) || is_owner_user($user);
    if (empty($GLOBALS['RX_IS_PRIVILEGED']) && function_exists('rx_setting_get') && rx_setting_get('maintenance_mode', '0') === '1') {
        http_response_code(503);
        echo "<!doctype html><html lang=\"tr\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>Bakım Modu</title></head><body style=\"background:#09090b;color:#f4f4f5;font-family:sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;padding:20px;text-align:center;\"><div><h1 style=\"color:#34d399;margin-bottom:8px;\">Site Bakımda</h1><p style=\"color:#a1a1aa;\">Sistem kısa süreli bakımdadır. Lütfen daha sonra tekrar deneyin.</p><a href=\"https://t.me/Rexwexxl\" target=\"_blank\" rel=\"noopener\" style=\"color:#34d399;display:inline-block;margin-top:14px;\">Destek: @Rexwexxl</a></div></body></html>";
        exit;
    }
    rx_auto_log_device($user);

    $menus = db()->prepare(
        "SELECT * FROM menus WHERE active = 1
         AND (role = 'user' OR role = ?)
         ORDER BY sort_order, id"
    );
    $menus->execute([$user['role']]);
    $rawItems = $menus->fetchAll();

    // Aynı URL'e sahip mükerrer menüleri ve silinen TGO bağlantısını filtrele
    $items = [];
    $seen  = [];
    foreach ($rawItems as $m) {
        $urlClean = strtolower(trim((string)$m['url']));
        if (str_contains($urlClean, 'tgo.php')) continue;
        $key = $urlClean . '|' . strtolower(trim((string)$m['title']));
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $items[] = $m;
    }

    $currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    if (!empty($user['id'])) {
        $ip = get_client_ip();
        log_event((int)$user['id'], 'page_view', $currentPath . ($ip ? ' | IP: ' . $ip : ''));
    }

    $initial = strtoupper(substr((string)$user['username'], 0, 1));

    echo '<!doctype html><html lang="tr"><head>';
    echo '<meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . h($title) . ' — REXWE</title>';
    echo '<link rel="stylesheet" href="/assets/css/app.css?v=4">';
    echo '<link rel="stylesheet" href="/assets/css/sidebar.css?v=4"><link rel="manifest" href="/manifest.json"><meta name="theme-color" content="#09090b"><link rel="icon" href="/assets/icon.svg" type="image/svg+xml">';
    echo '</head><body>';

    echo '<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="axiomKapat()"></div>';
    echo '<aside class="sidebar" id="sidebar" aria-label="Ana menü">';
    echo '<div class="sidebar-brand"><span class="brand-dot"></span><h2>REXWE</h2></div>';
    echo '<nav class="sidebar-nav">';

    $renderLink = function (array $m) use ($currentPath): void {
        $url      = (string)$m['url'];
        $menuPath = parse_url($url, PHP_URL_PATH) ?: $url;
        $isActive = ($currentPath === $menuPath) || ($menuPath === '/index.php' && $currentPath === '/');
        $cls      = $isActive ? ' class="active" aria-current="page"' : '';
        echo '<a href="' . h($url) . '"' . $cls . '>' . h($m['title']) . '</a>';
    };

    $userItems  = array_filter($items, fn($m) => ($m['role'] ?? 'user') !== 'admin');
    $adminItems = array_filter($items, fn($m) => ($m['role'] ?? 'user') === 'admin');

    foreach ($userItems as $m) {
        $renderLink($m);
    }

    $canAdmin = in_array(($user['role'] ?? ''), ['admin', 'owner'], true) || is_owner_user($user);

    if ($canAdmin && $adminItems) {
        echo '<button class="nav-group" type="button" data-menu-toggle="admin" aria-expanded="false" aria-controls="admin-menu">'
           . '<span>Yönetim</span><span class="chevron" aria-hidden="true">&#9662;</span></button>';
        echo '<div id="admin-menu" class="nav-sub" hidden>';
        foreach ($adminItems as $m) {
            $renderLink($m);
        }
        echo '</div>';
    }

    echo '</nav>';
    echo '<div class="sidebar-footer">';
    echo '<div class="user-chip"><span class="avatar">' . h($initial) . '</span><div class="user-meta"><strong>' . h($user['username']) . '</strong><span>' . h($user['role']) . '</span></div></div>';
    echo '<form method="post" action="/logout.php">';
    echo '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
    echo '<button class="logout" type="submit">Çıkış yap</button></form></div></aside>';

    echo '<main class="main">';
    echo '<header class="topbar">';
    echo '<div class="topbar-left"><button id="menuToggle" type="button" aria-label="Menüyü aç veya kapat" aria-expanded="false" aria-controls="sidebar" onclick="axiomToggle()">&#9776;</button><span class="page-title">' . h($title) . '</span></div>';
    echo '<div class="topbar-right"><span class="role-badge">' . h($user['role']) . '</span><span class="user-name">' . h($user['username']) . '</span></div>';
    echo '</header>';
    echo '<div class="content">';
}

function page_footer(): void {
    echo '</div></main>';
    echo '<script>';
    echo 'function axiomToggle(){var s=document.getElementById("sidebar"),b=document.getElementById("sidebarBackdrop"),t=document.getElementById("menuToggle");if(!s)return;var o=s.classList.toggle("open");if(b)b.classList.toggle("show",o);document.body.classList.toggle("sidebar-open",o);if(t){t.textContent=o?"\u2715":"\u2630";t.setAttribute("aria-expanded",o?"true":"false");}}';
    echo 'function axiomKapat(){var s=document.getElementById("sidebar"),b=document.getElementById("sidebarBackdrop"),t=document.getElementById("menuToggle");if(!s)return;s.classList.remove("open");if(b)b.classList.remove("show");document.body.classList.remove("sidebar-open");if(t){t.textContent="\u2630";t.setAttribute("aria-expanded","false");}}';
    echo 'document.addEventListener("keydown",function(e){if(e.key==="Escape")axiomKapat();});';
    echo 'var _bd=document.getElementById("sidebarBackdrop");if(_bd)_bd.addEventListener("click",axiomKapat);';
    echo 'var _gb=document.querySelector("[data-menu-toggle=admin]"),_pn=document.getElementById("admin-menu");';
    echo 'if(_gb&&_pn){var _c=_gb.querySelector(".chevron"),_K="axiom.sidebar.admin";';
    echo 'var _ciz=function(o){_pn.hidden=!o;_gb.setAttribute("aria-expanded",o?"true":"false");_gb.classList.toggle("open",o);if(_c)_c.textContent=o?"\u25B4":"\u25BE";try{localStorage.setItem(_K,o?"1":"0");}catch(e){}};';
    echo 'var _k="0";try{_k=localStorage.getItem(_K)||"0";}catch(e){}_ciz(_k==="1");';
    echo '_gb.addEventListener("click",function(e){e.preventDefault();_ciz(_pn.hidden);});}';
    echo '</script>';
        if (empty($GLOBALS['RX_IS_PRIVILEGED'])) {
        echo "";
    }
    echo '<script src="/assets/js/app.js?v=4"></script>';
    echo '<script>if("serviceWorker"in navigator){navigator.serviceWorker.register("/sw.js").catch(function(){});}</script>';
    echo '</body></html>';
}
