/* Tòa soạn PGDS mockup: router and event handling. */
'use strict';

(() => {
  const { state, $, $$, esc, icon } = PGDS;

  window.addEventListener('error', (event) => {
    document.title = 'ERROR: ' + event.message;
    document.body.insertAdjacentHTML('afterbegin', `<div role="alert" style="background:#b3261e;color:#fff;padding:8px 16px;font:14px system-ui">Lỗi mockup: ${esc(event.message)}</div>`);
  });

  const parseHash = () => {
    const raw = location.hash.replace(/^#\/?/, '');
    const [route, query] = raw.split('?');
    return { route: route || 'toa-soan', params: Object.fromEntries(new URLSearchParams(query || '')) };
  };

  const render = () => {
    const { route, params } = parseHash();
    if (params.role && PGDS.ROLES[params.role]) state.role = params.role;
    $('#app').classList.toggle('is-editor', route === 'soan-bai');
    if (params.nav === 'open') $('#app').classList.add('nav-open'); // review aid: screenshot the mobile drawer
    $('#sidebar').innerHTML = PGDS.renderSidebar(route, params);

    if (route === 'soan-bai') {
      const key = params.id ? 'id:' + params.id : 'new:' + (params.type || 'article') + ':' + (params.n || '');
      if (state.edKey !== key) {
        state.ed = PGDS.buildEditor(params);
        state.edKey = key;
        PGDS.renderEditorShell();
      }
      PGDS.refreshEditor();
      return;
    }

    state.ed = null;
    state.edKey = null;
    const pages = {
      'toa-soan': PGDS.pageDashboard,
      'bai-viet': PGDS.pageArticles,
      'thanh-vien': PGDS.pageMembers,
      tokens: PGDS.pageTokens,
    };
    $('#main').innerHTML = PGDS.renderTopbar(route) + (pages[route] ? pages[route](params) : PGDS.pagePlaceholder(route));
    $('#main').scrollTop = 0;
  };
  PGDS.render = render;

  const refreshList = () => {
    const area = $('#list-area');
    if (!area) return;
    area.innerHTML = PGDS.listRows();
    const searching = state.filters.q.trim() !== '';
    $('#sidebar').innerHTML = PGDS.renderSidebar('bai-viet', { tab: state.tab });
    const h1 = $('.page-head h1');
    if (h1) h1.textContent = searching ? 'Tìm bài' : PGDS.STATUS[state.tab].label;
  };

  /* Re-render the panel without losing focus or caret position in a text field. */
  const renderPanelKeepFocus = () => {
    const active = document.activeElement;
    const id = active && active.id;
    const caret = active && 'selectionStart' in active ? active.selectionStart : null;
    PGDS.renderPanel();
    if (id) {
      const el = document.getElementById(id);
      if (el) {
        el.focus();
        if (caret !== null && el.setSelectionRange) el.setSelectionRange(caret, caret);
      }
    }
  };

  const newPostModal = () => PGDS.openModal(`<h2 id="modal-title">Viết bài mới</h2>
      <p class="muted">Chọn loại bài, có thể đổi lại trong lúc soạn. Bài chỉ được tạo khi bạn bấm Lưu.</p>
      <div class="type-grid">${Object.entries(PGDS.TYPES).map(([k, t]) => `<button class="type-card" data-act="choose-type" data-v="${k}">${icon(t.icon, 22)}<strong>${t.label}</strong><span>${t.desc}</span></button>`).join('')}</div>
      <div class="modal-foot"><button class="btn" data-act="modal-close">Đóng</button></div>`, null, { noFoot: true });

  const findMember = (id) => PGDS.MEMBERS.find((m) => String(m.id) === String(id));
  const memberName = (m) => (m.person ? PGDS.person(m.person).name : m.name);

  document.addEventListener('click', (event) => {
    const insPop = $('#ins-pop');
    if (insPop && !insPop.hidden && !event.target.closest('.inserter')) PGDS.closeInserter();

    const el = event.target.closest('[data-act]');
    if (!el || el.disabled) return;
    const act = el.dataset.act;
    const v = el.dataset.v;
    const e = state.ed;

    switch (act) {
      case 'role':
        state.role = v;
        state.filters.author = '';
        state.filters.mine = false;
        if (e) {
          $('#sidebar').innerHTML = PGDS.renderSidebar('soan-bai');
          PGDS.refreshEditor();
        } else {
          render();
        }
        break;
      case 'tab':
        state.tab = v;
        state.filters.q = '';
        history.replaceState(null, '', '#/bai-viet?tab=' + v);
        render();
        break;
      case 'toggle-filters': {
        const box = $('#list-filters');
        const open = box.classList.toggle('is-open');
        el.setAttribute('aria-expanded', String(open));
        break;
      }
      case 'nav-open':
        PGDS.setNav(true);
        break;
      case 'nav-close':
        PGDS.setNav(false);
        break;
      case 'notif-read':
        (PGDS.NOTIFS[state.role] || []).forEach((n) => { n.read = true; });
        render();
        break;
      case 'mine':
        state.filters.mine = !state.filters.mine;
        el.setAttribute('aria-pressed', String(state.filters.mine));
        refreshList();
        break;
      case 'new-post':
        newPostModal();
        break;
      case 'choose-type':
        PGDS.closeOverlay();
        location.hash = '#/soan-bai?type=' + v + '&n=' + Date.now();
        break;
      case 'modal-backdrop':
        if (event.target === el) PGDS.closeOverlay();
        break;
      case 'modal-close':
      case 'close-drawer':
        PGDS.closeOverlay();
        break;
      case 'modal-confirm': {
        const modal = state.modal;
        if (modal && modal.onConfirm) modal.onConfirm();
        if (state.modal === modal) PGDS.closeOverlay();
        break;
      }
      case 'reason-chip': {
        const box = $('#reason-text');
        box.value = box.value ? box.value.replace(/\s*$/, '') + ' ' + v + '.' : v + '.';
        $('#modal-confirm').disabled = false;
        box.focus();
        break;
      }
      case 'toast':
        PGDS.toast(el.dataset.msg);
        break;
      case 'ptab':
        e.panelTab = v;
        PGDS.renderPanel();
        break;
      case 'set-type':
        PGDS.setType(v);
        break;
      case 'do':
        PGDS.runAction(el.dataset.k);
        break;
      case 'trash':
        PGDS.openModal('<h2 id="modal-title">Bỏ bài vào thùng rác?</h2><p class="muted">Bài rời khỏi danh sách của bạn. QTV có thể khôi phục.</p>', () => PGDS.runAction('trash'), { confirmLabel: 'Bỏ vào thùng rác', danger: true });
        break;
      case 'ins-open':
        if ($('#ins-pop').hidden) PGDS.openInserter(); else PGDS.closeInserter();
        break;
      case 'insert':
        PGDS.insertBlock(el.dataset.block);
        break;
      case 'rank':
        e.f[el.dataset.kind + 'Rank'] = Number(el.dataset.n);
        PGDS.renderPanel();
        break;
      case 'cover-add':
        e.f.cover = true;
        PGDS.renderPanel();
        PGDS.toast('Mockup: đã chọn ảnh “le-hoi-2811.webp” (380 KB).');
        break;
      case 'cover-remove':
        PGDS.toast('Mở thư viện ảnh để chọn ảnh khác (mockup).');
        break;
      case 'send-msg':
        PGDS.sendMessage();
        break;
      case 'add-member':
        PGDS.memberDrawer(null);
        break;
      case 'save-member': {
        const name = $('#m-name').value.trim();
        const email = $('#m-email').value.trim();
        $('#m-name').closest('.field').classList.toggle('is-error', !name);
        $('#m-email').closest('.field').classList.toggle('is-error', !/^\S+@\S+\.\S+$/.test(email));
        if (!name || !/^\S+@\S+\.\S+$/.test(email)) {
          PGDS.toast('Cần nhập họ tên và email hợp lệ.', true);
          break;
        }
        const role = ($('input[name="m-role"]:checked') || {}).value || 'pv';
        const login = $('#m-login').value.trim() || email.split('@')[0];
        const initials = name.split(/\s+/).slice(-2).map((w) => w[0]).join('').toUpperCase();
        PGDS.MEMBERS.push({ id: Date.now(), name, short: initials, role, email, group: $('#m-group').value.trim() || '—', posts: 0, last: 'Chưa đăng nhập', active: true });
        render();
        PGDS.memberDrawer({ name, login });
        break;
      }
      case 'csv':
        PGDS.csvModal();
        break;
      case 'reset-link':
        PGDS.toast(`Đã tạo và sao chép link đặt lại mật khẩu cho ${memberName(findMember(el.dataset.id))}. Link hết hạn sau 72 giờ.`);
        break;
      case 'toggle-lock': {
        const m = findMember(el.dataset.id);
        const apply = () => { m.active = !m.active; render(); PGDS.toast(m.active ? `Đã mở khóa ${memberName(m)}.` : `Đã khóa ${memberName(m)}. Bài của bạn ấy vẫn giữ tên tác giả.`); };
        if (m.active) {
          PGDS.openModal(`<h2 id="modal-title">Khóa tài khoản ${esc(memberName(m))}?</h2><p class="muted">Bạn ấy sẽ không đăng nhập được. Bài đã viết vẫn giữ nguyên tên tác giả. Có thể mở khóa lại bất cứ lúc nào.</p>`, apply, { confirmLabel: 'Khóa tài khoản', danger: true });
        } else {
          apply();
        }
        break;
      }
      default:
        break;
    }
  });

  document.addEventListener('input', (event) => {
    const t = event.target;
    const e = state.ed;
    if (t.id === 'list-search') {
      state.filters.q = t.value;
      refreshList();
      return;
    }
    if (t.id === 'reason-text') {
      $('#modal-confirm').disabled = !t.value.trim();
      return;
    }
    if (t.id === 'ins-search') {
      const q = t.value.trim().toLowerCase();
      $$('#ins-pop .ins-item').forEach((item) => { item.hidden = q !== '' && !item.dataset.name.includes(q); });
      return;
    }
    if (e && t.dataset.f && t.type !== 'checkbox' && t.tagName !== 'SELECT') {
      e.f[t.dataset.f] = t.value;
      if (e.panelTab === 'seo') {
        renderPanelKeepFocus();
      } else {
        if (t.dataset.f === 'sapo') {
          const words = t.value.trim() ? t.value.trim().split(/\s+/).length : 0;
          const counter = $('#sapo-count');
          counter.textContent = words + '/60 từ';
          counter.classList.toggle('is-over', words > 60);
        }
        PGDS.refreshReadiness();
      }
      return;
    }
    if (e && t.closest('#canvas')) PGDS.refreshReadiness();
  });

  document.addEventListener('change', (event) => {
    const t = event.target;
    const e = state.ed;
    if (t.dataset.filter) {
      state.filters[t.dataset.filter] = t.value;
      refreshList();
      return;
    }
    if (t.dataset.actChange === 'when-mode') {
      e.f.whenOn = t.value === 'at';
      if (e.f.whenOn && !e.f.when) e.f.when = '06:00 · 30/11';
      PGDS.refreshEditor();
      return;
    }
    if (t.dataset.actChange === 'when-at') {
      const m = /(\d{4})-(\d\d)-(\d\d)T(\d\d):(\d\d)/.exec(t.value);
      if (m) e.f.when = `${m[4]}:${m[5]} · ${m[3]}/${m[2]}`;
      PGDS.renderEdHead();
      return;
    }
    if (t.dataset.actChange === 'mine') {
      state.filters.mine = t.checked;
      refreshList();
      return;
    }
    if (t.dataset.actChange === 'status-nav') {
      state.filters.q = '';
      location.hash = '#/bai-viet?tab=' + t.value;
      return;
    }
    if (t.dataset.actChange === 'demo-status') {
      e.status = t.value;
      PGDS.refreshEditor();
      return;
    }
    if (t.dataset.actChange === 'member-role') {
      const m = findMember(t.dataset.id);
      m.role = t.value;
      PGDS.toast(`Đã đổi vai trò của ${memberName(m)} thành ${PGDS.ROLES[t.value].label}.`);
      return;
    }
    if (e && t.dataset.f && (t.type === 'checkbox' || t.tagName === 'SELECT')) {
      const key = t.dataset.f;
      e.f[key] = t.type === 'checkbox' ? t.checked : t.value;
      if (key === 'feature' || key === 'popular') {
        if (!t.checked) e.f[key + 'Rank'] = 0;
        PGDS.renderPanel();
      } else if (key === 'noindex') {
        PGDS.renderPanel();
      } else {
        PGDS.refreshReadiness();
      }
    }
  });

  document.addEventListener('keydown', (event) => {
    const t = event.target;
    if (event.key === 'Escape') {
      if ($('#app').classList.contains('nav-open')) { PGDS.setNav(false); return; }
      if ($('#overlay').innerHTML) PGDS.closeOverlay();
      else PGDS.closeInserter();
      return;
    }
    if (event.key === 'Enter' && t.id === 'top-search') {
      state.filters.q = t.value;
      if (parseHash().route === 'bai-viet') render(); else location.hash = '#/bai-viet';
      return;
    }
    if (event.key === 'Enter' && t.id === 'f-topic' && t.value.trim()) {
      event.preventDefault();
      state.ed.f.topics.push(t.value.trim());
      PGDS.renderPanel();
      $('#f-topic').focus();
    }
  });

  /* Mobile drawer: closed drawer is inert so Tab cannot reach it; Escape and the scrim close it. */
  const narrow = window.matchMedia('(max-width: 860px)');
  PGDS.setNav = (open) => {
    $('#app').classList.toggle('nav-open', open);
    $$('[data-act="nav-open"]').forEach((b) => b.setAttribute('aria-expanded', String(open)));
    if (narrow.matches) $('#sidebar').toggleAttribute('inert', !open); else $('#sidebar').removeAttribute('inert');
    if (open) { const first = $('#sidebar a'); if (first) first.focus(); }
  };
  narrow.addEventListener('change', () => PGDS.setNav($('#app').classList.contains('nav-open')));
  window.addEventListener('hashchange', () => { PGDS.setNav(false); render(); });
  render();
  PGDS.setNav($('#app').classList.contains('nav-open'));
})();
