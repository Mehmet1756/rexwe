<?php
declare(strict_types=1);

require_once __DIR__.'/core/functions.php';
require_once __DIR__.'/core/auth.php';

if (current_user()) redirect('/index.php');
?>
<!doctype html>
<html lang="tr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>REXWE Kayıt Ol</title>
  <link rel="stylesheet" href="/assets/login10/css/style.css">
  <style>
    :root {
      color-scheme: dark;
      --bg: #09090b;
      --surface: #121216;
      --surface-hover: #18181f;
      --border: #27272f;
      --text: #f4f4f5;
      --muted: #a1a1aa;
      --accent: #34d399;
      --accent-hover: #10b981;
      --danger: #fb7185;
    }

    html, body {
      background: var(--bg) !important;
      color: var(--text) !important;
      font-family: "DM Sans", system-ui, -apple-system, sans-serif;
      margin: 0;
      min-height: 100vh;
    }

    .cl-login10-demo {
      background:
        radial-gradient(circle at top, rgba(52, 211, 153, 0.12), transparent 45%),
        var(--bg) !important;
      min-height: 100vh;
      display: grid;
      place-items: center;
      padding: 20px;
    }

    .cl-login10 {
      background: var(--surface) !important;
      border: 1px solid var(--border) !important;
      border-radius: 18px !important;
      box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55) !important;
      color: var(--text) !important;
    }

    .cl-login10__brand,
    .cl-login10__title,
    .cl-login10__label {
      color: var(--text) !important;
    }

    .cl-login10__tagline,
    .cl-login10__swap {
      color: var(--muted) !important;
    }

    .cl-login10__input {
      background: var(--bg) !important;
      border: 1px solid var(--border) !important;
      color: var(--text) !important;
      border-radius: 10px !important;
    }

    .cl-login10__input::placeholder {
      color: #52525b !important;
    }

    .cl-login10__input:focus {
      border-color: var(--accent) !important;
      box-shadow: 0 0 0 3px rgba(52, 211, 153, 0.15) !important;
      outline: none !important;
    }

    .cl-login10__eye {
      color: var(--muted) !important;
      background: transparent !important;
    }

    .cl-login10__eye:hover {
      color: var(--accent) !important;
    }

    .cl-login10__submit {
      background: var(--accent) !important;
      color: #052e16 !important;
      font-weight: 700 !important;
      border-radius: 10px !important;
      border: 0 !important;
      transition: background 0.15s ease, transform 0.1s ease !important;
    }

    .cl-login10__submit:hover {
      background: var(--accent-hover) !important;
    }

    .cl-login10__submit:active {
      transform: scale(0.98);
    }

    .cl-login10__link {
      color: var(--accent) !important;
    }

    .cl-login10__link:hover {
      text-decoration: underline !important;
    }

    .cl-login10__error {
      color: var(--danger) !important;
      display: block;
      min-height: 1.25em;
      margin-top: -4px;
      margin-bottom: 8px;
      font-size: 13px;
    }

    .cl-login10__success {
      color: var(--accent) !important;
      display: block;
      min-height: 1.25em;
      margin-top: -4px;
      margin-bottom: 8px;
      font-size: 13px;
    }
  </style>
</head>
<body>
  <main class="cl-login10-demo">
    <section class="cl-login10" aria-label="REXWE kayıt">
      <header class="cl-login10__head">
        <span class="cl-login10__logo" aria-hidden="true">
          <svg viewBox="0 0 32 32" width="32" height="32">
            <circle cx="16" cy="16" r="16" fill="#18181f"/>
            <path d="M10 16a6 6 0 1 1 6 6" fill="none" stroke="#34d399" stroke-width="3.2" stroke-linecap="round"/>
            <circle cx="16" cy="22" r="2.4" fill="#10b981"/>
          </svg>
        </span>
        <p class="cl-login10__brand">REXWE</p>
        <p class="cl-login10__tagline">Yeni bir hesap oluştur.</p>
      </header>

      <div class="cl-login10__panels">
        <div class="cl-login10__panel" role="tabpanel" id="cl-login10-panel-register">
          <form class="cl-login10__form" id="registerForm" novalidate>
            <h1 class="cl-login10__title">Hesap oluştur</h1>

            <div class="cl-login10__field" data-field>
              <label class="cl-login10__label" for="username">Kullanıcı adı</label>
              <input class="cl-login10__input" id="username" name="username" type="text" autocomplete="username" required placeholder="Kullanıcı adın">
            </div>

            <div class="cl-login10__field" data-field>
              <div class="cl-login10__row">
                <label class="cl-login10__label" for="password">Parola</label>
              </div>
              <div class="cl-login10__pw">
                <input class="cl-login10__input" id="password" name="password" type="password" autocomplete="new-password" required placeholder="Parolan">
                <button class="cl-login10__eye" type="button" id="togglePw" aria-label="Parolayı göster" aria-pressed="false" aria-controls="password">
                  <svg class="cl-login10__eye-on" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                  <svg class="cl-login10__eye-off" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M10.6 5.1A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6C3.9 8.3 2 12 2 12s3.6 7 10 7a9.8 9.8 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                </button>
              </div>
            </div>

            <div class="cl-login10__field" data-field>
              <div class="cl-login10__row">
                <label class="cl-login10__label" for="password_confirm">Parola (tekrar)</label>
              </div>
              <div class="cl-login10__pw">
                <input class="cl-login10__input" id="password_confirm" name="password_confirm" type="password" autocomplete="new-password" required placeholder="Parolanı tekrar gir">
              </div>
            </div>

            <p id="registerMsg" class="cl-login10__error" role="alert"></p>

            <button class="cl-login10__submit" id="registerButton" type="submit">Kayıt ol</button>

            <p class="cl-login10__swap">Zaten hesabın var mı? <a class="cl-login10__link" href="/login.php">Giriş yap</a></p>
          </form>
        </div>
      </div>
    </section>
  </main>

  <script src="/assets/js/secure-api.js"></script>
  <script>
  // Şifre göster / gizle butonu
  const pwInput = document.getElementById('password');
  const pwConfirmInput = document.getElementById('password_confirm');
  const togglePw = document.getElementById('togglePw');
  togglePw.addEventListener('click', () => {
      const show = pwInput.type === 'password';
      pwInput.type = show ? 'text' : 'password';
      pwConfirmInput.type = show ? 'text' : 'password';
      togglePw.setAttribute('aria-pressed', String(show));
      togglePw.setAttribute('aria-label', show ? 'Parolayı gizle' : 'Parolayı göster');
  });

  // REXWE şifreli kayıt işlemi
  const form = document.getElementById('registerForm');
  const button = document.getElementById('registerButton');
  const msgBox = document.getElementById('registerMsg');

  form.addEventListener('submit', async (event) => {
      event.preventDefault();
      msgBox.className = 'cl-login10__error';
      msgBox.textContent = '';

      const username = form.elements.username.value.trim();
      const password = form.elements.password.value;
      const passwordConfirm = form.elements.password_confirm.value;

      if (!username || !password) {
          msgBox.textContent = 'Kullanıcı adı ve parola gerekli.';
          return;
      }

      if (password !== passwordConfirm) {
          msgBox.textContent = 'Parolalar eşleşmiyor.';
          return;
      }

      button.disabled = true;
      button.textContent = 'Kayıt olunuyor...';

      try {
          const res = await RexweSecureAPI.request({
              action: 'register',
              username,
              password
          });

          if (!res.data.ok) {
              throw new Error(res.data.error || 'Kayıt başarısız.');
          }

          msgBox.className = 'cl-login10__success';
          msgBox.textContent = 'Hesap oluşturuldu! Giriş sayfasına yönlendiriliyorsun...';
          form.reset();

          setTimeout(() => {
              location.replace('/login.php');
          }, 1200);

      } catch (error) {
          msgBox.textContent = error.message || 'Bağlantı hatası.';
          button.disabled = false;
          button.textContent = 'Kayıt ol';
      }
  });
  </script>
</body>
</html>
