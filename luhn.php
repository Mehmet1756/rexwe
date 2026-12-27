<?php
declare(strict_types=1);
require_once __DIR__ . '/core/functions.php';

$user = require_login();

function luhn_check(string $number): bool {
    $digits = preg_replace('/\D+/', '', $number);
    if ($digits === '' || strlen($digits) < 12 || strlen($digits) > 19) {
        return false;
    }
    $sum = 0;
    $alt = false;
    for ($i = strlen($digits) - 1; $i >= 0; $i--) {
        $n = (int)$digits[$i];
        if ($alt) {
            $n *= 2;
            if ($n > 9) $n -= 9;
        }
        $sum += $n;
        $alt = !$alt;
    }
    return ($sum % 10) === 0;
}

$inputRaw = '';
$results = [];
$okCount = 0;
$failCount = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $parts = [];
    if (!empty($_POST['numbers'])) {
        $parts[] = (string)$_POST['numbers'];
    }
    if (isset($_FILES['txt_file']) && $_FILES['txt_file']['error'] === UPLOAD_ERR_OK) {
        $content = @file_get_contents($_FILES['txt_file']['tmp_name']);
        if ($content !== false) {
            $parts[] = $content;
        }
    }
    $inputRaw = implode("\n", $parts);
    $lines = preg_split('/\r\n|\r|\n/', $inputRaw) ?: [];

    $limit = 500; // Tek seferde en fazla 500 satır
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') continue;
        // Satır başında numara varsa (ör: 4111... | 12/28 | 123) ilk parçayı al
        $firstPart = preg_split('/[|;:, ]+/', $line)[0] ?? $line;
        $cleanDigits = preg_replace('/\D+/', '', $firstPart);
        if ($cleanDigits === '') continue;

        $isOk = luhn_check($cleanDigits);
        if ($isOk) $okCount++; else $failCount++;

        $results[] = [
            'raw' => $line,
            'number' => $cleanDigits,
            'ok' => $isOk,
        ];
        if (count($results) >= $limit) break;
    }

    if (!empty($results)) {
        log_event((int)$user['id'], 'luhn_batch', count($results) . ' satır (OK:' . $okCount . ' / HATA:' . $failCount . ')');
    }
}

page_header('Luhn Kontrol', $user);
?>
<style>
  .luhn-ta{width:100%;min-height:150px;background:var(--bg);border:1px solid var(--border);border-radius:10px;color:var(--text);padding:12px;font-family:ui-monospace,monospace;font-size:13px;resize:vertical}
  .luhn-ta:focus{border-color:var(--accent);outline:none;box-shadow:0 0 0 3px rgba(52,211,153,.14)}
  .luhn-row{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-top:12px}
  .luhn-badge{display:inline-block;padding:3px 9px;border-radius:999px;font-size:12px;font-weight:600;white-space:nowrap}
  .lb-ok{background:rgba(52,211,153,.14);color:#34d399;border:1px solid rgba(52,211,153,.25)}
  .lb-fail{background:rgba(251,113,133,.14);color:#fb7185;border:1px solid rgba(251,113,133,.25)}
  .luhn-stats{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:14px}
  .luhn-stat{background:var(--bg);border:1px solid var(--border);border-radius:10px;padding:8px 14px;font-size:13px}
  .btn-sec{padding:9px 14px;border-radius:10px;border:1px solid var(--border);background:var(--bg);color:var(--text);font-size:13px;cursor:pointer}
  .btn-sec:hover{border-color:var(--accent);color:var(--accent)}
</style>

<section class="panel">
  <h2>Toplu Luhn Kontrolü</h2>
  <p style="color:var(--muted);font-size:13px;margin-top:-6px;margin-bottom:14px;">
    Her satıra bir numara yazabilir veya doğrudan <code>.txt</code> dosyası yükleyebilirsin (tek seferde en fazla 500 satır).
    Bu araç yalnızca Luhn sağlama toplamını matematiksel olarak kontrol eder.
  </p>

  <form method="post" enctype="multipart/form-data">
    <textarea class="luhn-ta" name="numbers" placeholder="Örnek:&#10;4111111111111111&#10;4000000000000002"><?= h($inputRaw) ?></textarea>
    <div class="luhn-row">
      <input type="file" name="txt_file" accept=".txt,text/plain" style="max-width:260px;">
      <button type="submit">Listeyi Kontrol Et</button>
    </div>
  </form>
</section>

<?php if (!empty($results)): ?>
<section class="panel">
  <div class="luhn-row" style="margin-top:0;margin-bottom:12px;">
    <div class="luhn-stats" style="margin-bottom:0;">
      <span class="luhn-stat">Toplam: <strong><?= count($results) ?></strong></span>
      <span class="luhn-stat" style="color:var(--accent);">Luhn OK: <strong><?= $okCount ?></strong></span>
      <span class="luhn-stat" style="color:#fb7185;">Geçersiz: <strong><?= $failCount ?></strong></span>
    </div>
    <button type="button" class="btn-sec" id="copyOkBtn">Luhn OK Olanları Kopyala</button>
  </div>

  <div class="tablewrap">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>Girilen Satır</th>
          <th>Durum</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($results as $i => $r): ?>
          <tr>
            <td style="color:var(--muted);"><?= $i + 1 ?></td>
            <td style="font-family:ui-monospace,monospace;font-size:13px;"><?= h($r['raw']) ?></td>
            <td>
              <?php if ($r['ok']): ?>
                <span class="luhn-badge lb-ok">Luhn OK</span>
              <?php else: ?>
                <span class="luhn-badge lb-fail">Geçersiz</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<script>
document.getElementById('copyOkBtn')?.addEventListener('click', function () {
  const okLines = <?= json_encode(array_values(array_map(fn($x) => $x['raw'], array_filter($results, fn($x) => $x['ok'])))) ?>;
  if (!okLines.length) {
    alert('Kopyalanacak Luhn OK satırı yok.');
    return;
  }
  navigator.clipboard.writeText(okLines.join('\n')).then(() => {
    this.textContent = 'Kopyalandı (' + okLines.length + ')';
    setTimeout(() => { this.textContent = 'Luhn OK Olanları Kopyala'; }, 1500);
  });
});
</script>
<?php endif; ?>

<?php page_footer(); ?>
