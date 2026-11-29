---
version: 1
slug: "docs-mockups-cms-admin-index-html"
primary_target: "docs/mockups/cms-admin/index.html"
related_targets: ["docs/mockups/cms-admin"]
---

# Surface: Tòa soạn PGDS admin mockup

Scope: the newsroom admin mockup (`docs/mockups/cms-admin/`): dashboard, article list, editor, members, tokens. Visitor mode: **Operate**.

Audience and job: student PV/BTV/QTV writing, reviewing in two levels, publishing, managing members (see PRODUCT.md). Constraints: Vietnamese UI, standard web controls, Gutenberg canvas in production.

History: the "Sơn mài" direction (seed:24f28eac157f945e) was built and then withdrawn by the user, who took the category standard instead.

## Direction contract

THESIS: A plain, standard newsroom CMS: nothing to learn but the workflow. Refuses custom brand palettes on the working screens.

OWN-WORLD: Category standard, played straight: white surfaces on a #fafafa ground, zinc greys, near-black #18181b for text, primary buttons, selection and focus; Inter; 1px #e4e4e7 borders, 6–8px radii, xs shadow on buttons only. Colour only carries meaning: red returned/taken down/errors, green published, amber waiting, blue approved, violet scheduled, shown as a dot on neutral status labels.

STORY: A PV sees what is returned and why, fixes it, submits; a BTV clears Chờ duyệt and returns with a reason; a QTV publishes what the BTV approved.

FIRST VIEWPORT: White left sidebar 240px with "Bài viết" expanded into its status sub-menu (counts on the sub-items only, current status highlighted; a drawer on phones); topbar with role tools and a black "Viết bài"; page title = current status; filter row flush with the list edges (search grows, selects keep their width; on phones it folds behind a "Bộ lọc" button); white list: thumbnail, title + sapo + meta, the labelled 3-step progress by role (status label, "Bước n/3", segmented bar captioned PV · BTV · QTV), one named action, only the first filled.

FORM: canon (the category standard), seed: none (pinned) — user: "chuyển sang neutral design token chuẩn, trắng đen, default của một dashboard hay cms gì đó, các màu custom này quá khó nhìn"; "[đường duyệt] nên được redesign thành một progress"; "đưa tab này thành sub navigation trên sidebar". Signature: the labelled progress (list/dashboard) and the numbered stepper in the editor header (Viết bài → Biên tập duyệt → Xuất bản, which the user approved as is); the compact list/dashboard bar is captioned by role PV · BTV · QTV (user: "trả lại progress cũ Phóng viên Biên tập viên Quản trị viên", "chỉ cần sửa progress đó trong list bài viết và ở trang chủ").

FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, DESIGN.md, and every shipping raster carrying its provenance

## Unresolved

- Whether production admin CSS adopts these tokens wholesale or maps them onto WP admin components (Phase 2).
