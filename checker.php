<?php
// checker.php — Herkese açık combo checker
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/core/auth.php';
require_once __DIR__ . '/core/functions.php';

require_once __DIR__ . '/core/checker_rate.php';
$rate = rx_checker_rate_get();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TGO Checker</title>
<link rel="stylesheet" href="/assets/css/checker.css">
</head>
<body>
<div class="checker-wrap">
  <a href="/index.php" class="back-btn">← Geri</a>
  <h1>TGO Checker</h1>
  <p class="hint">Email:password formatında, satır başına bir combo. Max 1000 satır.</p>

  <div class="input-tabs">
    <button class="tab active" data-tab="paste">Yapıştır</button>
    <button class="tab" data-tab="file">Dosya Seç</button>
  </div>

  <div id="tab-paste" class="tab-panel active">
    <textarea id="combo-input" placeholder="ornek@mail.com:sifre123&#10;ikinci@mail.com:sifre456"></textarea>
  </div>

  <div id="tab-file" class="tab-panel">
    <input type="file" id="combo-file" accept=".txt">
  </div>

  <div class="controls">
    <span id="line-count">0 satır</span>
    <span id="rate-info">Rate: <?= $rate ?> sn</span>
    <button id="start-btn" disabled>Başlat</button>
    <button id="stop-btn" disabled>Durdur</button>
  </div>

  <div class="progress-bar"><div id="progress-fill"></div></div>

  <div class="stats">
    <span class="stat hit">HIT: <b id="stat-hit">0</b></span>
    <span class="stat bad">BAD: <b id="stat-bad">0</b></span>
    <span class="stat error">ERROR: <b id="stat-error">0</b></span>
  </div>

  <div class="results" id="results"></div>
</div>

<script>
const RATE = <?= $rate ?>;
const MAX_LINES = 1000;

let combos = [];
let running = false;
let abortCtrl = null;

document.querySelectorAll('.tab').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.tab').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('tab-' + btn.dataset.tab).classList.add('active');
  });
});

function parseCombos(text) {
  const lines = text.split(/\r?\n/).map(l => l.trim()).filter(l => l && l.includes(':'));
  return lines.slice(0, MAX_LINES);
}

function updateCount(n) {
  document.getElementById('line-count').textContent = n + ' satır';
  document.getElementById('start-btn').disabled = n === 0 || running;
}

document.getElementById('combo-input').addEventListener('input', e => {
  combos = parseCombos(e.target.value);
  updateCount(combos.length);
});

document.getElementById('combo-file').addEventListener('change', e => {
  const f = e.target.files[0];
  if (!f) return;
  if (f.size > 5 * 1024 * 1024) { alert('Dosya çok büyük (max 5MB)'); return; }
  const reader = new FileReader();
  reader.onload = ev => {
    combos = parseCombos(ev.target.result);
    updateCount(combos.length);
  };
  reader.readAsText(f);
});

function addResult(combo, result, http) {
  const box = document.getElementById('results');
  const row = document.createElement('div');
  row.className = 'result-row result-' + result.toLowerCase();
  row.innerHTML = `<span class="combo">${combo}</span><span class="badge">${result}</span>`;
  box.prepend(row);
  const key = result.toUpperCase();
  if (key.includes('HIT')) document.getElementById('stat-hit').textContent++;
  else if (key.includes('BAD')) document.getElementById('stat-bad').textContent++;
  else document.getElementById('stat-error').textContent++;
}

async function runChecker() {
  running = true;
  document.getElementById('start-btn').disabled = true;
  document.getElementById('stop-btn').disabled = false;
  const total = combos.length;
  let done = 0;
  abortCtrl = new AbortController();

  for (const combo of combos) {
    if (!running) break;
    try {
      const resp = await fetch('/api/checker.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({ combo }),
        signal: abortCtrl.signal
      });
      const data = await resp.json();
      addResult(combo, data.result || 'ERROR', data.http);
    } catch (err) {
      addResult(combo, 'ERROR', 0);
    }
    done++;
    document.getElementById('progress-fill').style.width = (done / total * 100) + '%';
    if (done < total && running) {
      await new Promise(r => setTimeout(r, RATE * 1000));
    }
  }

  running = false;
  document.getElementById('start-btn').disabled = false;
  document.getElementById('stop-btn').disabled = true;
}

document.getElementById('start-btn').addEventListener('click', runChecker);
document.getElementById('stop-btn').addEventListener('click', () => {
  running = false;
  if (abortCtrl) abortCtrl.abort();
});
</script>
</body>
</html>
