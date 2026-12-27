<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../core/auth.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rate = max(1, min(60, (int)($_POST['rate'] ?? 3)));
    file_put_contents(__DIR__ . '/../data/checker_rate.txt', (string)$rate);
    $msg = "Rate $rate sn olarak kaydedildi.";
}
$rate = (int)@file_get_contents(__DIR__ . '/../data/checker_rate.txt') ?: 3;
?>
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Checker Ayarları</title></head>
<body>
<h1>Checker Rate Ayarı</h1>
<?php if (!empty($msg)): ?><p style="color:green"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
<form method="post">
  <label>Combo başına bekleme (saniye, 1–60):</label>
  <input type="number" name="rate" min="1" max="60" value="<?= $rate ?>">
  <button type="submit">Kaydet</button>
</form>
</body></html>
