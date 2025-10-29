// Client logic extracted from original index
/* global INITIAL_DATA, BOOTSTRAP_I18N, BOOTSTRAP_LANG, BOOTSTRAP_SOUND_URL */

if ('scrollRestoration' in history) { history.scrollRestoration = 'manual'; }
window.addEventListener('pageshow', () => window.scrollTo(0, 0));
window.addEventListener('load', () => window.scrollTo(0, 0));

function pad2(n){ return String(n).padStart(2,'0'); }
function tick(){
  const el = document.getElementById('clock');
  const d = new Date();
  if (el) el.textContent = `${pad2(d.getHours())}:${pad2(d.getMinutes())}:${pad2(d.getSeconds())}`;
}
tick(); setInterval(tick, 1000);

/* ===== Forçar 100% (sem auto-scale) ===== */
function enforceFullScale(){
  const root = document.getElementById('appRoot');
  if (!root) return;
  root.style.transform = 'scale(1)';
  root.style.width = '100%';
  root.style.height = '100%';
  root.style.transformOrigin = '0 0';
}
enforceFullScale();
window.addEventListener('resize', enforceFullScale);
window.addEventListener('orientationchange', enforceFullScale);
/* ======================================== */

function esc(s){ return String(s)
  .replaceAll('&','&amp;').replaceAll('<','&lt;').replaceAll('>','&gt;')
  .replaceAll('"','&quot;').replaceAll("'",'&#39;'); }

function rowHTML(r){
  const pct = (r.bar_pct==null) ? null : `${r.bar_pct}%`;
  const slaNone = BOOTSTRAP_I18N.slaNone || 'No SLA';
  return `
<tr>
  <td><a class="link-blue" href="${esc(r.ticket_url)}" target="_blank" rel="noopener" style="font-weight:700;">${esc(r.id)}</a></td>
  <td><span class="status-dot ${esc(r.status_dot)}"></span>${esc(r.status_text)}</td>
  <td class="col-title">
    <a class="link-blue title-two-lines" href="${esc(r.ticket_url)}" target="_blank" rel="noopener">${esc(r.name)}</a>
  </td>
  <td>${esc(r.tech)}</td>
  <td>${esc(r.requester)}</td>
  <td>${esc(r.location)}</td>
  <td>
    <div class="${esc(r.due_class)}" style="font-weight:600;">${esc(r.due_disp)}</div>
    ${
      pct===null
        ? `<small class="text-muted">${esc(slaNone)}</small>`
        : `<div class="progress mt-1"><div class="progress-bar ${esc(r.bar_class)}" style="width:${esc(pct)};">${esc(pct)}</div></div>`
    }
  </td>
  <td><div class="${esc(r.prio_class)}">${esc(r.prio_txt)}</div></td>
</tr>`;
}

/* ========= Helpers de Filial e LocalStorage ========= */
const LS_AUDIO   = 'panelAudioEnabled';
const LS_MAXID_PREFIX = 'lastMaxIdActive:';   // por filial

function getCurrentEntityId(){
  const sel = document.getElementById('entitySelect');
  if (sel && sel.value) return String(parseInt(sel.value,10)||0);
  const qs = new URLSearchParams(window.location.search);
  if (qs.has('entity_id')) return String(parseInt(qs.get('entity_id')||'0',10)||0);
  return '0';
}
function lsKeyForEntity(entityId){
  return `${LS_MAXID_PREFIX}${entityId}`;
}
/* ==================================================== */

/* ==== Tendência: exclusão mútua (barra OU símbolo) ==== */
function setTrendFromTodayYesterday(today, yesterday){
  const el  = document.getElementById('trendIcon');
  const bar = document.getElementById('trendNoneBar');

  today = Number(today) || 0;
  yesterday = Number(yesterday) || 0;

  if (today === 0){
    if (el){
      el.style.display = 'none';
      el.className = 'trend-flat';
      el.textContent = '—';
    }
    if (bar){ bar.style.display = 'inline-block'; }
    return;
  }

  if (bar){ bar.style.display = 'none'; }
  if (el){
    el.style.display = 'inline-block';
    if (today > yesterday){
      el.className = 'trend-up';
      el.textContent = '▲';
    } else if (today < yesterday){
      el.className = 'trend-down';
      el.textContent = '▼';
    } else {
      el.className = 'trend-flat';
      el.textContent = '—';
    }
  }
}
/* ===================================================== */

function updateDOM(data){
  const todayEl = document.getElementById('countToday');
  const openEl  = document.getElementById('countOpen');
  const small   = document.getElementById('updatedAt');
  const updatedAtLabel = BOOTSTRAP_I18N.updatedAt || 'Updated at';
  if (openEl)  openEl.textContent  = data.total_abiertos;
  if (todayEl) todayEl.textContent = data.today_creados;
  if (small)   small.textContent   = `${updatedAtLabel} ${data.updated_at}`;

  const [open, assigned, pending, solved] = [1,2,4,5].map(k => data.counts[k]||0);
  const cardNums = document.querySelectorAll('.display-5');
  if (cardNums[0]) cardNums[0].textContent = open;
  if (cardNums[1]) cardNums[1].textContent = assigned;
  if (cardNums[2]) cardNums[2].textContent = pending;
  if (cardNums[3]) cardNums[3].textContent = solved;

  const tbody = document.querySelector('table tbody');
  if (tbody) {
    if (!data.rows || data.rows.length === 0) {
      const none = BOOTSTRAP_I18N.none || 'No tickets found.';
      tbody.innerHTML = `<tr><td colspan="8" class="text-center text-muted py-4">${esc(none)}</td></tr>`;
    } else {
      tbody.innerHTML = data.rows.map(rowHTML).join('');
    }
  }

  setTrendFromTodayYesterday(
    Number(data.today_creados || 0),
    Number(data.yesterday_creados || 0)
  );
}

/* =============== Som e Popups =============== */
let audioEnabled = localStorage.getItem(LS_AUDIO) === '1';
let audioContext = null;
let audioEl = null;

function renderSoundCta(){
  const soundBtn = document.getElementById('soundToggle');
  if (!soundBtn) return;
  soundBtn.style.display = audioEnabled ? 'none' : 'flex';
  const bell  = soundBtn.querySelector('.bell');
  const label = soundBtn.querySelector('.label');
  const enableText = BOOTSTRAP_LANG==='pt_br' ? 'Ligar som' : (BOOTSTRAP_LANG==='es'?'Activar sonido':'Enable sound');
  if (bell)  bell.textContent  = '🔕';
  if (label) label.textContent = enableText;
}

async function playBeep(){
  try {
    if (!audioContext) audioContext = new (window.AudioContext || window.webkitAudioContext)();
    if (audioContext.state === 'suspended') await audioContext.resume();
    const o = audioContext.createOscillator();
    const g = audioContext.createGain();
    o.connect(g); g.connect(audioContext.destination);
    o.type = 'sine';
    o.frequency.value = 660;
    g.gain.value = 0.001;
    o.start();
    const now = audioContext.currentTime;
    g.gain.setValueAtTime(0.001, now);
    g.gain.exponentialRampToValueAtTime(0.08, now + 0.02);
    g.gain.exponentialRampToValueAtTime(0.001, now + 0.20);
    o.stop(now + 0.22);
  } catch(e){ console.warn('Beep fallback falhou:', e); }
}

async function playDing(times=1){
  if (!audioEnabled) return;
  for (let i=0;i<times;i++){
    let ok = false;
    if (audioEl?.src) {
      try { const a = audioEl.cloneNode(true); await a.play(); ok = true; }
      catch(e){ console.warn('Falha MP3, beep fallback:', e); }
    }
    if (!ok) await playBeep();
    if (i < times-1) await new Promise(r=>setTimeout(r, 120));
  }
}

function setupSound(){
  audioEl = document.getElementById('newTicketSound');
  if (audioEl && BOOTSTRAP_SOUND_URL) audioEl.src = BOOTSTRAP_SOUND_URL;
  const soundBtn = document.getElementById('soundToggle');
  renderSoundCta();
  soundBtn?.addEventListener('click', async () => {
    try {
      if (audioEl) {
        audioEl.muted = true;
        await audioEl.play().catch(()=>{});
        audioEl.pause(); audioEl.currentTime = 0; audioEl.muted = false;
      }
      if (!audioContext) audioContext = new (window.AudioContext || window.webkitAudioContext)();
      if (audioContext.state === 'suspended') await audioContext.resume();

      audioEnabled = true;
      localStorage.setItem(LS_AUDIO, '1');
      renderSoundCta();
      try { await playBeep(); } catch(e){}
    } catch(e){
      console.warn('Falha ao habilitar som:', e);
    }
  });
}

const POPUP_QUEUE = [];
let POPUP_OPEN = false;

function enqueuePopups(ids) {
  const sorted = [...ids].sort((a,b)=>a-b);
  for (const id of sorted) {
    if (!POPUP_QUEUE.includes(id)) POPUP_QUEUE.push(id);
  }
  maybeShowNextPopup();
}
function maybeShowNextPopup() {
  if (POPUP_OPEN) return;
  const nextId = POPUP_QUEUE.shift();
  if (nextId == null) return;
  showSinglePopup(nextId);
}
function showSinglePopup(id) {
  POPUP_OPEN = true;
  try { playDing(1); } catch(e){}

  const overlay = document.createElement('div');
  overlay.className = 'overlay';
  const box = document.createElement('div');
  box.className = 'popup-box';

  const title = document.createElement('div');
  title.className = 'popup-title';
  title.textContent = BOOTSTRAP_I18N.popupOne || 'New ticket!';

  const sub = document.createElement('div');
  sub.className = 'popup-sub';
  sub.textContent = BOOTSTRAP_I18N.popupText || '';

  const idList = document.createElement('div');
  idList.className = 'popup-ids';
  idList.textContent = `#${id}`;

  box.appendChild(title); box.appendChild(sub); box.appendChild(idList);
  overlay.appendChild(box);
  document.body.appendChild(overlay);

  const close = () => {
    if (overlay && overlay.parentNode) overlay.remove();
    POPUP_OPEN = false;
    maybeShowNextPopup();
  };
  overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); }, { once: true });
  setTimeout(close, 10000);
}

/* ====== Filtro: só popups para tickets realmente "Novos" ====== */
function filterNewTicketIds(newIds, rows){
  if (!Array.isArray(newIds) || newIds.length === 0) return [];
  if (!Array.isArray(rows)  || rows.length  === 0)   return newIds; // confia no servidor
  const statusById = new Map();
  for (const r of rows){
    if (r && r.id != null) statusById.set(Number(r.id), r.status_dot || '');
  }
  return newIds.filter(id => (statusById.get(Number(id)) || '') === 'dot-new');
}
/* =============================================================== */

async function poll(){
  const qs = new URLSearchParams(window.location.search);
  const url = `api/panel_data.php?${qs.toString()}`;
  try{
    const res = await fetch(url, {
      cache: 'no-store',
      headers: {
        'Cache-Control': 'no-store, no-cache, must-revalidate, max-age=0',
        'Pragma': 'no-cache'
      }
    });
    if (!res.ok) throw new Error(res.statusText);
    const data = await res.json();

    const entityId = getCurrentEntityId();
    const key = lsKeyForEntity(entityId);

    let last = parseInt(localStorage.getItem(key) || '0', 10);
    const cur  = Number(data.max_id || 0);

    const serverNew = Array.isArray(data.new_ids_recent) ? data.new_ids_recent.map(Number) : [];

    let toNotify = [];
    if (serverNew.length > 0) {
      toNotify = serverNew;
    } else if (cur > last) {
      toNotify = (data.ids || []).map(Number).filter(n => n > last);
    } else {
      toNotify = [];
    }

    const onlyNew = filterNewTicketIds(toNotify, (data.rows || []));
    if (onlyNew.length > 0) {
      enqueuePopups(onlyNew);
    }

    const maxNotified = onlyNew.length ? Math.max(...onlyNew) : last;
    const newLast = Math.max(last, cur, maxNotified);
    if (!Number.isFinite(last) || last === 0) {
      localStorage.setItem(key, String(cur));
    } else if (newLast !== last) {
      localStorage.setItem(key, String(newLast));
    }

    updateDOM(data);
  } catch(e){
    console.warn('Polling falhou:', e);
  } finally {
    setTimeout(poll, 5000);
  }
}

function bootstrap(){
  tick();
  setupSound();

  if (window.INITIAL_DATA) {
    updateDOM(window.INITIAL_DATA);

    const entityId = getCurrentEntityId();
    const key = lsKeyForEntity(entityId);
    localStorage.removeItem(key);
    const maxId = Number(window.INITIAL_DATA.max_id || 0);
    localStorage.setItem(key, String(maxId));

    setTrendFromTodayYesterday(
      Number(window.INITIAL_DATA.today_creados || 0),
      Number(window.INITIAL_DATA.yesterday_creados || 0)
    );
  }

  poll();
  setInterval(() => { window.scrollTo(0, 0); }, 10000);

  const entitySelect = document.getElementById('entitySelect');
  if (entitySelect) {
    entitySelect.addEventListener('change', () => {
      const val = entitySelect.value || '0';
      const url = new URL(window.location.href);
      url.searchParams.set('entity_id', String(parseInt(val,10)||0));
      window.location.href = url.toString();
    });
  }
}

document.addEventListener('DOMContentLoaded', bootstrap);
