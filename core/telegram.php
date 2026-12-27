<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/database.php';

function rx_setting_get(string $key, string $default = ''): string {
    try {
        $st = db()->prepare("SELECT v FROM rx_settings WHERE k = ? LIMIT 1");
        $st->execute([$key]);
        $val = $st->fetchColumn();
        return $val === false ? $default : (string)$val;
    } catch (Throwable $e) {
        return $default;
    }
}

function rx_setting_set(string $key, string $value): void {
    db()->prepare(
        "INSERT INTO rx_settings (k, v) VALUES (?, ?)
         ON CONFLICT(k) DO UPDATE SET v = excluded.v"
    )->execute([$key, $value]);
}

function rx_tg_api(string $method, array $params = []): array {
    if (!defined('TG_BOT_TOKEN') || TG_BOT_TOKEN === '') {
        return ['ok' => false, 'description' => 'Bot token ayarlanmamis'];
    }

    $url = 'https://api.telegram.org/bot' . TG_BOT_TOKEN . '/' . $method;

    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => http_build_query($params),
            'timeout' => 15,
            'ignore_errors' => true,
        ],
    ]);

    $res = @file_get_contents($url, false, $ctx);

    if ($res === false) {
        error_log('REXWE Telegram: API bağlantısı başarısız.');
        return ['ok' => false, 'description' => 'Telegram API bağlantisi basarisiz'];
    }

    $decoded = json_decode($res, true);

    if (!is_array($decoded)) {
        error_log('REXWE Telegram: Geçersiz API yanıtı.');
        return ['ok' => false, 'description' => 'Gecersiz Telegram API yaniti'];
    }

    if (empty($decoded['ok'])) {
        error_log('REXWE Telegram API: ' . ($decoded['description'] ?? 'Bilinmeyen hata'));
    }

    return $decoded;
}

function rx_tg_send(int|string $chatId, string $text, array $extra = []): array {
    return rx_tg_api('sendMessage', array_merge([
        'chat_id' => $chatId,
        'text' => $text,
        'parse_mode' => 'HTML',
    ], $extra));
}

function rx_tg_send_2fa_code(): ?string {
    if (!defined('TG_ADMIN_ID') || (string)TG_ADMIN_ID === '') {
        error_log('REXWE Telegram 2FA: TG_ADMIN_ID tanımlanmamış.');
        return null;
    }

    $code = str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);

    $result = rx_tg_send(
        TG_ADMIN_ID,
        "🔐 <b>REXWE 2FA Doğrulama Kodu</b>\n\nKodun: <code>{$code}</code>\n<i>Bu kod 3 dakika geçerlidir.</i>"
    );

    if (empty($result['ok'])) {
        error_log('REXWE Telegram 2FA: Mesaj gönderilemedi.');
        return null;
    }

    rx_setting_set('tg_2fa_code', $code);
    rx_setting_set('tg_2fa_expires', (string)(time() + 180));

    return $code;
}
