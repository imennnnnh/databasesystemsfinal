// =========================================================
// 包裹櫃台：共用互動
// =========================================================
const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];

/* ---------- 對話框移到 body 底下，遮罩才會蓋住整個畫面 ---------- */
$$('#content md-dialog').forEach((d) => document.body.appendChild(d));

/* ---------- Top app bar：捲動後換底色 ---------- */
const appbar = $('#appbar');
if (appbar) {
  const onScroll = () => appbar.classList.toggle('is-scrolled', window.scrollY > 4);
  addEventListener('scroll', onScroll, { passive: true });
  onScroll();
}

/* ---------- 換頁時顯示進度條 ---------- */
const progress = $('.nav-progress');
const startProgress = () => progress && progress.classList.add('on');
addEventListener('pageshow', () => progress && progress.classList.remove('on'));
document.addEventListener('click', (e) => {
  const a = e.target.closest('a[href]');
  if (!a || e.defaultPrevented || e.metaKey || e.ctrlKey || a.target === '_blank') return;
  if (a.origin === location.origin && !a.hash) startProgress();
});
document.addEventListener('submit', (e) => { if (!e.defaultPrevented) startProgress(); });

/* ---------- 帳號選單 ---------- */
const userBtn = $('#user-btn');
const userMenu = $('#user-menu');
if (userBtn && userMenu) userBtn.addEventListener('click', () => { userMenu.open = !userMenu.open; });

/* ---------- Snackbar ---------- */
const snack = $('#snackbar');
let snackTimer;
export function toast(msg, type = 'ok') {
  if (!snack) return;
  $('#snackbar-msg').textContent = msg;
  $('#snackbar-icon').textContent = type === 'err' ? 'error' : 'check_circle';
  snack.classList.toggle('err', type === 'err');
  snack.classList.add('show');
  clearTimeout(snackTimer);
  snackTimer = setTimeout(() => snack.classList.remove('show'), type === 'err' ? 6000 : 4000);
}
window.toast = toast;
$('#snackbar-close')?.addEventListener('click', () => snack.classList.remove('show'));
/* 重要動作完成：cookie 形狀彈出打勾（M3 Expressive hero moment） */
const pageReady = () => new Promise(r => {
  if (document.readyState === 'complete') r(); else addEventListener('load', r, { once: true });
});
const nextPaint = () => new Promise(r => requestAnimationFrame(() => requestAnimationFrame(r)));
export async function celebrate(text) {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  // 等頁面、字型、元件都準備好並畫出第一個畫面才開始，不然動畫前半段會在背景跑掉（看起來像卡住）
  await Promise.race([
    Promise.all([pageReady(), document.fonts.ready, customElements.whenDefined('md-icon')]),
    new Promise(r => setTimeout(r, 2000)),
  ]);
  await nextPaint();
  const el = document.createElement('div');
  el.className = 'done-burst';
  el.setAttribute('aria-hidden', 'true');
  el.innerHTML = '<div class="shape"><md-icon>check</md-icon></div>' + (text ? '<div class="who"></div>' : '');
  if (text) el.querySelector('.who').textContent = text;
  document.body.appendChild(el);
  setTimeout(() => el.remove(), 1500);
}
window.celebrate = celebrate;

const flashData = $('#flash-data');
if (flashData) {
  const list = JSON.parse(flashData.textContent);
  list.forEach((f, i) => {
    const show = () => setTimeout(() => toast(f.msg, f.type), (f.type === 'done' ? 900 : 250) + i * 4200);
    if (f.type === 'done') celebrate(f.msg.split('・')[0]).then(show); else show();
  });
}

/* ---------- 確認對話框：<form data-confirm="..."> ---------- */
const dlg = $('#confirm-dlg');
document.addEventListener('submit', async (e) => {
  const form = e.target;
  if (!form.dataset.confirm || form.dataset.confirmed) return;
  e.preventDefault();
  e.stopImmediatePropagation();
  await customElements.whenDefined('md-dialog');
  $('#confirm-title').textContent = form.dataset.confirm;
  $('#confirm-text').textContent = form.dataset.confirmText || '';
  $('#confirm-icon').textContent = form.dataset.confirmIcon || 'help';
  $('#confirm-ok').textContent = form.dataset.confirmOk || '確定';
  dlg.returnValue = '';
  dlg.show();
  dlg.addEventListener('close', function onClose() {
    dlg.removeEventListener('close', onClose);
    if (dlg.returnValue === 'ok') {
      form.dataset.confirmed = '1';
      startProgress();
      form.requestSubmit ? form.requestSubmit() : form.submit();
    }
  });
}, true);
// md-dialog 的按鈕要自己設定 returnValue
$('#confirm-ok')?.addEventListener('click', () => dlg.close('ok'));
$('#confirm-cancel')?.addEventListener('click', () => dlg.close('cancel'));

/* ---------- Material 輸入框按 Enter 送出表單（原生 input 的行為） ---------- */
document.addEventListener('keydown', (e) => {
  if (e.key !== 'Enter' || e.isComposing || e.defaultPrevented) return;
  const field = e.target.closest?.('md-outlined-text-field, md-filled-text-field');
  if (!field || field.type === 'textarea') return;
  const form = field.form || field.closest('form');
  if (form) { e.preventDefault(); form.requestSubmit(); }
});

/* ---------- 自動送出的篩選欄位 ---------- */
$$('[data-autosubmit]').forEach((el) => {
  el.addEventListener('change', () => { startProgress(); el.form.requestSubmit(); });
});

/* ---------- 給列表項目的錯開動畫 ---------- */
$$('[data-stagger]').forEach((wrap) => {
  [...wrap.children].forEach((c, i) => c.style.setProperty('--i', i));
});

/* ---------- 手機浮動導覽列：往下捲收起、往上捲出現 ---------- */
{
  let lastY = scrollY, anchorY = scrollY, dir = 0;
  addEventListener('scroll', () => {
    const y = scrollY;
    const d = Math.sign(y - lastY);
    if (d && d !== dir) { dir = d; anchorY = lastY; }   // 換方向時重新起算
    lastY = y;
    const atBottom = innerHeight + y >= document.documentElement.scrollHeight - 8;
    const moved = y - anchorY;
    if (y <= 80 || atBottom || moved < -24) document.body.classList.remove('nav-hidden');
    else if (moved > 24) document.body.classList.add('nav-hidden');
  }, { passive: true });
}
