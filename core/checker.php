<?php
// core/checker.php — tgo_login.py'yi çağırır, sonucu normalize eder
function tgo_check(string $combo): array {
    $py = '/usr/bin/python3';
    $script = __DIR__ . '/../tgo_login.py';
    $cmd = sprintf('%s %s %s 2>&1', escapeshellcmd($py), escapeshellarg($script), escapeshellarg($combo));
    $out = shell_exec($cmd);
    if (!$out) return ['result' => 'ERROR', 'http' => 0, 'error' => 'python bos cikti'];
    $data = json_decode(trim($out), true);
    if (!is_array($data)) return ['result' => 'ERROR', 'http' => 0, 'error' => 'json parse hatasi', 'raw' => substr($out,0,200)];
    if (!empty($data['ok']) && !empty($data['result'])) {
        return ['result' => $data['result'], 'http' => $data['http'] ?? 0];
    }
    return ['result' => 'ERROR', 'http' => 0, 'error' => $data['error'] ?? 'bilinmeyen'];
}
