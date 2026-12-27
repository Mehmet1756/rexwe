<?php
declare(strict_types=1);
require_once __DIR__ . '/../core/functions.php';

$admin = require_admin();
$rows = db()->query(
    "SELECT logs.*, users.username FROM logs
     LEFT JOIN users ON users.id = logs.user_id
     ORDER BY logs.id DESC LIMIT 300"
)->fetchAll();

function event_badge_class(string $event): string {
    $e = strtolower($event);
    if (str_contains($e, 'fail') || str_contains($e, 'error') || str_contains($e, 'deny') || str_contains($e, 'invalid')) {
        return 'badge-danger';
    }
    if (str_contains($e, 'login') || str_contains($e, 'create') || str_contains($e, 'add') || str_contains($e, 'success')) {
        return 'badge-success';
    }
    if (str_contains($e, 'logout') || str_contains($e, 'delete') || str_contains($e, 'revoke')) {
        return 'badge-warn';
    }
    return 'badge-info';
}

page_header('İşlem Kayıtları', $admin);
?>
<style>
  .logs-toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 16px;
  }
  .logs-meta {
    display: flex;
    align-items: center;
    gap: 10px;
  }
  .logs-count {
    font-size: 12px;
    font-weight: 600;
    color: var(--muted);
    background: var(--bg);
    border: 1px solid var(--border);
    padding: 5px 10px;
    border-radius: 999px;
  }
  .logs-search {
    min-width: 240px;
    flex: 1;
    max-width: 340px;
  }
  .event-badge {
    display: inline-block;
    font-size: 12px;
    font-weight: 600;
    padding: 3px 9px;
    border-radius: 999px;
    letter-spacing: 0.01em;
    white-space: nowrap;
  }
  .badge-success {
    background: rgba(52, 211, 153, 0.14);
    color: #34d399;
    border: 1px solid rgba(52, 211, 153, 0.25);
  }
  .badge-danger {
    background: rgba(251, 113, 133, 0.14);
    color: #fb7185;
    border: 1px solid rgba(251, 113, 133, 0.25);
  }
  .badge-warn {
    background: rgba(251, 191, 36, 0.14);
    color: #fbbf24;
    border: 1px solid rgba(251, 191, 36, 0.25);
  }
  .badge-info {
    background: rgba(148, 163, 184, 0.14);
    color: #cbd5e1;
    border: 1px solid rgba(148, 163, 184, 0.22);
  }
  .log-user {
    font-weight: 600;
    color: var(--text);
  }
  .log-user.is-system {
    color: var(--muted);
    font-style: italic;
  }
  .log-detail {
    color: var(--muted);
    max-width: 420px;
    word-break: break-word;
  }
  .log-date {
    color: var(--muted);
    font-size: 13px;
    white-space: nowrap;
  }
  .logs-empty {
    text-align: center;
    padding: 32px 16px;
    color: var(--muted);
  }
</style>

<section class="panel">
  <div class="logs-toolbar">
    <div class="logs-meta">
      <h2 style="margin:0;">Son 300 İşlem</h2>
      <span class="logs-count" id="logCount"><?= count($rows) ?> kayıt</span>
    </div>
    <input
      type="search"
      id="logSearch"
      class="logs-search"
      placeholder="Kullanıcı, işlem veya detay ara..."
      autocomplete="off"
    >
  </div>

  <div class="tablewrap">
    <table id="logsTable">
      <thead>
        <tr>
          <th>Kullanıcı</th>
          <th>İşlem</th>
          <th>Detay</th>
          <th>Tarih</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr>
            <td colspan="4" class="logs-empty">Henüz kayıtlı işlem yok.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $r):
            $uname = $r['username'] ?? 'Sistem';
            $event = (string)$r['event'];
            $detail = (string)($r['detail'] ?? '');
            $date = (string)($r['created_at'] ?? '');
            $badgeCls = event_badge_class($event);
          ?>
            <tr>
              <td>
                <span class="log-user<?= $r['username'] ? '' : ' is-system' ?>">
                  <?= h($uname) ?>
                </span>
              </td>
              <td>
                <span class="event-badge <?= $badgeCls ?>"><?= h($event) ?></span>
              </td>
              <td class="log-detail"><?= $detail !== '' ? h($detail) : '—' ?></td>
              <td class="log-date"><?= h($date) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<script>
(function () {
  const input = document.getElementById('logSearch');
  const table = document.getElementById('logsTable');
  const countEl = document.getElementById('logCount');
  if (!input || !table) return;

  const rows = Array.from(table.querySelectorAll('tbody tr'));
  input.addEventListener('input', function () {
    const q = input.value.trim().toLowerCase();
    let visible = 0;
    rows.forEach((tr) => {
      if (tr.querySelector('.logs-empty')) return;
      const match = tr.textContent.toLowerCase().includes(q);
      tr.style.display = match ? '' : 'none';
      if (match) visible++;
    });
    if (countEl) {
      countEl.textContent = visible + ' kayıt';
    }
  });
})();
</script>

<?php page_footer(); ?>
