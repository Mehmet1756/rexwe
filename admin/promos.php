<?php
declare(strict_types=1);
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/csrf.php';

$admin = require_perm('promo_manage');
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = isset($_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));
    if (!$csrfOk) {
        $err = 'CSRF doğrulaması başarısız.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'create') {
            $code = strtoupper(trim((string)($_POST['code'] ?? '')));
            if ($code === '') {
                $code = 'REXWE-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
            }
            $vipHours = max(0, (int)($_POST['vip_hours'] ?? 0));
            $bonusQuota = max(0, (int)($_POST['bonus_quota'] ?? 0));
            $maxUses = max(1, (int)($_POST['max_uses'] ?? 1));

            try {
                $st = db()->prepare("INSERT INTO promo_codes (code, vip_hours, bonus_quota, max_uses, created_by) VALUES (?, ?, ?, ?, ?)");
                $st->execute([$code, $vipHours, $bonusQuota, $maxUses, $admin['id']]);
                log_event((int)$admin['id'], 'promo_created', $code);
                $msg = "Promosyon kodu oluşturuldu: {$code}";
            } catch (Throwable $e) {
                $err = 'Bu kod zaten mevcut.';
            }
        }
        if ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            db()->prepare("UPDATE promo_codes SET active = CASE WHEN active=1 THEN 0 ELSE 1 END WHERE id=?")->execute([$id]);
            $msg = 'Kod durumu güncellendi.';
        }
    }
}

$promos = db()->query("SELECT * FROM promo_codes ORDER BY id DESC LIMIT 100")->fetchAll();
page_header('Promosyon Kodları', $admin);
?>
<?php if ($msg): ?><div class="set-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="set-err"><?= h($err) ?></div><?php endif; ?>

<section class="panel">
  <h2>Yeni VIP / Promosyon Kodu Oluştur</h2>
  <form method="post" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;align-items:end;">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="create">
    <div><label style="font-size:12px;color:var(--muted);">Kod (boşsa otomatik)</label><input type="text" name="code" placeholder="VIP2026"></div>
    <div><label style="font-size:12px;color:var(--muted);">VIP Süresi (Saat)</label><input type="number" name="vip_hours" value="24" min="0"></div>
    <div><label style="font-size:12px;color:var(--muted);">Ek Hak (+Kota)</label><input type="number" name="bonus_quota" value="100" min="0"></div>
    <div><label style="font-size:12px;color:var(--muted);">Kullanım Limiti</label><input type="number" name="max_uses" value="10" min="1"></div>
    <button type="submit">Kodu Oluştur</button>
  </form>
</section>

<section class="panel">
  <h2>Mevcut Kodlar</h2>
  <div class="tablewrap">
    <table>
      <thead><tr><th>Kod</th><th>VIP (Saat)</th><th>Ek Hak</th><th>Kullanım</th><th>Durum</th><th>İşlem</th></tr></thead>
      <tbody>
        <?php foreach ($promos as $p): ?>
        <tr>
          <td style="font-family:ui-monospace,monospace;font-weight:700;color:var(--accent);"><?= h($p['code']) ?></td>
          <td><?= (int)$p['vip_hours'] ?> sa</td>
          <td>+<?= (int)$p['bonus_quota'] ?></td>
          <td><?= (int)$p['used_count'] ?> / <?= (int)$p['max_uses'] ?></td>
          <td><?= !empty($p['active']) ? 'Aktif' : 'Kapalı' ?></td>
          <td>
            <form method="post" style="margin:0;">
              <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <button type="submit" style="padding:5px 10px;font-size:12px;"><?= !empty($p['active']) ? 'Kapat' : 'Aç' ?></button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php page_footer(); ?>
