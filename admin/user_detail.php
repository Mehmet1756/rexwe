<?php
declare(strict_types=1);
require_once __DIR__ . '/../core/functions.php';

$admin = require_admin();
$uid = (int)($_GET['id'] ?? 0);

$st = db()->prepare("SELECT * FROM users WHERE id=? LIMIT 1");
$st->execute([$uid]);
$target = $st->fetch();

if (!$target) {
    page_header('Kullanıcı Bulunamadı', $admin);
    echo '<section class="panel"><h2>Kullanıcı bulunamadı</h2><p><a href="/admin/users.php">← Kullanıcı listesine dön</a></p></section>';
    page_footer();
    exit;
}

$username = (string)$target['username'];
$initial = strtoupper(substr($username, 0, 1));
$avatarUrl = !empty($target['avatar']) ? (string)$target['avatar'] : '';

$uSt = db()->prepare("SELECT count FROM usage WHERE user_id=? AND day=?");
$uSt->execute([$uid, date('Y-m-d')]);
$usedToday = (int)($uSt->fetchColumn() ?: 0);

$lSt = db()->prepare("SELECT * FROM logs WHERE user_id=? ORDER BY id DESC LIMIT 200");
$lSt->execute([$uid]);
$userLogs = $lSt->fetchAll();

$okSt = db()->prepare("SELECT * FROM logs WHERE user_id=? AND LOWER(event) LIKE '%login%' AND LOWER(event) NOT LIKE '%fail%' ORDER BY id DESC LIMIT 1");
$okSt->execute([$uid]);
$lastOk = $okSt->fetch();

$failSt = db()->prepare("SELECT * FROM logs WHERE user_id=? AND (LOWER(event) LIKE '%fail%' OR LOWER(event) LIKE '%invalid%') ORDER BY id DESC LIMIT 1");
$failSt->execute([$uid]);
$lastFail = $failSt->fetch();

$ipLines = [];
$ipFile = __DIR__ . '/../data/ip_logs.txt';
if (is_file($ipFile)) {
    $lines = @file($ipFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach (array_reverse($lines) as $line) {
        if (stripos($line, $username . ' |') === 0 || stripos($line, 'HESAP: ' . $username) !== false) {
            $ipLines[] = $line;
            if (count($ipLines) >= 50) break;
        }
    }
}

$secLines = [];
foreach (['sqli_logs.txt' => 'SQLi', 'ddos_logs.txt' => 'DDoS'] as $fname => $label) {
    $fpath = __DIR__ . '/../data/' . $fname;
    if (!is_file($fpath)) continue;
    $lines = @file($fpath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach (array_reverse($lines) as $line) {
        if (stripos($line, 'HESAP: ' . $username) !== false || stripos($line, 'UID:' . $uid) !== false) {
            $secLines[] = ['type' => $label, 'line' => $line];
            if (count($secLines) >= 30) break 2;
        }
    }
}

function detail_badge(string $event): string {
    $e = strtolower($event);
    if ($e === 'page_view') return 'b-info';
    if (str_contains($e, 'fail') || str_contains($e, 'error') || str_contains($e, 'invalid')) return 'b-danger';
    if (str_contains($e, 'login') || str_contains($e, 'success') || str_contains($e, 'create')) return 'b-ok';
    return 'b-warn';
}

page_header('Kullanıcı Detayı: ' . $username, $admin);
?>
<style>
  .ud-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:16px}
  .ud-profile{display:flex;align-items:center;gap:16px}
  .ud-avatar{width:68px;height:68px;border-radius:16px;object-fit:cover;border:2px solid var(--border);background:var(--bg);display:grid;place-items:center;font-size:26px;font-weight:700;color:var(--accent)}
  .ud-back{display:inline-block;padding:9px 14px;border-radius:10px;border:1px solid var(--border);background:var(--bg);color:var(--text);font-size:13px;font-weight:500}
  .ud-back:hover{border-color:var(--accent);color:var(--accent)}
  .ud-badge{display:inline-block;padding:3px 9px;border-radius:999px;font-size:12px;font-weight:600;white-space:nowrap}
  .b-ok{background:rgba(52,211,153,.14);color:#34d399;border:1px solid rgba(52,211,153,.25)}
  .b-danger{background:rgba(251,113,133,.14);color:#fb7185;border:1px solid rgba(251,113,133,.25)}
  .b-warn{background:rgba(251,191,36,.14);color:#fbbf24;border:1px solid rgba(251,191,36,.25)}
  .b-info{background:rgba(148,163,184,.14);color:#cbd5e1;border:1px solid rgba(148,163,184,.22)}
  .ud-logbox{background:var(--bg);border:1px solid var(--border);border-radius:10px;padding:12px 14px;font-family:ui-monospace,monospace;font-size:12px;color:var(--muted);max-height:220px;overflow-y:auto;line-height:1.7}
  .ud-search{width:100%;max-width:320px}
  .ud-toolbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-bottom:14px}
</style>

<section class="panel">
  <div class="ud-head">
    <div class="ud-profile">
      <?php if ($avatarUrl): ?>
        <img class="ud-avatar" src="<?= h($avatarUrl) ?>" alt="Profil">
      <?php else: ?>
        <div class="ud-avatar"><?= h($initial) ?></div>
      <?php endif; ?>
      <div>
        <h1 style="margin:0;font-size:22px;"><?= h($username) ?></h1>
        <p style="margin:4px 0 0;color:var(--muted);font-size:13px;">
          ID: #<?= (int)$target['id'] ?> • Rol: <strong><?= h($target['role']) ?></strong> •
          Durum: <strong style="color:<?= !empty($target['active']) ? 'var(--accent)' : '#fb7185' ?>;"><?= !empty($target['active']) ? 'Aktif' : 'Pasif' ?></strong>
        </p>
      </div>
    </div>
    <a class="ud-back" href="/admin/users.php">← Kullanıcı Listesi</a>
  </div>
</section>

<div class="grid">
  <section class="panel">
    <h3>Bugünkü API</h3>
    <strong><?= $target['role'] === 'admin' ? 'Sınırsız' : $usedToday . ' / ' . (int)($target['daily_limit'] ?? 0) ?></strong>
  </section>
  <section class="panel">
    <h3>Son Başarılı Giriş</h3>
    <strong style="font-size:15px;color:var(--text);"><?= $lastOk ? h($lastOk['created_at']) : 'Kayıt yok' ?></strong>
  </section>
  <section class="panel">
    <h3>Son Başarısız Giriş</h3>
    <strong style="font-size:15px;color:#fb7185;"><?= $lastFail ? h($lastFail['created_at']) : 'Kayıt yok' ?></strong>
  </section>
  <section class="panel">
    <h3>Toplam Kayıt</h3>
    <strong><?= count($userLogs) ?></strong>
  </section>
</div>

<section class="panel">
  <div class="ud-toolbar">
    <h2 style="margin:0;">Girdiği Sayfalar ve Tüm İşlemler</h2>
    <input type="search" id="udSearch" class="ud-search" placeholder="Sayfa yolu, IP veya işlem ara...">
  </div>
  <div class="tablewrap">
    <table id="udTable">
      <thead><tr><th>İşlem / Tür</th><th>Sayfa / Detay / IP</th><th>Tarih</th></tr></thead>
      <tbody>
        <?php if (empty($userLogs)): ?>
          <tr><td colspan="3" style="text-align:center;color:var(--muted);padding:24px;">Bu kullanıcıya ait kayıt bulunamadı.</td></tr>
        <?php else: ?>
          <?php foreach ($userLogs as $r): ?>
            <tr>
              <td><span class="ud-badge <?= detail_badge((string)$r['event']) ?>"><?= h($r['event']) ?></span></td>
              <td style="color:var(--muted);word-break:break-word;"><?= h($r['detail'] ?: '—') ?></td>
              <td style="color:var(--muted);font-size:13px;white-space:nowrap;"><?= h($r['created_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="panel">
  <h2>IP Geçmişi (ip_logs.txt)</h2>
  <?php if (empty($ipLines)): ?>
    <p>Bu kullanıcı için <code>data/ip_logs.txt</code> içinde kayıt yok.</p>
  <?php else: ?>
    <div class="ud-logbox"><?php foreach ($ipLines as $line): ?><div><?= h($line) ?></div><?php endforeach; ?></div>
  <?php endif; ?>
</section>

<section class="panel">
  <h2>Güvenlik Uyarıları (SQLi / DDoS)</h2>
  <?php if (empty($secLines)): ?>
    <p style="color:var(--accent);">Bu kullanıcıya ait şüpheli SQLi veya DDoS kaydı yok.</p>
  <?php else: ?>
    <div class="ud-logbox"><?php foreach ($secLines as $s): ?><div><span class="ud-badge b-danger"><?= h($s['type']) ?></span> <?= h($s['line']) ?></div><?php endforeach; ?></div>
  <?php endif; ?>
</section>

<script>
(function(){
  const input=document.getElementById('udSearch'),table=document.getElementById('udTable');
  if(!input||!table)return;
  const rows=Array.from(table.querySelectorAll('tbody tr'));
  input.addEventListener('input',()=>{const q=input.value.trim().toLowerCase();rows.forEach(tr=>{tr.style.display=tr.textContent.toLowerCase().includes(q)?'':'none';});});
})();
</script>
<?php page_footer(); ?>
