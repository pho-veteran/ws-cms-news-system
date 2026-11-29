/* Tòa soạn PGDS mockup: shared state and UI helpers. */
'use strict';

PGDS.state = {
  role: 'pv',
  tab: null,
  filters: { q: '', type: '', cat: '', author: '', mine: false },
  ed: null,
  edKey: null,
  modal: null,
};

PGDS.$ = (sel, root) => (root || document).querySelector(sel);
PGDS.$$ = (sel, root) => Array.from((root || document).querySelectorAll(sel));

PGDS.esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const ICON_PATHS = {
  home: '<path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/>',
  file: '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 13h8M8 17h6"/>',
  book: '<path d="M4 5a2 2 0 0 1 2-2h14v16H6a2 2 0 0 0-2 2z"/><path d="M4 19V5M8 7h8"/>',
  video: '<rect x="3" y="5" width="14" height="14" rx="2"/><path d="m17 10 4-2v8l-4-2"/>',
  globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.5 3 14.5 0 18M12 3c-3 3.5-3 14.5 0 18"/>',
  message: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
  quote: '<path d="M7 7h4v4c0 3-2 5-4 6M15 7h4v4c0 3-2 5-4 6"/>',
  users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.5 3.4-5.5 6.5-5.5s5.7 2 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18.5 14.8c1.6.8 2.6 2.6 3 5.2"/>',
  user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4.3-6 8-6s7 2 8 6"/>',
  tool: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9 7 7M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
  bell: '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10 20a2 2 0 0 0 4 0"/>',
  back: '<path d="M15 18l-6-6 6-6"/>',
  image: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
  check: '<path d="M5 12l5 5 9-10"/>',
  clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
  x: '<path d="M6 6l12 12M18 6 6 18"/>',
  external: '<path d="M14 4h6v6M20 4l-9 9M19 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h5"/>',
  send: '<path d="M22 2 11 13M22 2l-7 20-4-9-9-4z"/>',
  upload: '<path d="M12 16V4M7 9l5-5 5 5M4 20h16"/>',
  lock: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
  palette: '<circle cx="12" cy="12" r="9"/><circle cx="8" cy="10" r="1"/><circle cx="12" cy="7.5" r="1"/><circle cx="16" cy="10" r="1"/>',
  link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
  trash: '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
  star: '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
  trend: '<path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
  camera: '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
  para: '<path d="M13 4v16M17 4v16M19 4H10a4 4 0 0 0 0 8h3"/>',
  heading: '<path d="M6 4v16M18 4v16M6 12h12"/>',
  list: '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>',
  table: '<rect x="3" y="5" width="18" height="14" rx="1"/><path d="M3 10h18M3 15h18M10 5v14"/>',
  minus: '<path d="M5 12h14"/>',
  gallery: '<rect x="3" y="6" width="8" height="12" rx="1"/><rect x="13" y="6" width="8" height="12" rx="1"/>',
  wide: '<rect x="2" y="7" width="20" height="10" rx="1"/><path d="M6 12h12"/>',
  full: '<path d="M2 5h20v14H2z"/><path d="M8 9 5 12l3 3M16 9l3 3-3 3"/>',
  menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
  filter: '<path d="M4 5h16l-6 8v5l-4 2v-7z"/>',
  chapter: '<path d="M4 6h16"/><path d="M7 10v8M7 10l-2 2M12 14h8M12 18h6"/>',
};
PGDS.icon = (name, size = 18) =>
  `<svg class="i" width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICON_PATHS[name] || ''}</svg>`;

PGDS.person = (key) => PGDS.PEOPLE[key] || { name: key || '—', short: '?', role: '' };
PGDS.me = () => PGDS.ROLES[PGDS.state.role].person;
PGDS.pill = (status) => `<span class="pill st-${status}">${PGDS.STATUS[status].label}</span>`;
PGDS.catOf = (slug) => PGDS.CATS.find((c) => c.slug === slug);
PGDS.catLabel = (post) => {
  if (post.type !== 'article') return PGDS.TYPES[post.type].fixedCat;
  const cat = PGDS.catOf(post.cat);
  if (!cat) return 'Chưa chọn chuyên mục';
  return cat.parent ? `${cat.parent} › ${cat.label}` : cat.label;
};
PGDS.thumbColor = (post) => PGDS.TYPE_COLORS[post.type] || (PGDS.catOf(post.cat) || {}).color || '#8A7E69';
PGDS.thumb = (post) => {
  const overlay = post.type === 'video' ? `<span class="ov">${PGDS.icon('video', 11)} Video</span>`
    : post.type === 'emagazine' ? '<span class="ov">E-mag</span>'
    : post.type === 'vnb' ? '<span class="ov">EN</span>' : '';
  return `<div class="thumb" aria-hidden="true">${PGDS.icon('image', 18)}${overlay}</div>`;
};

PGDS.seoBar = (code) => {
  if (!code) return '';
  const parts = code.split(' ').map((item) => item.split(':'));
  const cells = parts.map(([key, s]) => {
    const title = `${PGDS.SEO_LABEL[key[0]]}${key.length > 1 ? ' (tự tạo)' : ''}: ${PGDS.SEO_STATE[s]}`;
    return `<span class="s-${s}" title="${PGDS.esc(title)}">${key}</span>`;
  }).join('');
  return `<span class="seobar" role="img" aria-label="Đánh giá SEO">${cells}</span>`;
};

PGDS.now = () => {
  const d = new Date();
  const pad = (n) => String(n).padStart(2, '0');
  return `${pad(d.getHours())}:${pad(d.getMinutes())} · ${pad(d.getDate())}/${pad(d.getMonth() + 1)}`;
};

PGDS.flags = (post) => {
  const out = [];
  if (post.feature) out.push(['star', `Nổi bật vị trí ${post.feature}`]);
  if (post.popular) out.push(['trend', `Đọc nhiều vị trí ${post.popular}`]);
  if (post.photo) out.push(['camera', 'Tin ảnh']);
  return out.map(([i, t]) => `<span class="flag">${PGDS.icon(i, 13)}${t}</span>`).join('');
};

/* Editorial progress, always labelled in words. The editor header stepper names the work (Viết bài → Biên tập duyệt → Xuất bản);
   the compact bar in lists and on the dashboard names who holds the article (PV → BTV → QTV).
   done = finished, cur = the step the article is waiting on, bad = sent back / taken down. */
PGDS.STEPS = ['Viết bài', 'Biên tập duyệt', 'Xuất bản'];
PGDS.ROLES_LONG = ['Phóng viên', 'Biên tập viên', 'Quản trị viên'];
PGDS.STEPS_SHORT = ['PV', 'BTV', 'QTV'];
const PROGRESS = {
  draft: { steps: ['cur', '', ''], label: 'Đang viết', step: 1 },
  returned: { steps: ['done', 'bad', ''], label: 'BTV trả lại', step: 1, tone: 'bad' },
  pending: { steps: ['done', 'cur', ''], label: 'Chờ biên tập duyệt', step: 2 },
  ready: { steps: ['done', 'done', 'cur'], label: 'Chờ xuất bản', step: 3 },
  future: { steps: ['done', 'done', 'cur'], label: 'Đã hẹn giờ xuất bản', step: 3 },
  publish: { steps: ['done', 'done', 'done'], label: 'Đã xuất bản', tone: 'ok' },
  unpublished: { steps: ['done', 'done', 'bad'], label: 'Đã gỡ khỏi trang', tone: 'bad' },
  trash: { steps: ['', '', ''], label: 'Trong thùng rác', tone: 'off' },
};
PGDS.ladder = (status, large) => {
  const p = PROGRESS[status] || PROGRESS.draft;
  const stepText = p.step ? `Bước ${p.step}/3` : p.tone === 'ok' ? 'Hoàn tất' : '';
  const names = large ? PGDS.STEPS : PGDS.ROLES_LONG;
  const aria = `Tiến độ bài: ${p.label}${p.step ? `, bước ${p.step} trên 3 (${names[p.step - 1]})` : ''}`;
  const tone = p.tone ? ` is-${p.tone}` : '';
  if (large) {
    const items = p.steps.map((s, n) => `<li class="${s}"><span class="dot">${s === 'done' ? PGDS.icon('check', 12) : s === 'bad' ? PGDS.icon('x', 12) : n + 1}</span>${PGDS.STEPS[n]}</li>`).join('');
    return `<ol class="stepper${tone}" aria-label="${aria}">${items}</ol>`;
  }
  return `<div class="prog${tone}" role="img" aria-label="${aria}"><div class="prog-head"><span class="prog-label">${p.label}</span><span class="prog-step">${stepText}</span></div><div class="prog-bar">${p.steps.map((s, n) => `<span class="pseg ${s}"><i></i><small>${PGDS.STEPS_SHORT[n]}</small></span>`).join('')}</div></div>`;
};
/* ---------- Toast ---------- */
let toastTimer = null;
PGDS.toast = (message, isError) => {
  const root = PGDS.$('#toast-root');
  root.innerHTML = `<div class="toast${isError ? ' is-error' : ''}" role="status">${PGDS.icon(isError ? 'x' : 'check', 16)}<span>${PGDS.esc(message)}</span></div>`;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => { root.innerHTML = ''; }, 4200);
};

/* ---------- Modal ---------- */
PGDS.openModal = (html, onConfirm, opts = {}) => {
  PGDS.state.modal = { onConfirm };
  const foot = opts.noFoot ? '' : `<div class="modal-foot">
      <button class="btn" data-act="modal-close">Hủy</button>
      <button class="btn ${opts.danger ? 'btn-danger' : 'btn-primary'}" data-act="modal-confirm" id="modal-confirm"${opts.disabled ? ' disabled' : ''}>${PGDS.esc(opts.confirmLabel || 'Xác nhận')}</button>
    </div>`;
  PGDS.$('#overlay').innerHTML = `<div class="backdrop" data-act="modal-backdrop"><div class="modal" role="dialog" aria-modal="true" aria-labelledby="modal-title">${html}${foot}</div></div>`;
  const first = PGDS.$('#overlay textarea, #overlay input, #overlay button');
  if (first) first.focus();
};
PGDS.closeOverlay = () => {
  PGDS.$('#overlay').innerHTML = '';
  PGDS.state.modal = null;
};
