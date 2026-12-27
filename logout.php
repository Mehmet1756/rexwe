<?php
declare(strict_types=1);
require_once __DIR__.'/core/functions.php';
require_once __DIR__.'/core/csrf.php';

if ($_SERVER['REQUEST_METHOD']!=='POST') {
    http_response_code(405);
    exit('POST required');
}
csrf_check();

if (!empty($_SESSION['token_id'])) {
    db()->prepare("UPDATE tokens SET revoked_at=? WHERE id=? AND revoked_at IS NULL")
        ->execute([time(),$_SESSION['token_id']]);
}
if (!empty($_SESSION['uid'])) log_event((int)$_SESSION['uid'],'web_logout');

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(),'',time()-42000,$p['path'],$p['domain'] ?? '',
        $p['secure'],$p['httponly']);
}
session_destroy();
header('Location: /login.php');
exit;