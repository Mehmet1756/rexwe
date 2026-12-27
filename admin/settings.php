<?php
declare(strict_types=1);
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/csrf.php';

$admin = require_admin();
$msg = '';
$err = '';

$logFiles = [
    'ip_logs.txt'   => 'Kullanıcı IP Kayıtları',
    'sqli_logs.txt' => 'SQL Enjeksiyon Denemeleri',
    'ddos_logs.txt' => 'DDoS / Rate Limit Engelleri',
];

$configPath = __DIR__ . '/../config/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = isset($_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));
    if (!$csrfOk) {
        $err = 'Güvenlik doğrulaması başarısız (CSRF).';
    } else {
        // 1) Kayıt durumunu aç / kapat
        if (isset($_POST['toggle_registration'])) {
            $newState = $_POST['toggle_registration'] === '1' ? 'true' : 'false';
            if (is_file($configPath) && is_writable($configPath)) {
                $cfg = (string)file_get_contents($configPath);
                $updated = preg_replace(
                    '/(const\s+PUBLIC_REGISTRATION\s*=\s*)(?:true|false)(\s*;)/i',
                    '${1}' . $newState . '${2}',
                    $cfg,
                    1,
                    $count
                );
                if ($count > 0 && $updated !== null) {
                    file_put_contents($configPath, $updated, LOCK_EX);
                    log_event((int)$admin['id'], 'registration_toggled', $newState === 'true' ? 'open' : 'closed');
                    $msg = 'Kayıt durumu ' . ($newState === 'true' ? 'AÇIK' : 'KAPALI') . ' olarak güncellendi.';
                    $regIsOpen = ($newState === 'true');
                } else {
                    $err = 'config/config.php içinde const PUBLIC_REGISTRATION satırı bulunamadı.';
                }
            } else {
                $err = 'config/config.php dosyasına yazma izni yok.';
            }
        }

        // 2) Log temizleme
        $clear = (string)($_POST['clear_log'] ?? '');
        if (isset($logFiles[$clear])) {
            $path = __DIR__ . '/../data/' . $clear;
            if (is_file($path)) {
                @file_put_contents($path, '');
            }
            log_event((int)$admin['id'], 'log_cleared', $clear);
            $msg = $logFiles[$clear] . ' temizlendi.';
        }

        // 3) Rate limit sıfırlama
        if (!empty($_POST['clear_ratelimit'])) {
            $rlDir = __DIR__ . '/../data/ratelimit';
            if (is_dir($rlDir)) {
                foreach (glob($rlDir . '/*.json') ?: [] as $f) {
                    @unlink($f);
                }
            }
            $msg = 'Rate limit önbelleği temizlendi.';
        }
    }
}

function count_lines_safe(string $path): int {
    if (!is_file($path)) return 0;
    $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    return is_array($lines) ? count($lines) : 0;
}

function tail_lines_safe(string $path, int $limit = 15): array {
    if (!is_file($path)) return [];
    $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) return [];
    return array_reverse(array_slice($lines, -$limit));
}

if (!isset($regIsOpen)) {
    $regIsOpen = defined('PUBLIC_REGISTRATION') && PUBLIC_REGISTRATION;
}
$regStatus = $regIsOpen ? 'Açık' : 'Kapalı';
$rlCount = count(glob(__DIR__ . '/../data/ratelimit/*.json') ?: []);
$accessTtl = defined('ACCESS_TTL') ? (int)ACCESS_TTL : 900;
$refreshTtl = defined('REFRESH_TTL') ? (int)REFRESH_TTL : 2592000;
$defaultLimit = defined('DAILY_DEFAULT_LIMIT') ? (int)DAILY_DEFAULT_LIMIT : 500;

page_header('Sistem Ayarları', $admin);
?>
<style>
  .set-ok{background:rgba(52,211,153,.14);border:1px solid rgba(52,211,153,.3);color:#34d399;padding:12px 14px;border-radius:10px;margin-bottom:16px;font-size:14px}
  .set-err{background:rgba(251,113,133,.14);border:1px solid rgba(251,113,133,.3);color:#fb7185;padding:12px 14px;border-radius:10px;margin-bottom:16px;font-size:14px}
  .set-row{display:flex;justify-content:space-between;align-items:center;padding:11px 0;border-bottom:1px solid var(--border);gap:12px}
  .set-row:last-child{border-bottom:0}
  .set-row span{color:var(--muted);font-size:14px}
  .set-row strong{color:var(--text);font-size:14px}
  .log-box{background:var(--bg);border:1px solid var(--border);border-radius:10px;padding:12px;font-family:ui-monospace,monospace;font-size:12px;color:var(--muted);max-height:190px;overflow-y:auto;line-height:1.65;margin-top:10px}
  .log-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px}
  .btn-mini{padding:7px 12px;font-size:12px;background:rgba(251,113,133,.15);color:#fb7185;border:1px solid rgba(251,113,133,.3)}
  .btn-mini:hover{background:#e11d48;color:#fff}
  .btn-mini-ok{padding:7px 12px;font-size:12px;background:rgba(52,211,153,.15);color:#34d399;border:1px solid rgba(52,211,153,.3)}
  .btn-mini-ok:hover{background:#10b981;color:#052e16}
</style>

<?php if ($msg): ?><div class="set-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="set-err"><?= h($err) ?></div><?php endif; ?>

<section class="panel">
  <h2>Temel Konfigürasyon</h2>
  <div class="set-row">
    <span>Kayıt durumu</span>
    <div style="display:flex;align-items:center;gap:10px;">
      <strong style="color:<?= $regIsOpen ? 'var(--accent)' : '#fb7185' ?>;"><?= h($regStatus) ?></strong>
      <form method="post" style="margin:0;">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <?php if ($regIsOpen): ?>
          <button class="btn-mini" type="submit" name="toggle_registration" value="0">Kapat</button>
        <?php else: ?>
          <button class="btn-mini-ok" type="submit" name="toggle_registration" value="1">Aç</button>
        <?php endif; ?>
      </form>
    </div>
  </div>
  <div class="set-row"><span>Access token süresi</span><strong><?= $accessTtl ?> saniye</strong></div>
  <div class="set-row"><span>Refresh token süresi</span><strong><?= $refreshTtl ?> saniye</strong></div>
  <div class="set-row"><span>Varsayılan günlük kota</span><strong><?= $defaultLimit ?></strong></div>
  <div class="set-row"><span>DDoS / Rate Limit kuralı</span><strong>25 istek / 10 saniye</strong></div>
  <div class="set-row"><span>PHP sürümü</span><strong><?= h(PHP_VERSION) ?></strong></div>
  <div class="set-row">
    <span>Aktif rate limit kaydı</span>
    <div style="display:flex;align-items:center;gap:10px;">
      <strong><?= $rlCount ?> IP</strong>
      <form method="post" style="margin:0;">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <button class="btn-mini" type="submit" name="clear_ratelimit" value="1">Sıfırla</button>
      </form>
    </div>
  </div>
  <p style="margin-top:12px;font-size:12px;color:var(--muted);">Güvenlik sabitleri <code>config/config.php</code> dosyasından yönetilir.</p>
</section>

<?php foreach ($logFiles as $fname => $label):
    $path = __DIR__ . '/../data/' . $fname;
    $count = count_lines_safe($path);
    $lines = tail_lines_safe($path, 15);
?>
<section class="panel">
  <div class="log-head">
    <div>
      <h2 style="margin:0;"><?= h($label) ?></h2>
      <span style="font-size:12px;color:var(--muted);">data/<?= h($fname) ?> • <?= $count ?> kayıt</span>
    </div>
    <form method="post" style="margin:0;">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <button class="btn-mini" type="submit" name="clear_log" value="<?= h($fname) ?>">Logu Temizle</button>
    </form>
  </div>
  <?php if (empty($lines)): ?>
    <p style="margin-top:10px;">Henüz kayıt yok.</p>
  <?php else: ?>
    <div class="log-box">
      <?php foreach ($lines as $line): ?>
        <div><?= h($line) ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php endforeach; ?>

<?php page_footer(); ?>
