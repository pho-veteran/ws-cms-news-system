/* Tòa soạn PGDS mockup: sidebar, topbar, dashboard, article list, members, tokens. */
'use strict';

(() => {
  const { esc, icon, person, pill, state } = PGDS;

  /* Posts in the current role's scope. A PV sees only their own (decision D5). */
  PGDS.scopedPosts = () => PGDS.POSTS.filter((p) => state.role !== 'pv' || p.author === PGDS.me());
  PGDS.countBy = (status) => PGDS.scopedPosts().filter((p) => p.status === status).length;

  PGDS.mockRole = () => `<div class="mock" role="group" aria-label="Công cụ mockup: xem như vai trò">
      <span>Xem như</span>
      ${Object.keys(PGDS.ROLES).map((r) => `<button data-act="role" data-v="${r}" aria-pressed="${state.role === r}">${PGDS.ROLES[r].label}</button>`).join('')}
    </div>`;

  /* ---------- Sidebar ---------- */
  PGDS.currentTab = (params) => {
    const tabs = PGDS.TABS[state.role];
    if (params && params.tab && tabs.includes(params.tab)) return params.tab;
    return tabs.includes(state.tab) ? state.tab : PGDS.DEFAULT_TAB[state.role];
  };

  PGDS.renderSidebar = (route, params) => {
    const r = state.role;
    const me = person(PGDS.me());
    const searching = state.filters.q.trim() !== '';
    const items = [
      { route: 'toa-soan', label: 'Tòa soạn', icon: 'home' },
      { route: 'bai-viet', label: 'Bài viết', icon: 'file', match: ['bai-viet', 'soan-bai'] },
      { route: 'binh-luan', label: 'Bình luận', icon: 'message', roles: ['btv', 'qtv'] },
      { route: 'loi-phat-day', label: 'Lời Phật dạy', icon: 'quote', roles: ['btv', 'qtv'] },
      { route: 'thanh-vien', label: 'Thành viên', icon: 'users', roles: ['qtv'] },
    ];
    const link = (it) => {
      if (it.roles && !it.roles.includes(r)) return '';
      const current = (it.match || [it.route]).includes(route) && !(it.route === 'bai-viet' && route === 'bai-viet' && !searching);
      const main = `<a href="#/${it.route}" title="${esc(it.label)}"${current ? ' aria-current="page"' : ''}>${icon(it.icon)}<span class="nav-label">${esc(it.label)}</span></a>`;
      if (it.route !== 'bai-viet') return main;
      const curTab = route === 'bai-viet' && !searching ? PGDS.currentTab(params) : null;
      const subs = PGDS.TABS[r].map((s) => `<a class="sub" href="#/bai-viet?tab=${s}"${curTab === s ? ' aria-current="page"' : ''}><span class="nav-label">${PGDS.STATUS[s].label}</span><span class="sub-count">${PGDS.countBy(s)}</span></a>`).join('');
      return main + `<div class="nav-sub" role="group" aria-label="Bài viết theo trạng thái">${subs}</div>`;
    };
    return `
      <div class="brand"><div class="brand-mark">PG</div><div class="brand-text"><div class="brand-name">Tòa soạn PGDS</div><div class="brand-sub">Phật giáo và Đời sống</div></div></div>
      <nav class="nav" aria-label="Điều hướng chính">${items.map(link).join('')}</nav>
      <nav class="nav nav-bottom" aria-label="Tài khoản">
        ${link({ route: 'tai-khoan', label: 'Tài khoản của tôi', icon: 'user' })}
        ${link({ route: 'ky-thuat', label: 'Kỹ thuật (wp-admin)', icon: 'tool', roles: ['qtv'] })}
        <div class="nav-group">Mockup</div>
        ${link({ route: 'tokens', label: 'Design tokens', icon: 'palette' })}
      </nav>
      <div class="me"><span class="avatar">${me.short}</span><div class="me-text"><div class="me-name">${esc(me.name)}</div><div class="me-role">${PGDS.ROLES[r].label}</div></div></div>`;
  };

  PGDS.renderTopbar = (route) => `
    <header class="topbar">
      <button class="icon-btn menu-btn" data-act="nav-open" aria-label="Mở menu" aria-expanded="false" aria-controls="sidebar">${icon('menu')}</button>
      ${route === 'bai-viet' ? '' : `<label class="search"><span class="sr-only">Tìm bài</span>${icon('search', 16)}<input type="search" id="top-search" placeholder="Tìm bài theo tít…" value="${esc(state.filters.q)}"></label>`}
      <div class="grow"></div>
      ${PGDS.mockRole()}
      ${(() => { const n = (PGDS.NOTIFS[state.role] || []).filter((x) => !x.read).length; return `<a class="icon-btn" href="#/toa-soan" aria-label="Thông báo: ${n} chưa đọc">${icon('bell')}${n ? '<span class="dot"></span>' : ''}</a>`; })()}
      <button class="btn btn-ink" data-act="new-post">${icon('plus', 16)} Viết bài</button>
    </header>`;

  /* ---------- Dashboard: one surface, three queues, no metric tiles ---------- */
  const miniList = (posts, extra) => posts.length
    ? `<ul class="mini">${posts.map((p) => `<li><a href="#/soan-bai?id=${p.id}">${esc(p.title)}</a><div class="meta"><span class="tag">${PGDS.TYPES[p.type].label}</span><span>${esc(person(p.author).name)}</span><span>${esc(p.updated)}</span></div>${PGDS.ladder(p.status)}${extra ? extra(p) : ''}</li>`).join('')}</ul>`
    : '<p class="muted">Không có bài nào.</p>';
  const card = (title, count, body, more, quiet) => `<section class="queue${quiet || !count ? ' is-quiet' : ''}"><h2>${title}<span>${count}</span></h2>${body}${more ? `<a class="card-more" href="${more.href}">${more.label}</a>` : ''}</section>`;

  PGDS.pageDashboard = () => {
    const r = state.role;
    const me = person(PGDS.me());
    const by = (s) => PGDS.scopedPosts().filter((p) => p.status === s);
    const first = me.name.split(' ').slice(-1)[0];
    let intro = '';
    let cards = '';
    const noteOf = (p) => p.note ? `<div class="callout callout-danger"><b>${esc(person(p.returnedBy).name)}:</b> ${esc(p.note)}</div>` : '';
    if (r === 'pv') {
      intro = by('returned').length ? `Bạn có ${by('returned').length} bài bị trả lại cần sửa.` : 'Hôm nay bạn viết gì?';
      cards = card('Cần sửa lại', by('returned').length, miniList(by('returned'), noteOf), { href: '#/bai-viet?tab=returned', label: 'Xem bài bị trả lại' })
        + card('Đang viết', by('draft').length, miniList(by('draft')), { href: '#/bai-viet?tab=draft', label: 'Tất cả bản nháp' }, true)
        + card('Đã gửi, đang chờ', by('pending').length + by('ready').length, miniList([...by('pending'), ...by('ready')]), { href: '#/bai-viet?tab=pending', label: 'Theo dõi bài đã gửi' }, true);
    } else if (r === 'btv') {
      const mine = by('pending').filter((p) => p.assignee === 'ha');
      intro = `${by('pending').length} bài đang chờ duyệt, ${mine.length} bài gửi cho bạn.`;
      cards = card('Gửi cho bạn', mine.length, miniList(mine), { href: '#/bai-viet?tab=pending&mine=1', label: 'Mở danh sách' })
        + card('Chờ duyệt, cả ban', by('pending').filter((p) => p.assignee !== 'ha').length, miniList(by('pending').filter((p) => p.assignee !== 'ha')), { href: '#/bai-viet?tab=pending', label: 'Tất cả bài chờ duyệt' })
        + card('Đã duyệt, chờ QTV', by('ready').length, miniList(by('ready')), { href: '#/bai-viet?tab=ready', label: 'Xem' }, true);
    } else {
      intro = `${by('ready').length} bài đã được BTV duyệt và đang chờ bạn xuất bản.`;
      cards = card('Chờ xuất bản', by('ready').length, miniList(by('ready'), (p) => p.approvedBy ? `<div class="meta"><span>${icon('check', 13)} Duyệt bởi ${esc(person(p.approvedBy).name)}</span></div>` : ''), { href: '#/bai-viet?tab=ready', label: 'Mở hàng đợi xuất bản' })
        + card('Hẹn giờ', by('future').length, miniList(by('future'), (p) => `<div class="meta"><span>${icon('clock', 13)} ${esc(p.when)}</span></div>`), { href: '#/bai-viet?tab=future', label: 'Xem lịch' }, true)
        + card('Đã gỡ', by('unpublished').length, miniList(by('unpublished'), noteOf), { href: '#/bai-viet?tab=unpublished', label: 'Xem bài gỡ xuống' }, true);
    }
    return `<div class="page">
      <section class="hello"><div><h1>Chào ${esc(first)}</h1><p>${esc(intro)}</p></div></section>
      <div class="dash">${cards}</div>
      <div class="dash-lower">${PGDS.notifPanel()}${PGDS.upcomingPanel()}</div></div>`;
  };

  PGDS.notifPanel = () => {
    const items = PGDS.NOTIFS[state.role] || [];
    const unread = items.filter((n) => !n.read).length;
    const rows = items.map((n) => `<li class="notif${n.kind ? ' is-' + n.kind : ''}${n.read ? ' is-read' : ''}"><span class="notif-ic" aria-hidden="true">${icon(n.icon, 16)}</span><div class="notif-text">${n.html}<span class="notif-time">${esc(n.time)}</span></div><span class="notif-dot" role="img" aria-label="${n.read ? 'Đã đọc' : 'Chưa đọc'}"></span></li>`).join('');
    return `<section class="panel-card" aria-labelledby="notif-h"><header><h2 id="notif-h">Thông báo <span>${unread} chưa đọc</span></h2><button class="btn btn-sm btn-ghost" data-act="notif-read">Đánh dấu đã đọc</button></header><ul class="notifs">${rows}</ul></section>`;
  };

  PGDS.upcomingPanel = () => {
    const list = PGDS.scopedPosts().filter((p) => p.when && ['future', 'ready', 'pending'].includes(p.status));
    const rows = list.map((p) => { const [t, d] = p.when.split(' · '); return `<li><time>${esc(t)}<small>${esc(d)}</small></time><div><a href="#/soan-bai?id=${p.id}">${esc(p.title)}</a><div class="meta"><span>${pill(p.status)}</span></div></div></li>`; }).join('');
    return `<section class="panel-card" aria-labelledby="up-h"><header><h2 id="up-h">Lịch xuất bản <span>${list.length} bài</span></h2></header>${rows ? `<ul class="upcoming">${rows}</ul>` : '<p class="muted" style="padding:16px 20px;margin:0">Chưa có bài nào được hẹn giờ.</p>'}</section>`;
  };

  /* ---------- Article list ---------- */
  const rowAction = (p, first) => {
    const r = state.role;
    const open = (label, mode) => `<a class="btn btn-sm${mode === true ? ' btn-primary' : ''}" href="#/soan-bai?id=${p.id}">${label}</a>`;
    const web = p.status === 'publish' ? `<button class="btn btn-sm btn-ghost" data-act="toast" data-msg="Mở bài trên vihn.id.vn (mockup)." title="Xem trên web">${icon('external', 15)}</button>` : '';
    if (r === 'pv') return ['draft', 'returned'].includes(p.status) ? open('Sửa bài', p.status === 'returned' ? first || 'queue' : '') : open('Xem') + web;
    if (r === 'btv') return p.status === 'pending' ? open('Duyệt bài', first || 'queue') : open(p.status === 'publish' ? 'Sửa' : 'Mở') + web;
    if (p.status === 'ready') return open('Xuất bản…', first || 'queue');
    if (p.status === 'pending') return open('Duyệt bài');
    return open(p.status === 'publish' ? 'Sửa' : 'Mở') + web;
  };

  PGDS.listRows = () => {
    const f = state.filters;
    const searching = f.q.trim() !== '';
    let posts = PGDS.scopedPosts().filter((p) => searching || p.status === state.tab);
    if (searching) posts = posts.filter((p) => p.title.toLowerCase().includes(f.q.trim().toLowerCase()));
    if (f.type) posts = posts.filter((p) => p.type === f.type);
    if (f.cat) posts = posts.filter((p) => (f.cat === 'needs-review' ? p.type === 'article' && !p.cat : p.cat === f.cat));
    if (f.author) posts = posts.filter((p) => p.author === f.author);
    if (f.mine) posts = posts.filter((p) => p.assignee === PGDS.me());
    const showSeo = state.role !== 'pv';
    const rows = posts.map((p, i) => `
      <article class="row">
        ${PGDS.thumb(p)}
        <div>
          <a class="row-title" href="#/soan-bai?id=${p.id}">${esc(p.title)}</a>
          <p class="row-sapo">${esc(p.sapo || 'Chưa có sa-pô')}</p>
          <div class="meta">
            <span>${esc(PGDS.catLabel(p))}</span>
            <span>${esc(person(p.author).name)}</span>
            <span>${p.status === 'future' ? 'Xuất bản lúc ' + esc(p.when) : esc(p.updated)}</span>
            ${p.status === 'pending' ? `<span>Gửi cho ${esc(p.assignee ? person(p.assignee).name : 'Ban biên tập')}</span>` : ''}
            ${p.status === 'ready' && p.approvedBy ? `<span>Duyệt bởi ${esc(person(p.approvedBy).name)}</span>` : ''}
            ${['pending', 'ready'].includes(p.status) && p.when ? `<span>${icon('clock', 13)} Hẹn đăng ${esc(p.when)}</span>` : ''}
            ${PGDS.flags(p)}
          </div>
        </div>
        <div class="row-lad">${PGDS.ladder(p.status)}${searching ? pill(p.status) : ''}${showSeo && p.seo ? PGDS.seoBar(p.seo) : ''}</div>
        <div class="row-side"><div class="row-actions">${rowAction(p, i === 0)}</div></div>
        ${p.note && ['returned', 'unpublished'].includes(p.status) ? `<div class="callout callout-danger"><b>${esc(person(p.returnedBy).name)}:</b> ${esc(p.note)}</div>` : ''}
      </article>`).join('');
    const empty = {
      returned: state.role === 'pv' ? 'Không có bài nào bị trả lại.' : 'Không có bài nào đang bị trả lại.',
      pending: state.role === 'pv' ? 'Bạn chưa có bài nào chờ duyệt.' : 'Không có bài chờ duyệt. Hàng đợi trống.',
      ready: 'Không có bài chờ xuất bản.',
    }[state.tab] || 'Không có bài nào ở trạng thái này.';
    const note = searching ? `<p class="result-note">${posts.length} kết quả cho “${esc(f.q)}” trong mọi trạng thái${state.role === 'pv' ? ' (chỉ bài của bạn)' : ''}.</p>` : '';
    return note + `<div class="list">${rows || `<div class="empty"><strong>${empty}</strong>Bài mới sẽ hiện ở đây.</div>`}
      ${rows ? `<div class="list-foot"><span>${posts.length} bài</span><span>Trang 1 / 1</span></div>` : ''}</div>`;
  };

  PGDS.pageArticles = (params) => {
    const tabs = PGDS.TABS[state.role];
    state.tab = params.tab && tabs.includes(params.tab) ? params.tab : PGDS.DEFAULT_TAB[state.role];
    if (params.mine === '1') state.filters.mine = true;
    const f = state.filters;
    const searching = f.q.trim() !== '';
    const opt = (v, label, cur) => `<option value="${v}"${cur === v ? ' selected' : ''}>${esc(label)}</option>`;
    const authors = [...new Set(PGDS.POSTS.map((p) => p.author))];
    return `<div class="page">
      <div class="page-head">
        <div><h1>${searching ? 'Tìm bài' : esc(PGDS.STATUS[state.tab].label)}</h1>
        <p class="page-sub">${state.role === 'pv' ? 'Chỉ hiện bài của bạn.' : 'Toàn bộ bài của tòa soạn.'} </p></div>
      </div>
      <div class="m-tools"><button class="btn" data-act="toggle-filters" aria-expanded="false" aria-controls="list-filters">${icon('filter', 16)} Bộ lọc</button></div>
      <div class="filters" id="list-filters">
        <div class="f-main"><input type="search" id="list-search" placeholder="Tìm theo tít trong mọi trạng thái…" value="${esc(f.q)}" aria-label="Tìm theo tít">
        <select data-filter="type" aria-label="Loại bài">${opt('', 'Mọi loại bài', f.type)}${Object.entries(PGDS.TYPES).map(([k, t]) => opt(k, t.label, f.type)).join('')}</select>
        <select data-filter="cat" aria-label="Chuyên mục">${opt('', 'Mọi chuyên mục', f.cat)}${PGDS.CATS.map((c) => opt(c.slug, (c.parent ? c.parent + ' › ' : '') + c.label, f.cat)).join('')}${state.role !== 'pv' ? opt('needs-review', 'Cần phân loại (bài cũ)', f.cat) : ''}</select></div>
        ${state.role !== 'pv' ? `<select data-filter="author" aria-label="Tác giả">${opt('', 'Mọi tác giả', f.author)}${authors.map((a) => opt(a, person(a).name, f.author)).join('')}</select>` : '<span></span>'}
        ${state.role === 'btv' ? `<label class="chip-check"><input type="checkbox" data-act-change="mine"${f.mine ? ' checked' : ''}> Gửi cho tôi</label>` : '<span></span>'}
      </div>
      <div id="list-area">${PGDS.listRows()}</div></div>`;
  };

  /* ---------- Members ---------- */
  const memberName = (m) => (m.person ? person(m.person).name : m.name);
  const memberShort = (m) => (m.person ? person(m.person).short : m.short);
  const memberRole = (m) => m.role || person(m.person).role;
  PGDS.pageMembers = () => {
    if (state.role !== 'qtv') {
      return `<div class="page"><div class="empty"><strong>Bạn không có quyền vào trang này.</strong>Chỉ Quản trị viên quản lý thành viên. Server cũng chặn trang này, không chỉ ẩn menu.</div></div>`;
    }
    const rows = PGDS.MEMBERS.map((m) => {
      const role = memberRole(m);
      const self = m.person === PGDS.me();
      return `<tr class="${m.active ? '' : 'is-locked'}">
        <td><div class="who"><span class="avatar">${memberShort(m)}</span><div><b>${esc(memberName(m))}${self ? ' (bạn)' : ''}</b><small>${esc(m.email)}</small></div></div></td>
        <td><select class="select" style="width:136px" aria-label="Vai trò của ${esc(memberName(m))}" ${self ? 'disabled' : ''} data-act-change="member-role" data-id="${m.id}">
          ${Object.entries(PGDS.ROLES).map(([k, v]) => `<option value="${k}"${k === role ? ' selected' : ''}>${v.label}</option>`).join('')}</select></td>
        <td data-label="Nhóm / lớp">${esc(m.group)}</td>
        <td data-label="Số bài">${m.posts}</td>
        <td data-label="Hoạt động gần nhất">${esc(m.last)}</td>
        <td>${m.active ? '<span class="pill st-publish">Đang hoạt động</span>' : '<span class="pill st-unpublished">Đã khóa</span>'}</td>
        <td><div class="row-actions">
          <button class="btn btn-sm" data-act="reset-link" data-id="${m.id}" title="Tạo link đặt lại mật khẩu để gửi cho thành viên">${icon('link', 14)} Đặt lại MK</button>
          ${self ? '' : `<button class="btn btn-sm ${m.active ? 'btn-danger' : ''}" data-act="toggle-lock" data-id="${m.id}">${m.active ? 'Khóa' : 'Mở khóa'}</button>`}
        </div></td></tr>`;
    }).join('');
    return `<div class="page">
      <div class="page-head">
        <div><h1>Thành viên</h1><p class="page-sub">${PGDS.MEMBERS.length} tài khoản. Khóa tài khoản thay vì xóa, để giữ tên tác giả trên các bài đã đăng.</p></div>
        <div class="page-actions"><button class="btn" data-act="csv">${icon('upload', 16)} Nhập từ CSV (tùy chọn)</button><button class="btn btn-primary" data-act="add-member">${icon('plus', 16)} Thêm thành viên</button></div>
      </div>
      <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Thành viên</th><th>Vai trò</th><th>Nhóm / lớp</th><th>Số bài</th><th>Hoạt động gần nhất</th><th>Trạng thái</th><th>Thao tác</th></tr></thead><tbody>${rows}</tbody></table></div></div>`;
  };

  PGDS.memberDrawer = (created) => {
    const body = created
      ? `<div class="success-box"><strong>Đã tạo tài khoản cho ${esc(created.name)}.</strong>
          <p class="help">Gửi link kích hoạt này cho bạn ấy qua Zalo hoặc Messenger. Link dùng một lần, hết hạn sau 72 giờ. Tòa soạn không gửi email.</p>
          <div class="linkbox"><input class="input" readonly value="https://vihn.id.vn/kich-hoat?key=8f3k2q9x&amp;u=${esc(created.login)}" aria-label="Link kích hoạt"><button class="btn" data-act="toast" data-msg="Đã sao chép link kích hoạt.">Sao chép</button></div></div>`
      : `<div class="field"><label class="label" for="m-name">Họ và tên <span class="req">*</span></label><input class="input" id="m-name" autocomplete="off"></div>
        <div class="field"><label class="label" for="m-email">Email <span class="req">*</span></label><input class="input" id="m-email" type="email" autocomplete="off"><p class="help">Dùng để đăng nhập và đặt lại mật khẩu. Hệ thống không gửi thư.</p></div>
        <div class="field"><label class="label" for="m-login">Tên đăng nhập</label><input class="input" id="m-login" placeholder="Tự tạo từ email"></div>
        <fieldset class="field" style="border:0;padding:0;margin:0 0 16px"><legend class="label">Vai trò <span class="req">*</span></legend><div class="role-cards">
          <label class="role-card"><input type="radio" name="m-role" value="pv" checked><span><b>Phóng viên</b><small>Viết bài, gửi duyệt. Chỉ thấy bài của mình.</small></span></label>
          <label class="role-card"><input type="radio" name="m-role" value="btv"><span><b>Biên tập viên</b><small>Duyệt nội dung, trả bài, sửa bài đang hiển thị, gỡ bài.</small></span></label>
          <label class="role-card"><input type="radio" name="m-role" value="qtv"><span><b>Quản trị viên</b><small>Xuất bản, quản lý thành viên và phần kỹ thuật.</small></span></label>
        </div></fieldset>
        <div class="field"><label class="label" for="m-group">Nhóm / lớp <span class="counter">không bắt buộc</span></label><input class="input" id="m-group" list="m-groups"><datalist id="m-groups">${PGDS.GROUPS.map((g) => `<option value="${esc(g)}">`).join('')}</datalist></div>`;
    const foot = created
      ? '<button class="btn" data-act="close-drawer">Xong</button><button class="btn btn-primary" data-act="add-member">Thêm người tiếp theo</button>'
      : '<button class="btn" data-act="close-drawer">Hủy</button><button class="btn btn-primary" data-act="save-member">Tạo tài khoản</button>';
    PGDS.$('#overlay').innerHTML = `<div class="drawer-back" data-act="close-drawer"></div>
      <aside class="drawer" role="dialog" aria-modal="true" aria-labelledby="drawer-title">
        <div class="drawer-head"><h2 id="drawer-title">${created ? 'Đã thêm thành viên' : 'Thêm thành viên'}</h2><button class="icon-btn" data-act="close-drawer" aria-label="Đóng">${icon('x')}</button></div>
        <div class="drawer-body">${body}</div><div class="drawer-foot">${foot}</div></aside>`;
    const first = PGDS.$('#m-name');
    if (first) first.focus();
  };

  PGDS.csvModal = () => PGDS.openModal(`<h2 id="modal-title">Nhập thành viên từ CSV</h2>
      <p class="muted">Tùy chọn, dành cho lúc nhận cả một lớp mới. Mỗi dòng có: <code>ho_ten,email,vai_tro,nhom</code>. Vai trò là <code>pv</code>, <code>btv</code> hoặc <code>qtv</code>.</p>
      <button class="drop" data-act="toast" data-msg="Mockup: đã đọc tệp k44.csv (4 dòng).">${icon('upload', 20)}<br>Kéo tệp CSV vào đây hoặc bấm để chọn</button>
      <table class="csv-table"><thead><tr><th>Họ tên</th><th>Email</th><th>Vai trò</th><th>Kiểm tra</th></tr></thead><tbody>
        <tr><td>Trịnh Mai Phương</td><td>phuong.tm@sv.example.edu.vn</td><td>pv</td><td class="checks"><span class="ok">${icon('check', 14)} Hợp lệ</span></td></tr>
        <tr><td>Lý Đức Thịnh</td><td>thinh.ld@sv.example.edu.vn</td><td>pv</td><td class="checks"><span class="ok">${icon('check', 14)} Hợp lệ</span></td></tr>
        <tr><td>Phạm Gia Huy</td><td>huy.pg@sv.example.edu.vn</td><td>pv</td><td class="checks"><span class="miss">Email đã tồn tại</span></td></tr>
        <tr><td>Đặng Thu Trang</td><td>trang.dt@sv.example.edu.vn</td><td>tbv</td><td class="checks"><span class="miss">Vai trò không hợp lệ</span></td></tr>
      </tbody></table>
      <p class="help">Chỉ dòng hợp lệ được tạo. Sau khi tạo, tải về danh sách link kích hoạt để gửi cho từng người.</p>`,
    () => PGDS.toast('Đã tạo 2 tài khoản. Đã tải danh sách link kích hoạt (mockup).'), { confirmLabel: 'Tạo 2 tài khoản hợp lệ' });

  /* ---------- Tokens ---------- */
  PGDS.pageTokens = () => {
    const css = getComputedStyle(document.documentElement);
    const sw = (name) => `<div class="swatch"><i style="background:var(${name})"></i><div>${name.replace('--', '')}<code>${css.getPropertyValue(name).trim()}</code></div></div>`;
    const group = (names) => `<div class="swatches">${names.map(sw).join('')}</div>`;
    const neutrals = ['0', '25', '50', '100', '200', '300', '400', '500', '600', '700', '800', '900'].map((n) => `--n-${n}`);
    const statuses = Object.keys(PGDS.STATUS);
    const type = [
      ['--fs-canvas-title', '32 / 700', 'Tít bài trong trình soạn'],
      ['--fs-2xl', '24 / 700', 'Tiêu đề trang'],
      ['--fs-xl', '18 / 600', 'Tiêu đề hộp thoại'],
      ['--fs-canvas', '17 / 400, lh 1.7', 'Nội dung bài trong trình soạn'],
      ['--fs-lg', '16 / 600', 'Tiêu đề hàng đợi'],
      ['--fs-md', '14 / 400, lh 20', 'Mọi danh sách và nhãn. Thứ bậc bằng độ đậm.'],
      ['--fs-sm', '13 / 400', 'Metadata, chữ trợ giúp'],
      ['--fs-xs', '12 / 600', 'Tag, trạng thái'],
    ];
    const ladders = ['draft', 'returned', 'pending', 'ready', 'publish', 'unpublished'];
    return `<div class="page">
      <div class="page-head"><div><h1>Design tokens</h1><p class="page-sub">Bộ neutral chuẩn của dashboard. Nguồn: <code>docs/mockups/cms-admin/tokens.css</code>; giá trị dưới đây đọc trực tiếp từ CSS.</p></div></div>
      <section class="tk-section"><h2>Tiến độ bài</h2><p>Trong danh sách và trang Tòa soạn: ba đoạn theo người đang giữ bài (PV → BTV → QTV). Trong trình soạn: ba bước Viết bài → Biên tập duyệt → Xuất bản. Luôn có chữ ghi trạng thái và số bước. Đen đặc là bước đã xong, ô viền đen là người đang giữ bài, đỏ đặc là người đã trả bài hoặc gỡ bài, xanh lá khi đã xuất bản. Ví dụ “BTV trả lại”: đoạn PV đen đặc (đã viết xong), đoạn BTV đỏ đặc (BTV đã trả bài).</p>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:20px 32px;margin-bottom:20px;max-width:760px">${ladders.map((s) => PGDS.ladder(s)).join('')}</div>
        <div style="display:grid;gap:12px">${['pending', 'returned', 'publish'].map((s) => PGDS.ladder(s, true)).join('')}</div></section>
      <section class="tk-section"><h2>Màu chính</h2><p>Đen gần tuyệt đối cho nút chính, lựa chọn và chữ. Màu chỉ xuất hiện khi mang nghĩa.</p>${group(['--primary', '--primary-hover', '--destructive', '--destructive-50', '--success', '--success-50', '--warning', '--info', '--violet'])}</section>
      <section class="tk-section"><h2>Trung tính</h2><p>Thang zinc. Chữ thân n-900, chữ phụ và placeholder n-500 (4.8:1 trên nền trắng), viền n-200.</p>${group(neutrals)}</section>
      <section class="tk-section"><h2>Trạng thái bài</h2><p>Nhãn chữ trung tính, một chấm màu theo trạng thái.</p><div class="demo-row">${statuses.map((s) => pill(s)).join('')}</div></section>
      <section class="tk-section"><h2>Chữ</h2><p>Inter, font mặc định của dashboard, đủ dấu tiếng Việt. Danh sách dùng một cỡ 14/20.</p>
        ${type.map(([n, spec, use]) => `<div class="type-row"><code>${n.replace('--', '')} · ${spec}</code><div style="font-size:var(${n});font-weight:${spec.includes('700') ? 700 : spec.includes('600') ? 600 : 400};line-height:1.3">${use}</div></div>`).join('')}</section>
      <section class="tk-section"><h2>Khoảng cách và hình khối</h2><p>Thang 4px. Viền 1px, bo góc 4–12px, bóng xs cho nút, bóng lớn chỉ cho menu và hộp thoại.</p>${['1', '2', '3', '4', '5', '6', '8', '10'].map((n) => `<div class="space-row"><code>sp-${n} · ${css.getPropertyValue('--sp-' + n).trim()}</code><i style="width:var(--sp-${n})"></i></div>`).join('')}</section>
      <section class="tk-section"><h2>Thành phần</h2><p>Nút cao 36px, nút nhỏ 32px, trên mức tối thiểu 24px của WCAG 2.5.8.</p>
        <div class="demo-row"><button class="btn btn-primary">Gửi duyệt</button><button class="btn btn-ink">Viết bài</button><button class="btn">Lưu</button><button class="btn btn-danger">Trả bài…</button><button class="btn btn-ghost">Xem trên web</button><button class="btn" disabled>Đã khóa</button></div>
        <div class="demo-row"><span class="tag">Bài viết</span>${PGDS.flags({ feature: 1, popular: 2, photo: true })}${PGDS.seoBar('TG:b DG:g I:g F:w A:g R:u')}</div>
        <div class="demo-row" style="max-width:420px"><input class="input" placeholder="Ô nhập thường"></div></section>
      <section class="tk-section"><h2>Nguyên tắc</h2><ol class="rules">
        <li>Mỗi vùng một nút đen. Trả bài và gỡ bài luôn mở hộp xác nhận và bắt buộc ghi lý do.</li>
        <li>Màu chỉ dùng để báo trạng thái hoặc lỗi, không dùng trang trí.</li>
        <li>Hành động ghi bằng chữ, không giấu sau icon bánh răng. Icon vẽ bằng SVG, không dùng emoji.</li>
        <li>Chỉ hiện nút người dùng có quyền bấm. Server vẫn kiểm tra lại.</li>
        <li>Số đếm và danh sách dùng cùng một truy vấn. Trạng thái rỗng nói rõ "không có gì".</li>
      </ol></section></div>`;
  };

  PGDS.pagePlaceholder = (route) => {
    const info = {
      'binh-luan': ['Bình luận độc giả', 'Giữ màn kiểm duyệt bình luận của WordPress, gọt giao diện theo token mới. Ghi chú biên tập nội bộ không bao giờ hiện ở đây.'],
      'loi-phat-day': ['Lời Phật dạy', 'Giữ màn hình CPT pgds_teaching hiện có (tít và link YouTube), gọt giao diện. Không đi qua duyệt 2 cấp (chờ chốt C2).'],
      'tai-khoan': ['Tài khoản của tôi', 'Tên hiển thị, bút danh và đổi mật khẩu. Thay cho profile.php của WordPress.'],
      'ky-thuat': ['Kỹ thuật', 'Lối vào wp-admin gốc, chỉ dành cho QTV: Plugins, Cập nhật, Cài đặt, The SEO Framework, WP Mail SMTP, Customizer (thông tin pháp lý chân trang).'],
    }[route] || ['Không tìm thấy', 'Trang này không có trong mockup.'];
    return `<div class="page"><div class="page-head"><div><h1>${info[0]}</h1><p class="page-sub">Không mock màn hình này ở đợt review.</p></div></div><div class="card"><p>${esc(info[1])}</p></div></div>`;
  };
})();
