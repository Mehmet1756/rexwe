<?php
declare(strict_types=1);
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/csrf.php';

$admin = require_admin();
$db    = db();
$msg   = '';
$err   = '';

// Süresi dolan dondurulmuş hesapları sayfa açılırken de temizle
$db->prepare("UPDATE users SET active = 1, frozen_until = 0, frozen_reason = '' WHERE active = 0 AND frozen_until > 0 AND frozen_until <= ?")
   ->execute([time()]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = isset($_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));
    if (!$csrfOk) {
        $err = 'Güvenlik doğrulaması başarısız (CSRF).';
    } else {
        $action   = (string)($_POST['action'] ?? '');
        $targetId = (int)($_POST['user_id'] ?? 0);

        if ($targetId <= 0) {
            $err = 'Geçersiz kullanıcı.';
        } else {
            $tSt = $db->prepare("SELECT id, username, role, is_owner, avatar FROM users WHERE id = ? LIMIT 1");
            $tSt->execute([$targetId]);
            $target = $tSt->fetch();

            if (!$target) {
                $err = 'Kullanıcı bulunamadı.';
            } elseif ($action === 'clear_logs') {
                $del = $db->prepare("DELETE FROM logs WHERE user_id = ?");
                $del->execute([$targetId]);
                $msg = "{$target['username']} kullanıcısına ait {$del->rowCount()} log kaydı temizlendi.";
            } elseif ((int)($target['is_owner'] ?? 0) === 1) {
                $err = 'Kurucu hesabı dondurulamaz veya silinemez.';
            } elseif (($target['role'] ?? '') === 'admin' && !is_owner_user($admin) && $action !== 'clear_logs') {
                $err = 'Alt yöneticiler başka bir yönetici üzerinde işlem yapamaz.';
            } elseif ($targetId === (int)$admin['id']) {
                $err = 'Kendi hesabınızı buradan donduramaz veya silemezsiniz.';
            } else {
                // 1) Süreli / Süresiz Dondurma
                if ($action === 'freeze') {
                    $hours  = max(0, min(8760, (int)($_POST['hours'] ?? 0)));
                    $reason = trim((string)($_POST['reason'] ?? ''));
                    if ($reason === '') {
                        $reason = $hours > 0 ? "{$hours} saatliğine donduruldu." : 'Yönetici tarafından donduruldu.';
                    }
                    $until = $hours > 0 ? (time() + ($hours * 3600)) : 0;

                    $db->prepare("UPDATE users SET active = 0, frozen_until = ?, frozen_reason = ? WHERE id = ?")
                       ->execute([$until, substr($reason, 0, 200), $targetId]);
                    $db->prepare("UPDATE tokens SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL")
                       ->execute([time(), $targetId]);

                    log_event((int)$admin['id'], 'user_frozen', "target={$target['username']} hours={$hours}");
                    $msg = $hours > 0
                        ? "{$target['username']} hesabı {$hours} saatliğine donduruldu (Açılış: " . date('d.m.Y H:i', $until) . ")."
                        : "{$target['username']} hesabı süresiz olarak donduruldu.";
                }

                // 2) Dondurmayı Kaldırma
                if ($action === 'unfreeze') {
                    $db->prepare("UPDATE users SET active = 1, frozen_until = 0, frozen_reason = '' WHERE id = ?")
                       ->execute([$targetId]);
                    log_event((int)$admin['id'], 'user_unfrozen', "target={$target['username']}");
                    $msg = "{$target['username']} hesabının dondurması kaldırıldı.";
                }

                // 3) Tek Tıkla Hesap Silme
                if ($action === 'delete') {
                    try {
                        $db->beginTransaction();
                        $db->prepare("DELETE FROM tokens WHERE user_id = ?")->execute([$targetId]);
                        $db->prepare("DELETE FROM user_devices WHERE user_id = ?")->execute([$targetId]);
                        $db->prepare("DELETE FROM usage WHERE user_id = ?")->execute([$targetId]);
                        $db->prepare("DELETE FROM logs WHERE user_id = ?")->execute([$targetId]);
                        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$targetId]);
                        $db->commit();

                        $av = (string)($target['avatar'] ?? '');
                        if ($av !== '' && str_starts_with($av, '/uploads/avatars/')) {
                            $fullAv = dirname(__DIR__) . '/uploads/avatars/' . basename($av);
                            if (is_file($fullAv)) @unlink($fullAv);
                        }

                        log_event((int)$admin['id'], 'user_deleted', "target={$target['username']}");
                        $msg = "{$target['username']} hesabı ve logları kalıcı olarak silindi.";
                    } catch (Throwable $e) {
                        if ($db->inTransaction()) $db->rollBack();
                        error_log('[admin/users delete] ' . $e->getMessage());
                        $err = 'Kullanıcı silinirken bir hata oluştu.';
                    }
                }
            }
        }
    }
}

// Seçili kullanıcının logları
$logUid  = (int)($_GET['logs'] ?? 0);
$logUser = null;
$userLogs = [];
if ($logUid > 0) {
    $luSt = $db->prepare("SELECT id, username, role FROM users WHERE id = ? LIMIT 1");
    $luSt->execute([$logUid]);
    $logUser = $luSt->fetch();
    if ($logUser) {
        $lSt = $db->prepare("SELECT id, event, detail, created_at FROM logs WHERE user_id = ? ORDER BY id DESC LIMIT 150");
        $lSt->execute([$logUid]);
        $userLogs = $lSt->fetchAll();
    }
}

$users = $db->query(
    "SELECT u.id, u.username, u.role, u.is_owner, u.active, u.frozen_until, u.frozen_reason, u.daily_limit, u.last_ip, u.created_at,
            (SELECT COUNT(*) FROM logs l WHERE l.user_id = u.id) AS log_count
     FROM users u
     ORDER BY u.is_owner DESC, LOWER(u.username) ASC, u.id ASC"
)->fetchAll();

page_header('Kullanıcılar & Loglar', $admin);
?>
<style>
  .u-badge-ok { display:inline-block; padding:3px 9px; border-radius:999px; font-size:11px; font-weight:600; background:rgba(52,211,153,0.14); color:#34d399; border:1px solid rgba(52,211,153,0.3); }
  .u-badge-frz { display:inline-block; padding:3px 9px; border-radius:999px; font-size:11px; font-weight:600; background:rgba(245,158,11,0.16); color:#fcd34d; border:1px solid rgba(245,158,11,0.35); }
  .u-actions { display:flex; flex-wrap:wrap; gap:6px; align-items:center; }
  .u-hr-in { width:64px; min-height:36px !important; padding:5px 8px !important; font-size:12px !important; }
  .u-rsn-in { width:120px; min-height:36px !important; padding:5px 8px !important; font-size:12px !important; }
  .u-btn-sm { display:inline-flex; align-items:center; justify-content:center; min-height:36px !important; padding:6px 11px !important; font-size:12px !important; font-weight:600; border-radius:8px; text-decoration:none; }
  .u-btn-log { background:rgba(56,189,248,0.14); color:#7dd3fc; border:1px solid rgba(56,189,248,0.32); }
  .u-btn-log:hover { background:#0284c7; color:#fff; }
  .u-btn-frz { background:rgba(245,158,11,0.18); color:#fcd34d; border:1px solid rgba(245,158,11,0.35); }
  .u-btn-frz:hover { background:#d97706; color:#fff; }
  .u-btn-del { background:rgba(225,29,72,0.16); color:#fda4af; border:1px solid rgba(225,29,72,0.35); }
  .u-btn-del:hover { background:var(--danger); color:#fff; }
  .u-btn-open { background:rgba(52,211,153,0.16); color:#6ee7b7; border:1px solid rgba(52,211,153,0.35); }
  .u-btn-open:hover { background:var(--accent-hover); color:#052e16; }
  .log-ev { font-family:ui-monospace,monospace; font-size:12px; color:#7dd3fc; font-weight:600; }
  .u-search-bar { display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin-bottom:14px; }
  .u-search-in { flex:1; min-width:220px; max-width:380px; }
  .u-search-meta { font-size:13px; color:var(--muted); }
</style>

<?php if ($msg): ?><div class="set-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="set-err"><?= h($err) ?></div><?php endif; ?>

<?php if ($logUser): ?>
<section class="panel" style="border-color:rgba(56,189,248,0.35);">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px;">
    <h2 style="margin:0;">
      <?= h((string)$logUser['username']) ?> — İşlem Logları (Son <?= count($userLogs) ?>)
    </h2>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <?php if (!empty($userLogs)): ?>
        <form method="post" style="margin:0;" onsubmit="return confirm('<?= h((string)$logUser['username']) ?> kullanıcısının tüm logları silinsin mi?');">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="clear_logs">
          <input type="hidden" name="user_id" value="<?= (int)$logUser['id'] ?>">
          <button type="submit" class="u-btn-sm u-btn-del">Loglarını Temizle</button>
        </form>
      <?php endif; ?>
      <a href="/admin/users.php" class="u-btn-sm u-btn-open">Kapat</a>
    </div>
  </div>
  <div class="tablewrap">
    <table>
      <thead>
        <tr>
          <th>Tarih</th>
          <th>Olay</th>
          <th>Detay</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($userLogs)): ?>
          <tr><td colspan="3" style="text-align:center;color:var(--muted);padding:18px;">Bu kullanıcıya ait kayıtlı log bulunmuyor.</td></tr>
        <?php else: ?>
          <?php foreach ($userLogs as $lg): ?>
            <tr>
              <td style="white-space:nowrap;font-size:12px;color:var(--muted);"><?= h((string)$lg['created_at']) ?></td>
              <td><span class="log-ev"><?= h((string)$lg['event']) ?></span></td>
              <td style="font-size:13px;word-break:break-word;"><?= h((string)($lg['detail'] ?: '—')) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<section class="panel">
  <h2>Kayıtlı Kullanıcılar (<?= count($users) ?>)</h2>
  <p style="margin-bottom:12px;">Her kullanıcının <strong>Loglar</strong> butonuna tıklayarak sadece o kişiye ait işlem geçmişini görebilirsin. Saat alanına <strong>0</strong> yazarsan hesap süresiz dondurulur.</p>

  <div class="u-search-bar">
    <input type="search" id="userSearch" class="u-search-in" placeholder="Kullanıcı ara (örn: b veya bk)..." autocomplete="off" aria-label="Kullanıcı adına göre ara">
    <span id="userSearchCount" class="u-search-meta"><?= count($users) ?> kullanıcı gösteriliyor</span>
  </div>

  <div class="tablewrap">
    <table>
      <thead>
        <tr>
          <th>ID</th>
          <th>Kullanıcı</th>
          <th>Rol</th>
          <th>Durum</th>
          <th>Son IP</th>
          <th>Loglar &amp; İşlemler</th>
        </tr>
      </thead>
      <tbody id="usersTbody">
        <?php foreach ($users as $u): ?>
          <?php
            $isOwner  = ((int)($u['is_owner'] ?? 0) === 1);
            $isSelf   = ((int)$u['id'] === (int)$admin['id']);
            $isActive = !empty($u['active']);
            $frzUntil = (int)($u['frozen_until'] ?? 0);
            $logCount = (int)($u['log_count'] ?? 0);
            $uLower   = strtolower((string)$u['username']);
          ?>
          <tr class="u-row" data-username="<?= h($uLower) ?>">
            <td>#<?= (int)$u['id'] ?></td>
            <td>
              <a href="/admin/user_detail.php?id=<?= (int)$u['id'] ?>" style="font-weight:600;color:var(--text);"><?= h((string)$u['username']) ?></a>
              <?php if ($isOwner): ?> <span class="u-badge-ok" style="margin-left:4px;">Kurucu</span><?php endif; ?>
            </td>
            <td><?= h((string)$u['role']) ?></td>
            <td>
              <?php if ($isActive): ?>
                <span class="u-badge-ok">Aktif</span>
              <?php else: ?>
                <span class="u-badge-frz">
                  <?= $frzUntil > time() ? 'Donduruldu (' . date('d.m H:i', $frzUntil) . ')' : 'Donduruldu (Süresiz)' ?>
                </span>
              <?php endif; ?>
            </td>
            <td style="font-family:ui-monospace,monospace;font-size:12px;color:var(--muted);"><?= h((string)($u['last_ip'] ?: '—')) ?></td>
            <td>
              <div class="u-actions">
                <a href="/admin/users.php?logs=<?= (int)$u['id'] ?>" class="u-btn-sm u-btn-log">Loglar (<?= $logCount ?>)</a>

                <?php if (!$isOwner && !$isSelf): ?>
                  <?php if ($isActive): ?>
                    <form method="post" class="u-actions" style="margin:0;">
                      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                      <input type="hidden" name="action" value="freeze">
                      <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                      <input type="number" name="hours" min="0" max="8760" value="24" class="u-hr-in" title="Kaç saat dondurulsun? (0 = süresiz)" placeholder="Saat">
                      <input type="text" name="reason" class="u-rsn-in" placeholder="Sebep">
                      <button type="submit" class="u-btn-sm u-btn-frz">Dondur</button>
                    </form>
                  <?php else: ?>
                    <form method="post" style="margin:0;">
                      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                      <input type="hidden" name="action" value="unfreeze">
                      <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                      <button type="submit" class="u-btn-sm u-btn-open">Aç</button>
                    </form>
                  <?php endif; ?>

                  <form method="post" style="margin:0;" onsubmit="return confirm('<?= h((string)$u['username']) ?> hesabı kalıcı olarak silinsin mi?');">
                    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                    <button type="submit" class="u-btn-sm u-btn-del">Sil</button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <tr id="noUserMatch" style="display:none;">
          <td colspan="6" style="text-align:center;color:var(--muted);padding:18px;">Bu harflerle başlayan kullanıcı bulunamadı.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>

<script>
(function () {
  var input = document.getElementById('userSearch');
  var countEl = document.getElementById('userSearchCount');
  var emptyRow = document.getElementById('noUserMatch');
  var rows = Array.prototype.slice.call(document.querySelectorAll('#usersTbody .u-row'));
  if (!input || !rows.length) return;

  input.addEventListener('input', function () {
    var q = input.value.trim().toLowerCase();
    var shown = 0;

    rows.forEach(function (tr) {
      var name = tr.getAttribute('data-username') || '';
      var match = (q === '') || name.startsWith(q);
      tr.style.display = match ? '' : 'none';
      if (match) shown++;
    });

    if (emptyRow) emptyRow.style.display = (shown === 0) ? '' : 'none';
    if (countEl) {
      countEl.textContent = q === ''
        ? shown + ' kullanıcı gösteriliyor'
        : '"' + input.value.trim() + '" ile başlayan ' + shown + ' kullanıcı bulundu';
    }
  });
})();
</script>
<?php page_footer(); ?>
