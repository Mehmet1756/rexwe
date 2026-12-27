<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$errors = 0;

function check(string $label, bool $ok): void
{
    global $errors;
    echo ($ok ? "[PASS] " : "[FAIL] ") . $label . PHP_EOL;
    if (!$ok) {
        $errors++;
    }
}

require_once $root . '/config/secret.php';
check('RX_COOKIE_SECRET tanimli', defined('RX_COOKIE_SECRET'));
check('TG_BOT_TOKEN tanimli', defined('TG_BOT_TOKEN'));

$dbPath = $root . '/data/axiom.sqlite';
check('data/axiom.sqlite mevcut', is_file($dbPath));
if (is_file($dbPath)) {
    $db = new PDO('sqlite:' . $dbPath);
    $idxCount = (int)$db->query("SELECT COUNT(*) FROM sqlite_master WHERE type='index' AND sql IS NOT NULL")->fetchColumn();
    check("SQLite indeks sayisi >= 1 (mevcut: $idxCount)", $idxCount >= 1);
}

check('core/error_page.php mevcut', is_file($root . '/core/error_page.php'));
check('assets/js/chat_safe.js mevcut', is_file($root . '/assets/js/chat_safe.js'));
check('.env mevcut', is_file($root . '/.env'));

if (is_file($root . '/core/security.php')) {
    $sec = file_get_contents($root . '/core/security.php') ?: '';
    check('axiom_scanner_trap kaldirilmis', !str_contains($sec, 'function axiom_scanner_trap'));
}

echo PHP_EOL . ($errors === 0 ? "Tum testler basarili." : "Toplam hatali test: $errors") . PHP_EOL;
exit($errors === 0 ? 0 : 1);
