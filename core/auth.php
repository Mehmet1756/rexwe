<?php
declare(strict_types=1);

function issue_tokens(int $uid): array {
    $db = db();
    $now = time();

    $access = bin2hex(random_bytes(32));
    $refresh = bin2hex(random_bytes(48));

    $db->beginTransaction();
    try {
        $db->prepare(
            "UPDATE tokens SET revoked_at=?
             WHERE user_id=? AND revoked_at IS NULL"
        )->execute([$now,$uid]);

        $s = $db->prepare(
            "INSERT INTO tokens
             (user_id,access_hash,refresh_hash,expires_at,refresh_expires_at)
             VALUES(?,?,?,?,?)"
        );
        $s->execute([
            $uid,
            hash('sha256',$access),
            hash('sha256',$refresh),
            $now + ACCESS_TTL,
            $now + REFRESH_TTL
        ]);
        $id = (int)$db->lastInsertId();
        $db->commit();

        return [
            'token_id'=>$id,
            'access_token'=>$access,
            'refresh_token'=>$refresh,
            'expires_in'=>ACCESS_TTL
        ];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function bearer_token(): ?string {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/^Bearer\s+([a-f0-9]{64})$/i',$header,$m)) {
        return $m[1];
    }
    return null;
}


function api_2fa_is_required_for_user(array $u): bool {
    $isPriv = (($u['role'] ?? '') === 'admin') || !empty($u['is_owner']);

    if ($isPriv) {
        return function_exists('rx_setting_get')
            && rx_setting_get('tg_2fa_enabled', '0') === '1';
    }

    return !empty($u['tg_2fa_enabled']);
}

function api_user(): ?array {
    $token = bearer_token();
    if (!$token) return null;

    $s = db()->prepare(
        "SELECT u.*,t.id AS token_id,t.twofa_verified_at
         FROM tokens t JOIN users u ON u.id=t.user_id
         WHERE t.access_hash=? AND t.expires_at>?
         AND t.revoked_at IS NULL AND u.active=1 LIMIT 1"
    );
    $s->execute([hash('sha256',$token),time()]);
    return $s->fetch() ?: null;
}

function api_require_user(): array {
    $u = api_user();

    if (!$u) {
        api_reply(['ok'=>false,'error'=>'unauthorized'],401);
    }

    if (api_2fa_is_required_for_user($u) && empty($u['twofa_verified_at'])) {
        api_reply(['ok'=>false,'error'=>'two_factor_required'],403);
    }

    return $u;
}