<?php
declare(strict_types=1);
require_once __DIR__ . '/core/functions.php';
require_once __DIR__ . '/core/csrf.php';
require_once __DIR__ . '/core/telegram.php';

$user   = require_login();
$db     = db();
$uid    = (int)$user['id'];
$isPriv = (($user['role'] ?? '') === 'admin') || is_owner_user($user);
$isOwner = is_owner_user($user);
$msg    = '';
$err    = '';

function rx_process_avatar(string $tmpPath, string $mime, int $userId, string $uploadDir): ?string {
    $rand = bin2hex(random_bytes(8));
    if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);

    if (function_exists('imagecreatetruecolor')) {
        $src = match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($tmpPath) : false,
            'image/png'  => function_exists('imagecreatefrompng') ? @imagecreatefrompng($tmpPath) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpPath) : false,
            'image/gif'  => function_exists('imagecreatefromgif') ? @imagecreatefromgif($tmpPath) : false,
            default      => false,
        };
        if ($src !== false) {
            $origW = imagesx($src);
            $origH = imagesy($src);
            if ($origW < 1 || $origH < 1 || $origW > 6000 || $origH > 6000) {
                imagedestroy($src);
                return null;
            }
            $maxDim = 256;
            $scale  = min(1.0, $maxDim / max($origW, $origH));
            $newW   = max(1, (int)round($origW * $scale));
            $newH   = max(1, (int)round($origH * $scale));
            $dst    = imagecreatetruecolor($newW, $newH);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
            imagedestroy($src);
            if (function_exists('imagewebp')) {
                $filename = "u{$userId}_{$rand}.webp";
                $saved = @imagewebp($dst, $uploadDir . '/' . $filename, 82);
            } else {
                $filename = "u{$userId}_{$rand}.jpg";
                $saved = @imagejpeg($dst, $uploadDir . '/' . $filename, 85);
            }
            imagedestroy($dst);
            return $saved ? $filename : null;
        }
    }

    $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($extMap[$mime])) return null;
    $filename = "u{$userId}_{$rand}." . $extMap[$mime];
    return move_uploaded_file($tmpPath, $uploadDir . '/' . $filename) ? $filename : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!(isset($_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? '')))) {
        $err = 'Güvenlik doğrulaması başarısız (CSRF).';
    } else {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'upload_avatar') {
            if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
                $err = 'Lütfen geçerli bir fotoğraf seç.';
            } else {
                $file = $_FILES['avatar'];
                if ($file['size'] > 2 * 1024 * 1024) {
                    $err = 'Dosya boyutu en fazla 2 MB olabilir.';
                } else {
                    $finfo = new finfo(FILEINFO_MIME_TYPE);
                    $mime  = (string)$finfo->file($file['tmp_name']);
                    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) || @getimagesize($file['tmp_name']) === false) {
                        $err = 'Sadece geçerli JPG, PNG, WEBP veya GIF görselleri yükleyebilirsin.';
                    } else {
                        $uploadDir = __DIR__ . '/uploads/avatars';
                        $filename  = rx_process_avatar($file['tmp_name'], $mime, $uid, $uploadDir);
                        if ($filename !== null) {
                            $oldAvatar  = (string)($user['avatar'] ?? '');
                            $avatarPath = '/uploads/avatars/' . $filename;
                            $db->prepare("UPDATE users SET avatar = ? WHERE id = ?")->execute([$avatarPath, $uid]);
                            $user['avatar'] = $avatarPath;
                            if ($oldAvatar !== '' && str_starts_with($oldAvatar, '/uploads/avatars/')) {
                                $oldFile = $uploadDir . '/' . basename($oldAvatar);
                                if (is_file($oldFile) && basename($oldAvatar) !== $filename) @unlink($oldFile);
                            }
                            log_event($uid, 'avatar_updated', $filename);
                            $msg = 'Profil fotoğrafın optimize edilip güncellendi.';
                        } else {
                            $err = 'Fotoğraf işlenemedi.';
                        }
                    }
                }
            }
        }

        if ($action === 'change_password') {
            $current    = (string)($_POST['current_password'] ?? '');
            $newPw      = (string)($_POST['new_password'] ?? '');
            $confirm    = (string)($_POST['confirm_password'] ?? '');
            $hashCol    = isset($user['password_hash']) ? 'password_hash' : 'password';
            $storedHash = (string)($user[$hashCol] ?? '');

            if ($current === '' || $newPw === '' || $confirm === '') {
                $err = 'Tüm şifre alanlarını doldur.';
            } elseif (!password_verify($current, $storedHash)) {
                $err = 'Mevcut parolan hatalı.';
            } elseif (strlen($newPw) < 12) {
                $err = 'Yeni parola en az 12 karakter olmalı.';
            } elseif ($newPw !== $confirm) {
                $err = 'Yeni parolalar birbiriyle eşleşmiyor.';
            } else {
                $db->prepare("UPDATE users SET {$hashCol} = ? WHERE id = ?")->execute([password_hash($newPw, PASSWORD_DEFAULT), $uid]);
                $curTokenId = (int)($_SESSION['token_id'] ?? 0);
                $db->prepare("UPDATE tokens SET revoked_at = ? WHERE user_id = ? AND id != ? AND revoked_at IS NULL")->execute([time(), $uid, $curTokenId]);
                session_regenerate_id(true);
                log_event($uid, 'password_changed', 'profile_and_other_sessions_revoked');
                $msg = 'Parolan güncellendi ve diğer cihazlardaki oturumların kapatıldı.';
            }
        }

        // Global Admin 2FA ayarını yalnızca kurucu değiştirebilir.
        if ($action === 'toggle_admin_tg_2fa') {
            if (!$isOwner) {
                $err = 'Global Admin 2FA ayarını yalnızca kurucu değiştirebilir.';
            } else {
                $want = ((int)($_POST['enable'] ?? 0) === 1) ? '1' : '0';
                rx_setting_set('tg_2fa_enabled', $want);

                if ($want === '0') {
                    rx_setting_set('tg_2fa_code', '');
                    rx_setting_set('tg_2fa_expires', '0');
                }

                $msg = $want === '1'
                    ? 'Admin Telegram 2FA AÇILDI.'
                    : 'Admin Telegram 2FA KAPATILDI.';
            }
        }

        // Telegram hesabini tek kullanimlik kodla baglama
        if ($action === 'generate_tg_link' && !$isPriv) {
            try {
                $db->exec("CREATE TABLE IF NOT EXISTS tg_link_challenges (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    user_id INTEGER NOT NULL,
                    code_hash TEXT NOT NULL UNIQUE,
                    expires_at INTEGER NOT NULL,
                    attempts INTEGER NOT NULL DEFAULT 0,
                    created_at INTEGER NOT NULL,
                    consumed_at INTEGER DEFAULT NULL
                )");

                $now = time();
                $code = bin2hex(random_bytes(24));

                $db->prepare("UPDATE tg_link_challenges
                    SET consumed_at = ?
                    WHERE user_id = ? AND consumed_at IS NULL")
                    ->execute([$now, $uid]);

                $db->prepare("INSERT INTO tg_link_challenges
                    (user_id, code_hash, expires_at, attempts, created_at)
                    VALUES (?, ?, ?, 0, ?)")
                    ->execute([$uid, hash('sha256', $code), $now + 600, $now]);

                $_SESSION['rx_tg_link_url'] =
                    'https://t.me/RexweSystembot?start=' . $code;
                $_SESSION['rx_tg_link_expires'] = $now + 600;

                $msg = 'Telegram bağlantısı oluşturuldu. 10 dakika içinde Telegram bağlantısını aç.';
            } catch (Throwable $e) {
                error_log('[REXWE Telegram link] ' . $e->getMessage());
                $err = 'Telegram bağlantısı oluşturulamadı.';
            }
        }

        // Normal kullanıcı Telegram 2FA aç/kapat
        if ($action === 'toggle_tg_2fa' && !$isPriv) {
            $want = ((int)($_POST['enable'] ?? 0) === 1) ? 1 : 0;
            if ($want === 1 && empty($user['tg_chat_id'])) {
                $err = '2FA açmak için önce Telegram hesabını güvenli bağlantı ile bağlamalısın.';
            } else {
                $db->prepare("UPDATE users SET tg_2fa_enabled = ? WHERE id = ?")->execute([$want, $uid]);
                $user['tg_2fa_enabled'] = $want;
                $msg = $want === 1 ? 'Telegram 2FA hesabın için AÇILDI.' : 'Telegram 2FA hesabın için KAPATILDI.';
            }
        }

        if ($action === 'revoke_session') {
            $tokId      = (int)($_POST['token_id'] ?? 0);
            $curTokenId = (int)($_SESSION['token_id'] ?? 0);
            if ($tokId > 0 && $tokId !== $curTokenId) {
                $upd = $db->prepare("UPDATE tokens SET revoked_at = ? WHERE id = ? AND user_id = ? AND revoked_at IS NULL");
                $upd->execute([time(), $tokId, $uid]);
                $msg = $upd->rowCount() > 0 ? 'Seçilen oturum kapatıldı.' : 'Oturum zaten kapalı.';
            } else {
                $err = 'Mevcut oturumunuzu buradan kapatamazsınız.';
            }
        }

        if ($action === 'revoke_all_other') {
            $curTokenId = (int)($_SESSION['token_id'] ?? 0);
            $upd = $db->prepare("UPDATE tokens SET revoked_at = ? WHERE user_id = ? AND id != ? AND revoked_at IS NULL");
            $upd->execute([time(), $uid, $curTokenId]);
            $count = $upd->rowCount();
            $msg = $count > 0 ? "Diğer {$count} aktif oturum kapatıldı." : 'Kapatılacak başka aktif oturum yok.';
        }
    }
}

$curTokenId = (int)($_SESSION['token_id'] ?? 0);
$tokSt = $db->prepare("SELECT id, created_at, refresh_expires_at FROM tokens WHERE user_id = ? AND revoked_at IS NULL AND refresh_expires_at > ? ORDER BY id DESC LIMIT 30");
$tokSt->execute([$uid, time()]);
$sessions = $tokSt->fetchAll();

$avatarUrl  = !empty($user['avatar']) ? (string)$user['avatar'] : '';
$initial    = strtoupper(substr((string)$user['username'], 0, 1));
$admin2faOn = rx_setting_get('tg_2fa_enabled', '0') === '1';
$tgName     = (string)($user['tg_username'] ?? '');
$tgLinked   = !empty($user['tg_chat_id']);
$tg2faOn    = !empty($user['tg_2fa_enabled']);

$tgLinkUrl = (string)($_SESSION['rx_tg_link_url'] ?? '');
$tgLinkExp = (int)($_SESSION['rx_tg_link_expires'] ?? 0);

if ($tgLinkExp <= time()) {
    $tgLinkUrl = '';
    unset($_SESSION['rx_tg_link_url'], $_SESSION['rx_tg_link_expires']);
}

page_header('Profil & Ayarlar', $user);
?>
<style>
  .profile-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(290px, 1fr)); gap: 18px; }
  .avatar-box { display: flex; align-items: center; gap: 18px; margin-bottom: 18px; }
  .avatar-preview { width: 82px; height: 82px; border-radius: 18px; object-fit: cover; border: 2px solid var(--border); background: var(--bg); display: grid; place-items: center; font-size: 30px; font-weight: 700; color: var(--accent); flex-shrink: 0; }
  .field-stack { display: grid; gap: 12px; }
  .field-stack label { display: block; font-size: 13px; color: var(--muted); margin-bottom: 5px; }
  .field-stack input { width: 100%; }
  .badge-now { display: inline-block; padding: 3px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; background: var(--accent-soft); color: var(--accent); border: 1px solid rgba(52,211,153,0.3); }
  .btn-danger-sm { min-height: 36px; padding: 6px 12px; font-size: 12px; background: rgba(225,29,72,0.16); color: #fda4af; border: 1px solid rgba(225,29,72,0.35); border-radius: 8px; }
</style>

<?php if ($msg): ?><div class="set-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="set-err"><?= h($err) ?></div><?php endif; ?>

<div class="profile-grid">
  <section class="panel">
    <h2>Profil Fotoğrafı</h2>
    <div class="avatar-box">
      <?php if ($avatarUrl): ?>
        <img class="avatar-preview" src="<?= h($avatarUrl) ?>" alt="Profil fotoğrafı">
      <?php else: ?>
        <div class="avatar-preview"><?= h($initial) ?></div>
      <?php endif; ?>
      <div>
        <strong style="display:block;font-size:17px;"><?= h($user['username']) ?></strong>
        <span style="font-size:13px;color:var(--muted);">Rol: <?= h($user['role']) ?></span>
      </div>
    </div>
    <form method="post" enctype="multipart/form-data" class="field-stack">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="upload_avatar">
      <div>
        <label for="avatar">Yeni fotoğraf seç (JPG, PNG, WEBP — maks 2 MB)</label>
        <input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" required>
      </div>
      <button type="submit">Fotoğrafı Kaydet</button>
    </form>
  </section>

  <section class="panel">
    <h2>Parola Değiştir</h2>
    <form method="post" class="field-stack">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="change_password">
      <div>
        <label for="current_password">Mevcut parola</label>
        <input type="password" id="current_password" name="current_password" required>
      </div>
      <div>
        <label for="new_password">Yeni parola (en az 12 karakter)</label>
        <input type="password" id="new_password" name="new_password" minlength="12" required>
      </div>
      <div>
        <label for="confirm_password">Yeni parola (tekrar)</label>
        <input type="password" id="confirm_password" name="confirm_password" minlength="12" required>
      </div>
      <button type="submit">Parolayı Güncelle</button>
    </form>
  </section>
</div>

<section class="panel" style="margin-top:18px;border-color:rgba(52,211,153,0.3);">
  <h2>Telegram 2FA (İki Aşamalı Doğrulama)</h2>
  <?php if ($isPriv): ?>
    <p style="margin-bottom:14px;">
      Admin 2FA:
      <strong style="color:<?= $admin2faOn ? 'var(--accent)' : 'var(--muted)' ?>;"><?= $admin2faOn ? 'AÇIK' : 'KAPALI' ?></strong>
    </p>

    <?php if ($isOwner): ?>
      <form method="post" style="margin:0;">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="toggle_admin_tg_2fa">
        <input type="hidden" name="enable" value="<?= $admin2faOn ? '0' : '1' ?>">
        <button type="submit" style="background:<?= $admin2faOn ? 'rgba(225,29,72,0.18)' : 'var(--accent)' ?>;color:<?= $admin2faOn ? '#fda4af' : '#052e16' ?>;border:<?= $admin2faOn ? '1px solid rgba(225,29,72,0.35)' : '0' ?>;">
          <?= $admin2faOn ? '2FA Kapat' : '2FA Aç' ?>
        </button>
      </form>
    <?php else: ?>
      <p style="font-size:13px;color:var(--muted);">
        Global 2FA ayarını yalnızca kurucu değiştirebilir.
      </p>
    <?php endif; ?>
  <?php else: ?>
    <p style="margin-bottom:12px;">
      Durum:
      <?php if ($tgLinked): ?>
        <strong style="color:var(--accent);">Bağlı (@<?= h($tgName) ?>)</strong>
      <?php else: ?>
        <strong style="color:var(--muted);">Bağlı değil</strong>
      <?php endif; ?>
      • 2FA:
      <strong style="color:<?= $tg2faOn ? 'var(--accent)' : 'var(--muted)' ?>;"><?= $tg2faOn ? 'AÇIK' : 'KAPALI' ?></strong>
    </p>

    <?php if (!$tgLinked): ?>
      <form method="post" style="margin:0 0 12px;">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="generate_tg_link">
        <button type="submit">Telegram hesabını bağla</button>
      </form>

      <?php if ($tgLinkUrl !== ''): ?>
        <p style="font-size:13px;color:var(--muted);">
          Bağlantı 10 dakika geçerlidir ve tek kullanımlıktır.
        </p>
        <a href="<?= h($tgLinkUrl) ?>" target="_blank" rel="noopener">
          Telegram bağlantısını aç
        </a>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($tgLinked): ?>
      <form method="post" style="margin:0;">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="toggle_tg_2fa">
        <input type="hidden" name="enable" value="<?= $tg2faOn ? '0' : '1' ?>">
        <button type="submit" style="background:<?= $tg2faOn ? 'rgba(225,29,72,0.18)' : 'var(--accent)' ?>;color:<?= $tg2faOn ? '#fda4af' : '#052e16' ?>;border:<?= $tg2faOn ? '1px solid rgba(225,29,72,0.35)' : '0' ?>;">
          <?= $tg2faOn ? '2FA Kapat' : '2FA Aç' ?>
        </button>
      </form>
    <?php else: ?>
      <span style="font-size:13px;color:var(--muted);">2FA açabilmek için önce Telegram hesabını bağlamalısın.</span>
    <?php endif; ?>
  <?php endif; ?>
</section>

<section class="panel" style="margin-top:18px;">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
    <h2 style="margin:0;">Aktif Oturumlar (<?= count($sessions) ?>)</h2>
    <?php if (count($sessions) > 1): ?>
      <form method="post" style="margin:0;">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="revoke_all_other">
        <button type="submit" class="btn-danger-sm">Diğer Tüm Oturumları Kapat</button>
      </form>
    <?php endif; ?>
  </div>
  <div class="tablewrap">
    <table>
      <thead><tr><th>Oturum ID</th><th>Oluşturulma</th><th>Son Geçerlilik</th><th>Durum / İşlem</th></tr></thead>
      <tbody>
        <?php foreach ($sessions as $s): ?>
          <?php $isCurrent = ((int)$s['id'] === $curTokenId); ?>
          <tr>
            <td style="font-family:ui-monospace,monospace;">#<?= (int)$s['id'] ?></td>
            <td><?= h((string)$s['created_at']) ?></td>
            <td style="color:var(--muted);font-size:13px;"><?= date('d.m.Y H:i', (int)$s['refresh_expires_at']) ?></td>
            <td>
              <?php if ($isCurrent): ?>
                <span class="badge-now">Bu Cihaz (Aktif)</span>
              <?php else: ?>
                <form method="post" style="margin:0;">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="revoke_session">
                  <input type="hidden" name="token_id" value="<?= (int)$s['id'] ?>">
                  <button type="submit" class="btn-danger-sm">Oturumu Kapat</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php page_footer(); ?>
