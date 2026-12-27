<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Sadece CLI uzerinden calistirilabilir.');
}

require_once __DIR__ . '/core/telegram.php';

if (!defined('TG_BOT_TOKEN') || !defined('TG_ADMIN_ID')) {
    exit("Hata: config/secret.php icinde TG_BOT_TOKEN ve TG_ADMIN_ID tanimli olmali.\n");
}

function rx_tg_redeem_link_code(int $chatId, array $from, string $code): void {
    if (($from['id'] ?? null) === null || (int)$from['id'] !== $chatId) {
        rx_tg_send($chatId, "⛔ Bağlantı yalnızca botla özel sohbet üzerinden yapılabilir.");
        return;
    }

    if (!preg_match('/^[a-f0-9]{48}$/i', $code)) {
        rx_tg_send($chatId, "⚠️ Bağlantı kodu geçersiz. REXWE profilinden yeni bağlantı oluştur.");
        return;
    }

    $db = db();
    $hash = hash('sha256', strtolower($code));

    try {
        $db->beginTransaction();

        $q = $db->prepare("SELECT id, user_id FROM tg_link_challenges WHERE code_hash = ? AND consumed_at IS NULL AND expires_at >= ? AND attempts < 5 LIMIT 1");
        $q->execute([$hash, time()]);
        $challenge = $q->fetch(PDO::FETCH_ASSOC);

        if (!$challenge) {
            $db->rollBack();
            rx_tg_send($chatId, "⚠️ Kod geçersiz, süresi dolmuş veya kullanılmış. REXWE profilinden yeni kod oluştur.");
            return;
        }

        $other = $db->prepare("SELECT id FROM users WHERE tg_chat_id = ? AND id <> ? LIMIT 1");
        $other->execute([(string)$chatId, (int)$challenge['user_id']]);

        if ($other->fetchColumn()) {
            $db->rollBack();
            rx_tg_send($chatId, "⛔ Bu Telegram hesabı başka bir REXWE hesabına bağlı.");
            return;
        }

        $username = strtolower((string)($from['username'] ?? ''));
        if (!preg_match('/^[a-z0-9_]{5,32}$/', $username)) {
            $username = '';
        }

        $claim = $db->prepare("UPDATE tg_link_challenges SET consumed_at = ? WHERE id = ? AND consumed_at IS NULL AND expires_at >= ? AND attempts < 5");
        $claim->execute([time(), (int)$challenge['id'], time()]);

        if ($claim->rowCount() !== 1) {
            $db->rollBack();
            rx_tg_send($chatId, "⚠️ Bu kod artık kullanılamıyor. Yeni kod oluştur.");
            return;
        }

        $upd = $db->prepare("UPDATE users SET tg_chat_id = ?, tg_username = ? WHERE id = ? AND (tg_chat_id = '' OR tg_chat_id = ?)");
        $upd->execute([(string)$chatId, $username, (int)$challenge['user_id'], (string)$chatId]);

        if ($upd->rowCount() !== 1) {
            $db->rollBack();
            rx_tg_send($chatId, "⛔ REXWE hesabında başka bir Telegram bağlantısı zaten kayıtlı.");
            return;
        }

        $db->commit();

        rx_tg_send($chatId, "✅ <b>REXWE hesabın Telegram'a bağlandı.</b>\nArtık 2FA kodları bu sohbete gönderilebilir.");

    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        error_log('[REXWE Telegram link] ' . $e->getMessage());
        rx_tg_send($chatId, "⚠️ Bağlantı sırasında sunucu hatası oluştu. Biraz sonra tekrar dene.");
    }
}

function rx_main_menu(): array {
    $maint = rx_setting_get('maintenance_mode', '0') === '1';
    $twofa = rx_setting_get('tg_2fa_enabled', '0') === '1';

    return [
        'inline_keyboard' => [
            [
                ['text' => '📊 Durum (CPU/RAM)', 'callback_data' => 'durum'],
                ['text' => '⚡ MS Test', 'callback_data' => 'ms'],
            ],
            [
                ['text' => $maint ? '🟢 Bakımı Kapat' : '🔴 Bakıma Al', 'callback_data' => $maint ? 'bakim_kapat' : 'bakim_ac'],
                ['text' => $twofa ? '⚪ Admin 2FA Kapat' : '🔐 Admin 2FA Aç', 'callback_data' => $twofa ? '2fa_kapat' : '2fa_ac'],
            ],
            [
                ['text' => '🔢 Yeni 2FA Kodu', 'callback_data' => 'kod'],
                ['text' => '💬 Destek', 'callback_data' => 'destek'],
            ],
        ],
    ];
}

function rx_tg_send_menu(int|string $chatId, string $text): array {
    return rx_tg_send($chatId, $text, [
        'reply_markup' => json_encode(rx_main_menu(), JSON_UNESCAPED_UNICODE),
    ]);
}

function rx_sys_stats(): string {
    $ramText = 'Bilinmiyor';

    if (is_readable('/proc/meminfo')) {
        $mem = @file_get_contents('/proc/meminfo') ?: '';
        preg_match('/MemTotal:\s+(\d+)/', $mem, $t);
        preg_match('/MemAvailable:\s+(\d+)/', $mem, $a);

        if (!empty($t[1]) && !empty($a[1])) {
            $totalMb = round(((int)$t[1]) / 1024);
            $usedMb  = round((((int)$t[1]) - ((int)$a[1])) / 1024);
            $pct     = $totalMb > 0 ? round(($usedMb / $totalMb) * 100) : 0;
            $ramText = "{$usedMb} MB / {$totalMb} MB (%{$pct})";
        }
    }

    $cpuText = 'Bilinmiyor';

    if (function_exists('sys_getloadavg')) {
        $load = @sys_getloadavg();

        if (is_array($load) && isset($load[0])) {
            $cpuText = sprintf('%.2f / %.2f / %.2f', $load[0], $load[1] ?? 0, $load[2] ?? 0);
        }
    }

    $free  = @disk_free_space(__DIR__);
    $total = @disk_total_space(__DIR__);

    $diskText = ($free !== false && $total !== false)
        ? round($free / 1073741824, 1) . ' GB boş / ' . round($total / 1073741824, 1) . ' GB'
        : 'Bilinmiyor';

    try {
        $userCount = (int)db()->query("SELECT COUNT(*) FROM users")->fetchColumn();
    } catch (Throwable $e) {
        $userCount = -1;
    }

    $maint = rx_setting_get('maintenance_mode', '0') === '1' ? 'AÇIK 🔴' : 'KAPALI 🟢';
    $twofa = rx_setting_get('tg_2fa_enabled', '0') === '1' ? 'AÇIK 🔐' : 'KAPALI ⚪';

    return "📊 <b>REXWE Sistem Durumu</b>\n\n"
         . "👥 Üye Sayısı: <b>" . ($userCount >= 0 ? $userCount : 'Hata') . "</b>\n"
         . "🛠 Bakım Modu: <b>{$maint}</b>\n"
         . "🔐 Admin 2FA: <b>{$twofa}</b>\n\n"
         . "⚙️ CPU Load: <code>{$cpuText}</code>\n"
         . "🧠 RAM: <code>{$ramText}</code>\n"
         . "💾 Disk: <code>{$diskText}</code>\n"
         . "🐘 PHP: <code>" . PHP_VERSION . "</code>";
}

function rx_handle_action(int $chatId, string $action): void {
    try {
        if ($action === '/start' || $action === '/yardim' || $action === 'menu') {
            rx_tg_send_menu($chatId, "🤖 <b>REXWE Admin Panel</b>\n\nAşağıdaki butonlardan işlem seçebilirsin:");
        } elseif ($action === '/durum' || $action === 'durum') {
            rx_tg_send_menu($chatId, rx_sys_stats());
        } elseif ($action === '/ms' || $action === 'ms') {
            $t0 = microtime(true);
            db()->query("SELECT 1")->fetchColumn();
            $dbMs = round((microtime(true) - $t0) * 1000, 2);

            $t1 = microtime(true);
            rx_tg_api('getMe');
            $tgMs = round((microtime(true) - $t1) * 1000, 1);

            rx_tg_send_menu($chatId, "⚡ <b>Hız Testi (MS)</b>\n\nSQLite DB: <code>{$dbMs} ms</code>\nTelegram API: <code>{$tgMs} ms</code>");
        } elseif ($action === 'bakim_ac') {
            rx_setting_set('maintenance_mode', '1');
            rx_tg_send_menu($chatId, "🔴 <b>Bakım modu AÇILDI.</b>");
        } elseif ($action === 'bakim_kapat') {
            rx_setting_set('maintenance_mode', '0');
            rx_tg_send_menu($chatId, "🟢 <b>Bakım modu KAPATILDI.</b>");
        } elseif ($action === '2fa_ac') {
            rx_setting_set('tg_2fa_enabled', '1');
            rx_tg_send_menu($chatId, "🔐 <b>Admin Telegram 2FA AÇILDI.</b>");
        } elseif ($action === '2fa_kapat') {
            rx_setting_set('tg_2fa_enabled', '0');
            rx_setting_set('tg_2fa_code', '');
            rx_setting_set('tg_2fa_expires', '0');
            rx_tg_send_menu($chatId, "⚪ <b>Admin Telegram 2FA KAPATILDI.</b>");
        } elseif ($action === '/kod' || $action === 'kod') {
            rx_tg_send_2fa_code();
            rx_tg_send_menu($chatId, "✅ Yeni 4 haneli doğrulama kodu gönderildi.");
        } elseif ($action === '/destek' || $action === 'destek') {
            $sup = defined('TG_SUPPORT_USER') ? TG_SUPPORT_USER : 'Rexwexxl';
            rx_tg_send_menu($chatId, "💬 Destek Telegram: @{$sup}");
        }
    } catch (Throwable $e) {
        echo "[HATA] {$action}: " . $e->getMessage() . "\n";
        rx_tg_send($chatId, "⚠️ Hata oluştu: <code>" . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</code>");
    }
}

echo "REXWE Telegram Bot (@RexweSystembot) baslatildi! Admin ID: " . TG_ADMIN_ID . "\n";
rx_tg_send_menu(TG_ADMIN_ID, "✅ <b>REXWE Bot aktif!</b>\nButonlardan hemen işlem yapabilirsin:");

$offset = 0;

while (true) {
    $res = rx_tg_api('getUpdates', [
        'offset'  => $offset,
        'timeout' => 25,
    ]);

    if (!empty($res['ok']) && !empty($res['result'])) {
        foreach ($res['result'] as $upd) {
            $offset = ((int)$upd['update_id']) + 1;

            if (!empty($upd['callback_query'])) {
                $cb     = $upd['callback_query'];
                $cbId   = (string)($cb['id'] ?? '');
                $chatId = (int)($cb['message']['chat']['id'] ?? 0);
                $data   = (string)($cb['data'] ?? '');

                rx_tg_api('answerCallbackQuery', ['callback_query_id' => $cbId]);

                if ($chatId !== (int)TG_ADMIN_ID) {
                    continue;
                }

                rx_handle_action($chatId, $data);
                continue;
            }

            $msg = $upd['message'] ?? null;

            if (!$msg) {
                continue;
            }

            $chatId = (int)($msg['chat']['id'] ?? 0);
            $text   = trim((string)($msg['text'] ?? ''));

            if ($chatId !== (int)TG_ADMIN_ID) {
                $sup = defined('TG_SUPPORT_USER') ? TG_SUPPORT_USER : 'Rexwexxl';

                if (preg_match('/^\/start(?:@RexweSystembot)?(?:\s+([a-f0-9]{48}))?$/i', $text, $m)) {
                    if (!empty($m[1])) {
                        rx_tg_redeem_link_code($chatId, (array)($msg['from'] ?? []), $m[1]);
                    } else {
                        rx_tg_send($chatId,
                            "🔐 <b>REXWE güvenli hesap bağlantısı</b>\n\n"
                            . "REXWE profilindeki <b>Telegram hesabını bağla</b> düğmesine basıp açılan bağlantıya dokun.\n"
                            . "Bağlantı kodu tek kullanımlıktır ve 10 dakika geçerlidir."
                        );
                    }
                } else {
                    rx_tg_send($chatId, "⛔ Bu botun yönetim paneli sadece yöneticiye açıktır.\nDestek: @{$sup}");
                }

                continue;
            }

            $parts = preg_split('/\s+/', strtolower($text)) ?: [];
            $cmd   = $parts[0] ?? '';
            $arg   = $parts[1] ?? '';

            if ($cmd === '/bakim') {
                rx_handle_action($chatId, $arg === 'ac' ? 'bakim_ac' : ($arg === 'kapat' ? 'bakim_kapat' : 'menu'));
            } elseif ($cmd === '/2fa') {
                rx_handle_action($chatId, $arg === 'ac' ? '2fa_ac' : ($arg === 'kapat' ? '2fa_kapat' : 'menu'));
            } else {
                rx_handle_action($chatId, $cmd);
            }
        }
    } else {
        sleep(1);
    }
}
