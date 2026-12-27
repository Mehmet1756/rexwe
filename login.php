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
  <title>REXWE Giriş</title>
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
  </style>
</head>
<body>
  <main class="cl-login10-demo">
    <section class="cl-login10" aria-label="REXWE hesabı">
      <header class="cl-login10__head">
        <span class="cl-login10__logo" aria-hidden="true">
          <svg viewBox="0 0 32 32" width="32" height="32">
            <circle cx="16" cy="16" r="16" fill="#18181f"/>
            <path d="M10 16a6 6 0 1 1 6 6" fill="none" stroke="#34d399" stroke-width="3.2" stroke-linecap="round"/>
            <circle cx="16" cy="22" r="2.4" fill="#10b981"/>
          </svg>
        </span>
        <p class="cl-login10__brand">REXWE</p>
        <p class="cl-login10__tagline">Hesabına güvenle giriş yap.</p>
      </header>

      <div class="cl-login10__panels">
        <div class="cl-login10__panel" role="tabpanel" id="cl-login10-panel-login">
          <form class="cl-login10__form" id="loginForm" novalidate>
            <h1 class="cl-login10__title">Tekrar hoş geldin</h1>

            <div class="cl-login10__field" data-field>
              <label class="cl-login10__label" for="username">Kullanıcı adı</label>
              <input class="cl-login10__input" id="username" name="username" type="text" autocomplete="username" required placeholder="Kullanıcı adın">
            </div>

            <div class="cl-login10__field" data-field>
              <div class="cl-login10__row">
                <label class="cl-login10__label" for="password">Parola</label>
              </div>
              <div class="cl-login10__pw">
                <input class="cl-login10__input" id="password" name="password" type="password" autocomplete="current-password" required placeholder="Parolan">
                <button class="cl-login10__eye" type="button" id="togglePw" aria-label="Parolayı göster" aria-pressed="false" aria-controls="password">
                  <svg class="cl-login10__eye-on" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                  <svg class="cl-login10__eye-off" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M10.6 5.1A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6C3.9 8.3 2 12 2 12s3.6 7 10 7a9.8 9.8 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>
                </button>
              </div>
            </div>

            <p id="loginError" class="cl-login10__error" role="alert"></p>

            <div id="twoFactorBox" hidden>
              <div class="cl-login10__field" data-field>
                <label class="cl-login10__label" for="twoFactorCode">Telegram doğrulama kodu</label>
                <input class="cl-login10__input" id="twoFactorCode"
                       type="text" inputmode="numeric" autocomplete="one-time-code"
                       maxlength="6" pattern="[0-9]{6}" placeholder="6 haneli kod">
              </div>
              <button class="cl-login10__submit" id="verifyTwoFactorButton" type="button">
                Kodu doğrula
              </button>
            </div>


            <button class="cl-login10__submit" id="loginButton" type="submit">Giriş yap</button>

            <p class="cl-login10__swap">Hesabın yok mu? <a class="cl-login10__link" href="/register.php">Kayıt ol</a></p>
          </form>
        </div>
      </div>
    </section>
  </main>

  <script src="/assets/js/secure-api.js"></script>
  <script>
  // Şifre göster / gizle butonu
  const pwInput = document.getElementById('password');
  const togglePw = document.getElementById('togglePw');
  togglePw.addEventListener('click', () => {
      const show = pwInput.type === 'password';
      pwInput.type = show ? 'text' : 'password';
      togglePw.setAttribute('aria-pressed', String(show));
      togglePw.setAttribute('aria-label', show ? 'Parolayı gizle' : 'Parolayı göster');
  });


  // REXWE iki aşamalı giriş
  const form = document.getElementById('loginForm');
  const button = document.getElementById('loginButton');
  const errorBox = document.getElementById('loginError');
  const twoFactorBox = document.getElementById('twoFactorBox');
  const twoFactorCode = document.getElementById('twoFactorCode');
  const verifyButton = document.getElementById('verifyTwoFactorButton');

  let pendingChallenge = null;

  async function createWebSession(tokens) {
      if (!tokens || !tokens.access_token) {
          throw new Error('Giriş tokenı alınamadı.');
      }

      const session = await RexweSecureAPI.request({
          action: 'web_session',
          access_token: tokens.access_token
      });

      if (!session.data.ok) {
          throw new Error(session.data.error || 'Oturum açılamadı.');
      }

      form.elements.password.value = '';
      twoFactorCode.value = '';
      location.replace('/index.php');
  }

  form.addEventListener('submit', async (event) => {
      event.preventDefault();
      errorBox.textContent = '';

      if (pendingChallenge) return;

      const username = form.elements.username.value.trim();
      const password = form.elements.password.value;

      if (!username || !password) {
          errorBox.textContent = 'Kullanıcı adı ve parola gerekli.';
          return;
      }

      button.disabled = true;
      button.textContent = 'Giriş yapılıyor...';

      try {
          const login = await RexweSecureAPI.request({
              action: 'login',
              username,
              password
          });

          if (!login.data.ok) {
              throw new Error(login.data.error || 'Giriş başarısız.');
          }

          if (login.data.two_factor_required === true) {
              if (!login.data.challenge_id) {
                  throw new Error('Doğrulama oturumu oluşturulamadı.');
              }

              pendingChallenge = login.data.challenge_id;
              twoFactorBox.hidden = false;
              form.elements.username.disabled = true;
              form.elements.password.disabled = true;
              button.hidden = true;
              errorBox.textContent = 'Telegram hesabına gönderilen 6 haneli kodu gir.';
              twoFactorCode.focus();
              return;
          }

          await createWebSession(login.data.tokens);

      } catch (error) {
          errorBox.textContent = error.message || 'Bağlantı hatası.';
      } finally {
          if (!pendingChallenge) {
              button.disabled = false;
              button.textContent = 'Giriş yap';
          }
      }
  });

  verifyButton.addEventListener('click', async () => {
      errorBox.textContent = '';

      const code = twoFactorCode.value.trim();

      if (!pendingChallenge) {
          errorBox.textContent = 'Önce kullanıcı adı ve parolanla giriş yap.';
          return;
      }

      if (!/^[0-9]{6}$/.test(code)) {
          errorBox.textContent = '6 haneli doğrulama kodunu gir.';
          return;
      }

      verifyButton.disabled = true;
      verifyButton.textContent = 'Doğrulanıyor...';

      try {
          const result = await RexweSecureAPI.request({
              action: 'verify_2fa',
              challenge_id: pendingChallenge,
              code
          });

          if (!result.data.ok || !result.data.tokens?.access_token) {
              throw new Error(result.data.error || 'Kod doğrulanamadı.');
          }

          pendingChallenge = null;
          await createWebSession(result.data.tokens);

      } catch (error) {
          errorBox.textContent = error.message || 'Doğrulama başarısız.';
      } finally {
          verifyButton.disabled = false;
          verifyButton.textContent = 'Kodu doğrula';
      }
  });

  twoFactorCode.addEventListener('keydown', (event) => {
      if (event.key === 'Enter') {
          event.preventDefault();
          verifyButton.click();
      }
  });

  </script>
</body>
</html>
