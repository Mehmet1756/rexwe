<?php
require_once __DIR__.'/../core/functions.php';
$u = require_admin();
page_header('Yönetici Paneli',$u);
?>
<section class="hero"><h1>Yönetici paneli</h1>
<p>Sistem yönetim merkezine hoş geldin.</p></section>
<div class="grid">
<?php
$stats = [
 ['Kullanıcılar','SELECT COUNT(*) FROM users'],
 ['Aktif tokenlar','SELECT COUNT(*) FROM tokens WHERE revoked_at IS NULL'],
 ['Lisanslar','SELECT COUNT(*) FROM licenses'],
 ['Menüler','SELECT COUNT(*) FROM menus']
];
foreach($stats as [$label,$sql]):
?>
<section class="panel"><h3><?=h($label)?></h3>
<strong><?=number_format((int)db()->query($sql)->fetchColumn())?></strong></section>
<?php endforeach; ?>
</div>
<?php page_footer(); ?>