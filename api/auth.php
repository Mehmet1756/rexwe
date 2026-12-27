<?php
declare(strict_types=1);


function api_login(array $in): never {
    $db = db();

    $username = trim((string)($in['username'] ?? ''));
    $password = (string)($in['password'] ?? '');

    if ($username === '' || $password === '') {
        api_reply(['ok' => false, 'error' => 'Kullanıcı adı ve şifre gerekli.'], 400);
    }

    $u = $db->prepare("SELECT * FROM users WHERE username = ? AND active = 1 LIMIT 1");
    $u->execute([$username]);
    $user = $u->fetch(PDO::FETCH_ASSOC);

    if (!$user || !password_verify($password, (string)$user['password'])) {
        $ip = get_client_ip();

        $ipKey = 'login-ip-fail:' . hash('sha256', $ip);
        $accountKey = 'login-account-fail:' .
            hash('sha256', $ip . '|' . strtolower($username));

        if (!rate_limit($ipKey, 40, 900) ||
            !rate_limit($accountKey, 8, 900)) {
            api_reply([
                'ok' => false,
                'error' => 'Çok fazla başarısız giriş. Daha sonra tekrar dene.'
            ], 429);
        }

        api_reply([
            'ok' => false,
            'error' => 'Kullanıcı adı veya şifre hatalı.'
        ], 401);
    }

    $isPriv = (($user['role'] ?? '') === 'admin') || !empty($user['is_owner']);
    $twofa = false;
    $chatId = '';

    if ($isPriv) {
        if (function_exists('rx_setting_get')) {
            $twofa = rx_setting_get('tg_2fa_enabled', '0') === '1';
        }
        if ($twofa && defined('TG_ADMIN_ID')) {
            $chatId = (string)TG_ADMIN_ID;
        }
    } else {
        $twofa = !empty($user['tg_2fa_enabled']);
        $chatId = trim((string)($user['tg_chat_id'] ?? ''));
    }

    if ($twofa) {
        if ($chatId === '' || !function_exists('rx_tg_send')) {
            api_reply(['ok' => false, 'error' => 'Telegram 2FA kullanılamıyor. Yöneticiyle iletişime geç.'], 503);
        }

        $db->exec("
            CREATE TABLE IF NOT EXISTS api_2fa_challenges (
                id TEXT PRIMARY KEY,
                user_id INTEGER NOT NULL,
                code_hash TEXT NOT NULL,
                expires_at INTEGER NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0,
                created_at INTEGER NOT NULL,
                consumed_at INTEGER DEFAULT NULL
            )
        ");

        $challenge = bin2hex(random_bytes(32));
        $code = (string)random_int(100000, 999999);
        $now = time();

        $db->prepare("
            INSERT INTO api_2fa_challenges
            (id, user_id, code_hash, expires_at, attempts, created_at)
            VALUES (?, ?, ?, ?, 0, ?)
        ")->execute([
            $challenge,
            (int)$user['id'],
            hash('sha256', $challenge . ':' . $code),
            $now + 300,
            $now
        ]);

        $sent = rx_tg_send(
            $chatId,
            "🔐 <b>REXWE giriş doğrulaması</b>\n\n"
            . "Kodun: <code>{$code}</code>\n"
            . "Bu kod 5 dakika geçerlidir.\n"
            . "Kodu kimseyle paylaşma."
        );

        if ($sent === false || (is_array($sent) && empty($sent['ok']))) {
            $db->prepare("DELETE FROM api_2fa_challenges WHERE id = ?")->execute([$challenge]);
            api_reply(['ok' => false, 'error' => 'Telegram kodu gönderilemedi.'], 503);
        }

        api_reply([
            'ok' => true,
            'two_factor_required' => true,
            'challenge_id' => $challenge,
            'expires_in' => 300
        ]);
    }

    $tokens = issue_tokens((int)$user['id']);

    api_reply([
        'ok' => true,
        'tokens' => $tokens
    ]);
}

function api_verify_2fa(array $in): never {
    $db = db();

    $challenge = trim((string)($in['challenge_id'] ?? ''));
    $code = trim((string)($in['code'] ?? ''));

    if (!preg_match('/^[a-f0-9]{64}$/', $challenge) ||
        !preg_match('/^[0-9]{6}$/', $code)) {
        api_reply(['ok' => false, 'error' => 'Doğrulama bilgileri geçersiz.'], 400);
    }

    try {
        // SQLite yazma kilidini doğrulama başlamadan al.
        $db->exec('BEGIN IMMEDIATE');

        $q = $db->prepare(
            "SELECT * FROM api_2fa_challenges WHERE id = ? LIMIT 1"
        );
        $q->execute([$challenge]);
        $row = $q->fetch(PDO::FETCH_ASSOC);

        if (!$row ||
            !empty($row['consumed_at']) ||
            (int)$row['expires_at'] < time() ||
            (int)$row['attempts'] >= 5) {
            $db->exec('ROLLBACK');
            api_reply([
                'ok' => false,
                'error' => 'Kod geçersiz, süresi dolmuş veya kullanım sınırına ulaşılmış.'
            ], 401);
        }

        // Deneme sayısını yalnızca geçerli ve kullanılmamış challenge için artır.
        $update = $db->prepare("
            UPDATE api_2fa_challenges
            SET attempts = attempts + 1
            WHERE id = ?
              AND consumed_at IS NULL
              AND expires_at >= ?
              AND attempts < 5
        ");
        $update->execute([$challenge, time()]);

        if ($update->rowCount() !== 1) {
            $db->exec('ROLLBACK');
            api_reply(['ok' => false, 'error' => 'Challenge artık kullanılamıyor.'], 401);
        }

        $expected = hash('sha256', $challenge . ':' . $code);

        if (!hash_equals((string)$row['code_hash'], $expected)) {
            $db->exec('COMMIT');
            api_reply(['ok' => false, 'error' => 'Doğrulama kodu hatalı.'], 401);
        }

        // Challenge yalnızca bir defa tüketilebilir.
        $consume = $db->prepare("
            UPDATE api_2fa_challenges
            SET consumed_at = ?
            WHERE id = ?
              AND consumed_at IS NULL
              AND expires_at >= ?
        ");
        $now = time();
        $consume->execute([$now, $challenge, $now]);

        if ($consume->rowCount() !== 1) {
            $db->exec('ROLLBACK');
            api_reply(['ok' => false, 'error' => 'Challenge daha önce kullanılmış.'], 401);
        }

        $userId = (int)$row['user_id'];

        if ($userId <= 0) {
            $db->exec('ROLLBACK');
            api_reply(['ok' => false, 'error' => 'Kullanıcı doğrulanamadı.'], 401);
        }

        $db->exec('COMMIT');

    } catch (Throwable $e) {
        try {
            $db->exec('ROLLBACK');
        } catch (Throwable $ignored) {
        }

        error_log('REXWE 2FA verification error: ' . $e->getMessage());

        api_reply([
            'ok' => false,
            'error' => 'Doğrulama işlemi tamamlanamadı.'
        ], 500);
    }

    // Challenge tüketildikten sonra token üret.
    $tokens = issue_tokens($userId);

    $db->prepare("
        UPDATE tokens
        SET twofa_verified_at = ?
        WHERE id = ?
    ")->execute([time(), $tokens['token_id']]);

    api_reply([
        'ok' => true,
        'tokens' => $tokens
    ]);
}

function api_register(array $in): never {
    if (!PUBLIC_REGISTRATION) {
        api_reply(['ok' => false, 'error' => 'registration_closed'], 403);
    }

    if (!rate_limit('register-ip:' . get_client_ip(), 3, 3600)) {
        api_reply(['ok' => false, 'error' => 'rate_limited'], 429);
    }

    $name = trim((string)($in['username'] ?? ''));
    $pass = (string)($in['password'] ?? '');

    if (!preg_match('/^[a-zA-Z0-9_-]{3,32}$/', $name) || strlen($pass) < 12) {
        api_reply(['ok' => false, 'error' => 'invalid_registration_data'], 422);
    }

    try {
        $s = db()->prepare(
            "INSERT INTO users(username, password, role, daily_limit, is_owner)
             VALUES(?, ?, 'user', ?, 0)"
        );
        $s->execute([$name, password_hash($pass, PASSWORD_DEFAULT), DAILY_DEFAULT_LIMIT]);
    } catch (PDOException $e) {
        api_reply(['ok' => false, 'error' => 'username_unavailable'], 409);
    }

    $uid = (int)db()->lastInsertId();
    api_log($uid, 'registered');
    api_reply(['ok' => true, 'message' => 'registered'], 201);
}


function api_refresh(array $in): never {
    $refresh = (string)($in['refresh_token'] ?? '');

    if (!preg_match('/^[a-f0-9]{96}$/i', $refresh)) {
        api_reply(['ok' => false, 'error' => 'invalid_refresh_token'], 401);
    }

    $db = db();
    $refreshHash = hash('sha256', $refresh);

    $s = $db->prepare(
        "SELECT t.*, u.role, u.is_owner, u.tg_2fa_enabled, u.active
         FROM tokens t
         JOIN users u ON u.id = t.user_id
         WHERE t.refresh_hash = ?
           AND t.refresh_expires_at > ?
           AND t.revoked_at IS NULL
           AND u.active = 1
         LIMIT 1"
    );
    $s->execute([$refreshHash, time()]);
    $old = $s->fetch(PDO::FETCH_ASSOC);

    if (!$old) {
        api_reply(['ok' => false, 'error' => 'invalid_refresh_token'], 401);
    }

    if (api_2fa_is_required_for_user($old) && empty($old['twofa_verified_at'])) {
        api_reply(['ok' => false, 'error' => 'two_factor_required'], 403);
    }

    $newAccess = bin2hex(random_bytes(32));
    $newRefresh = bin2hex(random_bytes(48));
    $now = time();

    $q = $db->prepare(
        "UPDATE tokens
         SET access_hash = ?, refresh_hash = ?, expires_at = ?,
             refresh_expires_at = ?
         WHERE id = ? AND refresh_hash = ? AND revoked_at IS NULL"
    );

    $q->execute([
        hash('sha256', $newAccess),
        hash('sha256', $newRefresh),
        $now + ACCESS_TTL,
        $now + REFRESH_TTL,
        $old['id'],
        $refreshHash
    ]);

    if ($q->rowCount() !== 1) {
        api_reply(['ok' => false, 'error' => 'refresh_reuse_detected'], 401);
    }

    api_reply(['ok' => true, 'tokens' => [
        'access_token' => $newAccess,
        'refresh_token' => $newRefresh,
        'expires_in' => ACCESS_TTL
    ]]);
}

function api_logout(): never {
    $u = api_require_user();
    db()->prepare("UPDATE tokens SET revoked_at = ? WHERE id = ?")
        ->execute([time(), $u['token_id']]);
    api_log((int)$u['id'], 'api_logout');
    api_reply(['ok' => true]);
}

function api_ping(): never {
    $u = api_require_user();
    if ($u['role'] !== 'admin') {
        $day = date('Y-m-d');
        db()->prepare(
            "INSERT INTO usage(user_id, day, count) VALUES(?, ?, 1)
             ON CONFLICT(user_id, day) DO UPDATE SET count = count + 1"
        )->execute([$u['id'], $day]);

        $s = db()->prepare("SELECT count FROM usage WHERE user_id = ? AND day = ?");
        $s->execute([$u['id'], $day]);
        $used = (int)$s->fetchColumn();

        if ($used > (int)$u['daily_limit']) {
            api_reply(['ok' => false, 'error' => 'daily_limit_exceeded'], 429);
        }
    }
    api_reply(['ok' => true, 'message' => 'pong']);
}

function api_me(): never {
    $u = api_require_user();
    // Yalnızca güvenli ve arayüzün ihtiyaç duyduğu alanları döndür (allowlist)
    $safeUser = [
        'id'          => (int)$u['id'],
        'username'    => (string)$u['username'],
        'role'        => (string)($u['role'] ?? 'user'),
        'avatar'      => $u['avatar'] ?? null,
        'daily_limit' => (int)($u['daily_limit'] ?? DAILY_DEFAULT_LIMIT),
        'vip_until'   => (int)($u['vip_until'] ?? 0),
        'bonus_quota' => (int)($u['bonus_quota'] ?? 0),
        'is_owner'    => (int)($u['is_owner'] ?? 0) === 1,
        'created_at'  => $u['created_at'] ?? null,
    ];
    api_reply(['ok' => true, 'user' => $safeUser]);
}


function api_web_session(array $in): never {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';

    if ($origin !== '') {
        $originHost = parse_url($origin, PHP_URL_HOST);
        if (!$originHost || strtolower($originHost) !== strtolower(explode(':', $host)[0])) {
            api_reply(['ok' => false, 'error' => 'origin_rejected'], 403);
        }
    }

    $access = (string)($in['access_token'] ?? '');

    if (!preg_match('/^[a-f0-9]{64}$/i', $access)) {
        api_reply(['ok' => false, 'error' => 'invalid_access_token'], 401);
    }

    $db = db();
    $s = $db->prepare(
        "SELECT t.id AS token_id, t.twofa_verified_at,
                u.id, u.username, u.role, u.is_owner, u.tg_2fa_enabled
         FROM tokens t
         JOIN users u ON u.id = t.user_id
         WHERE t.access_hash = ?
           AND t.expires_at > ?
           AND t.revoked_at IS NULL
           AND u.active = 1
         LIMIT 1"
    );
    $s->execute([hash('sha256', $access), time()]);
    $u = $s->fetch(PDO::FETCH_ASSOC);

    if (!$u) {
        api_reply(['ok' => false, 'error' => 'invalid_access_token'], 401);
    }

    if (api_2fa_is_required_for_user($u) && empty($u['twofa_verified_at'])) {
        api_reply(['ok' => false, 'error' => 'two_factor_required'], 403);
    }

    session_regenerate_id(true);

    $_SESSION = [
        'uid' => (int)$u['id'],
        'role' => $u['role'],
        'username' => $u['username'],
        'token_id' => (int)$u['token_id'],
        'tg_2fa_verified_uid' => (int)$u['id'],
        'csrf' => bin2hex(random_bytes(32))
    ];

    if (function_exists('rx_set_user_cookies')) {
        rx_set_user_cookies((int)$u['id']);
    }

    api_log((int)$u['id'], 'web_login_encrypted');
    api_reply(['ok' => true, 'message' => 'session_created']);
}

function api_luhn_check(array $in): never {
    $u = current_user();
    if (!$u) {
        api_reply(['ok' => false, 'error' => 'unauthorized'], 401);
    }

    $values = $in['values'] ?? [];
    if (!is_array($values) || count($values) < 1 || count($values) > 100) {
        api_reply(['ok' => false, 'error' => 'invalid_list'], 422);
    }

    $results = [];
    $valid   = 0;
    $invalid = 0;

    foreach ($values as $value) {
        $value = trim((string)$value);
        if (!preg_match('/^TEST-(\d{10,12})$/', $value, $m)) {
            api_reply(['ok' => false, 'error' => 'synthetic_test_format_required'], 422);
        }

        $digits = $m[1];
        $sum    = 0;
        $double = false;

        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $n = (int)$digits[$i];
            if ($double) {
                $n *= 2;
                if ($n > 9) $n -= 9;
            }
            $sum += $n;
            $double = !$double;
        }

        $ok = ($sum % 10 === 0);
        if ($ok) $valid++;
        else $invalid++;

        $results[] = ['value' => $value, 'valid' => $ok];
    }

    api_log((int)$u['id'], 'luhn_check', 'synthetic_count=' . count($results));
    api_reply([
        'ok'      => true,
        'total'   => count($results),
        'valid'   => $valid,
        'invalid' => $invalid,
        'results' => $results
    ]);
}
