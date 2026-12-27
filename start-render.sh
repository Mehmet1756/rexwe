#!/bin/sh
set -e

mkdir -p /app/tmp /app/data /app/uploads /app/storage

PORT="${PORT:-10000}"

echo "[REXWE] Telegram bot başlatılıyor..."
php -d opcache.enable_cli=0 telegram_bot.php &

echo "[REXWE] Web sunucusu başlatılıyor..."
exec php \
  -d opcache.enable=0 \
  -d opcache.enable_cli=0 \
  -d sys_temp_dir=/app/tmp \
  -S "0.0.0.0:${PORT}" \
  router.php
