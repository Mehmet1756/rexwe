<?php
header('Content-Type: application/json; charset=utf-8');

$report = [
    'cwd' => getcwd(),
    'dir' => __DIR__,
    'php_version' => PHP_VERSION,
    'expected_db_path' => null,
    'resolved_db_path' => null,
    'file_exists' => false,
    'file_size' => 0,
    'file_mtime' => null,
    'users_count' => null,
    'rexwe7' => null,
    'all_users_sample' => [],
    'menus_count' => null,
    'other_sqlite_files' => [],
    'error' => null,
];

try {
    if (file_exists(__DIR__ . '/config/config.php')) {
        require_once __DIR__ . '/config/config.php';
    }
    if (defined('DB_PATH')) {
        $report['expected_db_path'] = DB_PATH;
        $real = realpath(DB_PATH);
        $report['resolved_db_path'] = $real ?: DB_PATH;
        if (file_exists(DB_PATH)) {
            $report['file_exists'] = true;
            $report['file_size'] = filesize(DB_PATH);
            $report['file_mtime'] = date('c', filemtime(DB_PATH));
        }
    }

    // Proje içindeki tüm sqlite/db dosyalarını bul
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->isFile() && preg_match('/\.(sqlite|sqlite3|db)$/i', $file->getFilename())) {
            $report['other_sqlite_files'][] = [
                'path' => $file->getPathname(),
                'size' => $file->getSize(),
                'mtime' => date('c', $file->getMTime()),
            ];
        }
    }

    // Bağlantı ve sadece okuma sorguları
    if (file_exists(__DIR__ . '/core/database.php')) {
        require_once __DIR__ . '/core/database.php';
        $pdo = function_exists('get_db') ? get_db() : (isset($pdo) ? $pdo : null);
        if (!$pdo && $report['file_exists']) {
            $pdo = new PDO('sqlite:' . $report['resolved_db_path']);
        }
        if ($pdo) {
            $report['users_count'] = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
            $stmt = $pdo->prepare("SELECT id, username, role, is_owner, active, daily_limit FROM users WHERE LOWER(username) = 'rexwe7'");
            $stmt->execute();
            $report['rexwe7'] = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

            $stmt2 = $pdo->query("SELECT id, username, role, is_owner, active FROM users ORDER BY id DESC LIMIT 10");
            $report['all_users_sample'] = $stmt2->fetchAll(PDO::FETCH_ASSOC);

            $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
            if (in_array('menus', $tables, true)) {
                $report['menus_count'] = (int)$pdo->query("SELECT COUNT(*) FROM menus")->fetchColumn();
            }
        }
    }
} catch (Throwable $e) {
    $report['error'] = $e->getMessage();
}

echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
