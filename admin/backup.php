<?php
declare(strict_types=1);
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/csrf.php';

$user = require_login();
if (!is_owner_user($user)) {
    rx_show_denied(403, '404', 'YETKİSİZ ERİŞİM');
}

$msg = '';
$err = '';
$defaultDir = is_dir('/storage/emulated/0') ? '/storage/emulated/0/yedek' : (dirname(__DIR__, 2) . '/rexwe_yedekler');
$savedTarget = $defaultDir;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = isset($_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));
    if (!$csrfOk) {
        $err = 'Güvenlik doğrulaması başarısız (CSRF).';
    } else {
        $rawDir = trim((string)($_POST['target_dir'] ?? ''));
        $mode   = (string)($_POST['mode'] ?? 'db');

        if ($rawDir === '') {
            $err = 'Lütfen yedeğin kaydedileceği klasör yolunu girin.';
        } elseif (str_contains($rawDir, "\0") || str_contains($rawDir, '..')) {
            $err = 'Geçersiz klasör yolu (.. kullanılamaz).';
        } else {
            $targetDir = str_starts_with($rawDir, '/') ? rtrim($rawDir, '/') : '/' . rtrim($rawDir, '/');
            $savedTarget = $targetDir;

            if (!is_dir($targetDir) && !@mkdir($targetDir, 0750, true)) {
                $err = "Klasör oluşturulamadı: {$targetDir}. Termux'ta depolama izni için 'termux-setup-storage' çalıştırdığından emin ol.";
            } elseif (!is_writable($targetDir)) {
                $err = "Klasöre yazma izni yok: {$targetDir}";
            } else {
                $stamp = date('Ymd_His');

                if ($mode === 'db') {
                    $outFile = $targetDir . "/axiom_db_{$stamp}.sqlite";
                    try {
                        $quoted = db()->quote($outFile);
                        db()->exec("VACUUM INTO {$quoted}");
                        @chmod($outFile, 0600);
                        $kb = round((filesize($outFile) ?: 0) / 1024, 1);
                        log_event((int)$user['id'], 'backup_created', "DB -> {$outFile}");
                        $msg = "Veritabanı yedeği alındı ({$kb} KB): {$outFile}";
                    } catch (Throwable $e) {
                        error_log('[backup] ' . $e->getMessage());
                        $err = 'Veritabanı yedeği alınamadı: ' . $e->getMessage();
                    }
                } elseif ($mode === 'zip' || $mode === 'zip_full') {
                    if (!class_exists('ZipArchive')) {
                        $err = 'PHP ZipArchive eklentisi yüklü değil. Veritabanı yedeğini kullanabilirsin.';
                    } else {
                        $includeSecrets = ($mode === 'zip_full');
                        $rootDir = realpath(dirname(__DIR__));
                        $prefix  = $includeSecrets ? 'rexwe_tam_' : 'rexwe_guvenli_';
                        $outZip  = $targetDir . "/{$prefix}{$stamp}.zip";
                        $zip     = new ZipArchive();

                        if ($zip->open($outZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                            $err = "ZIP dosyası oluşturulamadı: {$outZip}";
                        } else {
                            $excludeExts = $includeSecrets ? ['bak', 'log'] : ['pem', 'key', 'env', 'bak', 'log'];
                            $excludeDirs = $includeSecrets ? ['data/ratelimit', '.git'] : ['data/ratelimit', 'config/keys', '.git'];

                            $it = new RecursiveIteratorIterator(
                                new RecursiveDirectoryIterator($rootDir, FilesystemIterator::SKIP_DOTS)
                            );
                            $added = 0;
                            foreach ($it as $file) {
                                if (!$file->isFile()) continue;
                                $full = $file->getPathname();
                                $rel  = ltrim(str_replace($rootDir, '', $full), '/');
                                $ext  = strtolower(pathinfo($rel, PATHINFO_EXTENSION));

                                if (in_array($ext, $excludeExts, true)) continue;
                                if (!$includeSecrets && basename($rel) === 'secret.php') continue;

                                $skip = false;
                                foreach ($excludeDirs as $ed) {
                                    if (str_starts_with($rel, $ed . '/') || $rel === $ed) {
                                        $skip = true;
                                        break;
                                    }
                                }
                                if ($skip) continue;

                                $zip->addFile($full, $rel);
                                $added++;
                            }
                            $zip->close();
                            @chmod($outZip, 0600);
                            $mb = round((filesize($outZip) ?: 0) / 1048576, 2);
                            $note = $includeSecrets ? '.pem ve secret.php DAHİL' : '.pem ve secret.php hariç';
                            log_event((int)$user['id'], 'backup_created', "ZIP({$added} dosya, {$note}) -> {$outZip}");
                            $msg = "Yedek alındı ({$added} dosya, {$mb} MB — {$note}): {$outZip}";
                        }
                    }
                }
            }
        }
    }
}

page_header('Güvenli Yedekleme', $user);
?>
<?php if ($msg): ?><div class="set-ok"><?= h($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="set-err"><?= h($err) ?></div><?php endif; ?>

<section class="panel">
  <h2>Tek Tıkla Yedek Alma</h2>
  <p style="margin-bottom:16px;">
    Yedeğin kaydedileceği klasör yolunu aşağıya yaz. İstersen anahtarsız güvenli yedek, istersen <strong>.pem ve secret.php dahil tam yedek</strong> alabilirsin.
  </p>

  <form method="post" style="display:grid;gap:14px;max-width:600px;">
    <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
    <div>
      <label for="target_dir" style="display:block;font-size:13px;color:var(--muted);margin-bottom:6px;">
        Kayıt Klasörü (Örn: /storage/emulated/0/yedek)
      </label>
      <input type="text" id="target_dir" name="target_dir" value="<?= h($savedTarget) ?>" placeholder="/storage/emulated/0/yedek" required style="width:100%;font-family:ui-monospace,monospace;">
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:10px;">
      <button type="submit" name="mode" value="db">Sadece Veritabanı (.sqlite)</button>
      <button type="submit" name="mode" value="zip" style="background:var(--surface-hover);color:var(--text);border:1px solid var(--border);">Güvenli Yedek (Anahtarsız .zip)</button>
      <button type="submit" name="mode" value="zip_full" style="background:rgba(245,158,11,0.16);color:#fcd34d;border:1px solid rgba(245,158,11,0.35);">Tam Yedek (.pem &amp; secret.php Dahil)</button>
    </div>
  </form>
</section>

<?php page_footer(); ?>
