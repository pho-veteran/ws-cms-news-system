# EPIC #61 acceptance record

Trial run of the newsroom admin redesign (Tòa soạn PGDS) on a clean local stack built from
`dev`, before the dev → main merge. Run by Kiro on 29/11/2026. Evidence (scripts, JSON,
screenshots) lives outside the repo in
`C:\Users\thanh\AppData\Local\Temp\pgds\evidence\acceptance-kiro\`.

## 1. Environment

| Item | Value |
| --- | --- |
| Code | branch `feat/cms-6-guide`, from `origin/dev` at `88b3fdb` (PR #79), plus the two fixes in section 6 (`cb6bc70`, `3c7500a`) |
| Stack | `infra/local` Docker Compose, project `pgdsacc`, http://localhost:8086 (port override file), fresh volumes |
| WordPress / PHP / DB | WordPress 7.1.5, PHP 8.3.37, MariaDB 10.11.20 |
| Locale / time zone | `en_US` (native WordPress buttons read *Submit for Review*, *Schedule*, *Publish*), Asia/Ho_Chi_Minh |
| Plugins | The SEO Framework 5.2.3 (active); Akismet, Hello Dolly (inactive); mu-plugins PGDS Cache Flush, PGDS Lunar Loader. No external object cache: `setup.sh` did not leave redis-cache active. two-factor and WP Mail SMTP from the origin are not installed locally. |
| Data | `setup.sh`, then `tools/preview` reset / seed / verify (180 articles), then acceptance fixtures: every display status (Đang viết, Bị trả lại with a reason, Chờ duyệt with a proposed time and an assignee, Chờ xuất bản with and without a proposed time, Hẹn giờ, Đã xuất bản, Gỡ xuống, Thùng rác), per-type drafts (E-magazine, Video, Vietnam Buddhism), a pending Video without YouTube, people from Phase 5 (one locked). `siteurl`/`home` rewritten to port 8086. `pgds_footer_legal` filled so the QTV legal-info notice does not shift the measured layout. |
| Accounts | `pv_test` (Phóng viên, "Nguyễn Minh Anh"), `btv_test` (Biên tập viên, "Trần Thu Hà"), `qtv_test` (Quản trị viên, "Phạm Gia Bảo"), plus `pv2_test`, `btv2_test`, `pv3_test` (locked) |
| Browser | Headless Edge over CDP, temporary profile, WP-CLI auth cookies, viewports 1440×900 and 390×844, external origins blocked |

## 2. Automated results

| Check | Result |
| --- | --- |
| Full regression runner (`cms-editor-regression.sh`, `compatibility-regression.sh`, and every other `tools/tests/*-regression.php`), run twice: before the fixes and after both | RC=0 both times. All suites print `Success`: cms-editor, compatibility, admin-articles, admin-design-tokens, admin-members, admin-shell (now with the post.php route cases), editor-review, editorial-schedule, editorial-workflow, notes, review-workflow |
| `npm run lint:js` (theme) | 0 errors |
| `php -l` via `infra/local/scripts/lint.sh` | All PHP files pass |
| Reader site: front page | 200, the 11 zones present (header, primary nav, feature grid, divider, media block, Tin mới grid, sidebar, rule, three categories, Vietnam Buddhism + Lời Phật dạy, footer), 19 article cards, no PHP notices |
| Reader site: article page | 200, title and body render, 1 JSON-LD block, no PHP notices |
| `tools/preview/verify.sh` | 1 failure, **pre-existing**: "invalid teaching fixtures expected 0, got 8". Since #57 a Lời Phật dạy needs a YouTube ID to be published, and the preview teachings have none, so the seed leaves them as drafts. The acceptance fixtures published them with a YouTube ID. Not caused by EPIC #61. |

## 3. End-to-end acceptance

Clean full pass, steps 1–12 in one run: **39 PASS, 0 FAIL**. Each step has 1440 and 390
screenshots in `e2e/shots/`. (A first pass found the defect fixed in section 6.1; it is kept as
`e2e/e2e-first-pass.json`.)

| Step | Role | Check | Result |
| --- | --- | --- | --- |
| 1.1 | PV | **Viết bài** opens the type dialog (Bài viết, E-magazine, Video, Vietnam Buddhism); Bài viết opens a new article | PASS |
| 1.2 | PV | **Gửi cho** lists Ban biên tập then editors; *Submit for Review* stores Chờ duyệt with `_pgds_assignee` = btv_test | PASS |
| 1.3 | BTV | Tòa soạn **Gửi cho bạn** lists the article | PASS |
| 2.1 | BTV | Meta-box **Trả bài…** dialog with a reason → Bị trả lại, reason stored, Note added | PASS |
| 2.2 | PV | **Bị trả lại** list: "BTV trả lại" progress and the callout with the reason | PASS |
| 2.3 | PV | Tòa soạn: unread "… đã trả bài …" notification, bell dot | PASS |
| 2.4 | PV | Editor Notes panel shows "Trả bài: …" | PASS |
| 2.5 | PV | Fix and resubmit → Chờ duyệt, still addressed to btv_test, reason cleared | PASS |
| 3.1 | BTV | **Duyệt bài** with **Hẹn giờ** → Chờ xuất bản with Giờ đăng đề xuất, `post_date` untouched | PASS |
| 4.1 | QTV | Tòa soạn **Chờ xuất bản** lists it; **Lịch xuất bản** at the proposed time | PASS |
| 4.2 | QTV | Chờ xuất bản row reads "Hẹn đăng 09:30 · dd/mm" | PASS |
| 4.3 | QTV | Editor date = proposal; native button *Schedule* (Lên lịch); schedule → Hẹn giờ at that time; not public yet (404) | PASS |
| 4.4 | QTV | Tòa soạn **Hẹn giờ** lists it | PASS |
| 4.5 | QTV | Another approved article without a proposal: *Publish* → live now, public URL 200 | PASS |
| 5.1 | BTV | Edit a live article, *Save* keeps it live, readers see the change | PASS |
| 5.2 | BTV | **Gỡ bài** with a reason → Gỡ xuống; public URL 200 before, 404 after | PASS |
| 5.3 | BTV | **Gỡ xuống** list row with the reason callout | PASS |
| 5.4 | PV | Unread "… đã gỡ bài …" notification for the author | PASS |
| 6.1 | QTV | Republish the taken-down article: live again, note cleared, URL 200 | PASS |
| 7.1 | BTV | Publish a **Lời Phật dạy** directly (classic form *Publish*); its URL redirects to the YouTube video by design; listed on the front page | PASS (after fix 6.1) |
| 8.1 | QTV | **Thêm thành viên** → activation link; the member sets a password and signs in to Tòa soạn | PASS |
| 8.2 | QTV | Role select → Biên tập viên saved (toast) and stored | PASS |
| 8.3 | QTV | **Khóa** after confirmation: row "Đã khóa", open session ends, sign-in refused | PASS |
| 8.4 | QTV | **Mở khóa**: the member signs in again | PASS |
| 9.1 | PV | Media, Pages, Appearance, Plugins, Settings, Users, Tools → PGDS 403; Dashboard → Tòa soạn; menu Tòa soạn, Bài viết, Tài khoản của tôi | PASS |
| 9.2 | BTV | Same 403s and redirect; menu adds Bình luận, Lời Phật dạy | PASS |
| 9.3 | QTV | Native screens 200, Dashboard stays; menu ends with **Kỹ thuật (wp-admin)** | PASS |
| 10.1–10.3 | PV, BTV, QTV | Tòa soạn: three queues, Thông báo with unread dots, **Đánh dấu đã đọc** clears them and the bell dot, **Lịch xuất bản** panel | PASS ×3 |
| 11.1–11.3 | PV, BTV, QTV | Status sub-menu in the fixed order per role; each count equals the rows of its list; page title and current entry match | PASS ×3 |
| 11.4–11.6 | PV, BTV, QTV | 390: drawer closed = `inert`, `aria-expanded="false"`; opens 300px with scrim `rgba(0,0,0,.45)` and counts; Escape closes and returns focus to the menu button | PASS ×3 |
| 12.1 | PV | The 5 E-magazine patterns only in an E-magazine (none in Bài viết, Video, Vietnam Buddhism) | PASS |
| 12.2 | PV | E-magazine checklist is advisory: with open items, *Submit for Review* still reaches Chờ duyệt | PASS |
| 12.3 | BTV | Duyệt bài on a Video without YouTube refused: "Chưa duyệt. Bài Video cần có video YouTube hợp lệ.", stays Chờ duyệt | PASS |

## 4. Visual parity (docs/plans/cms-visual-parity.md, S1–S11)

Measured on pgdsacc against the mockup with the Phase 2–5 measuring tools, all roles, 1440
and 390 (S10 at 1440). Final pass, after the fixes in section 6:

| Screen | PASS | FAIL | ALLOWED | LIMIT |
| --- | --- | --- | --- | --- |
| S1 sidebar + topbar (PV, BTV, QTV; 1440) | 595 | 0 | 0 | 0 |
| S2 drawer (BTV; 390) | 121 | 0 | 0 | 0 |
| S3 Chờ duyệt (BTV) | 634 | 0 | 2 | 0 |
| S4 Bị trả lại (PV) | 375 | 0 | 3 | 0 |
| S5 Chờ xuất bản (QTV) | 511 | 0 | 3 | 0 |
| S6 Bộ lọc on the phone (BTV) | 317 | 0 | 1 | 0 |
| S7 Tòa soạn PV | 536 | 0 | 10 | 8 |
| S8 Tòa soạn QTV | 497 | 0 | 7 | 0 |
| S9 Thành viên (QTV) | 511 | 0 | 0 | 0 |
| S10 Thành viên refused (PV) | 23 | 0 | 0 | 0 |
| S11 PGDS meta box (BTV, QTV, PV "Gửi cho") | 485 | 0 | 19 | 0 |
| **Total** | **4605** | **0** | **45** | **8** |

Plus 63/63 functional list and newsroom checks (counts equal rows across pages for every role
and status, PV sees only own articles, filters, notifications read/unread through re-saves and
cache expiry). `impeccable detect --cdp` on S3, S4, S5, S7, S8, S9, S10 at both widths: no
finding except one "nested cards" warning on S4 at 390 (the reason callout inside the row
card); the mockup's own S4 at 390 gives the same warning, so it is a mockup decision, not a
divergence.

Allowed differences used: **A1** (meta box placement and Gutenberg-owned widths), **A3**
(mockup review annotations in help copy), **A4** (data: counts, titles, list foot), **A7**
(the mockup page's own scrollbar narrows its dialogs by 10px at 390). A8 (Dashicons), A9 (no
CSV import) and A10 (skip links) are built into the expected values of the S1/S9 tools, so
they count as PASS rows.

LIMIT (8 rows, S7): the PV's own scheduled article title in Thông báo and Lịch xuất bản is
plain text, not a link, because WordPress shows a `future` post only to users who can edit it
and PGDS keeps reporters out of scheduled articles. It keeps the link's weight and colour.

## 5. Intermediate FAILs and what they were

| Run | Screen / step | FAIL | Cause | Outcome |
| --- | --- | --- | --- | --- |
| S3–S8, first pass | S5, S8 (QTV) | 16 rows: page head 73px taller, first paragraph colour | The QTV-only notice "Thông tin pháp lý ở chân trang chưa được điền" (a real product notice) because the fresh stack had no `pgds_footer_legal` | Not a defect. Filled the option, as the Phase 4 stack had; re-run 0 FAIL. The guide tells QTV to fill it. |
| S11, first pass | S11 BTV 1440 | 2 rows: "Hẹn giờ" radio not checked | The harness clicked before the editor finished binding (first page of the run) | Harness timing. Re-run 0 FAIL. |
| e2e, first pass | 7.1 | BTV's *Publish* on a new Lời Phật dạy answered with the PGDS 403 page | **Defect**, section 6.1 | Fixed, re-run PASS. |
| S1–S8, after e2e | S7 | 4 rows: a plain (non-link) title in a **read** notification was muted grey | **Defect**, section 6.2 | Fixed, re-run 0 FAIL. |
| S1–S8, after e2e | S5, S8 | 6 rows: no second row / second queue item | The e2e run had scheduled and published both approved fixtures, leaving one row | Data (A4). Approved one more fixture; re-run 0 FAIL. |
| S1, after e2e | S1 BTV | 1 row: primary link hover colour | The injected hover probe had scrolled out of the viewport, so the mouse missed it | Harness. Scrolled the probe into view; re-run 0 FAIL. |

## 6. Defects fixed in this branch

1. **BTV could not save a Lời Phật dạy (or lunar note) at all.** The route guard decided
   `post.php` requests on the URL only. The classic editor posts to `post.php` with the ID
   in the form body (`post_ID`), so the guard saw an unknown post type and refused BTV's
   Save Draft / Publish / Update with the 403 page. `pgds_admin_route_query()` in
   `inc/admin-shell.php` now takes the ID from `post_ID` when the URL has none; post.php
   still checks the nonce and capability. Regression cases added to
   `tools/tests/admin-shell-regression.php`.
2. **Plain titles in read notifications were muted.** `.pgds-notif.is-read` greys the whole
   text, and only links had their own colour. `.pgds-plain-title` in a notification now keeps
   `--pgds-n-900` like a linked title (`assets/admin/pages.css`).

## 7. Known limitations

- PV's own scheduled article title is not a link (section 4, LIMIT).
- In the block editor a BTV on a pending article still sees WordPress's native *Submit for
  Review* button (core shows it to anyone without `publish_posts`). It only saves the article
  as pending; approval goes through **Duyệt bài** in the meta box. The guide says so.
- Native WordPress labels follow the site locale; on `en_US` they read *Schedule*, *Publish*,
  *Save*. The guide gives both names.
- A Lời Phật dạy's public URL redirects to its YouTube video (`pgds_teaching_redirect`), by
  design; the reader site lists it on the front page.
- On a brand-new article, before the first save, the classification hint "Bài này đang cần
  phân loại…" was still shown although a type and a category were already chosen
  (screenshot `01-pv-editor-gui-cho-1440.png`). Cosmetic, from the pre-EPIC meta box; not
  investigated further.
- The edit lock: when one person closes an article, the next person sees WordPress's
  "taken over" dialog for up to 150 seconds. The harness cleared locks between roles.
- Not checked locally: two-factor and WP Mail SMTP (absent), Redis object cache (inactive),
  Cloudflare and FastCGI caching (origin only).
- `tools/preview/verify.sh` teaching check fails on a fresh stack (section 2), pre-existing.

## 8. Pending: trial with real PV/BTV students on staging

**Not done.** There is no staging environment, and no students were available to the agent.
Everything above is a scripted run by an agent, which shows the flows work and match the
mockup but not that a first-time student finds them without help. Run this before or right
after the production merge.

### Setup (10 minutes, before the session)

- A staging copy (or the local stack) with the theme from `dev`, The SEO Framework active and
  a few articles in every status.
- Two new accounts made through **Thành viên → Thêm thành viên**: one Phóng viên, one Biên tập
  viên, each with a password you set. Hand each person their login and password yourself, as in real use.
- Print section 1 of `docs/huongdansudungadmin.md` for the PV and section 2 for the BTV. A QTV
  (you) stays available but does not help unless asked.
- One observer with this page and a timer.

### Script (30 minutes)

| Min | Who | Task given (say only this) | What to observe | Pass when |
| --- | --- | --- | --- | --- |
| 0–3 | PV, BTV | "Đăng nhập bằng tên đăng nhập và mật khẩu QTV vừa đưa." | Do they find the login screen and land on Tòa soạn? | Both on Tòa soạn in ≤ 3 min without help |
| 3–12 | PV | "Viết một tin ngắn cho chuyên mục Tin Phật sự, có ảnh, gửi cho [tên BTV] duyệt." | Finds **Viết bài** and the type; finds Sa-pô and Chuyên mục below the content; adds an image with a caption; finds **Gửi cho**; reads the error if something is missing | Article in Chờ duyệt, addressed to the BTV, in ≤ 9 min, ≤ 1 question |
| 12–17 | BTV | "Có bài gửi cho bạn. Trả bài, yêu cầu ghi nguồn ảnh." | Finds the article (Gửi cho bạn / Gửi cho tôi); finds **Trả bài…** in the meta box; writes a reason | Article in Bị trả lại with a reason in ≤ 5 min |
| 17–23 | PV | "Bài của bạn có vấn đề. Sửa và gửi lại." | Notices the bell / Cần sửa lại; reads the reason (list callout or Notes); resubmits | Back in Chờ duyệt in ≤ 6 min, reason understood (ask them to say it back) |
| 23–27 | BTV | "Duyệt bài, đề xuất đăng 9 giờ sáng mai." | Picks **Hẹn giờ**, sets the time, presses **Duyệt bài** (not the blue *Submit for Review*) | Chờ xuất bản with the proposed time in ≤ 4 min |
| 27–30 | both | "Trên điện thoại: mở menu, xem Bị trả lại / Chờ duyệt." | Finds ☰, the sub-menu counts, closes the menu | Both do it without help |

Afterwards (5 minutes, not counted): ask each "Chỗ nào làm bạn khựng lại?" and "Bạn có cần tờ
hướng dẫn không?". The QTV then schedules the article to close the loop.

**Overall pass:** every task within its time, at most two questions in total, no task needs
the observer to touch the keyboard. Any miss becomes an issue (label `cms-admin`), with the
screen and the wording that confused them.

### Results (fill in)

| Task | Participant | Time | Questions asked | Pass / Fail | Where they hesitated, in their words |
| --- | --- | --- | --- | --- | --- |
| Activate and sign in | PV | | | | |
| Activate and sign in | BTV | | | | |
| Write and submit with Gửi cho | PV | | | | |
| Return with a reason | BTV | | | | |
| Read the reason, fix, resubmit | PV | | | | |
| Approve with a proposed time | BTV | | | | |
| Phone menu | PV | | | | |
| Phone menu | BTV | | | | |

Date: ______ Staging URL / commit: ______ Observer: ______
