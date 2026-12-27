<?php
declare(strict_types=1);
require_once __DIR__ . '/core/functions.php';
require_once __DIR__ . '/core/csrf.php';

$user = require_login();
$db   = db();
$uid  = (int)$user['id'];
$msg  = '';
$err  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = isset($_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));
    if (!$csrfOk) {
        $err = 'Güvenlik doğrulaması başarısız (CSRF).';
    } else {
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        if ($code === '') {
            $err = 'Lütfen bir promosyon kodu girin.';
        } else {
            try {
                // SQLite yazma kilidini baştan alarak eşzamanlı kullanım yarışını önle
                $db->exec('BEGIN IMMEDIATE');

                $st = $db->prepare("SELECT * FROM promo_codes WHERE UPPER(code) = ? LIMIT 1");
                $st->execute([$code]);
                $promo = $st->fetch();

                if (!$promo) {
                    throw new RuntimeException('Geçersiz promosyon kodu.');
                }
                if (empty($promo['active'])) {
                    throw new RuntimeException('Bu promosyon kodu devre dışı bırakılmış.');
                }

                $chk = $db->prepare("SELECT COUNT(*) FROM promo_uses WHERE promo_id = ? AND user_id = ?");
                $chk->execute([(int)$promo['id'], $uid]);
                if ((int)$chk->fetchColumn() > 0) {
                    throw new RuntimeException('Bu kodu daha önce zaten kullandınız.');
                }

                // Atomik kota kontrolü ve artırma
                $upd = $db->prepare("UPDATE promo_codes SET used_count = used_count + 1 WHERE id = ? AND active = 1 AND used_count < max_uses");
                $upd->execute([(int)$promo['id']]);
                if ($upd->rowCount() !== 1) {
                    throw new RuntimeException('Bu promosyon kodunun kullanım limiti dolmuş.');
                }

                $db->prepare("INSERT INTO promo_uses (promo_id, user_id) VALUES (?, ?)")
                   ->execute([(int)$promo['id'], $uid]);

                $uSt = $db->prepare("SELECT vip_until, bonus_quota FROM users WHERE id = ? LIMIT 1");
                $uSt->execute([$uid]);
                $curUser = $uSt->fetch() ?: [];

                $addHours = (int)($promo['vip_hours'] ?? 0);
                $addQuota = (int)($promo['bonus_quota'] ?? 0);
                $curVip   = (int)($curUser['vip_until'] ?? 0);

                if ($curVip === -1) {
                    $newVip = -1;
                } elseif ($addHours > 0) {
                    $base   = $curVip > time() ? $curVip : time();
                    $newVip = $base + ($addHours * 3600);
                } else {
                    $newVip = $curVip;
                }

                $db->prepare("UPDATE users SET vip_until = ?, bonus_quota = COALESCE(bonus_quota, 0) + ? WHERE id = ?")
                   ->execute([$newVip, $addQuota, $uid]);

                $db->exec('COMMIT');

                $user['vip_until']   = $newVip;
                $user['bonus_quota'] = (int)($curUser['bonus_quota'] ?? 0) + $addQuota;

                $parts = [];
                if ($addHours > 0) $parts[] = "+{$addHours} saat VIP";
                if ($addQuota > 0) $parts[] = "+{$addQuota} ek hak";
                $detail = !empty($parts) ? implode(' ve ', $parts) : 'kod avantajları';

                log_event($uid, 'promo_redeemed', $code . ' (' . $detail . ')');
                $msg = "Tebrikler! {$code} kodu uygulandı: {$detail} hesabınıza tanımlandı.";
            } catch (RuntimeException $e) {
                if ($db->inTransaction()) $db->exec('ROLLBACK');
                $err = $e->getMessage();
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->exec('ROLLBACK');
                error_log('[redeem] ' . $e->getMessage());
                $err = 'Kod uygulanırken bir hata oluştu.';
            }
        }
    }
}

$hSt = $db->prepare("
    SELECT p.code, p.vip_hours, p.bonus_quota, u.used_at
    FROM promo_uses u
    INNER JOIN promo_codes p ON p.id = u.promo_id
    WHERE u.user_id = ?
    ORDER BY u.id DESC
    LIMIT 30
");
$hSt->execute([$uid]);
$history = $hSt->fetchAll();

$vipUntil = (int)($user['vip_until'] ?? 0);
$vipLabel = $vipUntil === -1 ? 'Sınırsız VIP' : ($vipUntil > time() ? 'VIP: ' . date('d.m.Y H:i', $vipUntil) : 'Standart');

page_header('Kod Kullan', $user);
?>
<style>
  .rd-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:16px}
  .rd-stat{background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:14px 16px}
  .rd-stat h3{margin:0 0 6px;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:var(--muted)}
  .rd-stat strong{font-size:18px;color:var(--accent)}
  .rd-form{display:flex;flex-wrap:wrap;gap:10px;align-items:stretch}
  .rd-input{flex:1;min-width:200px;padding:12px 14px;border-radius:10px;border:1px solid var(--border);background:var(--bg);color:var(--text);font-family:ui-monospace,monospace;font-size:15px;letter-spacing:.08em;text-transform:uppercase}
  .rd-input:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 3px rgba(52,211,153,.14)}
</style>

<?php if ($msg): ?><div class="set-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="set-err"><?= h($err) ?></div><?php endif; ?>

<div class="rd-grid">
  <div class="rd-stat">
    <h3>Üyelik / VIP Durumu</h3>
    <strong style="color:<?= ($vipUntil === -1 || $vipUntil > time()) ? '#fbbf24' : 'var(--text)' ?>;font-size:16px;"><?= h($vipLabel) ?></strong>
  </div>
  <div class="rd-stat">
    <h3>Mevcut Ek Hak</h3>
    <strong>+<?= (int)($user['bonus_quota'] ?? 0) ?></strong>
  </div>
</div>

<section class="panel">
  <h2>Promosyon / VIP Kodu Kullan</h2>
  <p style="color:var(--muted);font-size:13px;margin-top:-6px;margin-bottom:14px;">
    Yönetici tarafından paylaşılan VIP veya bonus kota kodunu aşağıya girerek hesabına anında tanımlayabilirsin.
  </p>
  <form method="post" class="rd-form" onsubmit="var b=this.querySelector('button[type=submit]');if(b){b.disabled=true;b.textContent='Uygulanıyor...';}">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="text" name="code" class="rd-input" placeholder="ÖRN: REXWE-VIP26" autocomplete="off" required>
    <button type="submit" style="padding:12px 22px;font-size:14px;white-space:nowrap;">Kodu Uygula</button>
  </form>
</section>

<section class="panel">
  <h2>Kullandığım Kodlar</h2>
  <div class="tablewrap">
    <table>
      <thead>
        <tr>
          <th>Kod</th>
          <th>VIP Süresi</th>
          <th>Ek Hak</th>
          <th>Kullanım Tarihi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($history)): ?>
          <tr><td colspan="4" style="text-align:center;color:var(--muted);padding:18px;">Henüz bir promosyon kodu kullanmadınız.</td></tr>
        <?php else: ?>
          <?php foreach ($history as $h): ?>
            <tr>
              <td style="font-family:ui-monospace,monospace;font-weight:700;color:var(--accent);"><?= h($h['code']) ?></td>
              <td><?= (int)$h['vip_hours'] > 0 ? (int)$h['vip_hours'] . ' saat' : '—' ?></td>
              <td><?= (int)$h['bonus_quota'] > 0 ? '+' . (int)$h['bonus_quota'] : '—' ?></td>
              <td style="color:var(--muted);font-size:12px;"><?= h($h['used_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php page_footer(); ?>
