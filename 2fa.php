<?php
declare(strict_types=1);

require_once __DIR__ . '/core/functions.php';
require_once __DIR__ . '/core/telegram.php';
require_once __DIR__ . '/core/csrf.php';

$user = current_user();

if (!$user) {
    redirect('/login.php');
}

$userId = (int)$user['id'];
$isPriv = (($user['role'] ?? '') === 'admin') || is_owner_user($user);

$twoFaEnabled = $isPriv
    ? rx_setting_get('tg_2fa_enabled', '0') === '1'
    : !empty($user['tg_2fa_enabled']);

$targetChatId = $isPriv
    ? (defined('TG_ADMIN_ID') ? (string)TG_ADMIN_ID : '')
    : (string)($user['tg_chat_id'] ?? '');

$verified = (int)($_SESSION['tg_2fa_verified_uid'] ?? 0);

if (!$twoFaEnabled) {
    unset(
        $_SESSION['tg_2fa_code'],
        $_SESSION['tg_2fa_expires'],
        $_SESSION['tg_2fa_verified_uid']
    );
    redirect('/index.php');
}

if ($verified === $userId) {
    redirect('/index.php');
}

/* Telegram hesabı bağlı değilse doğrulamayı atlama. */
if ($targetChatId === '' || !preg_match('/^-?\d+$/', $targetChatId)) {
    http_response_code(403);
    exit('Telegram hesabı bağlı değil. 2FA doğrulaması yapılamıyor. Hesap yöneticisine başvur.');
}

$err = '';
$msg = '';

$sendNewCode = function () use ($targetChatId, &$err): bool {
    $code = (string)random_int(1000, 9999);

    $result = rx_tg_send(
        $targetChatId,
        "🔐 <b>REXWE Giriş Doğrulama Kodu</b>\n\n"
        . "Kodun: <code>{$code}</code>\n"
        . "Bu kod 5 dakika geçerlidir."
    );

    if (empty($result['ok'])) {
        $err = 'Telegram mesajı gönderilemedi. Bot bağlantısını kontrol et.';
        return false;
    }

    $_SESSION['tg_2fa_code'] = $code;
    $_SESSION['tg_2fa_expires'] = time() + 300;
    $_SESSION['tg_2fa_attempts'] = 0;

    return true;
};

/* İlk girişte kod üret. */
if (
    empty($_SESSION['tg_2fa_code']) ||
    time() > (int)($_SESSION['tg_2fa_expires'] ?? 0)
) {
    if ($sendNewCode()) {
        $msg = 'Doğrulama kodu Telegram hesabına gönderildi.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = isset($_SESSION['csrf'])
        && hash_equals(
            (string)$_SESSION['csrf'],
            (string)($_POST['csrf'] ?? '')
        );

    if (!$csrfOk) {
        $err = 'Güvenlik doğrulaması başarısız.';
    } elseif (($_POST['action'] ?? '') === 'resend') {
        $lastSent = (int)($_SESSION['tg_2fa_last_sent'] ?? 0);

        if (time() - $lastSent < 30) {
            $err = 'Yeni kod göndermek için 30 saniye bekle.';
        } else {
            $_SESSION['tg_2fa_last_sent'] = time();

            if ($sendNewCode()) {
                $msg = 'Yeni doğrulama kodu gönderildi.';
            }
        }
    } else {
        $attempts = (int)($_SESSION['tg_2fa_attempts'] ?? 0);

        if ($attempts >= 5) {
            $err = 'Çok fazla hatalı deneme. Yeniden giriş yapman gerekiyor.';
            unset($_SESSION['tg_2fa_code'], $_SESSION['tg_2fa_expires']);
        } else {
            $inputCode = preg_replace('/\D+/', '', (string)($_POST['code'] ?? ''));
            $realCode = (string)($_SESSION['tg_2fa_code'] ?? '');
            $expires = (int)($_SESSION['tg_2fa_expires'] ?? 0);

            if ($realCode === '' || time() > $expires) {
                $err = 'Kodun süresi doldu. Yeni kod iste.';
                unset($_SESSION['tg_2fa_code'], $_SESSION['tg_2fa_expires']);
            } elseif (!hash_equals($realCode, $inputCode)) {
                $_SESSION['tg_2fa_attempts'] = $attempts + 1;
                $err = 'Doğrulama kodu hatalı.';
            } else {
                unset(
                    $_SESSION['tg_2fa_code'],
                    $_SESSION['tg_2fa_expires'],
                    $_SESSION['tg_2fa_attempts']
                );

                $_SESSION['tg_2fa_verified_uid'] = $userId;

                session_regenerate_id(true);

                log_event($userId, 'tg_2fa_verified', 'OK');
                redirect('/index.php');
            }
        }
    }
}
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Telegram 2FA - REXWE</title>
<link rel="stylesheet" href="/assets/css/app.css?v=5">
</head>
<body class="auth">
<div class="authbox">
    <h1>Telegram 2FA</h1>

    <p style="text-align:center;color:var(--muted);font-size:14px;">
        <?= $isPriv ? 'Yönetici' : '@' . h((string)($user['tg_username'] ?? '')) ?>
        Telegram hesabına gönderilen 4 haneli kodu gir.
    </p>

    <?php if ($msg): ?>
        <div class="set-ok"><?= h($msg) ?></div>
    <?php endif; ?>

    <?php if ($err): ?>
        <div class="set-err"><?= h($err) ?></div>
    <?php endif; ?>

    <form method="post" style="display:grid;gap:12px;">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input
            type="text"
            name="code"
            inputmode="numeric"
            maxlength="4"
            pattern="\d{4}"
            placeholder="1234"
            required
            autofocus
        >
        <button type="submit">Doğrula ve Giriş Yap</button>
    </form>

    <form method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="resend">
        <button type="submit">Yeni Kod Gönder</button>
    </form>

    <form method="post" action="/logout.php">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <button type="submit">Çıkış Yap</button>
    </form>
</div>
</body>
</html>
