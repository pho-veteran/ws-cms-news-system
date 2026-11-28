# Tham khảo UX CMS Sóng Trẻ

Khảo sát ngày 28/11/2026 bằng tài khoản hiển thị “Báo mạng điện tử k43”, theo phạm vi phóng viên. Đây là ảnh chụp hành vi giao diện tại thời điểm khảo sát; nhãn nút không chứng minh quyền thực thi phía máy chủ. Không thử các thao tác chuyển trạng thái, lưu, gửi hoặc xóa. Những chỗ chưa xác minh được ghi rõ, không coi là đặc tả đã kiểm chứng.

**Sự cố cần người dùng quyết định:** nhấn “Thêm mới” một lần từ danh sách đã chuyển ngay tới `/news/update?id=37102`, biểu mẫu trống; số “Bài đang viết” tăng từ 17 lên 18. Điều này là bằng chứng mạnh hệ thống tự tạo một bản nháp khi mở tạo mới, dù chưa nhập, lưu hoặc gửi gì. Không sửa hay xóa bản nháp này. Khi mở danh sách `status=0`, phần kết quả hiển thị trống dù bộ đếm là 18; không xác nhận được hàng không tiêu đề hay ID 37102 trong danh sách. Không mở tạo mới lần nữa.

Browser-use REPL không gắn được trình duyệt vì `browser access host is unavailable`; dùng `orca computer` trên đúng cửa sổ Edge đã đăng nhập. Cây accessibility của bản nháp mới có lúc trống; thao tác cuộn nền bị từ chối và không được cấp quyền đưa cửa sổ lên trước. Vì vậy một số màn hình và tùy chọn chưa được khảo sát đầy đủ. Một số thông tin về màn hình tạo bài bên dưới là bối cảnh được giao, phân biệt với biểu mẫu bản nháp và bài xuất bản đã quan sát.

## Sơ đồ màn hình

| URL tương đối | Mục đích và thành phần chính |
|---|---|
| `/news?status=0` | Bài đang viết; bộ đếm 18 sau sự cố, bộ lọc tiêu đề/chuyên mục; kết quả đang hiển thị trống. |
| `/news?status=1` | Bài bị trả lại; đếm 0; cùng khung tìm kiếm và vùng kết quả trống. |
| `/news?status=2` | Bài chờ duyệt; đếm 0; cùng khung danh sách. |
| `/news?status=3` | Bài chờ xuất bản; đếm 0; cùng khung danh sách. |
| `/news?status=4` | Bài đã xuất bản; đếm 666, danh sách có nội dung và phân trang 10 bài. |
| `/news?status=5` | Bài gỡ xuống; đếm 15; nội dung chi tiết chưa quan sát được do trang/cây accessibility tải không ổn định. |
| `/news?status=6` | Thùng rác; đếm 0; chưa mở được danh sách sau khi cây trang bị rỗng. |
| `/news/create` | Điểm vào tạo bài theo liên kết; **mở có thể tạo ngay bản nháp** và chuyển sang URL update. |
| `/news/update?id=…` | Biểu mẫu biên tập; bản nháp mới 37102 và một bài xuất bản 36863 được mở chỉ để đọc. |
| `/category/index` | Danh sách chuyên mục: #, tên, chuyên mục cha, sắp xếp, chức năng; có menu bánh răng từng hàng. |
| `/tags/index` | Danh sách tag: #, Tag Name, Sắp xếp, Link tag, show_top, Sửa; bộ lọc trong đầu bảng, sắp xếp và phân trang; 15.442 mục, 20/trang lúc xem. |
| `/audio/index` | Tài khoản này nhận `Forbidden (#403)`, “Bạn không được phép truy cập chức năng này.” |
| `/comment/index?&CommentSearch[status]=0` | Bình luận chờ duyệt; tab Đã duyệt (`status=1`), Đã xóa (`status=2`), lọc tiêu đề/chuyên mục, chọn hàng, Duyệt/Xóa hàng loạt và Duyệt/Xóa/Sửa từng hàng. Nội dung hàng có bình luận, người gửi, email, bài, chuyên mục, thời gian; 333 mục chờ duyệt lúc xem. Không thao tác các nút này. |
| `/user-info/update`, `/user-info/change-password` | Liên kết Thông tin tài khoản và Thay đổi mật khẩu trong menu tài khoản; menu còn có Đăng xuất. Không mở hoặc thay đổi. |

## Trạng thái và chuyển tiếp

Các số 0–6 là giá trị bộ lọc trong URL, lần lượt: đang viết, bị trả lại, chờ duyệt, chờ xuất bản, đã xuất bản, gỡ xuống, thùng rác. Sơ đồ hợp lý để thiết kế là PV soạn → gửi duyệt → BTV duyệt/chuyển xuất bản → xuất bản; BTV có thể trả bài để sửa. Đây là **suy luận**, không phải chuyển tiếp được thử nghiệm.

| Từ → đến dự kiến | Nút nhìn thấy | Ai / độ chắc chắn |
|---|---|---|
| Tạo → đang viết | Mở Thêm mới | Tài khoản khảo sát; thực tế số nháp tăng và xuất hiện URL update trống. |
| Nháp → lưu nháp | Lưu lại | Hiển thị trên bản nháp; đích thực tế chưa thử. |
| Nháp → chờ duyệt | Chờ duyệt | Hiển thị trên bản nháp; suy ra từ nhãn, chưa thử. |
| Nháp → chờ xuất bản / đã xuất bản | Chờ xuất bản / Xuất bản | Cả hai nút hiển thị trên bản nháp với tài khoản này; không chứng minh được PV có thể thực hiện. |
| Đã xuất bản → trả lại PV / chờ duyệt | Trả lại PV / Trả lại chờ duyệt | Hiển thị trong bài xuất bản; đích và quyền thực tế chưa kiểm chứng. |
| Đã xuất bản → gỡ xuống | Gỡ tin | Hiển thị trong bài xuất bản; suy luận theo nhãn, chưa thử. |
| Bất kỳ → thùng rác / khôi phục | Chưa biết | Chưa đọc được menu hàng và không thử thao tác. |

Không đủ bằng chứng để quy định vai trò được phép thực hiện từng cạnh hay hệ thống có bắt buộc đi qua mọi bước. Bài đã xuất bản hiển thị lịch sử chỉnh sửa với tài khoản, hành động và thời gian, cùng liên kết chi tiết; mẫu có các mục Lưu nháp, Đã xuất bản, Chỉnh sửa. Không suy diễn thứ tự từ thời gian hiển thị bất thường.

## Biểu mẫu bài viết

Biểu mẫu hai cột. Bản nháp quan sát được nút Lưu lại, Chờ duyệt, Chờ xuất bản, Xuất bản; bài xuất bản thay bằng Lưu lại, Trả lại PV, Trả lại chờ duyệt, Gỡ tin, lặp lại ở cuối. Cảnh báo: ảnh dưới 2 MB, tốt nhất dưới 500 KB; gợi ý squoosh.app để tối ưu ảnh. Bản tạo theo bối cảnh được giao có TinyMCE; bài xuất bản xác nhận TinyMCE với định dạng, liên kết, ảnh, video, mã nguồn, toàn màn hình và đếm từ.

| Trường / nhóm | Kiểu / lựa chọn quan sát | Bắt buộc |
|---|---|---|
| Tiêu đề | Văn bản một dòng | Chưa xác minh |
| Mô tả | Văn bản nhiều dòng (sapo) | Chưa xác minh |
| Nội dung | Rich text TinyMCE | Chưa xác minh |
| Tùy chỉnh trang chi tiết | Mở rộng: Tiêu đề trang chi tiết, Mô tả trang chi tiết, Slug | Chưa xác minh |
| Nguồn, Bút danh | Văn bản một dòng | Chưa xác minh |
| Hỗ trợ SEO: Từ khóa | Ô nhập tag/từ khóa | Chưa xác minh |
| Tùy chỉnh google SEO | Mở rộng: Thẻ Title, Thẻ Description, Thẻ Keyword | Chưa xác minh |
| Tin liên quan | Chọn chuyên mục, ô Từ khóa tìm kiếm | Chưa xác minh |
| Thảo luận | Danh sách trao đổi, ô “Type a message here...”, nút gửi hình máy bay | Chưa xác minh; không gửi |
| Ảnh đại diện | Xem ảnh / chọn tệp | Chưa xác minh; không tải lên |
| Bạn muốn gửi bài này cho ai? | Combo “Chọn người gửi ...”, danh sách có cả tài khoản cá nhân và nhóm/lớp; ví dụ Ban Truyền Thông, Báo mạng điện tử CLC K43, Báo mạng điện tử k43, CLB Truyền hình sinh viên STV. Có thanh cuộn; không thấy nhãn vai trò, chưa khảo sát toàn bộ. | Chưa xác minh |
| Chuyên mục | Select; bài mẫu đang là Diễn đàn | Chưa xác minh; chưa liệt kê hết lựa chọn |
| Tùy chỉnh | Checkbox Bài ảnh, Bài video, Bài emagazine, Tin hot, Tin nổi bật, Cho phép comment | Chưa xác minh |
| Layout hiển thị | Select; giá trị hiện tại Bài viết | Chưa xác minh; danh sách lựa chọn chưa đọc hết |
| Lịch sử chỉnh sửa | Danh sách hành động, tác giả, thời điểm và liên kết chi tiết trên bài đã xuất bản | Không phải trường nhập |

Không có bằng chứng đủ để khẳng định trường nào bắt buộc: không gửi biểu mẫu để kích hoạt xác thực. Không thay đổi checkbox/select hay nội dung. Chưa xác nhận tất cả trường của bản tạo giống bản chỉnh sửa.

## Danh sách và cộng tác

Mỗi hàng bài đã xuất bản gồm ảnh nhỏ, tiêu đề liên kết tới biểu mẫu sửa, URL công khai dạng văn bản, sapo, nhãn chuyên mục, tác giả, thời gian, lượt xem và nút bánh răng. Có tìm theo tiêu đề, chọn chuyên mục, nút tìm; phân trang 10 bài. Thanh bên đếm theo trạng thái nhưng danh sách nháp trống dù đếm 18, cần làm rõ phạm vi đếm/quyền/lỗi tải. Tiêu đề chung vẫn là “Danh sách tin nháp” và nhãn “Tin lưu nháp” ngay cả khi đang xem bài xuất bản, dễ gây nhầm lẫn. Menu bánh răng không mở được bằng thao tác nền, nên chưa biết các mục.

Thảo luận nằm ngay trong bài, có ô gửi và vùng lịch sử; bài mẫu không hiện trao đổi. Người nhận được chọn ngay trong thông tin chung; danh sách gồm cả cá nhân và nhóm nhưng không hiển thị vai trò trong phần đã thấy. Chưa biết thông báo được gửi lúc nào, có thông báo đọc/chưa đọc hay lý do trả bài bắt buộc không; không có mẫu bài bị trả lại để xem ghi chú. Bình luận độc giả là luồng kiểm duyệt riêng, không nên nhầm với thảo luận nội bộ.

Nút “Viết gì hôm nay?” trên danh sách và “Sự kiện nổi bật?” trên biểu mẫu có hiển thị; chưa mở/đọc được nội dung do giới hạn thao tác nền. Không thể kết luận đó là gợi ý đề tài hay chức năng khác.

## Gợi ý cho thiết kế mới

- Giữ hàng đợi theo trạng thái có số lượng, lọc tiêu đề/chuyên mục, đường tới bài công khai và thao tác biên tập trong cùng ngữ cảnh.
- Giữ trao đổi, người nhận và lịch sử hành động cạnh bài; làm rõ vai trò người nhận, thông báo và lý do trả bài. Tách bình luận độc giả khỏi trao đổi nội bộ.
- Chỉ hiển thị hành động được cấp quyền, giải thích bước kế tiếp và trạng thái thực; xác thực quyền trên máy chủ. Các nút xuất bản hiển thị với tài khoản PV không đủ chứng minh quyền.
- Tránh tạo bản nháp ngầm khi chỉ mở biểu mẫu; thông báo rõ khi bản ghi được tạo, có trạng thái lưu và đường xử lý bản nháp rỗng. Đồng bộ bộ đếm với danh sách hoặc giải thích phạm vi.
- Thay nhãn danh sách cố định “tin nháp” theo trạng thái đang xem; đặt tên rõ thay cho biểu tượng bánh răng đơn độc, thông báo rỗng và lỗi tải rõ ràng. Dùng tiếng Việt thống nhất cho placeholder và SEO.
- Giữ khuyến nghị kích thước ảnh, nhưng hỗ trợ nén/kiểm tra tự động và chỉ rõ giới hạn; phân nhóm tùy chọn nâng cao để biểu mẫu sinh viên gọn hơn.

## Ảnh chụp

Các đường dẫn nằm ngoài repository tại `%TEMP%\songtre-research\`:

- `01-form.png` — bản nháp trống, các nút trạng thái và bộ đếm 18.
- `02-drafts.png` — danh sách đang viết trống dù số đếm 18.
- `03-categories.png` — bảng chuyên mục.
- `04-audio-403.png` — từ chối truy cập Audio.
- `05-tags.png` — bảng tag và bộ lọc.
- `06-published-edit.png` — biểu mẫu một bài đã xuất bản.

## Câu hỏi còn mở

1. ID 37102 có xuất hiện trong danh sách khác hoặc ở trang nào, và chủ tài khoản muốn xử lý bản nháp đó thế nào?
2. Vì sao bộ đếm nháp khác danh sách, số đếm thuộc toàn hệ thống hay chỉ người dùng? Trạng thái 5 và 6 thực sự hiển thị gì?
3. Menu bánh răng có những hành động nào theo từng trạng thái? Nút Viết gì hôm nay/Sự kiện nổi bật thực sự làm gì?
4. Trường bắt buộc, toàn bộ lựa chọn chuyên mục/layout và người nhận, quyền của PV/BTV/admin, cùng kiểm tra quyền phía máy chủ là gì?
5. Lý do trả bài được nhập, lưu và thông báo ở đâu? Thảo luận có thông báo, người nhận, đọc/chưa đọc, lịch sử hay tệp đính kèm không?
6. Các hành động trên bài xuất bản có tạo phiên bản nháp riêng hay thay đổi bài công khai ngay? Quy trình duyệt, lịch xuất bản, khôi phục/gỡ và phân quyền Audio cần được xác minh trong môi trường thử nghiệm.
