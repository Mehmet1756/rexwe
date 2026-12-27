<?php
declare(strict_types=1);
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/csrf.php';
require_once __DIR__ . '/../core/checker_rate.php';

$user = require_login();
if (($user['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Yetkisiz erişim.');
}

$msg = '';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = isset($_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));
    if (!$csrfOk) {
        $err = 'CSRF doğrulaması başarısız.';
    } else {
        $raw = str_replace(',', '.', trim((string)($_POST['sec'] ?? '2.0')));
        if (!is_numeric($raw)) {
            $err = 'Geçerli bir süre gir (örnek: 2.0).';
        } else {
            $val = max(0.0, min(60.0, (float)$raw));
            rx_checker_rate_set($val);
            $msg = "API istek aralığı {$val} saniye olarak kaydedildi.";
        }
    }
}

$current = rx_checker_rate_get();
page_header('API Rate Ayarı', $user);
?>
<?php if ($msg): ?><div class="set-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="set-err"><?= h($err) ?></div><?php endif; ?>

<section class="panel">
  <h2>Checker / API İstek Aralığı</h2>
  <p style="color:var(--muted);font-size:13px;">
    <code>api.php</code> sayfasına atılan istekler arasında beklenecek süre. Örn: <strong>2.0</strong> yaparsan 10 satırlık listede her 2 saniyede 1 istek gönderilir.
  </p>
  <form method="post" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:12px;">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <input type="number" name="sec" step="0.1" min="0" max="60" value="<?= h((string)$current) ?>"
           style="padding:10px 14px;border-radius:10px;border:1px solid var(--border);background:var(--bg);color:var(--text);font-size:16px;width:130px;">
    <span style="color:var(--muted);font-size:13px;">saniye</span>
    <button type="submit" style="padding:10px 20px;">Kaydet</button>
  </form>
</section>
<?php page_footer(); ?>
