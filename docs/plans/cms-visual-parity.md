# Đối chiếu giao diện CMS với mockup (guard nghiệm thu EPIC #61)

Tài liệu này là tiêu chí pass/fail về giao diện cho các phase có màn hình PGDS tự dựng (#64, #65, #67) và cho lượt nghiệm thu EPIC. Kiểm chức năng (đúng nút, đúng quyền) vẫn theo "Xong khi" của từng issue; tài liệu này thêm điều kiện: **màn hình thật phải giống mockup**.

Nguồn sự thật: `DESIGN.md` (giá trị token, kích thước, thành phần) và mockup `docs/mockups/cms-admin/index.html`. Khi hai nguồn lệch nhau, `DESIGN.md` thắng và ghi lại chỗ lệch trong báo cáo.

## 1. Quy tắc

1. **Mặc định là FAIL.** Mọi khác biệt nhìn thấy được giữa màn hình thật và mockup cùng vai trò, cùng route, cùng viewport là FAIL, trừ khi nó nằm trong danh sách được phép ở mục 4.
2. **Kiro không tự duyệt khác biệt.** Nếu Kiro cho rằng một khác biệt là bắt buộc (giới hạn của WordPress), Kiro hỏi người dùng. Chỉ khi người dùng đồng ý mới thêm dòng vào mục 4 (kèm lý do và link PR), trong cùng PR.
3. **So cấu trúc, không so dữ liệu.** Tên người, tít bài, số đếm khác mockup là bình thường. Bố cục, thứ tự, nhãn chữ, màu, kích thước, bo góc, đổ bóng phải khớp.
4. Phase chỉ được merge vào `dev` khi bảng "Đối chiếu mockup" trong báo cáo Codex không còn dòng FAIL.

## 2. Cách Codex kiểm

Cho mỗi dòng của ma trận ở mục 3:

1. Mở mockup bằng file local `file:///C:/Users/thanh/Desktop/workspace/ws-cms-news-system/docs/mockups/cms-admin/index.html#<route>` và màn hình thật trên WordPress local, cùng vai trò, ở 1440x900 và 390x844.
2. Chụp cả hai: `<NN>-<role>-<slug>-mock-<1440|390>.png` và `<NN>-<role>-<slug>-real-<1440|390>.png`.
3. Đi qua checklist ở mục 3 bằng mắt, rồi đo các giá trị ở mục 5 bằng `getComputedStyle` / `getBoundingClientRect` trong trang thật (chạy JS qua browser use). Màu so chính xác theo `rgb()`; kích thước sai lệch tối đa ±1px.
4. Nếu có thể mở Edge với `--remote-debugging-port`, chạy `C:\Users\thanh\.impeccable\bin\0.1.31\impeccable.exe detect --json --cdp <port>` trên từng màn hình PGDS đã đăng nhập và đính kèm kết quả. Phát hiện nằm trong CSS/markup PGDS phải được Kiro sửa hoặc giải thích trong PR; phát hiện chỉ thuộc màn hình gốc của WordPress thì ghi lại, không tính FAIL.
5. Ghi vào báo cáo một bảng **Đối chiếu mockup**: màn hình, hạng mục, mong đợi, quan sát được, PASS / FAIL / ALLOWED (số dòng ở mục 4), tên ảnh.

Dữ liệu thử phải có ít nhất một bài ở mỗi trạng thái mà màn hình đó hiển thị (Đang viết, Bị trả lại có lý do, Chờ duyệt có giờ đăng đề xuất, Chờ xuất bản, Hẹn giờ, Đã xuất bản, Gỡ xuống, Thùng rác) để thấy đủ các dạng thanh tiến độ.

## 3. Ma trận màn hình

WP URL dùng cùng khóa trạng thái với mockup (`draft`, `returned`, `pending`, `ready`, `future`, `publish`, `unpublished`, `trash`); nếu code dùng slug khác, ghi vào báo cáo.

| # | Màn hình | Mockup `#<route>` | WordPress | Vai trò | Viewport | Phase |
| --- | --- | --- | --- | --- | --- | --- |
| S1 | Sidebar và topbar | `/bai-viet?role=<vai trò>` | `admin.php?page=pgds-articles` | PV, BTV, QTV | 1440 | #64 |
| S2 | Drawer điện thoại | `/bai-viet?role=btv&nav=open` | `admin.php?page=pgds-articles`, bấm nút menu | BTV | 390 | #64 |
| S3 | Danh sách chờ duyệt | `/bai-viet?role=btv&tab=pending` | `admin.php?page=pgds-articles&status=pending` | BTV | 1440, 390 | #65 |
| S4 | Danh sách bị trả lại | `/bai-viet?role=pv&tab=returned` | `…&status=returned` | PV | 1440, 390 | #65 |
| S5 | Danh sách chờ xuất bản | `/bai-viet?role=qtv&tab=ready` | `…&status=ready` | QTV | 1440, 390 | #65 |
| S6 | Bộ lọc trên điện thoại | `/bai-viet?role=btv&tab=pending`, bấm "Bộ lọc" | như S3, bấm "Bộ lọc" | BTV | 390 | #65 |
| S7 | Tòa soạn PV | `/toa-soan?role=pv` | `admin.php?page=pgds-newsroom` | PV | 1440, 390 | #65 |
| S8 | Tòa soạn QTV | `/toa-soan?role=qtv` | `admin.php?page=pgds-newsroom` | QTV | 1440, 390 | #65 |
| S9 | Thành viên | `/thanh-vien?role=qtv` | `admin.php?page=pgds-members` | QTV | 1440, 390 | #67 |
| S10 | Thành viên bị từ chối | `/thanh-vien?role=pv` | `admin.php?page=pgds-members` | PV | 1440 | #67 |
| S11 | Meta box PGDS trong editor | `/soan-bai?id=104&role=qtv` (chỉ phần "Thời gian xuất bản") | `post.php?post=<id>&action=edit` | BTV, QTV | 1440 | #66 |

### Checklist theo màn hình

**S1 Sidebar và topbar**
- Sidebar trắng 240px, viền phải 1px n-200; trên cùng logo vuông đen 32px chữ "PG" và tên "Tòa soạn PGDS"; dưới cùng khối tài khoản (tên, vai trò) trên một hairline.
- Mục menu đúng thứ tự theo vai trò (plan mục 5), cao 36px, icon 18px (Dashicons được phép, A8), chữ n-600; mục hiện tại nền n-100 chữ gần đen 500.
- Menu con trạng thái ngay dưới "Bài viết", thụt 21px sau đường dẫn 1px n-200, mục 30px chữ 13px n-500, số đếm 12px canh phải; mục cha không có số.
- Topbar 56px trắng, hairline dưới; ô tìm 240–420px nền n-50; chuông là icon button 36px, có chấm đỏ 8px khi có thông báo chưa đọc; nút "Viết bài" đen.
- Không còn admin bar đen, không còn màu xanh/xám đậm của admin WordPress gốc trên màn hình PGDS.

**S2 Drawer**
- Sidebar ẩn ở ≤960px (mốc gập menu của WordPress), nút menu 36px đầu topbar; mở ra drawer `min(300px, 86vw)` từ trái, đủ nhãn và menu con có số, đổ bóng Overlay trên scrim `rgba(0,0,0,.45)`, góc vuông sát mép. Trên 960px luôn là rail 240px đủ nhãn, mỗi mục menu con một dòng.
- Topbar 861–960px: nút menu đầu hàng rồi một hàng như cũ. ≤860px xuống dòng: hàng 1 nút menu, chuông, "Viết bài"; hàng 2 ô tìm full width.

**S3–S5 Danh sách bài**
- Tiêu đề trang là tên trạng thái (24px 700). Không có tab trạng thái trên trang.
- Hàng lọc bắt đầu từ mép trái danh sách, không thụt; ô tìm giãn hết chỗ trống; select tối thiểu 170px; BTV có ô "Gửi cho tôi".
- Danh sách là một bề mặt trắng bo 8px, viền n-200, không bóng; mỗi hàng 4 cột (thumbnail 88×58 xám có icon, tít + sa-pô + meta, tiến độ 200px, hành động 132px).
- Thanh tiến độ: nhãn trạng thái + "Bước n/3", 3 đoạn 6px chú thích PV · BTV · QTV; đoạn xong đen, đoạn hiện tại viền đen, đoạn trống n-200; "BTV trả lại": PV đen, BTV đỏ, nhãn đỏ; đã xuất bản: cả 3 xanh, "Hoàn tất".
- Meta có "Hẹn đăng <giờ>" với icon đồng hồ khi có giờ đề xuất; bài trả/gỡ có callout nền đỏ nhạt ghi lý do.
- Một nút hành động mỗi hàng, chỉ hàng đầu được nút đen; BTV/QTV có thanh SEO.
- 390px: hàng thành thumbnail + nội dung, tiến độ và nút xuống dưới; nút "Bộ lọc" full width thay hàng lọc (S6: mở ra các ô xếp chồng full width).

**S7–S8 Tòa soạn**
- Một bề mặt viền chia 3 hàng đợi theo vai trò bằng hairline dọc, mỗi hàng đợi dùng thanh tiến độ dạng gọn.
- Dưới đó 16px là hàng 2:1: panel "Thông báo" (chip icon 32px tròn, chữ, chấm đỏ chưa đọc, "Đánh dấu đã đọc") và panel "Lịch xuất bản" (cột giờ 64px, tít, pill trạng thái; trống thì "Chưa có bài nào được hẹn giờ.").
- 390px: các hàng đợi và hai panel xếp chồng.

**S9–S10 Thành viên**
- Bảng trong bề mặt trắng bo 8px; ô đầu avatar 30px + tên 600 + email muted; vai trò là select; trạng thái là pill có chấm; hành động là nút nhỏ có chữ ("Khóa" kiểu danger); hàng bị khóa chữ mờ.
- 390px: thẻ xếp chồng, ẩn hàng tiêu đề, select vai trò full width.
- S10: PV thấy trang từ chối theo đúng mockup (không phải trang lỗi trắng của WordPress).

**S11 Meta box PGDS** (chỉ phần PGDS tự dựng; phần còn lại là Gutenberg gốc)
- Ô "Đã duyệt" và "Giờ đăng đề xuất" dùng input 36px, viền n-300, bo 6px, nhãn 13px 600; radio "Ngay khi QTV xuất bản" / "Hẹn giờ" tô đen.
- Khi QTV mở bài có giờ đề xuất, nút gốc của WordPress đọc "Lên lịch" (không đòi khớp chữ "Lên lịch <giờ>" của mockup).
- Nút "Duyệt" (nút chính, đen), "Trả bài…" và "Gỡ bài" (kiểu danger: chữ đỏ, viền đỏ nhạt) cao 32px, bo 6px. "Trả bài…" và "Gỡ bài" mở ô lý do bắt buộc và hỏi xác nhận trước khi gửi.

## 4. Khác biệt được phép

| # | Khác biệt | Lý do |
| --- | --- | --- |
| A1 | Toàn bộ trình soạn (canvas, inserter, document sidebar, header, stepper Viết bài → Biên tập duyệt → Xuất bản) là Gutenberg gốc, không so với mockup | D2: mockup editor chỉ là bản vẽ thay cho UI gốc |
| A2 | Id/attribute của phần tử gốc WordPress (ví dụ `aria-controls="adminmenuwrap"` thay cho `sidebar`) | Dựng trên menu gốc của WordPress |
| A3 | Nút viền nét đứt, bộ chọn vai trò và công cụ review của mockup không có trên màn hình thật | Chỉ là công cụ review mockup |
| A4 | Dữ liệu (tên, tít, ảnh, số đếm, thời gian) | Mục 1, quy tắc 3 |
| A5 | Các màn hình gốc dưới "Kỹ thuật (wp-admin)" của QTV giữ giao diện WordPress | Ngoài phạm vi refactor giao diện |
| A6 | Thân trang Tòa soạn và Bài viết là placeholder trong Phase 2 | Phase 3 (#65) mới dựng; S3–S8 kiểm từ #65 |
| A7 | Khác biệt khử răng cưa chữ / render font giữa file local và WordPress | Không phải khác biệt thiết kế |
| A8 | Icon menu sidebar và drawer là Dashicons của WordPress thay cho icon nét mảnh của mockup. Vẫn phải cỡ 18px, màu theo chữ của mục (n-600 lúc thường, gần đen khi hover/hiện tại) và không đè lên nhãn | Người dùng duyệt ngày 29/11/2026, khi review Phase 2 (PR #72) |
| A9 | Nút "Nhập từ CSV (tùy chọn)" và hộp thoại CSV chưa có trên Thành viên | D7 và #67: CSV làm sau; thêm từng người với "Lưu và thêm người tiếp". Kiro quyết định theo ủy quyền của người dùng, 29/11/2026 |
| A10 | Liên kết bỏ qua (skip link) của WordPress ("Skip to main content", "Skip to toolbar") hiện khi nhấn Tab, kiểu nút chính gần đen 36px góc trên trái, che tạm nút menu trên điện thoại khi đang được focus | Mockup không vẽ skip link; giữ cho người dùng bàn phím (truy cập). Kiro quyết định theo ủy quyền của người dùng, 29/11/2026. |
| A11 | Topbar không có chuông và không có công tắc ngôn ngữ; CMS chỉ dùng tiếng Việt (wp-admin, trình soạn thảo và màn hình đăng nhập luôn tiếng Việt, bỏ qua ngôn ngữ riêng của tài khoản; trang công khai giữ ngôn ngữ của trang) | Người dùng yêu cầu, 29/11/2026. |
| A12 | Màn hình gốc lồng dưới Kỹ thuật (wp-admin): với QTV, Media, Trang, Thành viên WordPress, Giao diện, Plugin, Công cụ, Cài đặt, SEO và menu plugin khác là sub-menu của "Kỹ thuật (wp-admin)", chỉ mở khi đang ở một màn hình gốc; trang con của màn hình hiện tại lồng thêm một cấp | Người dùng yêu cầu khi nghiệm thu, 29/11/2026. |
| A13 | Phân trang danh sách bài dạng nút: nút 36px "‹ Trang trước" và "Trang sau ›" kẹp hai bên, giữa là số trang (trang đầu, trang cuối, trang hiện tại ±1, "…" cho khoảng trống), trang hiện tại nền gần đen; nút ở biên bị vô hiệu thay vì biến mất; ≤600px chỉ còn "n / tổng" giữa hai nút | Người dùng yêu cầu khi nghiệm thu, 29/11/2026. |
| A14 | Thêm thành viên đặt mật khẩu trực tiếp thay cho link kích hoạt của mockup: drawer có ô **Mật khẩu** (chữ đọc được, "Tạo ngẫu nhiên", "Sao chép"); hộp "Đã thêm thành viên" hiện tên đăng nhập, mật khẩu và địa chỉ đăng nhập; "Đặt lại MK" mở hộp thoại "Đặt mật khẩu mới cho …" thay cho link đặt lại. Không có chữ Zalo/Messenger, không "hết hạn sau 72 giờ" | Người dùng yêu cầu, 29/11/2026 (D7). |

## 5. Giá trị đo (trang thật, viewport 1440 trừ khi ghi khác)

| Hạng mục | Mong đợi |
| --- | --- |
| `font-family` của body và mọi chữ PGDS | bắt đầu bằng `Inter` |
| Nền trang | `rgb(250, 250, 250)` |
| Bề mặt (sidebar, topbar, list, panel, card, input) | nền `rgb(255, 255, 255)`, viền `1px solid rgb(228, 228, 231)` (input, select: `rgb(212, 212, 216)`) |
| Sidebar | rộng 240px; link `rgb(82, 82, 91)`; mục hiện tại nền `rgb(244, 244, 245)`, chữ `rgb(24, 24, 27)` |
| Menu con | cao 30px, chữ 13px `rgb(113, 113, 122)`; số 12px |
| Topbar | cao 56px; ô tìm cao 36px, nền `rgb(250, 250, 250)`, rộng 240–420px |
| Nút chính ("Viết bài", "Gửi duyệt") | nền `rgb(24, 24, 27)`, chữ `rgb(250, 250, 250)`, cao 36px (nhỏ 32px), bo 6px |
| Input, select, nút thường | cao 36px, bo 6px |
| List, panel, card, hàng đợi | bo 8px, `box-shadow: none` |
| Đoạn tiến độ | cao 6px, cách 3px, bo 4px; xong `rgb(24, 24, 27)`; trống `rgb(228, 228, 231)`; trả/gỡ `rgb(220, 38, 38)`; xuất bản `rgb(22, 163, 74)`; chú thích 11px |
| Pill trạng thái | cao 22px, chấm 6px: nháp `rgb(161, 161, 170)`, trả lại `rgb(220, 38, 38)`, chờ duyệt `rgb(217, 119, 6)`, chờ xuất bản `rgb(37, 99, 235)`, hẹn giờ `rgb(124, 58, 237)`, đã xuất bản `rgb(22, 163, 74)`, gỡ `rgb(63, 63, 70)`, thùng rác `rgb(212, 212, 216)` |
| Focus | `:focus-visible` có `box-shadow` `0 0 0 2px #fff, 0 0 0 4px #18181b` |
| Drawer (390x844) | rộng 300px, scrim `rgba(0, 0, 0, 0.45)`, `inert` khi đóng |
| Màu | không có hue nào ngoài màu trạng thái, lỗi và chấm chưa đọc (Meaning-Only Colour Rule trong `DESIGN.md`) |

## 6. Test tự động đi kèm

Phase #64 thêm `tools/tests/admin-design-tokens-regression.php`, chạy trong CI: đọc CSS admin PGDS và khẳng định các custom property màu, bo góc, khoảng cách bằng đúng giá trị trong frontmatter của `DESIGN.md`, và `font-family` gốc bắt đầu bằng `Inter`. Phase sau thêm token hay CSS mới thì cập nhật test này trong cùng PR.
