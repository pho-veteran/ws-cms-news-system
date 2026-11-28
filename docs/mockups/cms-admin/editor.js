/* Tòa soạn PGDS mockup: the editor (Gutenberg canvas inside the Tòa soạn shell). */
'use strict';

(() => {
  const { esc, icon, person, pill, state, $, $$ } = PGDS;

  /* ---------- Blocks (stand-ins for core blocks and the 5 E-magazine patterns) ---------- */
  const ce = 'contenteditable="true"';
  const label = (text) => `<span class="block-label">${text}</span>`;
  const BLOCKS = {
    p: (t = '') => `<p class="block" ${ce} data-placeholder="Gõ nội dung, hoặc bấm “Thêm khối” để chèn ảnh, video…">${t}</p>`,
    h2: (t = '') => `<h2 class="block blk-h2" ${ce} data-placeholder="Tiêu đề phụ">${t}</h2>`,
    image: (cap = '', filled = false) => `<figure class="block" data-media="${filled ? 1 : 0}">${label('Ảnh')}<div class="blk-img${filled ? '' : ' is-empty'}">${icon('image', 26)}<span>${filled ? '' : 'Chọn ảnh từ thư viện hoặc tải lên'}</span></div><figcaption ${ce} data-placeholder="Chú thích ảnh. Ảnh: tên người chụp">${cap}</figcaption></figure>`,
    gallery: () => `<figure class="block" data-media="0">${label('Bộ ảnh')}<div class="em-pair"><div class="blk-img is-empty">${icon('image', 22)}</div><div class="blk-img is-empty">${icon('image', 22)}</div></div><figcaption ${ce} data-placeholder="Chú thích bộ ảnh"></figcaption></figure>`,
    quote: (t = '') => `<blockquote class="block blk-quote" ${ce} data-placeholder="Trích dẫn">${t}</blockquote>`,
    list: () => `<ul class="block blk-list" ${ce}><li></li></ul>`,
    youtube: () => `<figure class="block" data-media="0">${label('Video YouTube')}<div class="blk-img is-empty">${icon('video', 26)}<span>Dán link YouTube vào đây</span></div></figure>`,
    table: () => `<div class="block" data-media="1">${label('Bảng')}<table class="blk-table"><tbody><tr><td ${ce}>Cột 1</td><td ${ce}>Cột 2</td></tr><tr><td ${ce}></td><td ${ce}></td></tr></tbody></table></div>`,
    hr: () => '<hr class="block blk-hr">',
    chapter: (n, t = '') => `<div class="block em-chapter">${label('Mở chương')}<span class="num">${String(n).padStart(2, '0')}</span><h2 ${ce} data-placeholder="Tiêu đề chương">${t}</h2></div>`,
    pull: (t = '', cite = '') => `<blockquote class="block em-quote">${label('Trích dẫn nổi bật')}<p style="margin:0" ${ce} data-placeholder="Câu trích dẫn đắt nhất của bài">${t}</p><cite ${ce} data-placeholder="Tên nhân vật hoặc nguồn">${cite}</cite></blockquote>`,
    wide: (cap = '', filled = false) => `<figure class="block em-wide" data-media="${filled ? 1 : 0}">${label('Ảnh rộng')}<div class="blk-img${filled ? '' : ' is-empty'}">${icon('image', 26)}</div><figcaption ${ce} data-placeholder="Chú thích ảnh. Ảnh: tác giả">${cap}</figcaption></figure>`,
    pair: (filled = false) => `<figure class="block" data-media="${filled ? 1 : 0}">${label('Cặp ảnh')}<div class="em-pair"><div class="blk-img${filled ? '' : ' is-empty'}">${icon('image', 22)}</div><div class="blk-img${filled ? '' : ' is-empty'}">${icon('image', 22)}</div></div><figcaption ${ce} data-placeholder="Chú thích từng ảnh"></figcaption></figure>`,
    full: (cap = '') => `<figure class="block em-full" data-media="0">${label('Ảnh tràn màn hình')}<div class="blk-img is-empty">${icon('image', 26)}</div><figcaption ${ce} data-placeholder="Chú thích ảnh">${cap}</figcaption></figure>`,
  };

  /* Allowed blocks per type (planned allowed_block_types_all). E-magazine adds the 5 patterns. */
  const INSERTER = {
    common: [
      ['p', 'para', 'Đoạn văn', 'Chữ thường'],
      ['h2', 'heading', 'Tiêu đề phụ', 'Chia ý trong bài'],
      ['image', 'image', 'Ảnh', 'Một ảnh kèm chú thích'],
      ['gallery', 'gallery', 'Bộ ảnh', 'Nhiều ảnh, cuộn ngang'],
      ['quote', 'quote', 'Trích dẫn', 'Lời nhân vật'],
      ['list', 'list', 'Danh sách', 'Gạch đầu dòng'],
      ['youtube', 'video', 'Video YouTube', 'Nhúng trong bài'],
      ['table', 'table', 'Bảng', 'Số liệu đơn giản'],
      ['hr', 'minus', 'Phân cách', 'Ngắt đoạn'],
    ],
    emagazine: [
      ['chapter', 'chapter', 'Mở chương', 'Số chương + tiêu đề'],
      ['pull', 'quote', 'Trích dẫn nổi bật', 'Chữ lớn, gạch son'],
      ['wide', 'wide', 'Ảnh rộng', 'Rộng hơn cột chữ'],
      ['pair', 'gallery', 'Cặp ảnh', 'Hai ảnh cạnh nhau'],
      ['full', 'full', 'Ảnh tràn màn hình', 'Ảnh hết chiều ngang'],
    ],
  };

  const sampleBlocks = (post) => {
    if (!post) return BLOCKS.p();
    if (post.emptyBody) return BLOCKS.p();
    if (post.type === 'emagazine') {
      return [
        BLOCKS.p('Giữa đồng bằng Bắc Bộ, ngôi cổ tự hơn bốn thế kỷ vẫn lặng lẽ giữ nhịp chuông chiều. Mùa sen cuối, hồ trước tam quan chỉ còn vài búp muộn.'),
        BLOCKS.chapter(1, 'Dấu xưa trên đá'),
        BLOCKS.p('Những phiến đá xanh ở cầu Ân Tín được chạm khắc tinh xảo, kể lại tích truyện bằng ngôn ngữ của người thợ xưa.'),
        BLOCKS.pull('Mỗi phiến đá ở đây là một trang kinh không lời.', 'Thượng tọa trụ trì'),
        BLOCKS.wide('Toàn cảnh chùa nhìn từ hồ sen. Ảnh: Khánh Linh', true),
        BLOCKS.chapter(2, 'Mùa sen cuối'),
        BLOCKS.pair(true),
        BLOCKS.p('Khi những búp sen cuối cùng khép lại, người làng lại chuẩn bị cho mùa lễ hội đầu năm.'),
      ].join('');
    }
    if (post.type === 'vnb') {
      return [BLOCKS.p('The Mekong Delta is home to one of the most diverse Buddhist landscapes in Vietnam.'), BLOCKS.image('Ghosh Pagoda at dusk. Photo: Gia Huy', true), BLOCKS.p('Khmer Theravada temples stand alongside Mahayana pagodas built by Kinh and Hoa communities.')].join('');
    }
    if (post.type === 'video') {
      return [BLOCKS.p('Từ 4 giờ sáng, thiền viện đã sáng đèn. Video ghi lại một ngày của các thiền sinh trẻ.'), BLOCKS.p('Video chính được lấy từ ô “Link YouTube” trong tab Thông tin. Có thể chèn thêm video phụ bằng khối Video YouTube.')].join('');
    }
    return [
      BLOCKS.p('Sáng nay, đông đảo chư tôn đức Tăng Ni và Phật tử đã về dự buổi lễ trong không khí trang nghiêm, ấm áp.'),
      BLOCKS.p('Phát biểu tại buổi lễ, đại diện Ban Tổ chức cho biết chương trình năm nay chú trọng sự tham gia của người trẻ, với nhiều hoạt động thiện nguyện gắn với địa phương.'),
      BLOCKS.image('Quang cảnh buổi lễ. Ảnh: Minh Anh', true),
      BLOCKS.h2('Lan tỏa tinh thần từ bi'),
      BLOCKS.p('Sau phần nghi lễ, các đoàn sinh viên tình nguyện trao 200 suất quà cho bà con có hoàn cảnh khó khăn trong vùng.'),
    ].join('');
  };

  const threadFor = (post) => {
    if (!post) return [];
    const t = [];
    if (['pending', 'ready', 'future', 'publish', 'returned', 'unpublished'].includes(post.status)) {
      t.push({ who: post.author, kind: 'event', text: `Gửi duyệt${post.assignee ? ' cho ' + person(post.assignee).name : ''}`, time: '09:12 · 27/11' });
    }
    if (post.status === 'returned') {
      t.push({ who: post.returnedBy, kind: 'return', text: 'Trả bài: ' + post.note, time: '14:05 · 27/11' });
      t.push({ who: post.author, kind: 'msg', text: 'Em đã nhận, chiều nay em bổ sung nguồn ảnh ạ.', time: '14:20 · 27/11' });
    }
    if (post.id === 105) t.push({ who: 'ha', kind: 'msg', text: 'Linh ơi, chương 2 cần thêm chú thích cho cặp ảnh nhé. Chị đọc tiếp phần còn lại.', time: '15:40 · 28/11' });
    if (['ready', 'future', 'publish'].includes(post.status)) t.push({ who: post.approvedBy || 'ha', kind: 'event', text: 'Duyệt bài → Chờ xuất bản', time: '15:30 · 28/11' });
    if (post.status === 'future') t.push({ who: 'bao', kind: 'event', text: `Hẹn giờ xuất bản lúc ${post.when}`, time: '17:10 · 28/11' });
    if (post.status === 'publish') t.push({ who: 'bao', kind: 'event', text: 'Xuất bản', time: post.updated });
    if (post.status === 'unpublished') t.push({ who: post.returnedBy, kind: 'return', text: 'Gỡ bài: ' + post.note, time: post.updated });
    return t;
  };

  PGDS.buildEditor = (params) => {
    const post = params.id ? PGDS.POSTS.find((p) => String(p.id) === String(params.id)) : null;
    const type = post ? post.type : (PGDS.TYPES[params.type] ? params.type : 'article');
    return {
      post,
      id: post ? post.id : null,
      status: post ? post.status : 'draft',
      type,
      savedAt: post ? post.updated : null,
      author: post ? post.author : PGDS.me(),
      panelTab: 'info',
      thread: threadFor(post),
      f: {
        sapo: post ? post.sapo : '',
        cat: post ? post.cat : '',
        assignee: post && post.assignee ? post.assignee : '',
        source: type === 'emagazine' && post ? 'Ảnh: Đỗ Khánh Linh' : '',
        byline: '',
        youtube: type === 'video' && post ? 'https://www.youtube.com/watch?v=Q7nX2Vb1kTo' : '',
        cover: Boolean(post && !post.emptyBody),
        coverCaption: post && type === 'emagazine' ? 'Tam quan chùa Bút Tháp. Ảnh: Khánh Linh' : '',
        topics: post && post.type === 'article' ? ['Hoạt động Phật sự'] : [],
        feature: post && post.feature ? true : false,
        featureRank: post && post.feature ? post.feature : 0,
        popular: post && post.popular ? true : false,
        popularRank: post && post.popular ? post.popular : 0,
        photo: Boolean(post && post.photo),
        seoTitle: '',
        seoDesc: '',
        noindex: false,
        whenOn: Boolean(post && post.when && ['pending', 'ready', 'future'].includes(post.status)),
        when: post && post.when ? post.when : '',
      },
      body: sampleBlocks(post),
      title: post ? post.title : '',
    };
  };

  const ed = () => state.ed;
  PGDS.canEdit = () => {
    const s = ed().status;
    if (s === 'trash') return false;
    if (state.role === 'pv') return ['draft', 'returned'].includes(s) && ed().author === PGDS.me();
    return true;
  };

  /* ---------- Readiness: the same rules as pgds_pending_submission_errors() ---------- */
  PGDS.readiness = () => {
    const e = ed();
    const titleEl = $('#ed-title');
    const title = titleEl ? titleEl.textContent.trim() : e.title;
    const blocks = $$('#ed-blocks .block');
    const hasBody = blocks.some((b) => b.dataset.media === '1' || (b.matches('p, h2, blockquote, ul') && b.textContent.trim().length > 0));
    const items = [
      { k: 'title', label: 'Tít', ok: Boolean(title), req: true },
      { k: 'sapo', label: 'Sa-pô', ok: Boolean(e.f.sapo.trim()), req: true },
      { k: 'body', label: 'Nội dung bài', ok: hasBody, req: true },
      { k: 'cat', label: e.type === 'article' ? 'Chuyên mục' : `Chuyên mục (tự gán: ${PGDS.TYPES[e.type].fixedCat})`, ok: e.type !== 'article' || Boolean(e.f.cat), req: true },
    ];
    if (e.type === 'video') items.push({ k: 'yt', label: 'Link YouTube', ok: /^(https?:\/\/)?(www\.)?(youtube\.com\/watch\?v=|youtu\.be\/)[\w-]{11}/.test(e.f.youtube.trim()) || /^[\w-]{11}$/.test(e.f.youtube.trim()), req: 'approve' });
    items.push({ k: 'cover', label: e.type === 'emagazine' ? 'Ảnh bìa' : 'Ảnh đại diện', ok: e.f.cover, req: false });
    if (e.type === 'emagazine') {
      items.push({ k: 'caption', label: 'Chú thích ảnh bìa', ok: Boolean(e.f.coverCaption.trim()), req: false });
      items.push({ k: 'byline', label: 'Tác giả hiển thị', ok: Boolean(e.f.byline.trim()), req: false });
      items.push({ k: 'credit', label: 'Nguồn / ghi công ảnh', ok: Boolean(e.f.source.trim()), req: false });
      items.push({ k: 'chapter', label: 'Ít nhất một chương', ok: Boolean($('#ed-blocks .em-chapter')), req: false });
    }
    return items;
  };
  const isRequired = (item, level) => item.req === true || (item.req === 'approve' && level !== 'review');
  PGDS.missing = (level) => PGDS.readiness().filter((i) => isRequired(i, level) && !i.ok);

  const readinessHTML = () => {
    const level = state.role === 'pv' ? 'review' : state.role === 'btv' ? 'approve' : 'publish';
    const verb = { review: 'gửi duyệt', approve: 'duyệt', publish: 'xuất bản' }[level];
    const items = PGDS.readiness();
    const req = items.filter((i) => isRequired(i, level));
    const done = req.filter((i) => i.ok).length;
    const ok = done === req.length;
    return `<div class="ready-card${ok ? ' is-ok' : ''}" id="readiness">
      <div class="ready-head"><strong>${ok ? 'Đủ điều kiện ' + verb : `Còn thiếu ${req.length - done} mục để ${verb}`}</strong><span>${done}/${req.length}</span></div>
      <div class="progress" aria-hidden="true">${req.map((i) => `<i class="${i.ok ? 'on' : ''}"></i>`).join('')}</div>
      <ul class="checks">${items.map((i) => {
        const required = isRequired(i, level);
        const cls = i.ok ? 'ok' : required ? 'miss' : 'opt';
        const note = required ? '' : i.req === 'approve' ? ' <em>bắt buộc khi duyệt</em>' : ' <em>nên có</em>';
        return `<li class="${cls}">${i.ok ? icon('check', 14) : '<span class="o"></span>'}${esc(i.label)}${note}</li>`;
      }).join('')}</ul></div>`;
  };
  PGDS.refreshReadiness = () => {
    const box = $('#readiness');
    if (box) box.outerHTML = readinessHTML();
  };

  /* ---------- Header ---------- */
  const actionButtons = () => PGDS.MATRIX[state.role][ed().status].map((key) => {
    const a = PGDS.ACTIONS[key];
    let text = a.label;
    if (key === 'save' && ed().status === 'draft' && !ed().id) text = 'Lưu nháp';
    if (key === 'publish' && ed().f.whenOn && ['pending', 'ready'].includes(ed().status)) text = 'Lên lịch ' + ed().f.when;
    return `<button class="btn${a.kind ? ' btn-' + a.kind : ''}" data-act="do" data-k="${key}">${a.icon ? icon(a.icon, 16) : ''}${esc(text)}</button>`;
  }).join('');

  PGDS.renderEdHead = () => {
    const e = ed();
    const saved = e.id ? `Đã lưu ${e.savedAt}` : 'Chưa lưu. Bài chỉ được tạo khi bạn bấm Lưu.';
    const author = person(e.author);
    $('#ed-head').innerHTML = `
      <button class="icon-btn menu-btn" data-act="nav-open" aria-label="Mở menu" aria-expanded="false" aria-controls="sidebar">${icon('menu')}</button>
      <a class="btn btn-ghost btn-sm" href="#/bai-viet" aria-label="Về danh sách bài">${icon('back', 16)} Bài viết</a>
      <div class="ed-crumb"><span class="tag">${PGDS.TYPES[e.type].label}</span>${PGDS.ladder(e.status, true)}<b>${esc(PGDS.STATUS[e.status].label)}</b><span class="ed-saved" title="${esc(saved)}">${esc(saved)} · ${esc(author.name)}</span></div>
      <div class="ed-tools">${PGDS.mockRole()}
      <label class="mock"><span>Trạng thái (mockup)</span> <select data-act-change="demo-status" aria-label="Đổi trạng thái để xem nút">${Object.keys(PGDS.STATUS).map((s) => `<option value="${s}"${s === e.status ? ' selected' : ''}>${PGDS.STATUS[s].label}</option>`).join('')}</select></label><span class="mock mock-note">Bản thật: màn hình soạn gốc của WordPress (Gutenberg, meta box PGDS, nút Gửi duyệt/Xuất bản gốc)</span></div>
      <div class="ed-actions">${actionButtons()}</div>`;

    const banner = $('#ed-banner');
    const lastReturn = [...e.thread].reverse().find((t) => t.kind === 'return');
    let html = '';
    if (state.role === 'pv' && e.author !== PGDS.me()) {
      html = `<div class="banner banner-neutral">${icon('lock')}<div><b>Phóng viên chỉ xem được bài của mình.</b> Trong sản phẩm, trang này trả lỗi 403. Mockup vẫn hiện bài để tiện so sánh các vai trò.</div></div>`;
    } else if (e.status === 'returned' && lastReturn) {
      html = `<div class="banner banner-danger">${icon('message')}<div><b>${esc(person(lastReturn.who).name)} đã trả bài</b> lúc ${esc(lastReturn.time)}: “${esc(lastReturn.text.replace(/^Trả bài: /, ''))}” Sửa xong, bấm <b>Gửi duyệt</b>.</div></div>`;
    } else if (e.status === 'unpublished' && lastReturn) {
      html = `<div class="banner banner-neutral">${icon('lock')}<div><b>Bài đã bị gỡ khỏi trang.</b> Lý do: ${esc(lastReturn.text.replace(/^Gỡ bài: /, ''))}</div></div>`;
    } else if (['pending', 'ready'].includes(e.status) && e.f.whenOn && state.role !== 'pv') {
      html = `<div class="banner banner-violet">${icon('clock')}<div>Giờ đăng đề xuất: <b>${esc(e.f.when)}</b>. ${state.role === 'qtv' ? 'Bấm “Lên lịch” để bài tự xuất bản lúc đó.' : 'QTV sẽ lên lịch khi xuất bản.'}</div></div>`;
    } else if (e.status === 'future') {
      html = `<div class="banner banner-violet">${icon('clock')}<div>Bài sẽ tự xuất bản lúc <b>${esc((e.post && e.post.when) || e.when || 'đã hẹn')}</b>.</div></div>`;
    } else if (!PGDS.canEdit() && PGDS.READONLY_NOTE[e.status]) {
      html = `<div class="banner banner-info">${icon('lock')}<div>${esc(PGDS.READONLY_NOTE[e.status])}</div></div>`;
    } else if (state.role !== 'pv' && e.status === 'publish') {
      html = `<div class="banner banner-info">${icon('globe')}<div>Bạn đang sửa bài <b>đang hiển thị trên trang</b>. Bấm “Cập nhật bài” để thay đổi có hiệu lực ngay.</div></div>`;
    }
    banner.innerHTML = html;
  };

  /* ---------- Panel ---------- */
  const dis = () => (PGDS.canEdit() ? '' : ' disabled');
  const field = (id, labelText, control, opts = {}) => `<div class="field" id="fld-${id}"><label class="label" for="${id}"><span>${labelText}${opts.req ? ' <span class="req">*</span>' : ''}</span>${opts.counter || ''}</label>${control}${opts.help ? `<p class="help">${opts.help}</p>` : ''}</div>`;
  const words = (text) => (text.trim() ? text.trim().split(/\s+/).length : 0);

  const infoPanel = () => {
    const e = ed();
    const f = e.f;
    const typeSeg = Object.entries(PGDS.TYPES).map(([k, t]) => `<button data-act="set-type" data-v="${k}" aria-pressed="${e.type === k}"${dis()}>${icon(t.icon, 16)}${t.label}</button>`).join('');
    const catControl = e.type === 'article'
      ? `<select class="select" id="f-cat" data-f="cat"${dis()}><option value="">Chọn chuyên mục…</option>${PGDS.CATS.map((c) => `<option value="${c.slug}"${f.cat === c.slug ? ' selected' : ''}>${c.parent ? '\u00a0\u00a0' + esc(c.parent) + ' › ' : ''}${esc(c.label)}</option>`).join('')}</select>`
      : `<div class="fixed-cat">${icon('lock', 14)} Tự gán: ${esc(PGDS.TYPES[e.type].fixedCat)}</div>`;
    const showWhen = state.role !== 'pv' && ['pending', 'ready', 'future'].includes(e.status);
    const whenVal = (() => { const m = /(\d\d):(\d\d) · (\d\d)\/(\d\d)/.exec(f.when || ''); return m ? `2026-${m[4]}-${m[3]}T${m[1]}:${m[2]}` : '2026-11-30T06:00'; })();
    const when = showWhen ? `<div class="section"><h3 class="section-title">Thời gian xuất bản</h3>
      <div class="when-opts" role="radiogroup" aria-label="Thời gian xuất bản">
        <label><input type="radio" name="when-mode" value="now" data-act-change="when-mode"${f.whenOn ? '' : ' checked'}${dis()}> Ngay khi QTV xuất bản</label>
        <label><input type="radio" name="when-mode" value="at" data-act-change="when-mode"${f.whenOn ? ' checked' : ''}${dis()}> Hẹn giờ</label>
      </div>
      ${f.whenOn ? `<label class="sr-only" for="f-when">Thời điểm xuất bản</label><input class="input" type="datetime-local" id="f-when" data-act-change="when-at" value="${whenVal}"${dis()}>` : ''}
      <p class="help">BTV đề xuất giờ đăng khi duyệt. Bài chỉ lên lịch khi QTV bấm “Lên lịch” (bản thật: nút hẹn giờ gốc của WordPress, ngày đề xuất được điền sẵn).</p></div>` : '';
    const sapoWords = words(f.sapo);
    const cover = f.cover
      ? `<div class="cover" role="img" aria-label="Ảnh đại diện đã chọn"><button class="btn btn-sm" data-act="cover-remove"${dis()}>Đổi ảnh</button></div>`
      : `<button class="drop" data-act="cover-add"${dis()}>${icon('upload', 20)}<br>Chọn từ thư viện hoặc tải ảnh lên<br><small>Tối đa 2 MB, tốt nhất dưới 500 KB. Ảnh tự chuyển sang WebP.</small></button>`;
    const coverCaption = e.type === 'emagazine'
      ? field('f-cap', 'Chú thích ảnh bìa', `<input class="input" id="f-cap" data-f="coverCaption" value="${esc(f.coverCaption)}"${dis()}>`)
      : '';
    const video = e.type === 'video'
      ? `<div class="section"><h3 class="section-title">Video</h3>${field('f-yt', 'Link YouTube', `<input class="input" id="f-yt" data-f="youtube" placeholder="https://youtu.be/…" value="${esc(f.youtube)}"${dis()}>`, { req: true, help: 'Mỗi bài một video chính. Tiêu đề, thời lượng và ảnh poster được đồng bộ tự động sau khi xuất bản.' })}
         <p class="help">Trạng thái: ${f.youtube ? 'Đang chờ đồng bộ' : 'Chưa gắn video'}</p></div>`
      : '';
    const showAssignee = ['draft', 'returned'].includes(e.status) && state.role === 'pv';
    const assignee = showAssignee ? `<div class="section"><h3 class="section-title">Gửi cho</h3>${field('f-to', 'Biên tập viên nhận bài', `<select class="select" id="f-to" data-f="assignee"${dis()}>${PGDS.EDITORS.map((x) => `<option value="${x.id}"${f.assignee === x.id ? ' selected' : ''}>${esc(x.name)}</option>`).join('')}</select>`, { help: 'Người nhận thấy bài ở bộ lọc “Gửi cho tôi”. Để mặc định thì BTV nào trực cũng nhận.' })}</div>` : '';
    const trash = (PGDS.canEdit() && ['draft', 'returned'].includes(e.status) && e.id) ? '<div class="trash-zone"><button class="btn-link" data-act="trash">Bỏ bài này vào thùng rác</button></div>' : '';
    return `
      <div class="section">${readinessHTML()}</div>
      ${when}
      <div class="section"><h3 class="section-title">Phân loại</h3>
        <div class="field"><span class="label">Loại bài <span class="req">*</span></span><div class="seg" role="group" aria-label="Loại bài">${typeSeg}</div></div>
        <div class="field" id="fld-f-cat"><label class="label" for="f-cat">Chuyên mục <span class="req">*</span></label>${catControl}</div>
        ${field('f-topic', 'Chủ đề', `<div class="tags">${f.topics.map((t) => `<span class="tag">${esc(t)}</span>`).join('')}<input id="f-topic" placeholder="Thêm chủ đề…"${dis()}></div>`, { help: 'Gom bài cùng sự kiện. Gõ rồi Enter.' })}
      </div>
      <div class="section"><h3 class="section-title">Sa-pô và ảnh</h3>
        ${field('f-sapo', 'Sa-pô', `<textarea class="textarea" id="f-sapo" data-f="sapo"${dis()}>${esc(f.sapo)}</textarea>`, { req: true, counter: `<span class="counter${sapoWords > 60 ? ' is-over' : ''}" id="sapo-count">${sapoWords}/60 từ</span>`, help: 'Hiện ở trang chủ và đầu bài. Khoảng 2 câu.' })}
        <div class="field"><span class="label">${e.type === 'emagazine' ? 'Ảnh bìa' : 'Ảnh đại diện'}</span>${cover}</div>
        ${coverCaption}
      </div>
      ${video}
      <div class="section"><h3 class="section-title">Ghi công</h3>
        ${field('f-byline', 'Tác giả hiển thị', `<input class="input" id="f-byline" data-f="byline" placeholder="${esc(person(e.author).name)}" value="${esc(f.byline)}"${dis()}>`, { help: 'Chỉ nhập khi tên cần hiện khác tên tài khoản, ví dụ bút danh.' })}
        ${field('f-source', e.type === 'emagazine' ? 'Nguồn / ghi công ảnh' : 'Nguồn tin', `<input class="input" id="f-source" data-f="source" value="${esc(f.source)}"${dis()}>`, { help: e.type === 'emagazine' ? 'Ghi công ảnh chung; ảnh nào khác người chụp thì ghi trong chú thích ảnh đó.' : 'Ghi tên đơn vị nếu dùng nội dung của nơi khác.' })}
      </div>
      ${assignee}${trash}`;
  };

  const slotTitle = (id) => {
    const p = PGDS.POSTS.find((x) => x.id === id);
    return p ? p.title : '';
  };
  const rankGrid = (kind) => {
    const e = ed();
    const slots = kind === 'feature' ? PGDS.FEATURE_SLOTS : PGDS.POPULAR_SLOTS;
    const on = e.f[kind];
    const cur = e.f[kind + 'Rank'];
    const buttons = [1, 2, 3, 4].map((n) => {
      const owner = slots[n];
      const mine = owner === e.id;
      return `<button data-act="rank" data-kind="${kind}" data-n="${n}" aria-pressed="${cur === n}" aria-label="Vị trí ${n}${n === 1 ? ', tin chính' : ''}"${on && PGDS.canEdit() ? '' : ' disabled'}><span class="mag mag-${n}" aria-hidden="true"></span>${n}<small>${mine ? 'Bài này' : owner ? 'Đang có bài' : 'Trống'}</small></button>`;
    }).join('');
    const owner = slots[cur];
    const hint = on && cur && owner && owner !== e.id
      ? `<div class="hint">Vị trí ${cur} đang là “${esc(slotTitle(owner))}”. Khi bài này xuất bản, bài kia sẽ rời vị trí.</div>` : '';
    return `<div class="rank" role="group" aria-label="Vị trí">${buttons}</div>${hint}`;
  };
  const toggle = (key, title, desc) => `<div class="toggle"><div><b>${title}</b><small>${desc}</small></div><label class="switch"><span class="sr-only">${title}</span><input type="checkbox" data-f="${key}"${ed().f[key] ? ' checked' : ''}${dis()}><span></span></label></div>`;

  const homePanel = () => `
    <div class="section"><h3 class="section-title">Tin nổi bật</h3>${toggle('feature', 'Đưa vào khối Tin nổi bật', 'Vị trí 1 là tin chính, 2–4 là tin phụ.')}${rankGrid('feature')}</div>
    <div class="section"><h3 class="section-title">Đọc nhiều</h3>${toggle('popular', 'Đưa vào khối Đọc nhiều', 'Cột bên phải trang chủ.')}${rankGrid('popular')}</div>
    <div class="section"><h3 class="section-title">Tin ảnh</h3>${toggle('photo', 'Đưa vào khối Tin ảnh', 'Cần ảnh đại diện đẹp, ngang.')}</div>
    <p class="help">Chỉ BTV và QTV thấy tab này. Bài chưa xuất bản giữ vị trí đã chọn và chỉ chiếm chỗ khi xuất bản.</p>`;

  const seoPanel = () => {
    const e = ed();
    const title = $('#ed-title') ? $('#ed-title').textContent.trim() : e.title;
    const seoTitle = (e.f.seoTitle || title || 'Tít bài viết') + ' – Phật giáo và Đời sống';
    const seoDesc = e.f.seoDesc || e.f.sapo || 'Mô tả sẽ lấy từ sa-pô.';
    const tLen = seoTitle.length;
    const dLen = seoDesc.length;
    const t = (e.f.seoTitle ? 'T' : 'TG') + ':' + (tLen > 70 ? 'b' : tLen > 60 ? 'w' : 'g');
    const d = (e.f.seoDesc ? 'D' : 'DG') + ':' + (dLen > 160 ? 'w' : dLen < 50 ? 'w' : 'g');
    const code = `${t} ${d} I:${e.f.noindex ? 'b' : 'g'} F:g A:g R:g`;
    const slug = (title || 'bai-viet').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 48);
    return `
      <div class="section"><h3 class="section-title">The SEO Framework</h3>
        <div style="display:flex;justify-content:space-between;align-items:center">${PGDS.seoBar(code)}<span class="help" style="margin:0">Giống cột SEO hiện có</span></div>
        <div class="seo-legend"><b>T / D</b><span>Tiêu đề / mô tả. Có G là tự tạo từ tít và sa-pô.</span><b>I F A R</b><span>Lập chỉ mục, theo liên kết, lưu trữ, chuyển hướng.</span></div></div>
      <div class="section"><h3 class="section-title">Xem trước trên Google</h3>
        <div class="serp"><div class="serp-url">vihn.id.vn › ${esc(slug)}</div><div class="serp-title">${esc(seoTitle)}</div><div class="serp-desc">${esc(seoDesc.slice(0, 160))}${dLen > 160 ? '…' : ''}</div></div></div>
      <div class="section">
        ${field('f-seot', 'Tiêu đề SEO', `<input class="input" id="f-seot" data-f="seoTitle" placeholder="Để trống: dùng tít bài" value="${esc(e.f.seoTitle)}"${dis()}>`, { counter: `<span class="counter${tLen > 60 ? ' is-over' : ''}">${tLen}/60</span>` })}
        ${field('f-seod', 'Mô tả SEO', `<textarea class="textarea" id="f-seod" data-f="seoDesc" placeholder="Để trống: dùng sa-pô"${dis()}>${esc(e.f.seoDesc)}</textarea>`, { counter: `<span class="counter${dLen > 160 ? ' is-over' : ''}">${dLen}/160</span>` })}
        ${state.role === 'qtv' ? toggle('noindex', 'Không cho Google lập chỉ mục', 'Chỉ QTV. Dùng cho bài nội bộ hoặc bài thử.') : ''}
      </div>
      <p class="help">Lưu vào meta của The SEO Framework, nên dữ liệu SEO hiện có giữ nguyên. Mạng xã hội dùng ảnh đại diện.</p>`;
  };

  const talkPanel = () => {
    const items = ed().thread.map((m) => {
      const who = person(m.who);
      const cls = m.kind === 'event' ? ' is-event' : m.kind === 'return' ? ' is-return' : '';
      return `<li class="msg${cls}"><span class="avatar">${who.short}</span><div class="msg-body"><div class="msg-head"><b>${esc(who.name)}</b> · ${PGDS.ROLES[who.role] ? PGDS.ROLES[who.role].label : ''} · ${esc(m.time)}</div><div class="bubble">${esc(m.text)}</div></div></li>`;
    }).join('');
    return `<p class="help" style="margin:0 0 12px">Trao đổi nội bộ của tòa soạn. Bản thật dùng Notes của WordPress: ghi chú gắn vào từng khối, trả lời và đánh dấu đã xử lý. Độc giả không bao giờ thấy.</p>
      <ul class="thread">${items || '<li class="muted">Chưa có trao đổi. Lịch sử thao tác cũng hiện ở đây.</li>'}</ul>
      <div class="composer"><label class="sr-only" for="msg-text">Nội dung ghi chú</label><textarea class="textarea" id="msg-text" placeholder="Nhắn cho tác giả hoặc biên tập viên…"></textarea>
        <div class="row-actions"><span class="help" style="margin:0">Người trong bài sẽ thấy trong mục Thông báo.</span><button class="btn btn-primary btn-sm" data-act="send-msg">${icon('send', 14)} Gửi</button></div></div>`;
  };

  PGDS.renderPanel = () => {
    const e = ed();
    const tabs = [['info', 'Thông tin'], ...(state.role !== 'pv' ? [['home', 'Trang chủ']] : []), ['seo', 'SEO'], ['talk', 'Trao đổi']];
    if (!tabs.some((t) => t[0] === e.panelTab)) e.panelTab = 'info';
    const notes = e.thread.filter((t) => t.kind !== 'event').length;
    const body = { info: infoPanel, home: homePanel, seo: seoPanel, talk: talkPanel }[e.panelTab]();
    $('#panel').innerHTML = `<div class="ptabs" role="tablist">${tabs.map(([k, l]) => `<button class="ptab" role="tab" data-act="ptab" data-v="${k}" aria-selected="${e.panelTab === k}">${l}${k === 'talk' && notes ? `<span class="count">${notes}</span>` : ''}</button>`).join('')}</div><div class="pbody">${body}</div>`;
  };

  PGDS.applyReadOnly = () => {
    const ro = !PGDS.canEdit();
    $('#canvas').classList.toggle('is-readonly', ro);
    $$('#canvas [contenteditable]').forEach((el) => el.setAttribute('contenteditable', ro ? 'false' : 'true'));
  };

  PGDS.renderEditorShell = () => {
    const e = ed();
    $('#main').innerHTML = `<div class="editor">
      <header class="ed-head" id="ed-head"></header>
      <div class="ed-body">
        <div class="canvas-wrap"><div class="canvas" id="canvas">
          <div id="ed-banner"></div>
          <h1 class="ed-title" id="ed-title" contenteditable="true" data-placeholder="${e.type === 'vnb' ? 'Article headline' : 'Nhập tít bài viết'}">${esc(e.title)}</h1>
          <div id="ed-blocks">${e.body}</div>
          <div class="inserter"><button class="inserter-btn" data-act="ins-open" aria-expanded="false">${icon('plus')} Thêm khối: ảnh, video, trích dẫn${e.type === 'emagazine' ? ', mẫu E-magazine' : ''}…</button><div class="ins-pop" id="ins-pop" hidden></div></div>
        </div></div>
        <aside class="panel" id="panel" aria-label="Thiết lập bài"></aside>
      </div></div>`;
  };

  PGDS.refreshEditor = () => {
    PGDS.renderEdHead();
    PGDS.renderPanel();
    PGDS.applyReadOnly();
  };

  /* ---------- Inserter ---------- */
  PGDS.openInserter = () => {
    const pop = $('#ins-pop');
    const item = ([k, g, l, d]) => `<button class="ins-item" data-act="insert" data-block="${k}" data-name="${esc(l.toLowerCase())}">${icon(g, 20)}<b>${l}</b><small>${d}</small></button>`;
    const em = ed().type === 'emagazine';
    pop.innerHTML = `<input type="search" id="ins-search" placeholder="Tìm khối…" aria-label="Tìm khối">
      ${em ? `<div class="ins-group">Mẫu E-magazine</div><div class="ins-grid">${INSERTER.emagazine.map(item).join('')}</div>` : ''}
      <div class="ins-group">Khối thường dùng</div><div class="ins-grid">${INSERTER.common.map(item).join('')}</div>
      <p class="ins-note">Chỉ hiện các khối tòa soạn cho phép${em ? '' : '. Mẫu E-magazine chỉ có khi Loại bài là E-magazine'}. Không có màu chữ, cỡ chữ tự do hay HTML thô.</p>`;
    pop.hidden = false;
    $('[data-act="ins-open"]').setAttribute('aria-expanded', 'true');
    $('#ins-search').focus();
  };
  PGDS.closeInserter = () => {
    const pop = $('#ins-pop');
    if (pop) pop.hidden = true;
    const b = $('[data-act="ins-open"]');
    if (b) b.setAttribute('aria-expanded', 'false');
  };
  PGDS.insertBlock = (key) => {
    const n = $$('#ed-blocks .em-chapter').length + 1;
    const html = key === 'chapter' ? BLOCKS.chapter(n) : BLOCKS[key]();
    $('#ed-blocks').insertAdjacentHTML('beforeend', html);
    PGDS.closeInserter();
    const added = $('#ed-blocks').lastElementChild;
    const target = added.matches('[contenteditable]') ? added : added.querySelector('[contenteditable]');
    if (target) target.focus();
    added.scrollIntoView({ block: 'center', behavior: 'smooth' });
    PGDS.refreshReadiness();
  };

  /* ---------- Actions ---------- */
  const syncPost = (status, note) => {
    const e = ed();
    e.status = status;
    e.savedAt = PGDS.now();
    if (!e.post) return;
    e.post.status = status;
    e.post.updated = e.savedAt;
    e.post.title = $('#ed-title').textContent.trim() || e.post.title;
    e.post.sapo = e.f.sapo;
    e.post.cat = e.f.cat;
    e.post.type = e.type;
    e.post.assignee = e.f.assignee;
    e.post.when = e.f.whenOn ? e.f.when : (status === 'future' ? e.post.when : '');
    if (note) { e.post.note = note; e.post.returnedBy = PGDS.me(); }
    if (status === 'ready') e.post.approvedBy = PGDS.me();
  };
  const ensureSaved = () => {
    const e = ed();
    if (e.id) return;
    const id = Math.max(...PGDS.POSTS.map((p) => p.id)) + 1;
    const post = { id, title: $('#ed-title').textContent.trim() || '(Chưa có tít)', sapo: e.f.sapo, type: e.type, cat: e.f.cat, author: e.author, status: e.status, updated: PGDS.now() };
    PGDS.POSTS.unshift(post);
    e.post = post;
    e.id = id;
    state.edKey = 'id:' + id;
    history.replaceState(null, '', '#/soan-bai?id=' + id);
  };
  const log = (text, kind = 'event') => ed().thread.push({ who: PGDS.me(), kind, text, time: PGDS.now() });

  const finish = (key, to, note, extra) => {
    const wasNew = !ed().id;
    ensureSaved();
    const a = PGDS.ACTIONS[key];
    if (to) syncPost(to, note); else syncPost(ed().status);
    if (key !== 'save') log(note ? `${a.label.replace('…', '')}: ${note}` : a.label.replace('…', '') + (extra || ''), note ? 'return' : 'event');
    let msg = PGDS.DONE_MESSAGES[key];
    if (key === 'submit') msg += ' ' + (ed().f.assignee ? person(ed().f.assignee).name + ' sẽ nhận bài.' : 'Ban biên tập sẽ nhận bài.');
    if (wasNew) msg = (key === 'save' ? 'Đã lưu nháp.' : msg) + ' Bài được tạo từ lúc này, không phải lúc mở trang.';
    PGDS.refreshEditor();
    PGDS.$('#sidebar').innerHTML = PGDS.renderSidebar('soan-bai');
    PGDS.toast(msg + (extra || ''));
  };

  PGDS.runAction = (key) => {
    const a = PGDS.ACTIONS[key];
    if (key === 'view') { PGDS.toast('Mở bài trên vihn.id.vn (mockup).'); return; }
    if (key === 'publish' && ed().f.whenOn && ['pending', 'ready'].includes(ed().status)) {
      const missing = PGDS.missing('publish');
      if (missing.length) {
        ed().panelTab = 'info';
        PGDS.renderPanel();
        PGDS.toast('Chưa thể xuất bản. Còn thiếu: ' + missing.map((m) => m.label.replace(/ \(.*\)/, '')).join(', ') + '.', true);
        return;
      }
      const at = ed().f.when;
      if (ed().post) ed().post.when = at;
      ed().when = at;
      finish('schedule', 'future', '', ' lúc ' + at + '.');
      return;
    }
    if (a.validate) {
      const missing = PGDS.missing(a.validate);
      if (missing.length) {
        ed().panelTab = 'info';
        PGDS.renderPanel();
        PGDS.toast('Chưa thể ' + a.label.toLowerCase().replace('…', '') + '. Còn thiếu: ' + missing.map((m) => m.label.replace(/ \(.*\)/, '')).join(', ') + '.', true);
        return;
      }
    }
    if (a.reason) {
      const isReturn = a.reason === 'return';
      const chips = isReturn ? ['Thiếu nguồn ảnh', 'Sa-pô quá dài', 'Cần kiểm tra lại số liệu', 'Tít chưa rõ ý', 'Sai chính tả'] : ['Sai thông tin', 'Vi phạm bản quyền ảnh', 'Theo yêu cầu của nhân vật', 'Trùng bài'];
      PGDS.openModal(`<h2 id="modal-title">${isReturn ? 'Trả bài cho tác giả' : 'Gỡ bài khỏi trang'}</h2>
        <p class="muted">${isReturn ? 'Tác giả sẽ thấy lý do ngay đầu bài và ở tab Trao đổi.' : 'Bài rời khỏi trang chủ và chuyên mục ngay. QTV có thể xuất bản lại.'}</p>
        <div class="quick">${chips.map((c) => `<button data-act="reason-chip" data-v="${esc(c)}">${esc(c)}</button>`).join('')}</div>
        <label class="label" for="reason-text">Lý do <span class="req">*</span></label><textarea class="textarea" id="reason-text" placeholder="${isReturn ? 'Cần sửa gì để bài được duyệt?' : 'Vì sao gỡ bài?'}"></textarea>`,
      () => finish(key, a.to, $('#reason-text').value.trim()), { confirmLabel: isReturn ? 'Trả bài' : 'Gỡ bài', danger: true, disabled: true });
      return;
    }
    if (a.schedule) {
      PGDS.openModal(`<h2 id="modal-title">Hẹn giờ xuất bản</h2><p class="muted">Bài tự xuất bản đúng giờ. Kiểm tra xuất bản chạy lại lúc đến giờ; nếu không đạt, bài về Bị trả lại kèm ghi chú.</p>
        <label class="label" for="sched">Thời điểm</label><input class="input" type="datetime-local" id="sched" value="2026-11-30T06:00">`,
      () => { const v = $('#sched').value.replace('T', ' '); if (ed().post) ed().post.when = v; ed().when = v; finish(key, a.to, '', ' lúc ' + v + '.'); }, { confirmLabel: 'Hẹn giờ' });
      return;
    }
    if (a.purge) {
      PGDS.openModal('<h2 id="modal-title">Xóa vĩnh viễn bài này?</h2><p class="muted">Không thể hoàn tác. Ảnh trong thư viện không bị xóa.</p>',
        () => { PGDS.POSTS.splice(PGDS.POSTS.indexOf(ed().post), 1); PGDS.toast(PGDS.DONE_MESSAGES.purge); location.hash = '#/bai-viet?tab=trash'; }, { confirmLabel: 'Xóa vĩnh viễn', danger: true });
      return;
    }
    if (key === 'republish' && (ed().f.feature || ed().f.popular)) {
      PGDS.openModal('<h2 id="modal-title">Xuất bản lại?</h2><p class="muted">Bài vẫn giữ vị trí trang chủ đã chọn trước khi gỡ. Bài đang giữ vị trí đó sẽ rời khối.</p>', () => finish(key, a.to), { confirmLabel: 'Xuất bản lại' });
      return;
    }
    finish(key, a.to);
  };

  PGDS.setType = (type) => {
    const e = ed();
    if (type === e.type) return;
    const apply = () => {
      e.type = type;
      if (type !== 'article') e.f.cat = '';
      PGDS.closeOverlay();
      PGDS.refreshEditor();
      $('.inserter-btn').innerHTML = `${icon('plus')} Thêm khối: ảnh, video, trích dẫn${type === 'emagazine' ? ', mẫu E-magazine' : ''}…`;
    };
    if (!e.id) { apply(); return; }
    PGDS.openModal(`<h2 id="modal-title">Đổi loại bài sang ${PGDS.TYPES[type].label}?</h2><p class="muted">Chuyên mục chính đổi theo loại bài. Nội dung giữ nguyên. Tương ứng bước xác nhận khi đổi loại nội dung đang có trong code.</p>`, apply, { confirmLabel: 'Đổi loại bài' });
  };

  PGDS.sendMessage = () => {
    const box = $('#msg-text');
    const text = box.value.trim();
    if (!text) { box.focus(); return; }
    log(text, 'msg');
    PGDS.renderPanel();
    PGDS.toast('Đã gửi ghi chú.');
  };
})();
