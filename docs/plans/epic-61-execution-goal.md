# Goal: thực hiện toàn bộ EPIC #61 "Refactor admin CMS Tòa soạn PGDS"

Dán nguyên văn khối dưới đây làm goal cho agent điều phối (Kiro). Điều kiện trước: PR #69 đã merge vào `main`, vì mọi link artifact trong issue trỏ tới `main`.

```text
GOAL: Hoàn thành EPIC #61 (https://github.com/pho-veteran/ws-cms-news-system/issues/61) bằng cách làm lần lượt các sub-issue #62 → #68, mỗi sub-issue một PR vào main, cho tới khi mọi sub-issue được đóng bởi PR đã merge.

NGUỒN SỰ THẬT (đọc trước khi làm, không tự suy ra khác):
- Kế hoạch: docs/plans/admin-cms-redesign.md (quyết định D1–D13, mô hình trạng thái mục 4, route mục 5, màn hình mục 6, phase mục 7, rủi ro mục 8)
- Rà soát rủi ro: docs/plans/admin-cms-migration-audit.md (mục 0 ghi rủi ro nào còn hiệu lực)
- Design system: DESIGN.md, PRODUCT.md, .impeccable/design.json
- Mockup tham chiếu bố cục: docs/mockups/cms-admin/index.html (route và vai trò ghi trong từng issue)
- Từng sub-issue: mục "Việc cần làm", "Xong khi", "Kiểm chứng", "Artifacts"

THỨ TỰ VÀ PHỤ THUỘC:
#62 Phase 0 → #63 Phase 1 → #64 Phase 2 → (#65 Phase 3, #66 Phase 4, #67 Phase 5 có thể song song, mỗi cái một worktree) → #68 Phase 6.
Không bắt đầu phase sau khi phase trước chưa merge, trừ ba phase song song nói trên.

QUY TRÌNH CHO MỖI SUB-ISSUE:
1. Dispatch context-gatherer: đọc issue, các artifact của issue và code liên quan; trả về bản đồ file/hàm sẽ sửa và test sẽ đổi.
2. Dispatch general-task-execution (hoặc Orca worker trong worktree riêng cho phase song song) để cài đặt trên branch `feat/cms-<phase>-<slug>` tạo từ main mới nhất.
   - Tuân thủ repo: code, comment, docs kỹ thuật bằng tiếng Anh; chuỗi giao diện bằng tiếng Việt; tiền tố `pgds_` / `_pgds_`; escape output; mọi file PHP mới mở bằng guard ABSPATH; JS admin là vanilla ES2020, không import `@wordpress/*`, không build step (quy tắc CLAUDE.md).
   - Tận dụng WordPress gốc (plan mục 2): không tự viết trình soạn, không thêm trạng thái tùy biến.
   - Sửa/thêm test trong tools/tests/ đúng như mục "Xong khi" của issue.
3. Chạy local: `infra/local` (docker compose, xem infra/local/README.md) tại http://localhost:8080; chạy các script test trong tools/tests/ và `php -l`, `npm run lint:js` như CI.
4. Kiểm chứng UI bằng Codex browser use (Orca worker agent `codex`, browser điều khiển qua node REPL của Codex, KHÔNG dùng profile Edge cá nhân của người dùng):
   - Tạo 3 tài khoản thử bằng WP-CLI trong container: pv_test (pgds_reporter), btv_test (editor), qtv_test (administrator).
   - Với mỗi vai trò, đi lại các luồng mà issue nêu và so với route mockup tương ứng; chụp ảnh desktop 1440x900 và điện thoại 390x844.
   - Báo cáo pass/fail từng bước của "Xong khi"; lỗi thì gửi lại worker sửa, không tự đánh dấu xong.
5. Dispatch semantic_reviewer review diff; sửa các phát hiện nghiêm trọng.
6. Mở PR `feat(pgds): <mô tả>` theo .github/pull_request_template.md, ghi "Closes #<số>", đính kèm bằng chứng kiểm chứng (lệnh test + kết quả, ảnh Codex browser use theo vai trò). CI phải xanh.
7. DỪNG và hỏi người dùng trước khi merge: push vào main sẽ kích hoạt .github/workflows/deploy.yml và deploy theme lên production. Chỉ merge khi người dùng đồng ý.
8. Sau khi merge: tick checklist trong sub-issue, cập nhật EPIC, chuyển sang sub-issue tiếp theo.

RÀNG BUỘC AN TOÀN:
- Không push thẳng main, không force push, không sửa git config, không bỏ qua hook.
- Không đụng production (vihn.id.vn) ngoài việc deploy do merge đã được duyệt; không chạy lệnh ghi lên database production.
- Không commit secret (.env, wp-config, mật khẩu tài khoản thử).
- Không thao tác trên CMS Sóng Trẻ (đã khảo sát xong, bản nháp 37102 bỏ qua).
- Khi plan, issue và code mâu thuẫn hoặc thiếu quyết định: hỏi người dùng, không tự chọn.

HOÀN THÀNH KHI:
- #62–#68 đều đóng bởi PR đã merge, CI xanh trên main.
- Mỗi PR có bằng chứng test và bằng chứng Codex browser use cho đủ PV, BTV, QTV.
- docs/huongdansudungadmin.md được viết lại theo hệ thống mới (#68) và EPIC #61 được đóng với bản tóm tắt.
```
