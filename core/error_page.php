<?php
declare(strict_types=1);

if (!function_exists('rexwe_render_error')) {
    function rexwe_render_error(int $code, string $title = '', string $message = ''): void
    {
        $defaults = [
            403 => ['Yetkisiz Erişim', 'Bu sayfayı görüntülemek için gerekli yetkiye sahip değilsiniz.'],
            404 => ['Sayfa Bulunamadı', 'Aradığınız sayfa taşınmış veya silinmiş olabilir.'],
            500 => ['Sunucu Hatası', 'İşleminiz sırasında beklenmedik bir hata oluştu. Lütfen biraz sonra tekrar deneyin.'],
            503 => ['Bakım Modu', 'Sistem şu anda bakım çalışmasındadır. Kısa süre içinde yeniden açılacaktır.'],
        ];

        [$defTitle, $defMsg] = $defaults[$code] ?? ['Hata', 'Bir hata oluştu.'];
        $safeTitle = htmlspecialchars($title !== '' ? $title : $defTitle, ENT_QUOTES, 'UTF-8');
        $safeMsg = htmlspecialchars($message !== '' ? $message : $defMsg, ENT_QUOTES, 'UTF-8');

        if (!headers_sent()) {
            http_response_code($code);
            header('Content-Type: text/html; charset=utf-8');
        }
        ?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= (int)$code ?> — <?= $safeTitle ?> | REXWE</title>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #09090b; color: #f4f4f5; display: grid; place-items: center; min-height: 100vh; padding: 20px; box-sizing: border-box; }
        .card { max-width: 440px; width: 100%; background: #18181b; border: 1px solid #27272a; border-radius: 14px; padding: 28px; text-align: center; }
        .code { font-size: 52px; font-weight: 800; color: #a1a1aa; line-height: 1; margin-bottom: 10px; }
        h1 { font-size: 20px; margin: 0 0 10px; }
        p { font-size: 14px; color: #d4d4d8; margin: 0 0 22px; line-height: 1.5; }
        a { display: inline-block; padding: 10px 18px; border-radius: 8px; background: #2563eb; color: #fff; text-decoration: none; font-weight: 600; font-size: 14px; }
        a:hover { background: #1d4ed8; }
    </style>
</head>
<body>
    <main class="card" role="alert">
        <div class="code"><?= (int)$code ?></div>
        <h1><?= $safeTitle ?></h1>
        <p><?= $safeMsg ?></p>
        <a href="/index.php">Ana Sayfaya Dön</a>
    </main>
</body>
</html>
<?php
        exit;
    }
}
