<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

function db(): PDO {
    static $db = null;

    if ($db instanceof PDO) {
        return $db;
    }

    $db = new PDO('sqlite:' . DB_PATH);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec('PRAGMA journal_mode = WAL');
    $db->exec('PRAGMA synchronous = NORMAL');
    $db->exec('PRAGMA busy_timeout = 5000');

    $schemaPath = __DIR__ . '/../database/schema.sql';

    if (!is_file($schemaPath) || !is_readable($schemaPath)) {
        throw new RuntimeException('Veritabanı şema dosyası bulunamadı.');
    }

    $schema = file_get_contents($schemaPath);

    if ($schema === false || trim($schema) === '') {
        throw new RuntimeException('Veritabanı şema dosyası boş veya okunamıyor.');
    }

    $db->exec($schema);

    return $db;
}

db();
