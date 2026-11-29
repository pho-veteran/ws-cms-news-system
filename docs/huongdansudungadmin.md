# Hướng dẫn sử dụng Tòa soạn PGDS

Tòa soạn PGDS là trang quản trị của báo Phật giáo và Đời sống. Mỗi người dùng một trong ba vai trò:

| Vai trò | Làm gì |
| --- | --- |
| **Phóng viên (PV)** | Viết bài, gửi duyệt, sửa bài bị trả lại. Chỉ thấy bài của mình. |
| **Biên tập viên (BTV)** | Duyệt bài, trả bài kèm lý do, sửa bài đang hiển thị, gỡ bài, đăng Lời Phật dạy, duyệt bình luận. |
| **Quản trị viên (QTV)** | Xuất bản và lên lịch bài đã duyệt, quản lý thành viên, phần kỹ thuật. |

Một bài đi qua ba bước: **PV viết → BTV duyệt → QTV xuất bản**. Thanh tiến độ trên mỗi bài (PV · BTV · QTV) cho biết bài đang ở bước nào.

> Giao diện có thể hiện tên nút gốc của WordPress bằng tiếng Anh. Tài liệu ghi cả hai: **Gửi duyệt** (*Submit for Review*), **Lưu nháp** (*Save draft*), **Đăng** (*Publish*), **Lên lịch** (*Schedule*), **Lưu** (*Save*).

---

## 1. Phóng viên: bắt đầu trong 5 phút

*(Phần này vừa một trang in. Hình minh họa ở mục 1.1.)*

1. **Đăng nhập.** QTV tạo tài khoản và đưa bạn **tên đăng nhập**, **mật khẩu** và địa chỉ đăng nhập. Vào địa chỉ trang quản trị (`…/wp-admin`) và đăng nhập. Quên mật khẩu thì nhờ QTV bấm **Đặt lại MK** để đặt mật khẩu mới cho bạn.
2. **Tòa soạn** là trang đầu tiên. Ba cột: **Cần sửa lại** (bài BTV trả về), **Đang viết**, **Đã gửi, đang chờ**. Dưới đó là **Thông báo** (chấm đỏ là chưa đọc) và **Lịch xuất bản**.
3. **Viết bài.** Bấm nút đen **Viết bài** góc trên bên phải, chọn loại: **Bài viết** (tin thường), **E-magazine**, **Video** hoặc **Vietnam Buddhism** (tiếng Anh). Bài chỉ được tạo khi bạn bấm Lưu.
4. **Điền bài:**
   - **Tít**: dòng tiêu đề trên cùng của trình soạn. **Nội dung**: gõ ngay bên dưới.
   - Kéo xuống khung **Nội dung và hiển thị PGDS**: chọn **Chuyên mục bài viết (bắt buộc)**, điền **Sa-pô**.
   - **Ảnh**: ảnh bìa ở **Ảnh đại diện** (*Set featured image*) cột phải; ảnh trong bài dùng khối **Ảnh**, nhớ ghi chú thích và nguồn. Bài **Video** cần link YouTube.
   - **Gửi cho**: ô **Biên tập viên nhận bài**. Để **Ban biên tập** nếu ai trực cũng được, hoặc chọn đúng BTV phụ trách.
5. **Gửi duyệt.** Bấm nút xanh **Gửi duyệt** (*Submit for Review*) góc trên, rồi bấm lại nút đó trong bảng hiện ra. Bài phải có tít, sa-pô, nội dung và chuyên mục mới gửi được. Chưa xong thì bấm **Lưu nháp**.
6. **Xem bài bị trả.** Khi BTV trả bài, bạn thấy:
   - chấm đỏ ở chuông và dòng "… đã trả bài … kèm ghi chú" trong **Thông báo**;
   - bài ở cột **Cần sửa lại** và ở **Bài viết → Bị trả lại**, nhãn đỏ **BTV trả lại**, ô hồng ghi **lý do** của BTV;
   - trong trình soạn, bấm biểu tượng **Ghi chú** (bong bóng lời thoại, góc trên) để đọc ghi chú "Trả bài: …".
7. **Sửa và gửi lại.** Bấm **Sửa bài**, sửa theo lý do, bấm **Gửi duyệt** lần nữa. Ô **Gửi cho** giữ người nhận cũ. Bài về **Chờ duyệt**, lý do cũ được xóa.

Sau khi BTV duyệt, bài sang **Chờ xuất bản**; QTV đăng hoặc hẹn giờ. Bạn theo dõi ở cột **Đã gửi, đang chờ** và **Bài viết → Đã xuất bản**.

### 1.1. Hình minh họa cho Phóng viên

![Tòa soạn của Phóng viên: Cần sửa lại, Đang viết, Đã gửi đang chờ](image/admin-guide/pv-01-toa-soan.png)

![Nút Viết bài mở hộp chọn loại bài](image/admin-guide/pv-02-viet-bai.png)

![Khung Nội dung và hiển thị PGDS: Gửi cho, Loại nội dung, Chuyên mục bài viết](image/admin-guide/pv-03-gui-cho.png)

![Danh sách Bị trả lại: nhãn BTV trả lại và lý do của BTV](image/admin-guide/pv-04-bi-tra-lai.png)

![Ghi chú "Trả bài: …" trong trình soạn](image/admin-guide/pv-05-ghi-chu.png)

Trên điện thoại, danh sách xếp thành thẻ; bấm nút ☰ góc trái để mở menu.

![Bị trả lại trên điện thoại](image/admin-guide/pv-06-bi-tra-lai-390.png)

---

## 2. Biên tập viên

**Hàng đợi.** **Bài viết** mở sẵn danh sách **Chờ duyệt**. Bật ô **Gửi cho tôi** để chỉ xem bài PV gửi đích danh cho bạn. Trên **Tòa soạn**: **Gửi cho bạn**, **Chờ duyệt, cả ban**, **Đã duyệt, chờ QTV**. Lọc thêm theo loại bài, chuyên mục, tác giả.

![Danh sách Chờ duyệt của BTV, có ô Gửi cho tôi](image/admin-guide/btv-01-cho-duyet.png)

**Duyệt.** Mở bài, kéo xuống phần **Thời gian xuất bản** trong khung PGDS. Chọn **Ngay khi QTV xuất bản**, hoặc **Hẹn giờ** rồi nhập **Giờ đăng đề xuất**. Bấm **Duyệt bài**. Bài sang **Chờ xuất bản**; giờ đề xuất hiện trong **Lịch xuất bản** của QTV. Nút xanh *Submit for Review* ở góc trên chỉ lưu thay đổi, không duyệt bài.

![Duyệt bài với Giờ đăng đề xuất](image/admin-guide/btv-02-duyet.png)

**Trả bài.** Bấm **Trả bài…**, chọn lý do nhanh (Thiếu nguồn ảnh, Sa-pô quá dài, …) hoặc tự viết vào ô **Lý do** (bắt buộc), bấm **Trả bài**. Bài về **Bị trả lại**, PV nhận thông báo, lý do được lưu thành ghi chú trong bài.

![Hộp Trả bài cho tác giả](image/admin-guide/btv-03-tra-bai.png)

**Sửa bài đang hiển thị.** Mở bài từ **Đã xuất bản**, sửa, bấm **Lưu** (*Save*) góc trên. Bài vẫn hiển thị, bạn đọc thấy bản mới ngay.

**Gỡ bài.** Trong bài đang hiển thị, bấm **Gỡ bài…**, ghi lý do (bắt buộc), bấm **Gỡ bài**. Bài biến khỏi trang đọc (link trả về "không tìm thấy"), nằm ở **Gỡ xuống**, PV nhận thông báo kèm lý do. Muốn đăng lại thì báo QTV.

![Hộp Gỡ bài khỏi trang](image/admin-guide/btv-04-go-bai.png)

**Lưu ý khi duyệt:**
- Bài **Video** phải có link YouTube hợp lệ, nếu không hệ thống báo "Chưa duyệt. Bài Video cần có video YouTube hợp lệ."
- Bài **E-magazine** có **Checklist E-magazine** (ảnh bìa, chú thích, tác giả, nguồn ảnh, tiêu đề chương). Đây chỉ là nhắc nhở, không chặn lưu hay duyệt. Năm mẫu trình bày E-magazine nằm ở nút **+** → **Patterns** → **PGDS E-magazine**, và chỉ có trong bài E-magazine.

**Lời Phật dạy.** Menu **Lời Phật dạy** → **Thêm lời dạy**. Nhập tiêu đề và **Video YouTube** (bắt buộc khi đăng), bấm **Đăng** (*Publish*). BTV đăng thẳng, không qua QTV. Bạn đọc bấm vào lời dạy sẽ mở video trên YouTube.

**Bình luận.** Menu **Bình luận**: duyệt, trả lời, đánh dấu spam hoặc xóa bình luận của bạn đọc.

![Menu trên điện thoại: bấm ☰ để mở, Esc hoặc bấm ra ngoài để đóng](image/admin-guide/btv-05-menu-390.png)

---

## 3. Quản trị viên

**Chờ xuất bản.** **Bài viết** mở sẵn **Chờ xuất bản**. Dòng **Hẹn đăng 09:30 · 02/12** là giờ BTV đề xuất. **Tòa soạn** có **Chờ xuất bản**, **Hẹn giờ**, **Đã gỡ** và **Lịch xuất bản**.

![Tòa soạn của QTV](image/admin-guide/qtv-01-toa-soan.png)

![Danh sách Chờ xuất bản](image/admin-guide/qtv-02-cho-xuat-ban.png)

**Lên lịch / Xuất bản.** Mở bài:
- Có giờ đề xuất: ngày đăng đã được điền sẵn, nút xanh đọc **Lên lịch** (*Schedule*). Bấm, rồi bấm **Lên lịch** lần nữa để xác nhận. Bài sang **Hẹn giờ** và tự lên trang đúng giờ. Muốn đổi giờ, sửa ngày đăng ở cột phải trước khi bấm.
- Không có giờ đề xuất: nút đọc **Đăng** (*Publish*). Bấm hai lần (nút và xác nhận), bài lên trang ngay.
- Bài **Gỡ xuống** cần đăng lại: mở bài, bấm **Đăng**. Ghi chú gỡ được xóa.

![Bài có giờ đề xuất: nút Lên lịch (Schedule)](image/admin-guide/qtv-03-len-lich.png)

**Thành viên.**
- **Thêm:** bấm **Thêm thành viên**, nhập **Họ và tên**, **Email**, **Tên đăng nhập** (bỏ trống thì tự tạo từ email), chọn vai trò, **Nhóm / lớp** (không bắt buộc) và **Mật khẩu** (ít nhất 8 ký tự; bấm **Tạo ngẫu nhiên** để có mật khẩu 16 ký tự). Bấm **Tạo tài khoản**. Hộp **Đã thêm thành viên** hiện **tên đăng nhập**, **mật khẩu** và **địa chỉ đăng nhập**, mỗi dòng có nút **Sao chép**: tự gửi cho người đó. Mật khẩu chỉ hiện một lần; tòa soạn không gửi email. Bấm **Thêm người tiếp theo** để thêm tiếp, hoặc **Xong**.
- **Đổi vai trò:** chọn vai trò mới ở ô trong dòng của người đó; lưu ngay (có thông báo nhỏ). Bạn không đổi được vai trò của chính mình.
- **Đặt lại mật khẩu:** bấm **Đặt lại MK** ở dòng của người đó, nhập mật khẩu mới (hoặc **Tạo ngẫu nhiên**), bấm **Lưu mật khẩu**. Mật khẩu mới hiện một lần với nút **Sao chép**; mọi phiên đăng nhập của người đó bị đăng xuất. Đặt lại mật khẩu của chính bạn thì bạn phải đăng nhập lại. Tài khoản đang khóa không có nút này: mở khóa trước.
- **Khóa:** bấm **Khóa**, xác nhận. Người đó bị đăng xuất và không đăng nhập được nữa; bài cũ vẫn giữ tên tác giả. **Mở khóa** để cho dùng lại. Khóa thay cho xóa tài khoản.
- Chưa có nhập danh sách từ CSV: thêm từng người.

![Thành viên](image/admin-guide/qtv-04-thanh-vien.png)

**Kỹ thuật (wp-admin).** Mục cuối menu, chỉ QTV có. Đây là các màn hình gốc của WordPress: Media, Trang, Giao diện, Plugin, Cài đặt, Người dùng, Công cụ. PV và BTV không vào được các màn hình này (hệ thống báo "Trang này không dành cho tài khoản của bạn"). Thông tin pháp lý ở chân trang phải được điền trước khi phát hành; nếu thiếu, Tòa soạn của QTV hiện nhắc **Điền ngay**.

---

## 4. Hỏi nhanh

| Tình huống | Làm gì |
| --- | --- |
| Bấm **Gửi duyệt** nhưng bài vẫn ở **Đang viết** | Thiếu tít, sa-pô, nội dung hoặc chuyên mục. Đọc thông báo hiện trong trình soạn rồi bổ sung. |
| PV không thấy nút **Đăng** | Đúng như thiết kế: chỉ QTV xuất bản bài viết. |
| Mở bài thấy WordPress báo bài đang được người khác sửa | Người khác đang mở bài. Đợi họ đóng trình soạn (khoảng 2–3 phút sau khi họ rời đi), hoặc chọn tiếp quản nếu chắc họ đã xong. |
| Bài hẹn giờ của mình không bấm vào được ở Tòa soạn (PV) | Bình thường: PV không mở được bài đã lên lịch hoặc đã đăng; nhờ BTV nếu cần sửa. |
| Không đăng nhập được, báo "Tài khoản này đã bị khóa" | Liên hệ QTV. |
