<?php
declare(strict_types=1);
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/csrf.php';

$user = require_login();
if (($user['role'] ?? '') !== 'admin') {
    rx_show_denied(403, '404', 'YETKİSİZ ERİŞİM');
}

$db = db();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = isset($_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));
    if (!$csrfOk) {
        $err = 'CSRF doğrulaması başarısız.';
    } else {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'add') {
            $title = trim((string)($_POST['title'] ?? ''));
            $url = trim((string)($_POST['url'] ?? ''));
            $role = in_array($_POST['role'] ?? 'user', ['user', 'admin'], true) ? $_POST['role'] : 'user';
            $sort = max(0, min(9999, (int)($_POST['sort_order'] ?? 10)));
            $rateRaw = str_replace(',', '.', trim((string)($_POST['rate_limit'] ?? '2.0')));
            $rate = is_numeric($rateRaw) ? max(0.0, min(60.0, (float)$rateRaw)) : 2.0;

            if ($title === '' || $url === '') {
                $err = 'Başlık ve URL boş bırakılamaz.';
            } elseif (!preg_match('#^/(?!/)#', $url) && !filter_var($url, FILTER_VALIDATE_URL)) {
                $err = 'URL "/" ile başlamalı veya geçerli bir http/https bağlantısı olmalı.';
            } else {
                $st = $db->prepare("INSERT INTO menus (title, url, role, sort_order, active, rate_limit) VALUES (?, ?, ?, ?, 1, ?)");
                $st->execute([$title, $url, $role, $sort, $rate]);
                $msg = 'Yeni menü eklendi: ' . $title . ' (' . $rate . ' sn)';
            }
        } elseif ($action === 'update_rate') {
            $id = (int)($_POST['id'] ?? 0);
            $rateRaw = str_replace(',', '.', trim((string)($_POST['rate_limit'] ?? '2.0')));
            if ($id > 0 && is_numeric($rateRaw)) {
                $rate = max(0.0, min(60.0, (float)$rateRaw));
                $db->prepare("UPDATE menus SET rate_limit = ? WHERE id = ?")->execute([$rate, $id]);
                $msg = 'Menü rate limiti ' . $rate . ' saniye olarak güncellendi.';
            }
        } elseif ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $db->prepare("UPDATE menus SET active = CASE WHEN active = 1 THEN 0 ELSE 1 END WHERE id = ?")->execute([$id]);
                $msg = 'Menü durumu güncellendi.';
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $db->prepare("DELETE FROM menus WHERE id = ?")->execute([$id]);
                $msg = 'Menü silindi.';
            }
        }
    }
}

$menus = $db->query("SELECT * FROM menus ORDER BY role ASC, sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
page_header('Menü Yönetimi', $user);
?>
<?php if ($msg): ?><div class="set-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="set-err"><?= h($err) ?></div><?php endif; ?>

<section class="panel" style="margin-bottom:16px;">
  <h2>Yeni Menü Ekle</h2>
  <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;margin-top:12px;">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="add">

    <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;color:var(--muted);">
      Başlık
      <input type="text" name="title" placeholder="Örn: Luhn Kontrol" required
             style="padding:9px 12px;border-radius:8px;border:1px solid var(--border);background:var(--bg);color:var(--text);">
    </label>

    <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;color:var(--muted);">
      URL
      <input type="text" name="url" placeholder="Örn: /luhn.php" required
             style="padding:9px 12px;border-radius:8px;border:1px solid var(--border);background:var(--bg);color:var(--text);">
    </label>

    <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;color:var(--muted);">
      Yetki
      <select name="role" style="padding:9px 12px;border-radius:8px;border:1px solid var(--border);background:var(--bg);color:var(--text);">
        <option value="user">Herkes (user)</option>
        <option value="admin">Sadece Admin</option>
      </select>
    </label>

    <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;color:var(--muted);">
      Rate (sn)
      <input type="number" name="rate_limit" step="0.1" min="0" max="60" value="2.0"
             style="padding:9px 12px;border-radius:8px;border:1px solid var(--border);background:var(--bg);color:var(--text);width:85px;">
    </label>

    <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;color:var(--muted);">
      Sıra
      <input type="number" name="sort_order" value="20" min="0" max="9999"
             style="padding:9px 12px;border-radius:8px;border:1px solid var(--border);background:var(--bg);color:var(--text);width:75px;">
    </label>

    <button type="submit" style="padding:10px 18px;">Ekle</button>
  </form>
</section>

<section class="panel">
  <h2>Mevcut Menüler (<?= count($menus) ?>)</h2>
  <div style="overflow-x:auto;margin-top:10px;">
    <table style="width:100%;border-collapse:collapse;font-size:13px;">
      <thead>
        <tr style="border-bottom:1px solid var(--border);text-align:left;color:var(--muted);">
          <th style="padding:8px;">Sıra</th>
          <th style="padding:8px;">Başlık</th>
          <th style="padding:8px;">URL</th>
          <th style="padding:8px;">Rate (sn)</th>
          <th style="padding:8px;">Durum</th>
          <th style="padding:8px;">İşlem</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($menus as $m): ?>
        <tr style="border-bottom:1px solid var(--border);">
          <td style="padding:8px;"><?= (int)$m['sort_order'] ?></td>
          <td style="padding:8px;"><strong><?= h((string)$m['title']) ?></strong></td>
          <td style="padding:8px;font-family:ui-monospace,monospace;font-size:12px;"><?= h((string)$m['url']) ?></td>
          <td style="padding:8px;">
            <form method="post" style="display:flex;gap:4px;align-items:center;margin:0;">
              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="action" value="update_rate">
              <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <input type="number" name="rate_limit" step="0.1" min="0" max="60"
                     value="<?= h((string)($m['rate_limit'] ?? 2.0)) ?>"
                     style="width:68px;padding:4px 6px;border-radius:6px;border:1px solid var(--border);background:var(--bg);color:var(--text);font-size:12px;">
              <button type="submit" style="padding:4px 8px;font-size:11px;">Kaydet</button>
            </form>
          </td>
          <td style="padding:8px;"><?= !empty($m['active']) ? 'Aktif' : 'Gizli' ?></td>
          <td style="padding:8px;display:flex;gap:6px;">
            <form method="post" style="margin:0;">
              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <button type="submit" style="padding:5px 10px;font-size:12px;background:#334155;">
                <?= !empty($m['active']) ? 'Gizle' : 'Göster' ?>
              </button>
            </form>
            <form method="post" style="margin:0;" onsubmit="return confirm('Bu menü silinsin mi?');">
              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <button type="submit" style="padding:5px 10px;font-size:12px;background:#ef4444;">Sil</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php page_footer(); ?>
