<?php
declare(strict_types=1);
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/csrf.php';

$admin = require_admin();
$isOwner = is_owner_user($admin);
$msg = '';
$err = '';

$allPerms = [
    'users_view'      => 'Kullanıcıları & Detayları Görme',
    'logs_view'       => 'İşlem Kayıtlarını Görme',
    'quota_manage'    => 'Hak & VIP Tanımlama',
    'promo_manage'    => 'Promosyon Kodu Oluşturma',
    'settings_manage' => 'Sistem Ayarlarını Değiştirme',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = isset($_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));
    if (!$csrfOk) {
        $err = 'CSRF doğrulaması başarısız.';
    } else {
        $targetId = (int)($_POST['user_id'] ?? 0);
        $st = db()->prepare("SELECT * FROM users WHERE id=? LIMIT 1");
        $st->execute([$targetId]);
        $target = $st->fetch();

        if (!$target) {
            $err = 'Kullanıcı bulunamadı.';
        } else {
            $action = (string)($_POST['action'] ?? '');

            // 1) Adminlik & Alt Yetki Güncelleme (Sadece rexwe7 yapabilir)
            if ($action === 'update_perms') {
                if (!$isOwner) {
                    $err = 'Sadece kurucu admin (rexwe7) yetki dağıtabilir.';
                } elseif (is_owner_user($target)) {
                    $err = 'Kurucu admin yetkileri değiştirilemez.';
                } else {
                    $role = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
                    $permsArr = isset($_POST['perms']) && is_array($_POST['perms']) ? $_POST['perms'] : [];
                    $cleanPerms = array_values(array_intersect($permsArr, array_keys($allPerms)));
                    $permStr = $role === 'admin' ? implode(',', $cleanPerms) : '';

                    $up = db()->prepare("UPDATE users SET role=?, permissions=? WHERE id=?");
                    $up->execute([$role, $permStr, $targetId]);
                    log_event((int)$admin['id'], 'perms_updated', $target['username'] . ' => ' . $role . ' [' . $permStr . ']');
                    $msg = $target['username'] . ' yetkileri güncellendi.';
                }
            }

            // 2) VIP ve Ek Hak Tanımlama
            if ($action === 'update_vip') {
                if (!has_perm($admin, 'quota_manage')) {
                    $err = 'Hak/VIP tanımlama yetkiniz yok.';
                } else {
                    $addQuota = (int)($_POST['add_quota'] ?? 0);
                    $vipMode = (string)($_POST['vip_mode'] ?? 'keep');
                    $newVip = (int)($target['vip_until'] ?? 0);

                    if ($vipMode === '1h') $newVip = max(time(), $newVip > 0 ? $newVip : time()) + 3600;
                    elseif ($vipMode === '24h') $newVip = max(time(), $newVip > 0 ? $newVip : time()) + 86400;
                    elseif ($vipMode === '7d') $newVip = max(time(), $newVip > 0 ? $newVip : time()) + 604800;
                    elseif ($vipMode === 'unlimited') $newVip = -1;
                    elseif ($vipMode === 'clear') $newVip = 0;

                    $up = db()->prepare("UPDATE users SET bonus_quota = COALESCE(bonus_quota,0) + ?, vip_until=? WHERE id=?");
                    $up->execute([$addQuota, $newVip, $targetId]);
                    log_event((int)$admin['id'], 'vip_quota_updated', $target['username'] . " +{$addQuota} hak, vip:{$vipMode}");
                    $msg = $target['username'] . ' için VIP/hak güncellendi.';
                }
            }
        }
    }
}

$users = db()->query("SELECT * FROM users ORDER BY is_owner DESC, role='admin' DESC, id ASC")->fetchAll();
page_header('Yetki & VIP Yönetimi', $admin);
?>
<style>
  .r-toolbar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;margin-bottom:14px}
  .r-search{flex:1;min-width:220px;max-width:360px}
  .r-count{font-size:12px;color:var(--muted);background:var(--bg);border:1px solid var(--border);padding:6px 12px;border-radius:999px}
  .r-acc{background:var(--bg);border:1px solid var(--border);border-radius:12px;margin-bottom:8px;overflow:hidden;transition:border-color .15s}
  .r-acc[open]{border-color:rgba(52,211,153,.4)}
  .r-summary{list-style:none;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:12px 14px;cursor:pointer;user-select:none}
  .r-summary::-webkit-details-marker{display:none}
  .r-summary:hover{background:rgba(255,255,255,.02)}
  .r-left{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
  .r-arrow{font-size:11px;color:var(--muted);transition:transform .15s;display:inline-block;width:14px}
  .r-acc[open] .r-arrow{transform:rotate(90deg);color:var(--accent)}
  .r-body{padding:14px;border-top:1px solid var(--border);background:var(--surface)}
  .r-perms{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:8px;margin:10px 0}
  .r-perm{display:flex;align-items:center;gap:8px;font-size:13px;color:var(--muted);background:var(--bg);padding:8px 10px;border-radius:8px;border:1px solid var(--border)}
  .r-perm input{width:auto}
  .r-row{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
  .r-badge{padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;background:var(--accent-soft);color:var(--accent)}
  .r-vip{padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700;background:rgba(251,191,36,.15);color:#fbbf24}
  .r-empty{text-align:center;color:var(--muted);padding:20px;font-size:13px;display:none}
</style>

<?php if ($msg): ?><div class="set-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="set-err"><?= h($err) ?></div><?php endif; ?>

<section class="panel">
  <div class="r-toolbar">
    <h2 style="margin:0;">Kullanıcı Yetkileri, Ek Hak & VIP</h2>
    <span class="r-count" id="rCount"><?= count($users) ?> kullanıcı</span>
  </div>
  <input
    type="search"
    id="rSearch"
    class="r-search"
    placeholder="Kullanıcı adı veya rol ara..."
    autocomplete="off"
    style="width:100%;max-width:none;margin-bottom:14px;"
  >

  <div id="rList">
    <?php foreach ($users as $u):
      $uPerms = array_filter(array_map('trim', explode(',', (string)($u['permissions'] ?? ''))));
      $vipUntil = (int)($u['vip_until'] ?? 0);
      $vipText = $vipUntil === -1 ? 'Sınırsız VIP' : ($vipUntil > time() ? 'VIP: ' . date('d.m H:i', $vipUntil) : 'Standart');
      $roleText = is_owner_user($u) ? 'KURUCU' : strtoupper((string)$u['role']);
      $searchKey = strtolower((string)$u['username'] . ' ' . $roleText . ' ' . $vipText);
    ?>
    <details class="r-acc" data-search="<?= h($searchKey) ?>">
      <summary class="r-summary">
        <div class="r-left">
          <span class="r-arrow">▶</span>
          <strong style="font-size:15px;"><?= h($u['username']) ?></strong>
          <span class="r-badge"><?= h($roleText) ?></span>
          <span class="r-vip"><?= h($vipText) ?></span>
        </div>
        <span style="font-size:12px;color:var(--muted);">Ek Hak: <strong><?= (int)($u['bonus_quota'] ?? 0) ?></strong></span>
      </summary>

      <div class="r-body">
        <?php if ($isOwner && !is_owner_user($u)): ?>
        <form method="post" style="margin-bottom:12px;padding-bottom:12px;border-bottom:1px solid var(--border);">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="update_perms">
          <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
          <div class="r-row">
            <label style="font-size:13px;color:var(--muted);">Rol:</label>
            <select name="role" style="width:auto;padding:7px 10px;">
              <option value="user" <?= $u['role'] === 'user' ? 'selected' : '' ?>>Normal Kullanıcı</option>
              <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Alt-Admin</option>
            </select>
            <button type="submit" style="padding:7px 14px;font-size:13px;">Yetkileri Kaydet</button>
          </div>
          <div class="r-perms">
            <?php foreach ($allPerms as $pKey => $pLabel): ?>
              <label class="r-perm">
                <input type="checkbox" name="perms[]" value="<?= h($pKey) ?>" <?= in_array($pKey, $uPerms, true) ? 'checked' : '' ?>>
                <span><?= h($pLabel) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </form>
        <?php endif; ?>

        <form method="post" class="r-row">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="update_vip">
          <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
          <input type="number" name="add_quota" value="0" placeholder="+Hak" style="width:100px;padding:7px 10px;">
          <select name="vip_mode" style="width:auto;padding:7px 10px;">
            <option value="keep">VIP Değiştirme</option>
            <option value="1h">+1 Saat VIP</option>
            <option value="24h">+24 Saat VIP</option>
            <option value="7d">+7 Gün VIP</option>
            <option value="unlimited">Sınırsız VIP</option>
            <option value="clear">VIP Kaldır</option>
          </select>
          <button type="submit" style="padding:7px 14px;font-size:13px;">Hak / VIP Uygula</button>
        </form>
      </div>
    </details>
    <?php endforeach; ?>
  </div>
  <div class="r-empty" id="rEmpty">Aramaya uygun kullanıcı bulunamadı.</div>
</section>

<script>
(function () {
  const input = document.getElementById('rSearch');
  const items = Array.from(document.querySelectorAll('#rList .r-acc'));
  const countEl = document.getElementById('rCount');
  const emptyEl = document.getElementById('rEmpty');
  if (!input) return;

  input.addEventListener('input', function () {
    const q = input.value.trim().toLowerCase();
    let visible = 0;
    items.forEach((el) => {
      const match = (el.dataset.search || '').includes(q);
      el.style.display = match ? '' : 'none';
      if (match) visible++;
    });
    if (countEl) countEl.textContent = visible + ' kullanıcı';
    if (emptyEl) emptyEl.style.display = visible === 0 ? 'block' : 'none';
  });
})();
</script>
<?php page_footer(); ?>
