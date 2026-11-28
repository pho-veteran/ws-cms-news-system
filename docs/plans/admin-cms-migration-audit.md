# Rà soát rủi ro khi chuyển các route soạn thảo sang Tòa soạn mới

Ngày rà soát: 28/11/2026. Đọc kèm `docs/plans/admin-cms-redesign.md`.

Phạm vi: tất cả các đường soạn và duyệt hiện có, gồm Bài viết, E-magazine, Video, Vietnam Buddhism, Lời Phật dạy, bình luận độc giả, media, tài khoản và vai trò.

Cách rà soát: đọc code trong `wp-content/themes/pgds/inc`, `wp-content/mu-plugins` và `tools/tests`. Những điểm đánh dấu **[giả định]** dựa trên hiểu biết về lõi WordPress/Gutenberg, chưa chạy thử. Các điểm đó phải được kiểm chứng ở Phase 0.

## 0. Cập nhật 28/11/2026: hướng "tận dụng WordPress"

Kế hoạch đã đổi (xem `admin-cms-redesign.md` mục 2 và 4): trình soạn là block editor gốc, giữ meta box PGDS, không thêm trạng thái tùy biến, trao đổi dùng Notes của WordPress. Hệ quả cho bản rà soát này:

| Rủi ro / việc trong bản rà soát | Còn hiệu lực? |
|---|---|
| Meta box PGDS bị bỏ, `pgds_save_meta` thành code chết, cầu nối thông báo lỗi | **Không.** Meta box và validation hiện có được giữ nguyên |
| Đăng ký `pgds_returned`/`pgds_ready`/`pgds_unpublished`, đường tắt REST đổi trạng thái tùy biến | **Không.** Dùng trạng thái gốc + meta. Thay bằng rủi ro mới: cờ `_pgds_approved_by` phải chỉ BTV/QTV ghi được (`auth_callback`) |
| Endpoint chuyển trạng thái phải gom validation | **Một phần.** Chỉ các nút Duyệt/Trả bài/Gỡ bài trên trang danh sách tự viết; Gửi duyệt và Xuất bản đi qua đường lưu gốc đã có validation |
| Ẩn và khóa nút Publish của Gutenberg | **Không.** Dùng nút gốc; quyền `publish_posts` quyết định ai thấy Xuất bản |
| Ghi chú `pgds_note` rò rỉ ra số bình luận, feed, REST | **Không.** Notes gốc (comment type `note`) bị lõi loại khỏi truy vấn bình luận mặc định. Vẫn cần tắt email Notes |
| Cổng `publish_posts` đổi nghĩa (badge, widget, Lời Phật dạy) | **Còn.** Xem mục (e) và (h) |
| Danh sách khối được phép cho E-magazine, Video, cron YouTube, Vietnam Buddhism | **Còn** |
| Test phải sửa (mục 5) | **Giảm.** Các test về meta box, nonce classic và `pgds_save_meta` giữ nguyên; test menu surface, Quick/Bulk Edit và quyền editor vẫn phải sửa |

Phần dưới là bản rà soát gốc, giữ lại để tra cứu.

## 1. Kết luận chính

1. **Giữ block editor (Gutenberg) làm trình soạn cho mọi loại bài**, chỉ thay lớp vỏ: thanh hành động, panel bên phải và danh sách khối được phép.
   - Lý do: E-magazine dựng từ block thật. Ví dụ `pgds-emagazine-chapter` là `core/group` lồng `core/paragraph` và `core/heading`; cặp ảnh là `core/gallery` hai cột; ảnh rộng dùng `align: wide`; trích dẫn dùng `core/quote` với style `is-style-plain`. TinyMCE không giữ được cấu trúc này.
   - Bài viết và Video hiện tại cũng đã lưu dạng block. Đổi sang TinyMCE sẽ phải chuyển đổi dữ liệu, rủi ro cao mà không được gì thêm. **Phương án TinyMCE (D2a) bị loại.**
   - The SEO Framework gắn hộp SEO vào trình soạn, nên giữ Gutenberg cũng giữ được SEO mà không phải viết lại.
2. Phần thay đổi thật sự nằm ở **luồng lưu và phê duyệt**, không ở giao diện soạn. Hiện nay validation gắn với từng đường lưu (form classic, REST, Quick Edit, Bulk Edit). Hệ thống mới đổi trạng thái qua một endpoint riêng. Nếu không gom validation về đó, kiểm tra sẽ bị bỏ qua.
3. **Không có route nào phải bỏ tính năng.** Nhưng 5 nhóm việc phải làm trước khi bật hệ thống mới, xem mục 3.

## 2. Theo từng route

### Bài viết

| Hạng mục | Vị trí hiện tại | Tác động | Cách xử lý |
|---|---|---|---|
| Meta box `pgds_article_meta` trong ngăn dưới Gutenberg | `meta-fields.php:288-310, 1246-1345` | Bỏ | Thay bằng panel bên phải. Panel ghi thẳng `meta` qua `core/editor` |
| `pgds_save_meta` (chỉ chạy khi có `pgds_meta_nonce`) | `meta-fields.php:1488-1660` | Code chết | Chuyển 3 logic chỉ có ở đây sang REST/endpoint: xác nhận đổi loại bài + `pgds_apply_editorial_classification`; Video phải có YouTube khi đổi loại; tự hạ về nháp khi kiểm tra thất bại |
| Thông báo lỗi qua transient, `admin_notices`, cầu nối `apiFetch` | `meta-fields.php:778-999`; `admin-ux.php:~907-947` | Code chết | Trả lỗi bằng `WP_Error` của REST và hiện ngay trong panel. Lỗi `pgds_curation_rank_busy` hiện đi qua đường này, phải chuyển theo |
| Kiểm tra đủ trường khi chờ duyệt | `editorial-roles.php:385-529` | Sửa | Chỉ biết `pending`. Mở rộng cho `pgds_ready` và gọi trong endpoint chuyển trạng thái. `pgds_enforce_pending_completeness` bỏ qua user có `publish_posts`, nên khi BTV mất quyền này thì hàm sẽ hạ bài của BTV về nháp. Phải gate lại theo vai trò |
| Bỏ chuyên mục mặc định "Uncategorized" | `editorial-surfaces.php:233-263` | Sửa | Hiện chỉ chạy cho `draft` hoặc khi có nonce classic. Lưu REST ở trạng thái khác sẽ giữ "Uncategorized" |
| Phân loại sẵn khi tạo từ `post-new.php?pgds_surface=X` | `editorial-surfaces.php:436-449` | Giữ | Hộp chọn loại bài mới vẫn mở URL này |
| Quick Edit / Bulk Edit validators | `editorial-roles.php:454-485`; `meta-fields.php:1375-1462` | Chết khi chặn `edit.php` | Chặn `edit.php?post_type=post` với mọi vai trò, QTV vào qua trang mới. Nếu vẫn để mở cho QTV thì các validator này phải biết trạng thái mới |
| Cột PGDS, bộ lọc Lọc PGDS, view "Cần phân loại", số đếm | `admin-ux.php:369-610` | Viết lại | Dựng lại trong trang `pgds-articles` |

### E-magazine

| Hạng mục | Vị trí | Tác động | Cách xử lý |
|---|---|---|---|
| 5 pattern `pgds-emagazine` | `patterns/emagazine-*.php` | Giữ | Danh sách khối được phép phải có `core/group`, `core/paragraph`, `core/heading`, `core/image`, `core/gallery`, `core/quote`. Thiếu khối nào thì pattern vỡ |
| Checklist (sa-pô, ảnh bìa, chú thích ảnh bìa, tác giả hiển thị, ghi công ảnh, ít nhất 1 chương) | PHP `meta-fields.php:~1272-1305`, JS `admin-ux.php:1204-1262` | Sửa | Đưa vào panel và đọc từ `core/editor` thay cho các ô DOM cũ. Hiện checklist chỉ là cảnh báo, không chặn. Giữ như vậy trừ khi tòa soạn muốn bắt buộc |
| Header/giao diện E-magazine ngoài site | `header-emagazine.php`, `_emagazine.scss` | An toàn | Không đổi |

### Video

| Hạng mục | Vị trí | Tác động | Cách xử lý |
|---|---|---|---|
| Bắt buộc YouTube khi xuất bản | `pgds_validate_editorial_publish_post` `meta-fields.php:1353-1369` | Sửa | Endpoint gọi hàm này cho Chờ xuất bản → Đã xuất bản và cho Hẹn giờ. Nên gọi thêm khi BTV duyệt, để lỗi lộ ra sớm |
| Tiêu đề, thời lượng, poster đồng bộ tự động | `meta-fields.php:211-233, 1757-1778` | Giữ | Panel chỉ hiển thị, không gửi lại các khóa đồng bộ. REST đang chặn ghi bằng 403 |
| Cron đồng bộ YouTube | `cron.php:93-147`, `cli-import.php` | Lưu ý | Dường như chỉ đồng bộ bài `publish`. Video ở Chờ xuất bản sẽ chưa có thời lượng và poster lúc QTV duyệt. Kiểm tra lại, nếu đúng thì cho cron chạy cả `pgds_ready` |

### Vietnam Buddhism

| Hạng mục | Vị trí | Tác động | Cách xử lý |
|---|---|---|---|
| Nhãn và thông báo tiếng Anh | `meta-fields.php:122-145, 177-185, ~795-825`; `editorial-roles.php:337-383` | Sửa | Nhiều hàm đoán loại bài từ `$_GET['pgds_surface']`. Endpoint và trang mới không có tham số này, nên phải truyền loại bài lấy từ `pgds_get_editorial_classification()` |
| Đề xuất | — | Quyết định | Giao diện Tòa soạn giữ tiếng Việt. Chỉ phần nội dung và gợi ý trường của bài VNB bằng tiếng Anh |

### Lời Phật dạy (`pgds_teaching`)

| Hạng mục | Vị trí | Tác động | Cách xử lý |
|---|---|---|---|
| CPT dùng quyền mặc định của `post` (đã chốt D12: BTV xuất bản trực tiếp) | `cpt-tax.php:100-117` | **Vỡ** | Khi BTV mất `publish_posts`, BTV cũng không xuất bản hay hẹn giờ được Lời Phật dạy và `pgds_lunar_note`. Cho các CPT này `capability_type` riêng để BTV vẫn xuất bản trực tiếp (không qua duyệt 2 cấp), hoặc chấp nhận chỉ QTV xuất bản |
| Meta box YouTube, cột danh sách | `meta-fields.php:1959-2128` | Giữ | Giữ màn hình gốc của CPT, chỉ gọt giao diện. Khi chặn `edit.php`, chỉ chặn cho `post_type=post` |
| Hẹn giờ qua `pgds_publish_scheduled_post` | `meta-fields.php:1464-1478` | Giữ | Với bài viết, bài hẹn giờ không hợp lệ hiện bị hạ về `draft`. Đề xuất đổi thành `pgds_returned` kèm ghi chú hệ thống |

### Bình luận độc giả và ghi chú biên tập mới

| Hạng mục | Vị trí | Tác động | Cách xử lý |
|---|---|---|---|
| Ghi chú dạng comment `pgds_note`/`pgds_event` | mới | **Rò rỉ** [giả định] | Lõi đếm mọi comment đã duyệt vào `comment_count`, feed, widget, màn kiểm duyệt và REST `/comments?type=`. Lưu ghi chú với `comment_approved` riêng, ví dụ `'pgds'`, rồi chặn ở `comments_clauses`, `comment_feed_where` và `rest_comment_query`. Viết test chứng minh không lộ ra ngoài |
| Quyền sửa comment | `editorial-roles.php:178-196` | Sửa | Hiện ai có `moderate_comments` cũng sửa hoặc xóa được. Ghi chú nên bất biến: chỉ người viết sửa được, trong 5 phút |
| Tự duyệt và xóa cache bình luận | `comments.php:22-34`, `pgds-cache-flush.php:124-144` | An toàn | Chỉ áp dụng cho type `''` và `comment` |

**Phương án thay thế:** lưu ghi chú trong bảng riêng hoặc post meta. Cách này tránh rò rỉ, nhưng mất API comment có sẵn. Chốt ở Phase 5.

### Media

Không có rủi ro mới. Phóng viên vẫn có `upload_files`. Quy tắc sửa và xóa attachment ở `editorial-roles.php:186-193` giữ nguyên. Ảnh vẫn xuất WebP như cũ.

### Thành viên và vai trò

| Hạng mục | Vị trí | Tác động | Cách xử lý |
|---|---|---|---|
| BTV mất `publish_posts`, giữ `edit_published_posts` | `editorial-roles.php:144-159` | Sửa | Bỏ `publish_posts` khỏi danh sách miễn trừ của editor. Cập nhật docblock |
| Badge menu, widget "Bài chờ duyệt", validator Quick Edit dựa trên `publish_posts` | `editorial-roles.php:538-630`; `meta-fields.php:1389, 1434` | **Vỡ** | BTV, người duyệt mới, sẽ mất badge và widget. Chuyển sang capability riêng: `pgds_review_posts` cho BTV và QTV, `pgds_publish_posts_final` cho QTV |
| Giới hạn vai trò khi thêm user | `editorial-roles.php:79-93` (chỉ trên `user-new.php`) | Sửa | Trang Thành viên mới phải tự áp dụng cùng danh sách cho phép |
| PV chỉ thấy bài của mình | chưa có | Mới | Danh sách mới thêm `author = me` khi user không có `edit_others_posts`. REST `/wp/v2/posts?status=...` cũng phải giới hạn tương tự [giả định: lõi đã chặn PV đọc bài nháp của người khác qua `edit_others_posts`] |

## 3. Năm việc phải làm trước khi bật

1. **Chặn đường tắt qua REST lõi.** [giả định] Lõi kiểm tra `publish_posts` cho `publish`, `future` và `private`, nhưng có thể cho bất kỳ ai sửa được bài đặt trạng thái tùy biến như `pgds_ready`. Như vậy PV có thể tự "duyệt" qua `/wp/v2/posts`. Thêm bộ lọc `wp_insert_post_data` từ chối mọi thay đổi `post_status` sang hoặc khỏi các trạng thái quy trình nếu không đi qua `pgds_transition_post()`.
2. **Gom validation vào endpoint chuyển trạng thái.** Endpoint gọi `wp_update_post` nên không đi qua `rest_pre_insert_post`. Endpoint phải tự gọi:
   - `pgds_pending_submission_errors_for_post()`
   - `pgds_validate_editorial_publish_post()`
   - kiểm tra YouTube
   - `pgds_reconcile_curation_rank_ownership()`
3. **Sửa các cổng dùng `publish_posts`** sang capability theo vai trò mới. Gồm badge, widget, enforcement, Lời Phật dạy và lịch vạn niên.
4. **Ẩn và khóa nút Publish/Update/Gửi duyệt của Gutenberg.** [giả định] Gutenberg không biết trạng thái tùy biến, và nút chính của nó gửi `pending`/`publish`. Với người không có `publish_posts`, bài đã xuất bản có thể hiện "Submit for Review": bấm vào là bài rút khỏi trang. Chặn ở server (việc 1) và ẩn ở giao diện, thay bằng thanh hành động của Tòa soạn.
5. **Cô lập ghi chú biên tập** khỏi số bình luận, feed, REST và màn kiểm duyệt. Viết test cho từng chỗ.

## 4. Rủi ro phụ [giả định, kiểm chứng ở Phase 0]

- **Đăng ký trạng thái mới** với `public=false`, `protected=true`, `exclude_from_search=false`. Lý do: các truy vấn `post_status => 'any'` ở `cpt-tax.php:319,385` và `cli-import.php:239,1034` sẽ bỏ sót bài nếu `exclude_from_search=true`.
- **Ngày đăng:** `wp_insert_post` cố định `post_date_gmt` khi bài rời `draft`/`pending`. Bài vào Chờ xuất bản có thể giữ ngày lúc duyệt chứ không phải lúc xuất bản. Endpoint publish phải đặt lại ngày cho đúng.
- **Xóa cache:** `pgds-cache-flush.php:173-205` xóa cache khi trạng thái cũ hoặc mới là `publish`, nên Gỡ bài (`publish` → `pgds_unpublished`) có xóa cache. Điều kiện là endpoint phải đổi trạng thái bằng `wp_update_post`, không ghi `$wpdb` trực tiếp.
- **Vị trí Tin nổi bật/Đọc nhiều:** chỉ bài `publish` mới chiếm vị trí. Bài Gỡ xuống vẫn giữ cờ và vị trí trong meta, nên khi xuất bản lại sẽ đẩy bài đang giữ vị trí ra. Cần báo trước trong hộp xác nhận "Xuất bản lại".
- **SEO:** hộp The SEO Framework vẫn nằm trong ngăn meta box dưới Gutenberg, nên ngăn này không biến mất hẳn. Đổi nhãn ngăn thành "SEO". Thanh SEO (TG/DG/I/F/A/R) đang nằm ở cột `edit.php`. Trang danh sách mới phải tự hiển thị nó, cần xác minh TSF có hàm công khai để dựng thanh này.
- **Quy tắc code:** comment trong `admin-ux.php:~664` ghi lại quy tắc của CLAUDE.md: "không import gói `@wordpress/*`, không build JS cho admin". Panel dựng bằng biến toàn cục `window.wp.plugins`/`wp.editor`/`wp.element` và khai báo dependency khi enqueue thì không import gì. **Cần bạn xác nhận cách hiểu này** trước Phase 4.

## 5. Test phải sửa

| Test | Lý do |
|---|---|
| `pending-menu-regression.php` | Dựa trên menu `menu-posts-{surface}` và badge theo `publish_posts` |
| `editorial-workflow-regression.php:83` ("editors can write, publish and update articles") | BTV không còn xuất bản. Thêm test cho từng ô của ma trận trạng thái và test chặn REST tự duyệt |
| `editorial-schedule-regression.php` | Dùng `pgds_meta_nonce`, Quick Edit, Bulk Edit, `pgds_surface` |
| `cms-editor-regression.php` | Form classic (`pgds_cms_editor_submit`), markup meta box, thông báo, URL giữ `pgds_surface`, đổi loại bài classic, nonce Lời Phật dạy |
| `compatibility-regression.php`, `release-contract-regression.sh` | Chưa đọc, rà ở Phase 0 |
