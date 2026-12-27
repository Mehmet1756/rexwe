<?php
declare(strict_types=1);

function api_users(): never {
    $u = api_require_user();
    if ($u['role'] !== 'admin') api_reply(['ok'=>false,'error'=>'forbidden'],403);

    $rows = db()->query(
        "SELECT id,username,role,daily_limit,active,created_at
         FROM users ORDER BY id DESC"
    )->fetchAll();

    api_reply(['ok'=>true,'users'=>$rows]);
}