<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../core/functions.php';
require_once __DIR__ . '/../core/checker.php';
require_once __DIR__ . '/../core/checker_rate.php';

$body = json_decode(file_get_contents('php://input'), true);
$combo = $body['combo'] ?? '';

if (!$combo || strpos($combo, ':') === false) {
    echo json_encode(['result' => 'ERROR', 'http' => 0, 'error' => 'gecersiz combo']);
    exit;
}

$rate = rx_checker_rate_get();
$lastFile = __DIR__ . '/../data/checker_last.txt';
$last = (float)@file_get_contents($lastFile);
$now = microtime(true);
$wait = ($last + $rate) - $now;
if ($wait > 0) {
    usleep((int)($wait * 1_000_000));
}
file_put_contents($lastFile, (string)microtime(true));

$result = tgo_check($combo);
echo json_encode($result, JSON_UNESCAPED_UNICODE);
