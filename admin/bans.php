<?php
declare(strict_types=1);
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/csrf.php';

$admin = require_admin();
$db = db();
// Mevcut adminin IP, cihaz ve parmak izi bilgisini her yüklemede doğrudan kaydet
if (!empty($admin['id'])) {
    $curIp = function_exists('get_client_ip') ? get_client_ip() : ($_SERVER['REMOTE_ADDR'] ?? '');
    $curFp = trim((string)($_COOKIE['rx_fp'] ?? ''));
    $curUa = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    $curDev = function_exists('rx_detect_device') ? rx_detect_device($curUa) : 'Bilinmeyen Cihaz';
    $db->prepare("UPDATE users SET last_ip=?, last_device=?, last_fp=? WHERE id=?")
       ->execute([$curIp, $curDev, $curFp, (int)$admin['id']]);
}
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = isset($_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));
    if (!$csrfOk) {
        $err = 'CSRF doğrulaması başarısız.';
    } else {
        $action = (string)($_POST['action'] ?? '');

        // 1) Kullanıcıyı IP + Parmak İzi ile banla ve aynı IP/FP kullanan diğer hesapları dondur
        if ($action === 'ban_user') {
            $uid = (int)($_POST['user_id'] ?? 0);
            $reason = trim((string)($_POST['reason'] ?? 'Kural ihlali'));
            $st = $db->prepare("SELECT * FROM users WHERE id=? LIMIT 1");
            $st->execute([$uid]);
            $target = $st->fetch();

            if (!$target) {
                $err = 'Kullanıcı bulunamadı.';
            } elseif (!empty($target['is_owner']) || strtolower((string)$target['username']) === 'rexwe7') {
                $err = 'Kurucu admin banlanamaz.';
            } else {
                $ip = (string)($target['last_ip'] ?? '');
                $fp = (string)($target['last_fp'] ?? '');
                $frozenCount = 0;

                if ($ip !== '') {
                    $db->prepare("INSERT OR IGNORE INTO banned_identifiers (type, value, reason, banned_by) VALUES ('ip', ?, ?, ?)")
                       ->execute([$ip, $reason, $admin['id']]);
                    $up = $db->prepare("UPDATE users SET active=0, frozen_reason=? WHERE last_ip=? AND LOWER(username)!='rexwe7'");
                    $up->execute(['Yasaklı IP eşleşmesi: ' . $reason, $ip]);
                    $frozenCount += $up->rowCount();
                }

                if ($fp !== '') {
                    $db->prepare("INSERT OR IGNORE INTO banned_identifiers (type, value, reason, banned_by) VALUES ('fp', ?, ?, ?)")
                       ->execute([$fp, $reason, $admin['id']]);
                    $up = $db->prepare("UPDATE users SET active=0, frozen_reason=? WHERE last_fp=? AND LOWER(username)!='rexwe7'");
                    $up->execute(['Yasaklı cihaz eşleşmesi: ' . $reason, $fp]);
                    $frozenCount += $up->rowCount();
                }

                $db->prepare("UPDATE users SET active=0, frozen_reason=? WHERE id=?")->execute([$reason, $uid]);
                log_event((int)$admin['id'], 'user_banned', $target['username'] . " (IP:$ip, FP:$fp)");
                $msg = $target['username'] . " banlandı (IP/Cihaz kara listeye alındı, eşleşen hesaplar donduruldu).";
            }
        }

        // 2) Hesabı tek tıkla dondur / aktif et
        if ($action === 'toggle_active') {
            $uid = (int)($_POST['user_id'] ?? 0);
            $st = $db->prepare("SELECT username, active, is_owner FROM users WHERE id=? LIMIT 1");
            $st->execute([$uid]);
            $t = $st->fetch();
            if ($t && empty($t['is_owner']) && strtolower((string)$t['username']) !== 'rexwe7') {
                $newActive = empty($t['active']) ? 1 : 0;
                $db->prepare("UPDATE users SET active=?, frozen_reason=? WHERE id=?")
                   ->execute([$newActive, $newActive ? '' : 'Admin tarafından donduruldu.', $uid]);
                $msg = $t['username'] . ' hesabı ' . ($newActive ? 'AÇILDI.' : 'DONDURULDU.');
            }
        }

        // 3) Kara listeden IP/Parmak izi kaldır
        if ($action === 'unban_id') {
            $bid = (int)($_POST['ban_id'] ?? 0);
            $db->prepare("DELETE FROM banned_identifiers WHERE id=?")->execute([$bid]);
            $msg = 'Engel kara listeden kaldırıldı.';
        }
    }
}

$users = $db->query("SELECT id, username, role, active, last_ip, last_device, last_fp, frozen_reason FROM users ORDER BY id DESC")->fetchAll();
$bans = $db->query("SELECT * FROM banned_identifiers ORDER BY id DESC")->fetchAll();

page_header('Ban & Cihaz Yönetimi', $admin);
?>
<?php if ($msg): ?><div class="set-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="set-err"><?= h($err) ?></div><?php endif; ?>

<section class="panel">
  <h2>Kullanıcı Cihazları, IP & Ban İşlemleri</h2>
  <div class="tablewrap">
    <table>
      <thead>
        <tr>
          <th>Kullanıcı</th>
          <th>Durum</th>
          <th>Son IP</th>
          <th>Cihaz / Tarayıcı</th>
          <th>Parmak İzi</th>
          <th>İşlem</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td><strong><?= h($u['username']) ?></strong></td>
            <td>
              <span style="color:<?= !empty($u['active']) ? 'var(--accent)' : '#fb7185' ?>;font-weight:600;">
                <?= !empty($u['active']) ? 'Aktif' : 'Donduruldu' ?>
              </span>
            </td>
            <td style="font-family:ui-monospace,monospace;font-size:12px;"><?= h($u['last_ip'] ?: '—') ?></td>
            <td style="font-size:12px;color:var(--muted);"><?= h($u['last_device'] ?: '—') ?></td>
            <td style="font-family:ui-monospace,monospace;font-size:12px;color:var(--muted);"><?= h($u['last_fp'] ?: '—') ?></td>
            <td style="white-space:nowrap;">
              <?php if (strtolower((string)$u['username']) !== 'rexwe7'): ?>
                <form method="post" style="display:inline;margin:0;">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="toggle_active">
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <button type="submit" style="padding:5px 9px;font-size:11px;margin-right:4px;">
                    <?= !empty($u['active']) ? 'Dondur' : 'Aç' ?>
                  </button>
                </form>
                <form method="post" style="display:inline;margin:0;" onsubmit="return confirm('Bu kullanıcının IP ve cihaz parmak izi banlanıp eşleşen tüm hesaplar dondurulsun mu?');">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="ban_user">
                  <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                  <input type="hidden" name="reason" value="Admin banı">
                  <button type="submit" style="padding:5px 9px;font-size:11px;background:rgba(251,113,133,.18);color:#fb7185;border:1px solid rgba(251,113,133,.35);">
                    Banla
                  </button>
                </form>
              <?php else: ?>
                <span style="font-size:11px;color:var(--muted);">Kurucu</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="panel">
  <h2>Kara Liste (Engellenen IP & Parmak İzleri)</h2>
  <div class="tablewrap">
    <table>
      <thead><tr><th>Tür</th><th>Değer</th><th>Sebep</th><th>Tarih</th><th>İşlem</th></tr></thead>
      <tbody>
        <?php if (empty($bans)): ?>
          <tr><td colspan="5" style="text-align:center;color:var(--muted);padding:18px;">Kara listede kayıt yok.</td></tr>
        <?php else: ?>
          <?php foreach ($bans as $b): ?>
            <tr>
              <td><strong style="text-transform:uppercase;color:#fb7185;"><?= h($b['type']) ?></strong></td>
              <td style="font-family:ui-monospace,monospace;font-size:12px;"><?= h($b['value']) ?></td>
              <td style="color:var(--muted);font-size:12px;"><?= h($b['reason']) ?></td>
              <td style="color:var(--muted);font-size:12px;"><?= h($b['created_at']) ?></td>
              <td>
                <form method="post" style="margin:0;">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="unban_id">
                  <input type="hidden" name="ban_id" value="<?= (int)$b['id'] ?>">
                  <button type="submit" style="padding:5px 9px;font-size:11px;">Engeli Kaldır</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php page_footer(); ?>
