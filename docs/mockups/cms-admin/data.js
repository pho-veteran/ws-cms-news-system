/* Tòa soạn PGDS mockup: sample data and the workflow rules. Names and articles are fictional. */
'use strict';

window.PGDS = window.PGDS || {};

PGDS.ROLES = {
  pv: { key: 'pv', person: 'ma', label: 'Phóng viên' },
  btv: { key: 'btv', person: 'ha', label: 'Biên tập viên' },
  qtv: { key: 'qtv', person: 'bao', label: 'Quản trị viên' },
};

PGDS.PEOPLE = {
  ma: { name: 'Nguyễn Minh Anh', short: 'MA', role: 'pv' },
  huy: { name: 'Phạm Gia Huy', short: 'GH', role: 'pv' },
  linh: { name: 'Đỗ Khánh Linh', short: 'KL', role: 'pv' },
  nam: { name: 'Vũ Hoàng Nam', short: 'HN', role: 'pv' },
  ha: { name: 'Trần Thu Hà', short: 'TH', role: 'btv' },
  khoa: { name: 'Ngô Đăng Khoa', short: 'ĐK', role: 'btv' },
  bao: { name: 'Lê Quốc Bảo', short: 'QB', role: 'qtv' },
};

PGDS.TYPES = {
  article: { label: 'Bài viết', icon: 'file', desc: 'Tin, bài thông thường của các chuyên mục.', fixedCat: '' },
  emagazine: { label: 'E-magazine', icon: 'book', desc: 'Bài dài nhiều chương, ảnh lớn, trích dẫn nổi bật.', fixedCat: 'Media › E-magazine' },
  video: { label: 'Video', icon: 'video', desc: 'Bài kèm một video YouTube.', fixedCat: 'Media › Video' },
  vnb: { label: 'Vietnam Buddhism', icon: 'globe', desc: 'Bài tiếng Anh cho độc giả quốc tế.', fixedCat: 'Vietnam Buddhism' },
};

/* Mirrors pgds_category_tree() in cpt-tax.php: the article primary categories. */
PGDS.CATS = [
  { slug: 'tin-phat-su', label: 'Tin Phật sự', color: '#7c5b46' },
  { slug: 'song-an-lanh', label: 'Sống an lành', color: '#5d7253' },
  { slug: 'am-thuc-chay', label: 'Ẩm thực chay', parent: 'Sống an lành', color: '#8c6d3a' },
  { slug: 'loi-song-xanh', label: 'Lối sống xanh', parent: 'Sống an lành', color: '#4f6e5e' },
  { slug: 'phat-tich', label: 'Phật tích', color: '#6b6455' },
  { slug: 'tot-doi-dep-dao', label: 'Tốt đời – đẹp đạo', color: '#8a5a44' },
];
PGDS.TYPE_COLORS = { emagazine: '#5a4a3c', video: '#3b4250', vnb: '#4b5f6e' };

PGDS.STATUS = {
  draft: { label: 'Đang viết' },
  returned: { label: 'Bị trả lại' },
  pending: { label: 'Chờ duyệt' },
  ready: { label: 'Chờ xuất bản' },
  future: { label: 'Hẹn giờ' },
  publish: { label: 'Đã xuất bản' },
  unpublished: { label: 'Gỡ xuống' },
  trash: { label: 'Thùng rác' },
};

/* Status sub-menu: one fixed workflow order; each role sees its subset. */
PGDS.TABS = {
  pv: ['draft', 'returned', 'pending', 'ready', 'publish', 'trash'],
  btv: ['draft', 'returned', 'pending', 'ready', 'future', 'publish', 'unpublished'],
  qtv: ['draft', 'returned', 'pending', 'ready', 'future', 'publish', 'unpublished', 'trash'],
};
/* Where each role lands when opening Bài viết: the queue that needs them. */
PGDS.DEFAULT_TAB = { pv: 'draft', btv: 'pending', qtv: 'ready' };

PGDS.EDITORS = [
  { id: '', name: 'Ban biên tập (BTV nào trực cũng nhận)' },
  { id: 'ha', name: 'Trần Thu Hà' },
  { id: 'khoa', name: 'Ngô Đăng Khoa' },
];

/* SEO bar of The SEO Framework: T title, D description, I index, F follow, A archive, R redirect.
   A trailing G means generated automatically. g = good, w = warning, b = bad, u = unknown. */
PGDS.SEO_LABEL = { T: 'Tiêu đề', D: 'Mô tả', I: 'Lập chỉ mục', F: 'Theo liên kết', A: 'Lưu trữ', R: 'Chuyển hướng' };
PGDS.SEO_STATE = { g: 'tốt', w: 'cần xem lại', b: 'có vấn đề', u: 'chưa có dữ liệu' };

PGDS.POSTS = [
  { id: 101, title: 'Hơn 700 bộ hài cốt liệt sĩ được quy tập tại Công viên Lê Thị Riêng', sapo: 'Sáng 28/11, chư tôn đức Ban Trị sự cùng chính quyền địa phương tổ chức lễ cầu siêu, an vị hơn 700 bộ hài cốt liệt sĩ.', type: 'article', cat: 'tin-phat-su', author: 'ma', status: 'publish', updated: '19:21 · 28/11', feature: 1, seo: 'TG:b DG:g I:g F:g A:g R:g' },
  { id: 102, title: 'Lễ truy niệm, cung tống kim quan Hòa thượng Kim Ngọc Toàn tại Vĩnh Long', sapo: 'Hàng nghìn Tăng Ni, Phật tử về dự lễ truy niệm trong không khí trang nghiêm.', type: 'article', cat: 'tin-phat-su', author: 'huy', status: 'publish', updated: '19:19 · 28/11', feature: 2, seo: 'TG:g DG:g I:g F:g A:g R:g' },
  { id: 103, title: 'Rộn ràng đêm hội “Vui Trung Thu” ở chùa Quán Sứ', sapo: 'Hơn 500 em thiếu nhi được nhận quà, rước đèn và xem múa lân trong khuôn viên chùa.', type: 'article', cat: 'tin-phat-su', author: 'linh', status: 'publish', updated: '19:17 · 28/11', photo: true, popular: 2, seo: 'TG:w DG:g I:g F:g A:g R:g' },
  { id: 104, title: 'Ninh Bình: Hội thảo khoa học về Sư Tổ Phổ Tụ và Sơn môn Tế Xuyên – Bảo Khám', sapo: 'Hội thảo quy tụ hơn 40 tham luận về cuộc đời, hành trạng và di sản của Sư Tổ.', type: 'article', cat: 'phat-tich', author: 'nam', status: 'ready', updated: '16:40 · 28/11', approvedBy: 'ha', when: '06:00 · 29/11', seo: 'TG:b DG:w I:g F:g A:g R:g' },
  { id: 105, title: 'Hành trình về miền di sản: chùa Bút Tháp mùa sen cuối', sapo: 'Giữa đồng bằng Bắc Bộ, ngôi cổ tự hơn bốn thế kỷ vẫn lặng lẽ giữ nhịp chuông chiều.', type: 'emagazine', cat: '', author: 'linh', status: 'pending', updated: '15:02 · 28/11', assignee: 'ha' },
  { id: 106, title: '5 món chay đơn giản cho bữa tối đầu tuần', sapo: 'Gợi ý thực đơn chay dễ nấu, đủ chất, chỉ mất khoảng 30 phút chuẩn bị.', type: 'article', cat: 'am-thuc-chay', author: 'ma', status: 'pending', updated: '11:20 · 28/11', assignee: '' },
  { id: 107, title: 'Phật tử TP.HCM hiến máu nhân đạo dịp cuối năm', sapo: 'Chương trình thu nhận hơn 1.200 đơn vị máu, góp phần giảm thiếu máu dịp Tết.', type: 'article', cat: 'tot-doi-dep-dao', author: 'nam', status: 'pending', updated: '10:05 · 28/11', assignee: 'ha' },
  { id: 108, title: 'Video: Một ngày tu tập cùng thiền sinh trẻ ở Thiền viện Trúc Lâm', sapo: 'Từ 4 giờ sáng, các thiền sinh bắt đầu thời khóa với tọa thiền, kinh hành và chấp tác.', type: 'video', cat: '', author: 'huy', status: 'pending', updated: '09:44 · 28/11', assignee: 'khoa' },
  { id: 109, title: 'Sống chậm giữa phố: thói quen xanh của người trẻ', sapo: 'Mang bình nước riêng, đi xe đạp, ăn chay một bữa mỗi tuần: những thói quen nhỏ đang lan rộng trong sinh viên Hà Nội. Nhiều bạn cho biết họ bắt đầu từ một thử thách 30 ngày trên mạng xã hội rồi giữ luôn thói quen.', type: 'article', cat: 'loi-song-xanh', author: 'ma', status: 'returned', updated: '14:05 · 27/11', returnedBy: 'ha', note: 'Ảnh 2 và 3 chưa ghi nguồn. Sa-pô dài hơn 60 từ, em rút gọn còn 2 câu nhé.' },
  { id: 110, title: 'Chùa Cổ Lễ chuẩn bị Đại lễ Phật thành đạo', sapo: '', type: 'article', cat: 'tin-phat-su', author: 'ma', status: 'draft', updated: '08:12 · 28/11', emptyBody: true },
  { id: 111, title: 'Ghi chép: Khóa tu mùa đông cho sinh viên', sapo: 'Ba ngày sống trong chùa giúp hơn 200 sinh viên tạm rời điện thoại và học cách lắng nghe.', type: 'article', cat: 'song-an-lanh', author: 'ma', status: 'draft', updated: '22:30 · 27/11' },
  { id: 112, title: 'Pagodas of the Mekong Delta: a living heritage', sapo: 'From Khmer Theravada temples to Mahayana pagodas, the delta keeps a diverse Buddhist heritage.', type: 'vnb', cat: '', author: 'huy', status: 'future', updated: '17:10 · 28/11', when: '06:00 · 30/11', seo: 'T:g D:g I:g F:g A:g R:g' },
  { id: 113, title: 'Mùa an cư nơi phố núi', sapo: 'Tại Đà Lạt, hơn 300 Tăng Ni bước vào ba tháng an cư kiết hạ trong tiết trời se lạnh.', type: 'article', cat: 'tin-phat-su', author: 'linh', status: 'ready', updated: '13:30 · 28/11', approvedBy: 'khoa', seo: 'TG:g DG:g I:g F:g A:g R:g' },
  { id: 114, title: 'Lời dạy về hạnh bố thí trong đời sống hiện đại', sapo: 'Bố thí không chỉ là cho đi vật chất mà còn là cho đi sự an lành.', type: 'article', cat: 'song-an-lanh', author: 'nam', status: 'unpublished', updated: '09:00 · 26/11', returnedBy: 'bao', note: 'Trích dẫn kinh chưa đúng bản dịch, gỡ để kiểm tra lại.' },
  { id: 115, title: 'Bản nháp thử nghiệm', sapo: '', type: 'article', cat: '', author: 'ma', status: 'trash', updated: '20:00 · 25/11' },
];

/* In-app notifications (no email). Synthetic. kind: bad | ok | '' */
PGDS.NOTIFS = {
  pv: [
    { kind: 'bad', icon: 'message', html: '<b>Trần Thu Hà</b> đã trả bài <a href="#/soan-bai?id=109">Sống chậm giữa phố: thói quen xanh của người trẻ</a> kèm ghi chú.', time: '14:05 · 27/11' },
    { kind: '', icon: 'check', html: '<b>Ban biên tập</b> đã nhận bài <a href="#/soan-bai?id=106">5 món chay đơn giản cho bữa tối đầu tuần</a>.', time: '11:20 · 28/11' },
    { kind: 'ok', icon: 'globe', html: 'Bài <a href="#/soan-bai?id=101">Hơn 700 bộ hài cốt liệt sĩ được quy tập…</a> đã được xuất bản và đang ở vị trí Nổi bật 1.', time: '19:21 · 28/11', read: true },
    { kind: '', icon: 'bell', html: 'Tòa soạn: hạn chót bài số đặc biệt Phật thành đạo là <b>17:00 ngày 02/12</b>.', time: '08:00 · 28/11', read: true },
  ],
  btv: [
    { kind: '', icon: 'send', html: '<b>Đỗ Khánh Linh</b> gửi cho bạn <a href="#/soan-bai?id=105">Hành trình về miền di sản: chùa Bút Tháp mùa sen cuối</a>.', time: '15:02 · 28/11' },
    { kind: '', icon: 'send', html: '<b>Vũ Hoàng Nam</b> gửi cho bạn <a href="#/soan-bai?id=107">Phật tử TP.HCM hiến máu nhân đạo dịp cuối năm</a>.', time: '10:05 · 28/11' },
    { kind: 'bad', icon: 'video', html: 'Bài <a href="#/soan-bai?id=108">Video: Một ngày tu tập cùng thiền sinh trẻ…</a> chưa có link YouTube, chưa thể duyệt.', time: '09:44 · 28/11' },
    { kind: 'ok', icon: 'globe', html: '<b>Lê Quốc Bảo</b> đã xuất bản bài bạn duyệt: <a href="#/soan-bai?id=102">Lễ truy niệm, cung tống kim quan…</a>', time: '19:19 · 28/11', read: true },
  ],
  qtv: [
    { kind: '', icon: 'check', html: '<b>Trần Thu Hà</b> đã duyệt <a href="#/soan-bai?id=104">Ninh Bình: Hội thảo khoa học về Sư Tổ Phổ Tụ…</a>, đề xuất đăng 06:00 · 29/11.', time: '16:40 · 28/11' },
    { kind: '', icon: 'check', html: '<b>Ngô Đăng Khoa</b> đã duyệt <a href="#/soan-bai?id=113">Mùa an cư nơi phố núi</a>.', time: '13:30 · 28/11' },
    { kind: 'bad', icon: 'lock', html: 'Tài khoản <b>Hoàng Bảo Ngọc</b> đã bị khóa. Bài cũ vẫn giữ tên tác giả.', time: '09:00 · 26/11', read: true },
    { kind: '', icon: 'users', html: '3 thành viên mới của lớp K44 chưa kích hoạt tài khoản.', time: '08:00 · 26/11', read: true },
  ],
};

/* Homepage slots currently held by published posts (see pgds_claim_curation_rank). */
PGDS.FEATURE_SLOTS = { 1: 101, 2: 102, 3: null, 4: 103 };
PGDS.POPULAR_SLOTS = { 1: 102, 2: 103, 3: null, 4: null };

PGDS.MEMBERS = [
  { id: 1, person: 'bao', email: 'bao.lq@sv.example.edu.vn', group: 'Ban điều hành', posts: 12, last: 'Vừa xong', active: true },
  { id: 2, person: 'ha', email: 'ha.tt@sv.example.edu.vn', group: 'Ban biên tập', posts: 48, last: '10 phút trước', active: true },
  { id: 3, person: 'khoa', email: 'khoa.nd@sv.example.edu.vn', group: 'Ban biên tập', posts: 31, last: 'Hôm qua', active: true },
  { id: 4, person: 'ma', email: 'anh.nm@sv.example.edu.vn', group: 'Báo mạng điện tử K43', posts: 17, last: 'Hôm nay 09:12', active: true },
  { id: 5, person: 'huy', email: 'huy.pg@sv.example.edu.vn', group: 'Báo mạng điện tử K43', posts: 22, last: 'Hôm nay 08:40', active: true },
  { id: 6, person: 'linh', email: 'linh.dk@sv.example.edu.vn', group: 'Báo mạng điện tử CLC K43', posts: 9, last: '2 ngày trước', active: true },
  { id: 7, person: 'nam', email: 'nam.vh@sv.example.edu.vn', group: 'Báo mạng điện tử K44', posts: 5, last: '3 ngày trước', active: true },
  { id: 8, name: 'Hoàng Bảo Ngọc', short: 'BN', role: 'pv', email: 'ngoc.hb@sv.example.edu.vn', group: 'Báo mạng điện tử K44', posts: 2, last: '2 tháng trước', active: false },
];
PGDS.GROUPS = ['Ban điều hành', 'Ban biên tập', 'Báo mạng điện tử K43', 'Báo mạng điện tử CLC K43', 'Báo mạng điện tử K44'];

/* Workflow: action definitions and the role × status matrix (plan section 3). */
PGDS.ACTIONS = {
  save: { label: 'Lưu', kind: '' },
  submit: { label: 'Gửi duyệt', kind: 'primary', to: 'pending', validate: 'review', icon: 'send' },
  withdraw: { label: 'Rút về nháp', kind: '', to: 'draft' },
  ret: { label: 'Trả bài…', kind: 'danger', to: 'returned', reason: 'return' },
  approve: { label: 'Duyệt bài', kind: 'primary', to: 'ready', validate: 'approve', icon: 'check' },
  backPending: { label: 'Đưa về chờ duyệt', kind: '', to: 'pending' },
  schedule: { label: 'Hẹn giờ…', kind: '', to: 'future', validate: 'publish', schedule: true, icon: 'clock' },
  publish: { label: 'Xuất bản', kind: 'primary', to: 'publish', validate: 'publish', icon: 'globe' },
  unschedule: { label: 'Hủy hẹn giờ', kind: '', to: 'ready' },
  update: { label: 'Cập nhật bài', kind: 'primary', icon: 'check' },
  unpublish: { label: 'Gỡ bài…', kind: 'danger', to: 'unpublished', reason: 'unpublish' },
  republish: { label: 'Xuất bản lại', kind: 'primary', to: 'publish', validate: 'publish', icon: 'globe' },
  view: { label: 'Xem trên web', kind: 'ghost', icon: 'external' },
  restore: { label: 'Khôi phục', kind: '', to: 'draft' },
  purge: { label: 'Xóa vĩnh viễn…', kind: 'danger', purge: true },
  trash: { label: 'Bỏ vào thùng rác', kind: 'danger', to: 'trash' },
};
PGDS.MATRIX = {
  pv: { draft: ['save', 'submit'], returned: ['save', 'submit'], pending: ['withdraw'], ready: [], future: [], publish: ['view'], unpublished: [], trash: [] },
  btv: { draft: ['save', 'approve'], returned: ['save', 'approve'], pending: ['save', 'ret', 'approve'], ready: ['save', 'ret', 'backPending'], future: ['save', 'unschedule'], publish: ['view', 'unpublish', 'update'], unpublished: ['save'], trash: [] },
  qtv: { draft: ['save', 'schedule', 'publish'], returned: ['save', 'schedule', 'publish'], pending: ['save', 'ret', 'publish'], ready: ['save', 'ret', 'publish'], future: ['save', 'unschedule', 'publish'], publish: ['view', 'unpublish', 'update'], unpublished: ['save', 'republish'], trash: ['restore', 'purge'] },
};
PGDS.DONE_MESSAGES = {
  submit: 'Đã gửi duyệt.',
  withdraw: 'Đã rút bài về nháp. Bạn có thể sửa tiếp.',
  ret: 'Đã trả bài kèm ghi chú cho tác giả.',
  approve: 'Đã duyệt. Bài chuyển sang Chờ xuất bản để QTV xuất bản.',
  backPending: 'Đã đưa bài về Chờ duyệt.',
  schedule: 'Đã hẹn giờ xuất bản',
  publish: 'Đã xuất bản. Trang chủ và chuyên mục được làm mới.',
  unschedule: 'Đã hủy hẹn giờ. Bài về Chờ xuất bản.',
  update: 'Đã cập nhật bài đang hiển thị.',
  unpublish: 'Đã gỡ bài khỏi trang. QTV có thể xuất bản lại.',
  republish: 'Đã xuất bản lại.',
  restore: 'Đã khôi phục bài về Đang viết.',
  purge: 'Đã xóa vĩnh viễn.',
  trash: 'Đã bỏ bài vào thùng rác. QTV có thể khôi phục.',
  save: 'Đã lưu.',
};
PGDS.READONLY_NOTE = {
  pending: 'Bài đang chờ duyệt nên bạn chỉ xem được. Bấm “Rút về nháp” nếu cần sửa.',
  ready: 'Bài đã được duyệt và đang chờ xuất bản. Cần sửa gì, hãy nhắn BTV ở tab Trao đổi.',
  future: 'Bài đã được hẹn giờ xuất bản. Cần sửa gì, hãy nhắn BTV ở tab Trao đổi.',
  publish: 'Bài đã xuất bản. Cần sửa gì, hãy nhắn BTV ở tab Trao đổi.',
  unpublished: 'Bài đã bị gỡ khỏi trang. Xem lý do ở tab Trao đổi.',
  trash: 'Bài đang ở thùng rác.',
};
