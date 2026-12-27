<?php
declare(strict_types=1);

function api_menus(): never {
    $u = api_require_user();
    $s = db()->prepare(
        "SELECT id,title,url,icon,role,sort_order FROM menus
         WHERE active=1 AND (role='user' OR role=?)
         ORDER BY sort_order"
    );
    $s->execute([$u['role']]);
    api_reply(['ok'=>true,'menus'=>$s->fetchAll()]);
}