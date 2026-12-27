<?php
declare(strict_types=1);
require_once __DIR__ . '/core/functions.php';
require_once __DIR__ . '/core/csrf.php';

$user = require_login();
$db = db();
$uid = (int)$user['id'];
$isAdmin = ($user['role'] ?? '') === 'admin' || (function_exists('is_owner_user') && is_owner_user($user));

// --- AJAX: Canlı mesaj listesi (JSON) ---
if (isset($_GET['chat_feed'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $rows = $db->query("SELECT id, user_id, username, role, message, image_path, created_at FROM chat_messages ORDER BY id DESC LIMIT 60")->fetchAll();
    echo json_encode(array_reverse($rows), JSON_UNESCAPED_UNICODE);
    exit;
}

$chatMsg = '';
$chatErr = '';

// --- POST: Mesaj / Fotoğraf gönderme veya silme ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfOk = isset($_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));
    if (!$csrfOk) {
        $chatErr = 'Güvenlik doğrulaması başarısız (CSRF).';
    } else {
        $action = (string)($_POST['chat_action'] ?? '');

        if ($action === 'send') {
            $text = trim((string)($_POST['message'] ?? ''));
            $imgPath = '';

            if (isset($_FILES['chat_image']) && $_FILES['chat_image']['error'] === UPLOAD_ERR_OK) {
                $tmp = $_FILES['chat_image']['tmp_name'];
                $size = (int)$_FILES['chat_image']['size'];
                if ($size > 5 * 1024 * 1024) {
                    $chatErr = 'Fotoğraf en fazla 5 MB olabilir.';
                } else {
                    $info = @getimagesize($tmp);
                    $allowed = [
                        'image/jpeg' => 'jpg',
                        'image/png'  => 'png',
                        'image/webp' => 'webp',
                        'image/gif'  => 'gif',
                    ];
                    $mime = $info['mime'] ?? '';
                    if (!$info || !isset($allowed[$mime])) {
                        $chatErr = 'Sadece JPG, PNG, WEBP veya GIF fotoğraf yükleyebilirsin.';
                    } else {
                        $ext = $allowed[$mime];
                        $fname = 'chat_' . $uid . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                        $dir = __DIR__ . '/uploads/chat';
                        if (!is_dir($dir)) @mkdir($dir, 0755, true);
                        if (move_uploaded_file($tmp, $dir . '/' . $fname)) {
                            $imgPath = '/uploads/chat/' . $fname;
                        } else {
                            $chatErr = 'Fotoğraf sunucuya kaydedilemedi.';
                        }
                    }
                }
            }

            if (!$chatErr) {
                if ($text === '' && $imgPath === '') {
                    $chatErr = 'Boş mesaj gönderemezsin.';
                } else {
                    $text = mb_substr($text, 0, 1000);
                    // rx_strict_chat_guard: SQLite tabanlı replay (tekrar) engeli + 10 sn max 5 mesaj
                    $rxTok = trim((string)($_POST['chat_token'] ?? ''));
                    $nowTs = time();

                    // Eski tokenları temizle (1 saat önce)
                    $db->prepare("DELETE FROM used_chat_tokens WHERE created_at < ?")->execute([$nowTs - 3600]);

                    // Son 10 saniyede bu kullanıcının attığı mesaj sayısını say
                    $rateSt = $db->prepare("SELECT COUNT(*) FROM used_chat_tokens WHERE user_id = ? AND created_at >= ?");
                    $rateSt->execute([$uid, $nowTs - 10]);
                    $recentCount = (int)$rateSt->fetchColumn();

                    if ($recentCount >= 5) {
                        $chatErr = 'Çok hızlı mesaj gönderiyorsun! 10 saniyede en fazla 5 mesaj atabilirsin.';
                    } elseif (!preg_match('/^\d{20}$/', $rxTok)) {
                        $chatErr = 'Geçersiz veya eksik 20 haneli sohbet tokeni.';
                    } else {
                        try {
                            $tokSt = $db->prepare("INSERT INTO used_chat_tokens (token, user_id, created_at) VALUES (?, ?, ?)");
                            $tokSt->execute([$rxTok, $uid, $nowTs]);
                        } catch (Throwable $e) {
                            $chatErr = 'Bu sohbet tokeni daha önce kullanıldı! (Tekrar istek engellendi)';
                        }
                    }

                    if (!$chatErr) {
                    $st = $db->prepare("INSERT INTO chat_messages (user_id, username, role, message, image_path) VALUES (?, ?, ?, ?, ?)");
                    $st->execute([$uid, (string)$user['username'], (string)($user['role'] ?? 'user'), $text, $imgPath]);
                    log_event($uid, 'chat_message', $imgPath ? '[fotoğraf] ' . mb_substr($text, 0, 60) : mb_substr($text, 0, 80));
                    header('Location: /index.php#genel-sohbet');
                    exit;
                    }
                }
            }
        }

        if ($action === 'delete') {
            $mid = (int)($_POST['msg_id'] ?? 0);
            $st = $db->prepare("SELECT * FROM chat_messages WHERE id=? LIMIT 1");
            $st->execute([$mid]);
            $row = $st->fetch();
            if ($row && ($isAdmin || (int)$row['user_id'] === $uid)) {
                if (!empty($row['image_path'])) {
                    $full = __DIR__ . '/uploads/chat/' . basename((string)$row['image_path']);
                    if (is_file($full)) @unlink($full);
                }
                $db->prepare("DELETE FROM chat_messages WHERE id=?")->execute([$mid]);
                $chatMsg = 'Mesaj silindi.';
            }
        }
    }
}

// Bugünkü API kullanımı
$uSt = $db->prepare("SELECT count FROM usage WHERE user_id=? AND day=?");
$uSt->execute([$uid, date('Y-m-d')]);
$usedToday = (int)($uSt->fetchColumn() ?: 0);

// VIP durumu
$vipUntil = (int)($user['vip_until'] ?? 0);
$vipLabel = $vipUntil === -1 ? 'Sınırsız VIP' : ($vipUntil > time() ? 'VIP (' . date('d.m H:i', $vipUntil) . ')' : 'Standart');

// Mesajlar
$messages = array_reverse(
    $db->query("SELECT id, user_id, username, role, message, image_path, created_at FROM chat_messages ORDER BY id DESC LIMIT 60")->fetchAll()
);

page_header('Kontrol Paneli', $user);
?>
<style>
  .dash-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-bottom:16px}
  .dash-card{background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:14px 16px}
  .dash-card h3{margin:0 0 6px;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);font-weight:600}
  .dash-card strong{font-size:18px;color:var(--accent);font-weight:700;display:block;word-break:break-word}

  .chat-wrap{display:flex;flex-direction:column;gap:12px}
  .chat-box{background:var(--bg);border:1px solid var(--border);border-radius:12px;padding:12px;max-height:380px;min-height:220px;overflow-y:auto;display:flex;flex-direction:column;gap:10px}
  .chat-item{background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:10px 12px;max-width:92%;align-self:flex-start}
  .chat-item.mine{align-self:flex-end;border-color:rgba(52,211,153,.35);background:rgba(52,211,153,.06)}
  .chat-meta{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:4px;font-size:12px}
  .chat-user{font-weight:700;color:var(--text)}
  .chat-role{font-size:10px;padding:1px 7px;border-radius:999px;font-weight:700;background:rgba(148,163,184,.16);color:#cbd5e1;text-transform:uppercase}
  .chat-role.admin{background:var(--accent-soft);color:var(--accent)}
  .chat-time{color:var(--muted);font-size:11px;margin-left:auto}
  .chat-text{margin:0;font-size:14px;color:var(--text);line-height:1.45;white-space:pre-wrap;word-break:break-word}
  .chat-img{display:block;margin-top:8px;max-width:100%;max-height:240px;border-radius:10px;border:1px solid var(--border);cursor:pointer;object-fit:cover}
  .chat-del{background:transparent;border:0;color:#fb7185;font-size:11px;cursor:pointer;padding:2px 4px;margin-left:4px}
  .chat-del:hover{text-decoration:underline}

  .chat-form{display:flex;flex-direction:column;gap:10px}
  .chat-input-row{display:flex;gap:8px;align-items:stretch}
  .chat-input{flex:1;min-width:0;padding:11px 13px;border-radius:10px;border:1px solid var(--border);background:var(--bg);color:var(--text);font-size:14px}
  .chat-input:focus{outline:none;border-color:var(--accent);box-shadow:0 0 0 3px rgba(52,211,153,.14)}
  .chat-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between}
  .chat-file-lbl{display:inline-flex;align-items:center;gap:6px;padding:8px 12px;border-radius:10px;border:1px solid var(--border);background:var(--bg);color:var(--text);font-size:13px;cursor:pointer}
  .chat-file-lbl:hover{border-color:var(--accent);color:var(--accent)}
  .chat-empty{color:var(--muted);text-align:center;font-size:13px;margin:auto 0}
</style>

<section class="panel" style="margin-bottom:14px;">
  <h1 style="margin:0 0 6px;font-size:22px;">Hoş geldin, <?= h($user['username']) ?></h1>
  <p style="margin:0;color:var(--muted);font-size:14px;">Rexwe System kontrol merkezine hoş geldin.</p>
</section>

<div class="dash-grid">
  <div class="dash-card">
    <h3>Hesap Rolü</h3>
    <strong><?= h($user['role'] ?? 'user') ?></strong>
  </div>
  <div class="dash-card">
    <h3>Günlük Hak</h3>
    <strong><?= $isAdmin ? 'Sınırsız' : $usedToday . ' / ' . (int)($user['daily_limit'] ?? 0) ?></strong>
  </div>
  <div class="dash-card">
    <h3>Hesap Durumu</h3>
    <strong><?= !empty($user['active']) ? 'Aktif' : 'Pasif' ?></strong>
  </div>
  <div class="dash-card">
    <h3>Üyelik / VIP</h3>
    <strong style="color:<?= $vipUntil === -1 || $vipUntil > time() ? '#fbbf24' : 'var(--text)' ?>;font-size:15px;"><?= h($vipLabel) ?></strong>
  </div>
</div>

<section class="panel" id="genel-sohbet">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px;">
    <h2 style="margin:0;">Genel Sohbet</h2>
    <span style="font-size:12px;color:var(--muted);" id="chatCount"><?= count($messages) ?> mesaj</span>
  </div>

  <?php if ($chatMsg): ?><div class="set-ok"><?= h($chatMsg) ?></div><?php endif; ?>
  <?php if ($chatErr): ?><div class="set-err"><?= h($chatErr) ?></div><?php endif; ?>

  <div class="chat-wrap">
    <div class="chat-box" id="chatBox">
      <?php if (empty($messages)): ?>
        <div class="chat-empty">Henüz mesaj yok. İlk mesajı sen yaz!</div>
      <?php else: ?>
        <?php foreach ($messages as $m):
          $mine = (int)$m['user_id'] === $uid;
          $roleClass = ($m['role'] === 'admin') ? 'admin' : '';
        ?>
          <div class="chat-item <?= $mine ? 'mine' : '' ?>" data-id="<?= (int)$m['id'] ?>">
            <div class="chat-meta">
              <span class="chat-user"><?= h($m['username']) ?></span>
              <span class="chat-role <?= $roleClass ?>"><?= h($m['role']) ?></span>
              <span class="chat-time"><?= h(substr((string)$m['created_at'], 11, 5)) ?></span>
              <?php if ($isAdmin || $mine): ?>
                <form method="post" style="margin:0;display:inline;" onsubmit="return confirm('Mesaj silinsin mi?');">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="chat_action" value="delete">
                  <input type="hidden" name="msg_id" value="<?= (int)$m['id'] ?>">
                  <button type="submit" class="chat-del">Sil</button>
                </form>
              <?php endif; ?>
            </div>
            <?php if ((string)$m['message'] !== ''): ?>
              <p class="chat-text"><?= h($m['message']) ?></p>
            <?php endif; ?>
            <?php if (!empty($m['image_path'])): ?>
              <a href="<?= h($m['image_path']) ?>" target="_blank" rel="noopener">
                <img class="chat-img" src="<?= h($m['image_path']) ?>" alt="Sohbet fotoğrafı" loading="lazy">
              </a>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <form method="post" enctype="multipart/form-data" class="chat-form">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="chat_action" value="send">
      <input type="hidden" name="chat_token" id="chatTokenInput" value="">
      <div class="chat-input-row">
        <input class="chat-input" type="text" name="message" maxlength="1000" placeholder="Herkesin görebileceği bir mesaj yaz...">
        <button type="submit" style="white-space:nowrap;">Gönder</button>
      </div>
      <div class="chat-actions">
        <label class="chat-file-lbl">
          <span>Fotoğraf Seç</span>
          <input type="file" name="chat_image" accept="image/jpeg,image/png,image/webp,image/gif" id="chatFileInput" style="display:none;">
        </label>
        <span id="chatFileName" style="font-size:12px;color:var(--muted);">Max 5 MB (JPG, PNG, WEBP, GIF)</span>
      </div>
    </form>
  </div>
</section>

<script>
(function () {
  const box = document.getElementById('chatBox');
  const fileInput = document.getElementById('chatFileInput');
  const fileName = document.getElementById('chatFileName');
  const countEl = document.getElementById('chatCount');
  const currentUid = <?= $uid ?>;
  const isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;
  const csrfToken = <?= json_encode(csrf_token()) ?>;

  if (box) box.scrollTop = box.scrollHeight;

  if (fileInput && fileName) {
    fileInput.addEventListener('change', () => {
      fileName.textContent = fileInput.files && fileInput.files[0]
        ? 'Seçildi: ' + fileInput.files[0].name
        : 'Max 5 MB (JPG, PNG, WEBP, GIF)';
    });
  }

  function esc(str) {
    const d = document.createElement('div');
    d.textContent = str == null ? '' : String(str);
    return d.innerHTML;
  }

  async function refreshChat() {
    try {
      const res = await fetch('/index.php?chat_feed=1', { cache: 'no-store' });
      if (!res.ok) return;
      const list = await res.json();
      if (!Array.isArray(list) || !box) return;

      const atBottom = (box.scrollHeight - box.scrollTop - box.clientHeight) < 80;
      if (countEl) countEl.textContent = list.length + ' mesaj';

      if (list.length === 0) {
        box.innerHTML = '<div class="chat-empty">Henüz mesaj yok. İlk mesajı sen yaz!</div>';
        return;
      }

      box.innerHTML = list.map((m) => {
        const mine = Number(m.user_id) === currentUid;
        const roleCls = m.role === 'admin' ? 'admin' : '';
        const time = String(m.created_at || '').slice(11, 16);
        const delBtn = (isAdmin || mine)
          ? '<form method="post" style="margin:0;display:inline;" onsubmit="return confirm(\'Mesaj silinsin mi?\');">' +
            '<input type="hidden" name="csrf" value="' + esc(csrfToken) + '">' +
            '<input type="hidden" name="chat_action" value="delete">' +
            '<input type="hidden" name="msg_id" value="' + Number(m.id) + '">' +
            '<button type="submit" class="chat-del">Sil</button></form>'
          : '';
        const textHtml = m.message ? '<p class="chat-text">' + esc(m.message) + '</p>' : '';
        const imgHtml = m.image_path
          ? '<a href="' + esc(m.image_path) + '" target="_blank" rel="noopener"><img class="chat-img" src="' + esc(m.image_path) + '" alt="Sohbet fotoğrafı" loading="lazy"></a>'
          : '';

        return '<div class="chat-item ' + (mine ? 'mine' : '') + '">' +
          '<div class="chat-meta">' +
          '<span class="chat-user">' + esc(m.username) + '</span>' +
          '<span class="chat-role ' + roleCls + '">' + esc(m.role) + '</span>' +
          '<span class="chat-time">' + esc(time) + '</span>' + delBtn +
          '</div>' + textHtml + imgHtml + '</div>';
      }).join('');

      if (atBottom) box.scrollTop = box.scrollHeight;
    } catch (e) {}
  }

    function generate20DigitToken() {
    const arr = new Uint8Array(20);
    if (window.crypto && window.crypto.getRandomValues) {
      window.crypto.getRandomValues(arr);
    } else {
      for (let i = 0; i < 20; i++) arr[i] = Math.floor(Math.random() * 256);
    }
    return Array.from(arr, n => String(n % 10)).join('');
  }
  const _rxForm = document.querySelector('.chat-form');
  const _rxTok = document.getElementById('chatTokenInput');
  if (_rxForm && _rxTok) {
    _rxTok.value = generate20DigitToken();
    _rxForm.addEventListener('submit', function () {
      _rxTok.value = generate20DigitToken();
    });
  }

  setInterval(function(){ if (!document.hidden) refreshChat(); }, 12000);
  document.addEventListener('visibilitychange', function(){ if (!document.hidden) refreshChat(); });
})();
</script>
<?php page_footer(); ?>

<script src="/assets/js/chat_safe.js" defer></script>
