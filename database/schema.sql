CREATE TABLE IF NOT EXISTS api_2fa_challenges (
                id TEXT PRIMARY KEY,
                user_id INTEGER NOT NULL,
                code_hash TEXT NOT NULL,
                expires_at INTEGER NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0,
                created_at INTEGER NOT NULL,
                consumed_at INTEGER DEFAULT NULL
            );

CREATE TABLE IF NOT EXISTS api_limits (
            bucket TEXT PRIMARY KEY,
            started INTEGER NOT NULL,
            count INTEGER NOT NULL DEFAULT 0
        );

CREATE TABLE IF NOT EXISTS api_nonces (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    fingerprint TEXT NOT NULL UNIQUE,
    created_at INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS banned_identifiers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    type TEXT NOT NULL,            -- 'ip' veya 'fp'
    value TEXT NOT NULL,
    reason TEXT DEFAULT '',
    banned_by INTEGER,
    created_at TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE(type, value)
);

CREATE TABLE IF NOT EXISTS chat_messages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    username TEXT NOT NULL,
    role TEXT DEFAULT 'user',
    message TEXT DEFAULT '',
    image_path TEXT DEFAULT '',
    created_at TEXT DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS devices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            device_name TEXT,
            key_hash TEXT NOT NULL,
            active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP,
            last_seen INTEGER
        );

CREATE TABLE IF NOT EXISTS licenses (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 user_id INTEGER NOT NULL,
 code_hash TEXT NOT NULL,
 label TEXT,
 active INTEGER DEFAULT 1,
 created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS logs (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 user_id INTEGER,
 event TEXT NOT NULL,
 detail TEXT,
 created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS menu_rate_hits (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        menu_url TEXT NOT NULL,
        user_id INTEGER NOT NULL,
        hit_at INTEGER NOT NULL
    );

CREATE TABLE IF NOT EXISTS menu_rates (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        menu_url TEXT NOT NULL UNIQUE,
        rate_seconds REAL NOT NULL DEFAULT 0
    );

CREATE TABLE IF NOT EXISTS menus (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            url TEXT NOT NULL,
            icon TEXT DEFAULT 'circle',
            role TEXT NOT NULL DEFAULT 'user',
            active INTEGER NOT NULL DEFAULT 1,
            sort_order INTEGER NOT NULL DEFAULT 0
        , rate_limit REAL DEFAULT 2.0);

CREATE TABLE IF NOT EXISTS promo_codes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT UNIQUE NOT NULL,
    vip_hours INTEGER DEFAULT 0,
    bonus_quota INTEGER DEFAULT 0,
    max_uses INTEGER DEFAULT 1,
    used_count INTEGER DEFAULT 0,
    active INTEGER DEFAULT 1,
    created_by INTEGER,
    created_at TEXT DEFAULT (datetime('now','localtime'))
);

CREATE TABLE IF NOT EXISTS promo_uses (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    promo_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    used_at TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE(promo_id, user_id)
);

CREATE TABLE IF NOT EXISTS rx_api_rate_limits (
            rate_key TEXT PRIMARY KEY,
            window_start INTEGER NOT NULL,
            attempts INTEGER NOT NULL
        );

CREATE TABLE IF NOT EXISTS rx_checker_rl (
    user_id INTEGER PRIMARY KEY,
    last_req REAL NOT NULL
);

CREATE TABLE IF NOT EXISTS rx_settings (k TEXT PRIMARY KEY, v TEXT NOT NULL DEFAULT "");

CREATE TABLE IF NOT EXISTS tg_link_challenges (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    user_id INTEGER NOT NULL,
                    code_hash TEXT NOT NULL UNIQUE,
                    expires_at INTEGER NOT NULL,
                    attempts INTEGER NOT NULL DEFAULT 0,
                    created_at INTEGER NOT NULL,
                    consumed_at INTEGER DEFAULT NULL
                );

CREATE TABLE IF NOT EXISTS tokens (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 user_id INTEGER NOT NULL,
 access_hash TEXT NOT NULL,
 refresh_hash TEXT NOT NULL,
 expires_at INTEGER NOT NULL,
 created_at TEXT DEFAULT CURRENT_TIMESTAMP
, revoked_at INTEGER, refresh_expires_at INTEGER NOT NULL DEFAULT 0, twofa_verified_at INTEGER DEFAULT NULL);

CREATE TABLE IF NOT EXISTS usage (
 user_id INTEGER NOT NULL,
 day TEXT NOT NULL,
 count INTEGER NOT NULL DEFAULT 0,
 PRIMARY KEY(user_id, day)
);

CREATE TABLE IF NOT EXISTS used_chat_tokens (
    token TEXT PRIMARY KEY,
    user_id INTEGER NOT NULL,
    created_at INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS user_devices (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    ip TEXT NOT NULL,
    device_name TEXT DEFAULT '',
    fingerprint TEXT DEFAULT '',
    user_agent TEXT DEFAULT '',
    last_seen TEXT DEFAULT (datetime('now','localtime')),
    UNIQUE(user_id, ip, fingerprint)
);

CREATE TABLE IF NOT EXISTS users (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 username TEXT UNIQUE NOT NULL,
 password TEXT NOT NULL,
 role TEXT NOT NULL DEFAULT 'user',
 daily_limit INTEGER NOT NULL DEFAULT 500,
 active INTEGER NOT NULL DEFAULT 1,
 created_at TEXT DEFAULT CURRENT_TIMESTAMP
, avatar TEXT DEFAULT NULL, is_owner INTEGER DEFAULT 0, permissions TEXT DEFAULT '', vip_until INTEGER DEFAULT 0, bonus_quota INTEGER DEFAULT 0, last_ip TEXT DEFAULT '', last_device TEXT DEFAULT '', last_fp TEXT DEFAULT '', frozen_reason TEXT DEFAULT '', totp_secret TEXT DEFAULT NULL, totp_enabled INTEGER DEFAULT 0, last_seen INTEGER NOT NULL DEFAULT 0, typing_until INTEGER NOT NULL DEFAULT 0, frozen_until INTEGER NOT NULL DEFAULT 0, tg_username TEXT NOT NULL DEFAULT "", tg_chat_id TEXT NOT NULL DEFAULT "", tg_2fa_enabled INTEGER NOT NULL DEFAULT 0);

CREATE INDEX IF NOT EXISTS idx_chat_created ON chat_messages(id DESC);

CREATE INDEX IF NOT EXISTS "idx_chat_created_at" ON "chat_messages" ("created_at");

CREATE INDEX IF NOT EXISTS idx_chat_messages_id ON chat_messages(id DESC);

CREATE INDEX IF NOT EXISTS "idx_chat_user_id" ON "chat_messages" ("user_id");

CREATE INDEX IF NOT EXISTS "idx_logs_created_at" ON "logs" ("created_at");

CREATE INDEX IF NOT EXISTS idx_logs_user_created ON logs(user_id, created_at);

CREATE INDEX IF NOT EXISTS "idx_logs_user_id" ON "logs" ("user_id");

CREATE INDEX IF NOT EXISTS "idx_menus_role" ON "menus" ("role");

CREATE INDEX IF NOT EXISTS idx_mrh_lookup ON menu_rate_hits(menu_url, user_id, hit_at DESC);

CREATE INDEX IF NOT EXISTS "idx_promo_code" ON "promo_codes" ("code");

CREATE INDEX IF NOT EXISTS idx_tokens_access_hash ON tokens(access_hash);

CREATE INDEX IF NOT EXISTS idx_tokens_refresh_hash ON tokens(refresh_hash);

CREATE INDEX IF NOT EXISTS idx_tokens_user_id ON tokens(user_id);

CREATE INDEX IF NOT EXISTS idx_used_tok_user ON used_chat_tokens(user_id, created_at);

CREATE INDEX IF NOT EXISTS idx_user_devices_user_seen ON user_devices(user_id, last_seen);

CREATE INDEX IF NOT EXISTS "idx_users_created_at" ON "users" ("created_at");

CREATE INDEX IF NOT EXISTS idx_users_last_seen ON users(last_seen);

CREATE INDEX IF NOT EXISTS idx_users_typing ON users(typing_until);

CREATE INDEX IF NOT EXISTS "idx_users_username" ON "users" ("username");

CREATE UNIQUE INDEX IF NOT EXISTS idx_users_username_nocase ON users(username COLLATE NOCASE);
