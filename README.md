# REXWE

PHP + SQLite (`data/axiom.sqlite`) tabanlı web uygulaması.

## Yerel Çalıştırma (Termux)
cd ~/site
php -S 127.0.0.1:8080 router.php

## Ortam Değişkenleri (.env)
Gizli anahtarlar `.env` dosyasından `config/secret.php` aracılığıyla okunur (`RX_COOKIE_SECRET`, `TG_BOT_TOKEN`, `TG_CHAT_ID`). `.env` dosyası `.gitignore` ve `.htaccess` ile korunur.

## Test
php tests/smoke_test.php
