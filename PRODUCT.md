# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Độc giả** of "Phật giáo và Đời sống" (PGDS): Vietnamese readers following Buddhist news, practice, heritage and community life; international readers through the English "Vietnam Buddhism" section.
- **Tòa soạn (newsroom staff), all students:**
  - **Phóng viên (PV):** write articles, attach photos, submit for review, fix returned articles. See only their own articles.
  - **Biên tập viên (BTV):** review content, return articles with a reason, approve to "Chờ xuất bản", edit live articles, take articles down.
  - **Quản trị viên (QTV):** final publish or schedule, manage members, own the technical WordPress admin.
- Many staff are new to WordPress and to newsroom tooling; the CMS must be usable after a one-page guide.

## Product Purpose

A WordPress news site plus a slimmed newsroom CMS ("Tòa soạn PGDS") that keeps only what a student newsroom needs: write, review in two levels, publish, and manage members. Success: a new student writes and submits a first article unaided, and editors clear the review queue without touching default WordPress screens.

## Positioning

A student-run Buddhist news publication with a two-level editorial review (PV → BTV → QTV) and article types (Bài viết, E-magazine, Video, Vietnam Buddhism) handled as one workflow rather than separate menus.

## Operating Context

- The reference CMS the team already knows is Sóng Trẻ (cms.songtre.com.vn): status-based article lists, a two-column article form, in-article discussion, a recipient picker. See `docs/research/songtre-cms-walkthrough.md`.
- Articles are authored in the WordPress block editor. E-magazine stories use five block patterns (chapter heading, pull quote, wide image, image pair, full image).
- Homepage curation: Tin nổi bật and Đọc nhiều slots ranked 1–4, Tin ảnh.
- SEO is handled by The SEO Framework and must be preserved.
- No email notifications; QTV hands activation or reset links to members directly.

## Capabilities and Constraints

- Statuses: Đang viết, Bị trả lại, Chờ duyệt, Chờ xuất bản, Hẹn giờ, Đã xuất bản, Gỡ xuống, Thùng rác. Returning and taking down require a reason.
- Submitting requires tít, sa-pô, nội dung, chuyên mục; Video requires a YouTube link before approval.
- The category tree is locked in code.
- Theme rule: admin JavaScript is vanilla ES2020 with no `@wordpress/*` imports and no build step (CLAUDE.md, quoted in `inc/admin-ux.php`).
- Plan and decisions: `docs/plans/admin-cms-redesign.md`, `docs/plans/admin-cms-migration-audit.md`.
- BTV publishes Lời Phật dạy directly, outside the two-level review (D12).
- The E-magazine checklist is advisory only; it never blocks saving or publishing (D13).

## Brand Commitments

- Name: "Phật giáo và Đời sống" (PGDS). Admin product name used so far: "Tòa soạn PGDS".
- Interface language is Vietnamese, with consistent newsroom terms: tít, sa-pô, chuyên mục, trả bài, gỡ bài, xuất bản.
- The reading site has its own established visual system (`wp-content/themes/pgds/src/scss/_tokens.scss`). The admin does not share it.
- **Standing preference (user, 28/11/2026):** the admin uses the standard neutral dashboard/CMS look: white and black, grey borders, Inter, colour only for status and errors. The user rejected both a warm cream/brown/gold look and a custom lacquer palette ("các màu custom này quá khó nhìn"). Craft bar: shadcn/ui neutral, Linear, the Vercel dashboard.
- Article status navigation lives as a sub-menu under "Bài viết" in the sidebar (user request), not as tabs on the list page.
- Workflow progress always states the status in words. Lists and the dashboard show a 3-segment bar captioned by role (PV → BTV → QTV); the editor header shows a numbered stepper Viết bài → Biên tập duyệt → Xuất bản.

## Evidence on Hand

- Real category tree and field definitions in `wp-content/themes/pgds/inc/`.
- Song Tre walkthrough and screenshots (outside the repo, `%TEMP%\songtre-research\`).
- No real staff names or articles may be used in mockups; mockup people and articles are synthetic.

## Product Principles

1. Show only what the current role can do; the server enforces it anyway.
2. One article workflow; type is a field, not a route.
3. Every action is named in words, and every destructive or returning action carries a reason.
4. Counts and lists never disagree.
5. Nothing is created until the writer saves.

## Accessibility & Inclusion

Inherited from the reading site's standard (PROPOSAL_01 §2.3): semantic HTML, keyboard access with managed focus and ARIA state, usable at 200% zoom, WCAG 2.2 target sizes.
