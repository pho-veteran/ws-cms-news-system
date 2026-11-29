# Goal: thực hiện toàn bộ EPIC #61 "Refactor admin CMS Tòa soạn PGDS"

Dán nguyên văn khối dưới đây làm goal cho Kiro. Mọi link artifact trong issue trỏ tới branch `dev`.

```text
GOAL: Hoàn thành EPIC #61 (https://github.com/pho-veteran/ws-cms-news-system/issues/61): làm các sub-issue #62 → #68, mỗi sub-issue một PR vào branch `dev`, merge vào `dev` khi đạt chuẩn nghiệm thu, nghiệm thu toàn bộ EPIC trên `dev`, rồi mở PR `dev` → `main` và DỪNG để người dùng duyệt. Không merge vào `main`.

AI LÀM GÌ:
- Kiro (agent này) điều phối và thực hiện toàn bộ việc code bằng sub-agent của Kiro, chạy song song khi được:
  - context-gatherer: đọc issue, artifact, code; trả bản đồ file/hàm cần sửa và test cần đổi.
  - general-task-execution: cài đặt, sửa test, chạy test local. Giao mỗi agent một phạm vi file rõ ràng để không giẫm lên nhau.
  - semantic_reviewer: review diff của từng PR.
  - validation: kiểm nhanh PR so với "Việc cần làm" / "Xong khi" của issue.
- Codex CHỈ dùng để kiểm chứng giao diện bằng browser use. Gọi qua Orca: `orca orchestration worker-start --environment local --agent codex --worktree current --spec-file <brief>`. Codex điều khiển trình duyệt bằng node REPL của nó, trên môi trường local, KHÔNG dùng profile Edge cá nhân của người dùng, KHÔNG sửa file trong repo ngoài báo cáo kiểm chứng.

NGUỒN SỰ THẬT (đọc trên branch dev, không tự suy ra khác):
- Kế hoạch: docs/plans/admin-cms-redesign.md (D1–D13; trạng thái mục 4; route mục 5; màn hình mục 6; phase mục 7; rủi ro mục 8)
- Rà soát rủi ro: docs/plans/admin-cms-migration-audit.md (mục 0 ghi rủi ro nào còn hiệu lực)
- Design system: DESIGN.md, PRODUCT.md, .impeccable/design.json
- Mockup: docs/mockups/cms-admin/index.html (route và vai trò ghi trong từng issue). Màn hình PGDS tự dựng phải GIỐNG mockup, không chỉ tham khảo.
- Guard giao diện: docs/plans/cms-visual-parity.md (ma trận màn hình S1–S11, checklist, giá trị đo, khác biệt được phép mục 4 của guard)
- Từng sub-issue: "Việc cần làm", "Xong khi", "Kiểm chứng", "Artifacts"

BRANCH:
- `dev` tạo từ `main`, là đích của mọi PR trong EPIC. CI chạy trên mọi push/PR; deploy.yml chỉ chạy khi push vào `main`, nên merge vào `dev` không deploy gì.
- Mỗi sub-issue: branch `feat/cms-<phase>-<slug>` tạo từ `dev` mới nhất, PR vào `dev`.

THỨ TỰ VÀ PHỤ THUỘC:
#62 Phase 0 → #63 Phase 1 → #64 Phase 2 → (#65 Phase 3, #66 Phase 4, #67 Phase 5 song song, mỗi phase một branch, sub-agent khác nhau, không chung file) → #68 Phase 6.
Phase sau chỉ bắt đầu khi phase trước đã merge vào dev (trừ ba phase song song).

QUY TRÌNH CHO MỖI SUB-ISSUE:
1. context-gatherer lập bản đồ thay đổi.
2. general-task-execution cài đặt trên branch của phase.
   - Theo quy ước repo: code, comment, docs kỹ thuật bằng tiếng Anh; chuỗi giao diện tiếng Việt; tiền tố `pgds_` / `_pgds_`; escape output theo ngữ cảnh; file PHP mới mở bằng guard ABSPATH; JS admin vanilla ES2020, không import `@wordpress/*`, không build step.
   - Tận dụng WordPress gốc (plan mục 2): không tự viết trình soạn, không thêm trạng thái tùy biến; dùng Notes, meta box PGDS, nút Gửi duyệt / Xuất bản / Lên lịch gốc.
   - Sửa/thêm test trong tools/tests/ đúng như "Xong khi".
3. Chạy local như CI: `infra/local` (docker compose, xem infra/local/README.md) tại http://localhost:8080; các script trong tools/tests/, `php -l`, `npm run lint:js`.
4. Kiểm chứng giao diện bằng Codex browser use (brief gửi Codex gồm: URL local, tài khoản, các bước của "Xong khi", route mockup cần so):
   - Tạo 3 tài khoản thử bằng WP-CLI trong container: pv_test (pgds_reporter), btv_test (editor), qtv_test (administrator). Mật khẩu chỉ nằm trong container, không commit.
   - Codex đi từng luồng theo từng vai trò, chụp ảnh 1440x900 và 390x844, trả pass/fail từng bước. Fail thì Kiro sửa rồi gửi Codex kiểm lại; không tự đánh dấu xong.
   - Với #64, #65, #66 (chỉ S11), #67: brief phải có phần "Đối chiếu mockup" theo docs/plans/cms-visual-parity.md cho đúng các dòng S của phase đó: Codex chụp mockup và màn hình thật cạnh nhau ở cả hai viewport, đi checklist, đo giá trị ở mục 5, chạy impeccable detect --cdp nếu được, và trả bảng Đối chiếu mockup. Khác biệt không có trong mục 4 của guard là FAIL. Kiro không tự thêm khác biệt được phép: hỏi người dùng.
   - #64 thêm tools/tests/admin-design-tokens-regression.php (mục 6 của guard); phase sau cập nhật test này khi thêm token hoặc CSS.
5. semantic_reviewer review diff; sửa phát hiện nghiêm trọng. validation kiểm PR so với issue.
6. Mở PR vào `dev`: tiêu đề `feat(pgds): ...` theo .github/pull_request_template.md, ghi "Closes #<số>", đính kèm bằng chứng (lệnh test + kết quả, ảnh Codex theo vai trò). CI phải xanh.
7. Merge PR vào `dev` (squash) khi CI xanh, Codex pass cả bước chức năng lẫn bảng Đối chiếu mockup (không còn dòng FAIL), review không còn lỗi nghiêm trọng. Không cần hỏi người dùng cho bước này. PR đính kèm cặp ảnh mock/real.
8. Tick checklist trong sub-issue và cập nhật tiến độ trong EPIC.

NGHIỆM THU EPIC TRÊN DEV (sau khi #62–#68 đã merge):
- Dựng local từ `dev` sạch, chạy toàn bộ tools/tests/.
- Giao Codex một lượt nghiệm thu đầu-cuối cho cả 3 vai trò: PV viết và gửi duyệt; BTV trả bài có lý do, PV sửa và gửi lại; BTV duyệt kèm giờ đăng đề xuất; QTV lên lịch và xuất bản; BTV sửa bài đang hiển thị và gỡ bài; QTV xuất bản lại; BTV xuất bản Lời Phật dạy; QTV thêm thành viên, đổi vai trò, khóa tài khoản; kiểm tra màn hình mặc định của WordPress bị ẩn với PV/BTV; trang Tòa soạn có Thông báo và Lịch xuất bản; menu con trạng thái và drawer trên điện thoại. Mỗi bước có ảnh và pass/fail.
- Giao Codex một lượt Đối chiếu mockup đầy đủ S1–S11 trong docs/plans/cms-visual-parity.md trên `dev`, cả ba vai trò, cả hai viewport. Mọi dòng phải PASS hoặc ALLOWED.
- Mở PR `dev` → `main` (merge commit, không squash), mô tả gồm danh sách PR đã merge, kết quả test, báo cáo nghiệm thu Codex.
- DỪNG và báo người dùng vào duyệt. Không merge PR này: merge vào main sẽ deploy theme lên production.

RÀNG BUỘC AN TOÀN:
- Không push thẳng `main` hay `dev`, không force push, không sửa git config, không bỏ qua hook. Commit dùng tác giả đang có trong lịch sử repo qua `git -c user.name=... -c user.email=...`.
- Không đụng production (vihn.id.vn), không chạy lệnh ghi lên database production.
- Không commit secret (.env, wp-config, mật khẩu tài khoản thử).
- Không thao tác trên CMS Sóng Trẻ.
- Khi plan, issue và code mâu thuẫn hoặc thiếu quyết định: hỏi người dùng, không tự chọn.

HOÀN THÀNH KHI:
- #62–#68 đều đóng bởi PR đã merge vào `dev`, CI xanh trên `dev`.
- Báo cáo nghiệm thu Codex trên `dev` pass cho đủ PV, BTV, QTV, gồm bảng Đối chiếu mockup S1–S11 không còn dòng FAIL.
- tools/tests/admin-design-tokens-regression.php chạy xanh trong CI.
- docs/huongdansudungadmin.md được viết lại theo hệ thống mới (#68).
- PR `dev` → `main` đã mở, CI xanh, và người dùng đã được báo để duyệt. EPIC #61 chỉ đóng sau khi người dùng merge vào `main`.
```
