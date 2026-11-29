# Kế hoạch refactor/redesign admin CMS "Tòa soạn PGDS"

Cập nhật: 29/11/2026 (lần 4: nút Duyệt, Trả bài, Gỡ bài chuyển vào meta box PGDS). Trạng thái: **đã chốt hướng, chờ review mockup**.

Tài liệu liên quan:
- Khảo sát Sóng Trẻ: `docs/research/songtre-cms-walkthrough.md`
- Rà soát rủi ro chuyển đổi: `docs/plans/admin-cms-migration-audit.md` (mục 0 ghi các rủi ro đã hết hiệu lực sau lần cập nhật này)
- Mockup giao diện: `docs/mockups/cms-admin/index.html` (mở trực tiếp bằng trình duyệt)
- Design system của admin: `DESIGN.md`, `PRODUCT.md`
- Hướng dẫn hiện hành: `docs/huongdansudungadmin.md`

## 1. Mục tiêu và phạm vi

Người dùng là sinh viên ở ba vai trò: Phóng viên (PV), Biên tập viên (BTV) và Quản trị viên (QTV). Admin mới chỉ phục vụ ba việc:

1. Soạn bài và gửi duyệt.
2. Duyệt 2 cấp: BTV duyệt nội dung, QTV xuất bản. Kèm trả bài, hẹn giờ, sửa bài đang hiển thị, gỡ bài.
3. Quản lý thành viên.

Mọi màn hình mặc định của WordPress bị ẩn với PV và BTV. QTV vẫn vào được phần kỹ thuật qua lối riêng.

Tiêu chí thành công: một sinh viên mới, chưa biết WordPress, tự viết và gửi được bài đầu tiên với hướng dẫn không quá một trang.

Ngoài phạm vi: giao diện độc giả, hạ tầng, rời WordPress, SPA headless, thông báo email.

## 2. Nguyên tắc: tận dụng WordPress, không tự viết lại

Trải nghiệm soạn bài **là của WordPress**: màn hình `post.php` / `post-new.php` với block editor gốc. Không dựng trình soạn riêng, không bọc Gutenberg bằng vỏ tùy biến, không thay nút Publish bằng thanh hành động riêng. Chỉ dùng các điểm mở rộng có sẵn:

| Nhu cầu | Dùng cái có sẵn |
|---|---|
| Soạn nội dung, chèn ảnh, video, bảng | Block editor gốc, giới hạn khối bằng filter `allowed_block_types_all` |
| E-magazine | 5 block pattern hiện có (`patterns/emagazine-*.php`) |
| Sa-pô, chuyên mục chính, nguồn, tác giả hiển thị, YouTube, Nổi bật/Đọc nhiều | Meta box PGDS hiện có (`pgds_article_meta`) và validation hiện có. Không viết panel React mới |
| Ảnh đại diện, chuyên mục, chủ đề, tóm tắt, ngày đăng | Các panel gốc trong sidebar của Gutenberg |
| SEO | Hộp của The SEO Framework, giữ nguyên |
| Gửi duyệt | Nút "Gửi duyệt" gốc mà WordPress tự hiện cho user không có `publish_posts` |
| Xuất bản, hẹn giờ | Nút "Xuất bản" và lịch hẹn giờ gốc (chỉ QTV có `publish_posts`) |
| Trao đổi trên bài | **Notes** của WordPress (có từ 6.9, mặc định bật cho `post`): ghi chú gắn vào từng khối, trả lời, đánh dấu đã xử lý. Dữ liệu là comment type `note`, không lẫn vào bình luận độc giả |
| Lịch sử chỉnh sửa | Revisions gốc |

Phần tự viết chỉ là phần quanh trình soạn: trang Tòa soạn, danh sách bài, thành viên, và vài hook nhỏ cho quy trình (mục 4).

Mockup (`docs/mockups/cms-admin/`) vẽ trình soạn bằng HTML tĩnh để review bố cục và quy trình. Khi làm thật, các vùng đó là thành phần gốc của WordPress như bảng trên.

## 3. Quyết định đã chốt

| # | Câu hỏi | Quyết định |
|---|---|---|
| D1 | Khung admin | Trang riêng trong wp-admin cho Tòa soạn, Bài viết, Thành viên (`admin.php?page=pgds-*`). PHP render, JS vanilla ES2020, không import `@wordpress/*` (quy tắc CLAUDE.md) |
| D2 | Trình soạn | **Block editor gốc của WordPress**, không thêm panel hay thanh hành động tùy biến (mục 2). Phần giao diện được thay bằng D14 |
| D3 | Duyệt 2 cấp | PV gửi → BTV duyệt → QTV xuất bản/hẹn giờ |
| D4 | BTV sửa bài đang hiển thị | Có: BTV giữ `edit_published_posts`, mất `publish_posts` |
| D5 | PV xem bài người khác | Không |
| D6 | Thông báo | Chỉ trong ứng dụng: mục Thông báo trên trang Tòa soạn và chấm đỏ trên chuông. Không gửi email (tắt thư báo Notes trong Cài đặt › Thảo luận) |
| D7 | Thành viên | Thêm từng người, có "Lưu và thêm người tiếp". CSV là tùy chọn, làm sau. QTV tạo tài khoản và đặt mật khẩu trực tiếp; không gửi email, không link kích hoạt — người dùng chọn 29/11/2026. "Đặt lại MK" cũng là QTV đặt mật khẩu mới |
| D8 | SEO | Giữ The SEO Framework và thanh đánh giá TG/DG/I/F/A/R trong danh sách cho BTV/QTV |
| D9 | Design | Bộ neutral chuẩn của dashboard (xem `DESIGN.md`) |
| D10 | Điều hướng trạng thái | Menu con dưới "Bài viết" trên sidebar, có số đếm. Mục cha không có số. Trên điện thoại, sidebar mở dạng drawer |
| D11 | Hẹn giờ | Bài Chờ duyệt hoặc Chờ xuất bản có thể mang giờ đăng: BTV đề xuất khi duyệt, QTV xác nhận bằng lịch hẹn giờ gốc |
| D12 | Lời Phật dạy | BTV xuất bản và hẹn giờ trực tiếp, không qua duyệt 2 cấp. Cần map quyền riêng cho CPT `pgds_teaching` (và `pgds_lunar_note`) vì BTV mất `publish_posts` của `post` |
| D13 | Checklist E-magazine | Chỉ cảnh báo, không chặn lưu hay xuất bản (giữ như hiện nay) |
| D14 | Giao diện trình soạn | Trình soạn khoác giao diện mockup lên block editor gốc, cách A, người dùng chọn 29/11/2026. Thay phần "không bọc Gutenberg bằng vỏ tùy biến" của D2 và mục 2: vẫn là `post.php` / `post-new.php` với block editor, autosave, khóa bài, xem trước, revisions, Notes và các nút Lưu / Gửi duyệt / Xuất bản / Lên lịch gốc. `inc/editor-mockup.php` + `assets/admin/editor-mockup.{js,css}` + `editor-canvas.css` (JS vanilla qua `window.wp`, không build) đổi header thành dòng của mockup (← Bài viết, loại bài, stepper Viết bài → Biên tập duyệt → Xuất bản, trạng thái, giờ lưu, nút), canvas 720px, panel 360px với tab Thông tin / Trang chủ / SEO / Trao đổi, và banner trên canvas. Meta box PGDS và The SEO Framework được chuyển vào các tab (PluginDocumentSettingPanel); mọi ô vẫn thuộc form meta box của Gutenberg qua thuộc tính `form`, nên lưu như cũ. Khác biệt còn lại do Gutenberg gốc ghi ở A1 |

Không còn câu hỏi mở.

## 4. Mô hình trạng thái: trạng thái gốc + post meta

Không đăng ký trạng thái mới. Gutenberg không hiểu trạng thái tùy biến, nên dùng trạng thái gốc kèm meta là cách ít phá trình soạn nhất:

| Trạng thái hiển thị | Lưu bằng | Ai chuyển, bằng gì |
|---|---|---|
| Đang viết | `draft` | Mặc định |
| Bị trả lại (BTV/QTV trả về cho PV) | `draft` + `_pgds_return_note`, `_pgds_returned_by` | BTV/QTV, nút "Trả bài" trong meta box PGDS, bắt buộc lý do, có bước xác nhận |
| Chờ duyệt | `pending` | PV bấm "Gửi duyệt" gốc. Validation đủ trường hiện có giữ nguyên |
| Chờ xuất bản | `pending` + `_pgds_approved_by`, `_pgds_approved_at` | BTV bấm "Duyệt" trong meta box PGDS, có thể kèm giờ đăng đề xuất. Video phải có YouTube |
| Giờ đăng đề xuất | `_pgds_proposed_date` | BTV nhập khi duyệt (ô trong meta box PGDS). QTV thấy trong danh sách, trên trang Tòa soạn và trong meta box. Khi QTV mở bài, script editor nhỏ đang có sẵn trong `admin-ux.php` điền ngày này vào ngày đăng của editor (`core/editor` › `editPost({ date })`), nên nút gốc tự đổi thành "Lên lịch"; QTV vẫn có thể sửa ngày trước khi bấm. Không ghi `post_date` trên server trước lúc đó |
| Hẹn giờ | `future` | QTV bấm nút "Lên lịch" gốc (ngày đã được điền từ đề xuất, hoặc QTV tự chọn). Kiểm tra hẹn giờ hiện có (`pgds_publish_scheduled_post`) giữ nguyên |
| Đã xuất bản | `publish` | QTV bấm "Xuất bản" gốc |
| Gỡ xuống | `draft` + `_pgds_unpublished_note`, `_pgds_unpublished_by` | BTV/QTV, nút "Gỡ bài" trong meta box PGDS, bắt buộc lý do, có bước xác nhận. Cache được xóa vì `publish → draft` đã kích hoạt mu-plugin |
| Thùng rác | `trash` | Gốc |

Ghi nhớ:
- Mọi cờ meta (`_pgds_approved_by`, `_pgds_return_note`…) bị xóa khi bài đổi trạng thái theo hướng khác, trong một hook `transition_post_status` duy nhất. Ví dụ bài Chờ xuất bản bị sửa nội dung bởi PV thì mất cờ duyệt.
- Phân biệt Đang viết / Bị trả lại / Gỡ xuống trong danh sách bằng meta, không bằng trạng thái.
- Lý do trả bài và gỡ bài cũng được ghi thành một Note cấp bài để tác giả thấy ngay trong trình soạn.
- Duyệt (kèm giờ đăng đề xuất), Trả bài và Gỡ bài là các nút trong meta box PGDS của trình soạn (Phase 4). Các nút này gửi tới handler `admin-post.php` của Phase 1 (`pgds_approve`, `pgds_return`, `pgds_unpublish`), có nonce và kiểm tra quyền; Trả bài và Gỡ bài bắt buộc lý do và hỏi xác nhận trước khi gửi.

## 5. Route

| Menu | Route | PV | BTV | QTV |
|---|---|---|---|---|
| Tòa soạn | `admin.php?page=pgds-newsroom` | ✓ | ✓ | ✓ |
| Bài viết, menu con theo trạng thái | `admin.php?page=pgds-articles&status=` | bài mình | tất cả | tất cả |
| Soạn / sửa bài | `post-new.php?pgds_surface=X` / `post.php?post=ID`, **màn hình gốc** | ✓ | ✓ | ✓ |
| Bình luận độc giả | `edit-comments.php` (gọt menu) | — | ✓ | ✓ |
| Lời Phật dạy | màn hình CPT hiện có | — | ✓ | ✓ |
| Thành viên | `admin.php?page=pgds-members` | — | — | ✓ |
| Tài khoản của tôi | `profile.php` gốc, ẩn bớt mục | ✓ | ✓ | ✓ |
| Kỹ thuật | wp-admin gốc | — | — | ✓ |

Ẩn với PV/BTV: Dashboard gốc (chuyển về Tòa soạn), Media, Pages, Appearance, Plugins, Tools, Settings, menu plugin, thông báo cập nhật/SMTP. `edit.php?post_type=post` chuyển về trang Bài viết.

## 6. Màn hình tự viết

- **Tòa soạn:** ba hàng đợi theo vai trò, mục **Thông báo** (bài bị trả lại, bài gửi cho bạn, bài được duyệt/xuất bản, Note mới, tài khoản) và **Lịch xuất bản** (bài hẹn giờ và bài có giờ đăng đề xuất). Nguồn thông báo: các sự kiện chuyển trạng thái ở mục 4 và comment type `note`, lưu trạng thái đã đọc theo user meta.
- **Bài viết:** danh sách một cột, lọc theo loại bài, chuyên mục, tác giả, "Gửi cho tôi". Mỗi hàng có thanh tiến độ PV · BTV · QTV, nhãn trạng thái, giờ đăng đề xuất nếu có, thanh SEO (BTV/QTV), một nút theo vai trò như mockup (mở bài để viết, sửa, duyệt hoặc xuất bản). Danh sách không có nút Duyệt, Trả bài hay Gỡ bài.
- **Thành viên:** danh sách, đổi vai trò, khóa/mở tài khoản, thêm từng người với mật khẩu QTV đặt, đặt lại mật khẩu.

## 7. Lộ trình

Mỗi phase một PR. CI hiện có phải xanh. Test trong `tools/tests/` sửa cùng PR.

| Phase | Nội dung | Bằng chứng xong |
|---|---|---|
| 0. Chuẩn bị | Cập nhật WordPress 7.1.5, chạy regression. Kiểm chứng Notes chạy với vai trò `pgds_reporter` và trên bài `pending`. Tắt email thông báo Notes | CI xanh, ghi chép kiểm chứng |
| 1. Quyền và quy trình | BTV mất `publish_posts` của `post`, nhưng vẫn xuất bản Lời Phật dạy (D12: `capability_type` riêng cho `pgds_teaching`/`pgds_lunar_note`). Meta quy trình (mục 4), hook `transition_post_status` dọn cờ, handler Duyệt/Trả bài/Gỡ bài. Sửa các cổng đang dùng `publish_posts` cho badge và widget | Test từng dòng bảng mục 4, cả ca bị từ chối. PV không tự đặt `_pgds_approved_by` qua REST |
| 2. Khung và dọn route | Menu theo vai trò, menu con trạng thái, chuyển hướng, chặn màn mặc định, gọt admin bar | Test menu đúng theo vai trò; URL bị chặn trả chuyển hướng hoặc 403 |
| 3. Danh sách và Tòa soạn | Trang Bài viết, trang Tòa soạn với Thông báo và Lịch xuất bản. Bỏ 4 menu surface | Test số đếm khớp số dòng; PV chỉ thấy bài mình |
| 4. Trình soạn (cấu hình, không viết lại) | `allowed_block_types_all` theo loại bài, gọt panel thừa, thêm ô "Đã duyệt" và "Giờ đăng đề xuất" vào meta box PGDS hiện có, cùng các nút Duyệt, Trả bài, Gỡ bài (mục 4) | Test tạo, gửi duyệt, duyệt, xuất bản cả 4 loại bài; pattern E-magazine chèn được; SEO lưu đúng |
| 5. Thành viên | Trang Thành viên, khóa tài khoản, QTV đặt mật khẩu | Chỉ QTV vào được; tài khoản bị khóa không đăng nhập được |
| 6. Phát hành | Viết lại `docs/huongdansudungadmin.md`, chạy thử với PV/BTV thật trên staging | Biên bản chạy thử, checklist rollback |

## 8. Rủi ro chính

1. **Cờ duyệt bị lách:** `_pgds_approved_by` phải đăng ký với `auth_callback` chỉ cho BTV/QTV ghi, kể cả qua REST.
2. **Gutenberg với user không có `publish_posts` sửa bài đang hiển thị** [giả định]: nút chính là "Cập nhật", không phải "Gửi duyệt". Kiểm chứng ở Phase 0 để BTV không vô tình rút bài khỏi trang. **Kết quả Phase 0:** giả định sai với WordPress 7.1.5 (nút hiện "Gửi duyệt" và chuyển bài về `pending`); Phase 1 xử lý ở server để nút thành "Cập nhật". Chi tiết: `docs/plans/admin-cms-phase0-verification.md` mục 4.
3. **Notes:** chỉ ai sửa được bài mới thấy Notes. PV thấy Notes trên bài của mình, đúng ý. Cần tắt email Notes vì không dùng thư.
4. **Các cổng `publish_posts` đổi nghĩa** (badge, widget): xem audit, mục (h). Lời Phật dạy đã chốt ở D12.
5. **Ngày đăng:** bài `pending` có ngày đề xuất nằm ở meta, không ghi vào `post_date` cho tới khi QTV hẹn giờ, để tránh lỗi "ngày đăng bị đóng băng".
