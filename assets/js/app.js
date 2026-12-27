(function () {
  // 1) Toast Bildirim Sistemi (window.rexweToast('Mesaj', 'ok' | 'err'))
  let toastBox = document.getElementById('rexwe-toast-box');
  if (!toastBox) {
    toastBox = document.createElement('div');
    toastBox.id = 'rexwe-toast-box';
    toastBox.style.cssText = 'position:fixed;top:18px;right:18px;z-index:9999;display:flex;flex-direction:column;gap:8px;max-width:320px;';
    document.body.appendChild(toastBox);
  }

  window.rexweToast = function (msg, type = 'ok') {
    const el = document.createElement('div');
    const isErr = type === 'err';
    el.textContent = msg;
    el.style.cssText =
      'padding:11px 15px;border-radius:10px;font-size:13px;font-weight:500;' +
      'box-shadow:0 10px 30px rgba(0,0,0,.45);transition:opacity .25s,transform .25s;' +
      'background:' + (isErr ? '#2b1218' : '#0f241c') + ';' +
      'color:' + (isErr ? '#fb7185' : '#34d399') + ';' +
      'border:1px solid ' + (isErr ? 'rgba(251,113,133,.35)' : 'rgba(52,211,153,.35)') + ';';
    toastBox.appendChild(el);
    setTimeout(() => {
      el.style.opacity = '0';
      el.style.transform = 'translateY(-6px)';
      setTimeout(() => el.remove(), 260);
    }, 2800);
  };

  // Sayfadaki mevcut alert-ok / set-ok mesajlarını da otomatik toast olarak göster
  document.querySelectorAll('.alert-ok, .set-ok').forEach((n) => {
    const t = n.textContent.trim();
    if (t) window.rexweToast(t, 'ok');
  });
  document.querySelectorAll('.alert-err, .set-err').forEach((n) => {
    const t = n.textContent.trim();
    if (t) window.rexweToast(t, 'err');
  });

  // 2) Tehlikeli butonlara onay sorusu (Log temizleme / Sıfırlama)
  document.querySelectorAll('button[name="clear_log"], button[name="clear_ratelimit"]').forEach((btn) => {
    btn.addEventListener('click', (e) => {
      if (!confirm('Bu işlemi yapmak istediğine emin misin?')) {
        e.preventDefault();
      }
    });
  });

  // 3) Şifre alanlarına otomatik "Göster / Gizle" butonu ekle
  document.querySelectorAll('input[type="password"]').forEach((input) => {
    if (input.closest('.cl-login10__pw')) return; // login/register'da zaten var
    const wrap = document.createElement('div');
    wrap.style.cssText = 'position:relative;display:flex;align-items:center;';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    input.style.paddingRight = '42px';

    const eye = document.createElement('button');
    eye.type = 'button';
    eye.textContent = '👁';
    eye.title = 'Göster / Gizle';
    eye.style.cssText = 'position:absolute;right:8px;background:transparent;border:0;color:#a1a1aa;cursor:pointer;font-size:15px;padding:4px;';
    eye.addEventListener('click', () => {
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      eye.style.color = show ? '#34d399' : '#a1a1aa';
    });
    wrap.appendChild(eye);
  });

  // 4) Log kutularında satıra tıklayınca panoya kopyala
  document.querySelectorAll('.log-box div, .ud-logbox div').forEach((line) => {
    line.style.cursor = 'pointer';
    line.title = 'Kopyalamak için tıkla';
    line.addEventListener('click', () => {
      const txt = line.textContent.trim();
      if (!txt || !navigator.clipboard) return;
      navigator.clipboard.writeText(txt).then(() => {
        window.rexweToast('Satır kopyalandı', 'ok');
      });
    });
  });
})();

/* REXWE Cihaz Parmak İzi (Fingerprint) */
(function () {
  function simpleHash(str) {
    let h = 2166136261;
    for (let i = 0; i < str.length; i++) {
      h ^= str.charCodeAt(i);
      h = Math.imul(h, 16777619);
    }
    return ('00000000' + (h >>> 0).toString(16)).slice(-8);
  }
  try {
    const raw = [
      navigator.userAgent || '',
      navigator.language || '',
      screen.width + 'x' + screen.height + 'x' + (screen.colorDepth || 0),
      Intl.DateTimeFormat().resolvedOptions().timeZone || '',
      navigator.hardwareConcurrency || 0,
      navigator.platform || ''
    ].join('|');
    const fp = 'rx_' + simpleHash(raw) + simpleHash(raw.split('').reverse().join(''));
    document.cookie = 'rx_fp=' + encodeURIComponent(fp) + '; path=/; max-age=31536000; SameSite=Strict';
  } catch (e) {}
})();
