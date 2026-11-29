---
name: Tòa soạn PGDS
description: Newsroom admin for Phật giáo và Đời sống. The standard neutral CMS look, white and near-black with zinc greys; colour appears only for status and errors.
colors:
  n-0: "#ffffff"
  n-25: "#fcfcfc"
  n-50: "#fafafa"
  n-100: "#f4f4f5"
  n-200: "#e4e4e7"
  n-300: "#d4d4d8"
  n-400: "#a1a1aa"
  n-500: "#71717a"
  n-600: "#52525b"
  n-700: "#3f3f46"
  n-800: "#27272a"
  n-900: "#18181b"
  primary: "#18181b"
  primary-hover: "#3f3f46"
  on-primary: "#fafafa"
  destructive: "#dc2626"
  destructive-700: "#b91c1c"
  destructive-200: "#fecaca"
  destructive-50: "#fef2f2"
  success: "#16a34a"
  success-700: "#15803d"
  success-50: "#f0fdf4"
  warning: "#d97706"
  warning-200: "#fde68a"
  info: "#2563eb"
  violet: "#7c3aed"
  violet-700: "#5b21b6"
  violet-200: "#ddd6fe"
  violet-50: "#f5f3ff"
  backdrop: "rgba(0, 0, 0, 0.45)"
typography:
  canvas-title:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "32px"
    fontWeight: 700
    lineHeight: 1.25
    letterSpacing: "-0.015em"
  headline:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "24px"
    fontWeight: 700
    lineHeight: "32px"
    letterSpacing: "-0.01em"
  title-dialog:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "18px"
    fontWeight: 700
    lineHeight: 1.43
  title:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "16px"
    fontWeight: 600
    lineHeight: 1.43
  canvas-body:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "17px"
    fontWeight: 400
    lineHeight: 1.7
  body:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "14px"
    fontWeight: 400
    lineHeight: 1.43
    fontFeature: "\"tnum\" 1"
  body-sm:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "13px"
    fontWeight: 400
    lineHeight: 1.43
  label:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "12px"
    fontWeight: 500
    lineHeight: 1.43
  caption:
    fontFamily: "Inter, system-ui, -apple-system, Segoe UI, sans-serif"
    fontSize: "11px"
    fontWeight: 500
    lineHeight: "14px"
rounded:
  sm: "4px"
  md: "6px"
  lg: "8px"
  xl: "12px"
  pill: "999px"
spacing:
  sp-1: "4px"
  sp-2: "8px"
  sp-3: "12px"
  sp-4: "16px"
  sp-5: "20px"
  sp-6: "24px"
  sp-8: "32px"
  sp-10: "40px"
components:
  button:
    backgroundColor: "{colors.n-0}"
    textColor: "{colors.n-900}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "0 14px"
    height: "36px"
  button-hover:
    backgroundColor: "{colors.n-100}"
  button-primary:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.on-primary}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "0 14px"
    height: "36px"
  button-primary-hover:
    backgroundColor: "{colors.primary-hover}"
  button-danger:
    backgroundColor: "{colors.n-0}"
    textColor: "{colors.destructive}"
    rounded: "{rounded.md}"
    padding: "0 14px"
    height: "36px"
  button-danger-hover:
    backgroundColor: "{colors.destructive-50}"
  button-ghost:
    textColor: "{colors.n-500}"
    rounded: "{rounded.md}"
    padding: "0 14px"
    height: "36px"
  button-ghost-hover:
    backgroundColor: "{colors.n-100}"
    textColor: "{colors.n-900}"
  button-sm:
    typography: "{typography.body-sm}"
    padding: "0 10px"
    height: "32px"
  icon-button:
    textColor: "{colors.n-500}"
    rounded: "{rounded.md}"
    size: "36px"
  icon-button-hover:
    backgroundColor: "{colors.n-100}"
    textColor: "{colors.n-900}"
  bell-unread-dot:
    backgroundColor: "{colors.destructive}"
    rounded: "{rounded.pill}"
    size: "8px"
  topbar-search:
    backgroundColor: "{colors.n-50}"
    textColor: "{colors.n-900}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "0 12px 0 34px"
    height: "36px"
  input:
    backgroundColor: "{colors.n-0}"
    textColor: "{colors.n-900}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "0 10px"
    height: "36px"
  filter-check:
    backgroundColor: "{colors.n-0}"
    textColor: "{colors.n-900}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "0 12px"
    height: "36px"
  nav-item:
    textColor: "{colors.n-600}"
    typography: "{typography.body}"
    rounded: "{rounded.md}"
    padding: "0 12px"
    height: "36px"
  nav-item-current:
    backgroundColor: "{colors.n-100}"
    textColor: "{colors.n-900}"
  nav-sub-item:
    textColor: "{colors.n-500}"
    typography: "{typography.body-sm}"
    rounded: "{rounded.md}"
    padding: "0 8px 0 12px"
    height: "30px"
  nav-sub-item-current:
    backgroundColor: "{colors.n-100}"
    textColor: "{colors.n-900}"
  nav-sub-count:
    textColor: "{colors.n-500}"
    typography: "{typography.label}"
  nav-sub-count-current:
    textColor: "{colors.n-900}"
  nav-drawer:
    backgroundColor: "{colors.n-0}"
    padding: "20px 12px 16px"
    width: "300px"
  status-pill:
    backgroundColor: "{colors.n-0}"
    textColor: "{colors.n-700}"
    typography: "{typography.label}"
    rounded: "{rounded.pill}"
    padding: "0 8px"
    height: "22px"
  tag:
    textColor: "{colors.n-700}"
    typography: "{typography.label}"
    rounded: "{rounded.sm}"
    padding: "0 6px"
    height: "20px"
  thumbnail:
    backgroundColor: "{colors.n-100}"
    textColor: "{colors.n-400}"
    rounded: "{rounded.md}"
    width: "88px"
    height: "58px"
  thumbnail-type-badge:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.n-0}"
    typography: "{typography.caption}"
    rounded: "{rounded.sm}"
    padding: "0 5px"
  surface:
    backgroundColor: "{colors.n-0}"
    rounded: "{rounded.lg}"
    padding: "20px"
  panel-card:
    backgroundColor: "{colors.n-0}"
    rounded: "{rounded.lg}"
  panel-card-header:
    typography: "{typography.title}"
    padding: "16px 20px"
  notif-item:
    textColor: "{colors.n-900}"
    typography: "{typography.body}"
    padding: "12px 20px"
  notif-item-read:
    textColor: "{colors.n-500}"
  notif-icon:
    backgroundColor: "{colors.n-100}"
    textColor: "{colors.n-700}"
    rounded: "{rounded.pill}"
    size: "32px"
  notif-icon-bad:
    backgroundColor: "{colors.destructive-50}"
    textColor: "{colors.destructive-700}"
  notif-icon-ok:
    backgroundColor: "{colors.success-50}"
    textColor: "{colors.success-700}"
  notif-unread-dot:
    backgroundColor: "{colors.destructive}"
    rounded: "{rounded.pill}"
    size: "8px"
  upcoming-time:
    textColor: "{colors.n-900}"
    typography: "{typography.body-sm}"
    width: "64px"
  progress-segment:
    backgroundColor: "{colors.n-200}"
    rounded: "{rounded.sm}"
    height: "6px"
  progress-segment-done:
    backgroundColor: "{colors.n-900}"
  progress-segment-current:
    backgroundColor: "{colors.n-0}"
  progress-segment-bad:
    backgroundColor: "{colors.destructive}"
  progress-segment-published:
    backgroundColor: "{colors.success}"
  progress-caption:
    textColor: "{colors.n-500}"
    typography: "{typography.caption}"
  progress-caption-current:
    textColor: "{colors.n-900}"
  progress-caption-failed:
    textColor: "{colors.destructive-700}"
  stepper-dot:
    backgroundColor: "{colors.n-0}"
    textColor: "{colors.n-500}"
    typography: "{typography.caption}"
    rounded: "{rounded.pill}"
    size: "20px"
  stepper-dot-done:
    backgroundColor: "{colors.n-900}"
    textColor: "{colors.n-0}"
  stepper-dot-current:
    backgroundColor: "{colors.n-0}"
    textColor: "{colors.n-900}"
  stepper-dot-bad:
    backgroundColor: "{colors.destructive}"
    textColor: "{colors.n-0}"
  tab-count:
    backgroundColor: "{colors.n-900}"
    textColor: "{colors.n-0}"
    typography: "{typography.caption}"
    rounded: "{rounded.pill}"
    padding: "0 6px"
  callout-danger:
    backgroundColor: "{colors.destructive-50}"
    textColor: "{colors.destructive-700}"
    typography: "{typography.body-sm}"
    rounded: "{rounded.md}"
    padding: "8px 12px"
  banner-scheduled:
    backgroundColor: "{colors.violet-50}"
    textColor: "{colors.violet-700}"
    rounded: "{rounded.md}"
    padding: "12px 14px"
  modal:
    backgroundColor: "{colors.n-0}"
    rounded: "{rounded.xl}"
    padding: "24px"
  toast:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.n-0}"
    rounded: "{rounded.md}"
    padding: "11px 16px"
  toast-error:
    backgroundColor: "{colors.destructive}"
---

# Design System: Tòa soạn PGDS

Scope: the newsroom admin only, as built in `docs/mockups/cms-admin/` (`tokens.css` holds every token, `app.css` the components, `ui.js` `PGDS.ladder` renders the compact progress and the editor stepper, `pages.js` the shell, dashboard and list, `editor.js` the editor stand-in). The dashed `.mock` review tools in the mockup are not part of the system. The public reading site keeps its own system in `wp-content/themes/pgds/src/scss/_tokens.scss` and is not described here.

Provenance: this neutral system replaced the "Sơn mài" lacquer world (seed 24f28eac157f945e), which was built and then withdrawn by the user. Nothing from that world carries forward, and its variable names are gone from `tokens.css`: the roles are now `--primary`, `--destructive` and `--success`, and the frontmatter keys match them.

Editor scope: in production the article editor is WordPress's native block editor (`post.php` / `post-new.php`), with the PGDS meta box, Gutenberg's own sidebar panels, the native "Gửi duyệt" / "Xuất bản" / schedule controls, Notes and Revisions (`docs/plans/admin-cms-redesign.md`, sections 2 and 4). Every component on the mockup's editor screen (header, canvas, blocks, inserter, settings panel and its tabs, publish-time section, readiness card, discussion thread, editor banners) is a static stand-in for that native WordPress UI, drawn to review layout and workflow. Those entries below are marked as stand-ins: they record how the mockup looks, not components to build. The screens PGDS writes itself are the shell (sidebar, topbar), Tòa soạn (dashboard), Bài viết (list) and Thành viên (members). Since decision D14 (29/11/2026) the native editor is dressed in the stand-ins' look: header line with the stepper, 720px canvas, 360px panel with the four tabs, and the banners are restyled or added around the native controls (`inc/editor-mockup.php`); what stays native Gutenberg counts as allowed difference A1.

## Overview

**Creative North Star: "The Plain Desk"**

A standard newsroom CMS with nothing to learn but the workflow. The screens look like the category default for a dashboard (shadcn/ui neutral, Linear, the Vercel dashboard): white working surfaces on a very light grey ground, zinc greys for structure, near-black for text, primary buttons, selection and focus. Inter is the single face. Students who have never used WordPress should recognise every control on sight.

Density is that of a work tool: 14px body, 36px controls, a 4px spacing scale, hairline borders instead of shadows. The page carries information, not atmosphere. Colour is held back so that it means something when it appears: red for a returned or taken-down article and for errors, green for published, amber for waiting, blue for approved, violet for scheduled. Status is shown as a small dot on a neutral label, never as a coloured block. Images are not decoration either: list thumbnails and empty image blocks are neutral grey placeholders with a line icon.

The one distinctive device is the workflow progress, always written out in words. Lists and the dashboard show a compact three-segment bar under the status label and "Bước n/3", captioned by who holds the article (PV · BTV · QTV). The editor header shows a numbered stepper named by the work (Viết bài → Biên tập duyệt → Xuất bản).

The user rejected custom brand palettes on the working screens, both a warm cream/brown/gold look and the lacquer palette ("các màu custom này quá khó nhìn").

**Key Characteristics:**
- White surfaces on a #fafafa ground, 1px zinc borders, 6–8px radii.
- Near-black (#18181b) is the only "brand" colour: primary buttons, current selection, filled progress, the tab count, the focus ring.
- Colour is semantic only, shown as a 6px dot on a neutral pill.
- One typeface, Inter, with tabular numerals everywhere.
- Flat at rest; shadows only on buttons (xs), popovers and overlays, including the open navigation drawer.
- Article status navigation lives in the sidebar under "Bài viết", in one fixed workflow order; only the sub-menu carries counts.
- Workflow progress is a labelled 3-step bar (captioned PV · BTV · QTV) or a numbered stepper, never unlabelled marks.
- Thumbnails and image blocks are neutral placeholders, never tinted.

## Colors

A zinc neutral scale with near-black as the action colour, plus five semantic hues used only to signal state.

### Primary
- **Near-Black Zinc** (primary, n-900): body text, primary and "Viết bài" buttons, filled and current progress segments, done stepper dots, the toast, the type badge on thumbnails, the tab count, native checkboxes and radios (accent colour), pressed segments, rank picks and switches, and the outer stroke of the focus ring. **Graphite** (primary-hover, n-700) is its hover. **Primary Ink** (on-primary) is the text on primary buttons.

### Neutral
- **White** (n-0): every working surface: sidebar and its drawer, topbar, list, dashboard panels, cards, inputs, modal, drawer, editor canvas, and the inner stroke of the focus ring.
- **Off-White Ground** (n-50): the app background behind surfaces, the topbar search fill, quote blocks, the info banner, empty image blocks.
- **Row Hover** (n-25): list-row hover only.
- **Zinc Wash** (n-100): hover and current states in navigation and buttons, row hairlines inside lists and panels, the neutral notification icon chip, thumbnail and image-block placeholders, disabled input fill.
- **Hairline Zinc** (n-200): the default 1px border, empty progress segments, the stepper halo and connectors, text selection, the second image of an image pair.
- **Control Border Zinc** (n-300): input, select, filter-checkbox and default-button borders, dashed drop zones, the switch track off, the trash status dot.
- **Mid Zinc** (n-400): draft status dot, placeholder icons inside thumbnails.
- **Muted Zinc** (n-500): secondary text, placeholders, sub-navigation labels and counts, step counters, progress captions, notification times, read notifications, icon buttons at rest.
- **Slate Zinc** (n-600): sidebar link text at rest.
- **Graphite** (n-700): tag and pill text, taken-down status dot, the neutral notification icon.
- **Deep Zinc** (n-800): banner text and strong hover borders on dashed or bordered pickers.
- **Backdrop** (backdrop): the dim behind modals, the member drawer and the open navigation drawer.

### Semantic
- **Signal Red** (destructive): returned and taken-down status, error borders, required-field asterisks, over-limit counters, danger button text, the error toast, the fill of the progress segment and stepper dot of the step that sent the article back or took it down (BTV on a return, QTV on a take-down) and the label beside them, and the unread dots of notifications: on the topbar bell and in the "Thông báo" panel. **Deep Red** (destructive-700) is the text inside red callouts and banners, the caption of a failed step and the icon of a return notification; **Red Edge** (destructive-200) their border and the danger-button border; **Red Wash** (destructive-50) their fill, the return notification's icon chip and the 3px error halo around a field.
- **Publish Green** (success): published status dot, all segments and done stepper dots in the published state. **Deep Green** (success-700) for the published progress label, check marks, a good SEO score and the icon of a publish notification; **Green Wash** (success-50) for the publish notification's icon chip and the member-created success box.
- **Waiting Amber** (warning): the "Chờ duyệt" status dot. **Amber Edge** (warning-200) fills a "needs work" cell in the SEO score bar, with near-black text.
- **Approved Blue** (info): the "Chờ xuất bản" status dot only.
- **Scheduled Violet** (violet): the "Hẹn giờ" status dot. **Violet Wash** (violet-50), **Violet Edge** (violet-200) and **Deep Violet** (violet-700) are the fill, border and text of the scheduling banners on the editor stand-in ("Giờ đăng đề xuất: …" and "Bài sẽ tự xuất bản lúc …").

### Named Rules
**The Meaning-Only Colour Rule.** Every pixel of hue must name a state: returned, taken down, error, published, waiting, approved, scheduled. Structure, emphasis, action and imagery placeholders are carried by greys and near-black. The one non-workflow hue is red for unread notifications: the dot on the topbar bell and the unread dot in the "Thông báo" panel (plan decision D6).

**The Dot, Not Fill Rule.** A workflow status is shown as neutral text in a white pill with a 6px coloured dot. A full red wash is reserved for the written reason an article was returned or taken down, and for errors.

## Typography

**Display Font:** none (no display face)
**Body Font:** Inter (with system-ui, -apple-system, Segoe UI, sans-serif)
**Label/Mono Font:** Inter for labels; ui-monospace / Consolas only inside the activation-link field

**Character:** One workhorse sans with full Vietnamese coverage. Hierarchy comes from size and weight steps (400/500/600/700), not from a second face. Tabular numerals are set on the body so counts and times line up.

### Hierarchy
- **Canvas Title** (700, 32px, 1.25, −0.015em): the article title in the editor canvas stand-in; drops to 28px at ≤860px.
- **Headline** (700, 24px, 32px line, −0.01em): page titles ("Đang viết", "Thành viên", "Chào …"). On the article list the headline is the current status name.
- **Title Dialog** (700, 18px): modal and drawer headings.
- **Title** (600, 16px): dashboard queue headings and the "Thông báo" / "Lịch xuất bản" panel headings; empty-state headings and type cards use the same size.
- **Canvas Body** (400, 17px, 1.7): paragraph blocks inside the editor stand-in, capped by the 720px canvas.
- **Body** (400, 14px, 1.43): everything else; list titles are body at 600, editor panel section titles body at 700, notification text at a 1.45 line height.
- **Body Small** (13px): field labels (600), help text, sub-navigation items, the progress label row, the stepper, callouts, notification times, panel-heading counts (500, muted), the time in "Lịch xuất bản" (600).
- **Label** (500–600, 12px): pills, tags, counts, sidebar group labels.
- **Caption** (500, 11px, 14px line): progress captions (PV · BTV · QTV), stepper numbers, thumbnail type badges, the tab count, SEO score cells, block labels.

### Named Rules
**The One Face Rule.** Inter only. Emphasis is a weight step, never a second family, italic display or letter-spaced capitals.

## Layout

The shell is a two-column grid: a 240px white sidebar (sticky, full height, right hairline) and a fluid main column. The topbar is 56px, white, sticky, with a bottom hairline. From left it holds the menu button (narrow screens only), search, a flexible gap, notifications (a bell link to Tòa soạn with an unread dot) and the near-black "Viết bài" button; the mockup's dashed review tools sit before the bell and are not part of the system. The search is a flexible field between 240px and 420px wide (basis 420px, minimum 240px); it is hidden on the article list, which has its own. Pages sit on the #fafafa ground with 32px top and 40px side padding, capped at 1240px.

Spacing follows a 4px scale (4, 8, 12, 16, 20, 24, 32, 40). The article list is a strict four-column grid (88px thumbnail, fluid title + sa-pô + meta, 200px progress, 132px action) with 20px gaps and 14px × 20px row padding. The filter row above it is a wrapping flex row with 8px gaps and 16px below, starting at the list's left edge with no indent. The search field grows to take the free width (basis 320px, minimum 260px); the type, category and author selects keep their natural width (minimum 170px), and the BTV's "Gửi cho tôi" checkbox follows them. Controls wrap to a new line rather than shrink.

The dashboard is one bordered surface split into three equal queues by vertical hairlines. Below it, 16px down, sits a two-to-one row with 16px gaps: the "Thông báo" panel on the left and the "Lịch xuất bản" panel on the right.

Editor stand-in: the sidebar collapses to a 64px icon rail (labels, group labels and the sub-menu hidden), and the screen splits into a centred canvas (max 720px, 40px × 32px padding) and a 360px settings panel on the #fafafa ground. Its header holds the back link, the type tag, the stepper, the status name and the save time on one line, with the actions on the right. In production this screen is WordPress's own editor layout.

Responsive behaviour: at ≤1100px the editor panel narrows to 320px, list thumbnails shrink to 72px and the action column wraps under the title. At ≤960px (WordPress's own fold breakpoint, so its icon rail never applies) the sidebar becomes an off-canvas drawer: min(300px, 86vw) wide, fixed to the left edge, sliding in over 0.2s on the standard ease. Above 960px it is always the full 240px rail with labels. The drawer opens from a 36px menu button at the start of the topbar (and of the editor header), shows every label and the "Bài viết" sub-menu with its counts (on the editor too), and sits over a backdrop scrim. The scrim, the Escape key and navigating all close it. While closed on a narrow screen the drawer is `inert`, so Tab never reaches it; opening it moves focus to its first link. Every menu button carries `aria-controls="sidebar"` and an `aria-expanded` that follows the drawer. Between 861 and 960px the topbar keeps its single row (menu button, search, "Viết bài"; there is no language switch, the CMS is Vietnamese only) and the page keeps its 40px sides over the full width. At ≤860px the layout becomes a single column and the topbar wraps into rows: the menu button and "Viết bài" stay on the first row (the gap pushes "Viết bài" right), the search takes a full-width second row, and the mockup tools come last. On the article list a full-width "Bộ lọc" button (with `aria-expanded`) replaces the visible filter row; the filters stay hidden until it opens them, then stack full width. The members table turns into stacked cards: the header row is hidden and each member becomes a block (12px × 16px padding, hairline between members) with its cells stacked, the role select full width and the actions on their own line. The dashboard queues and the two lower panels stack, list rows become thumbnail + content with progress and action below the title, the stepper wraps, and the editor panel moves under the canvas.

## Elevation & Depth

The system is flat. Surfaces are separated by 1px zinc borders and the white-on-#fafafa step, not by shadow. Shadows exist in three fixed strengths, each tied to one job, plus a two-ring focus treatment.

### Shadow Vocabulary
- **Button Lift** (`box-shadow: 0 1px 2px rgba(0,0,0,.05)`): default, primary and danger buttons only; ghost and icon buttons drop it.
- **Popover** (`box-shadow: 0 4px 16px rgba(0,0,0,.08), 0 1px 3px rgba(0,0,0,.06)`): the block inserter menu (editor stand-in).
- **Overlay** (`box-shadow: 0 20px 50px rgba(0,0,0,.18)`): modal, member drawer, toast, and the navigation drawer while open.
- **Focus Ring** (`box-shadow: 0 0 0 2px #ffffff, 0 0 0 4px #18181b`): every `:focus-visible`, replacing the outline; a white gap then a near-black ring.

### Named Rules
**The Flat Working Surface Rule.** Lists, cards, queues and dashboard panels never carry a shadow. If a surface needs separation, give it a 1px n-200 border.

## Shapes

Gently rounded rectangles. Controls, nav items, thumbnails, image blocks, callouts and banners use 6px; the list, the dashboard, panels, cards, the readiness card and popovers 8px; the modal 12px; tags, progress segments, type badges and the SEO bar 4px. Pills, counts, switches, avatars, stepper dots, notification icon chips and unread dots are fully round. Borders are always 1px solid, except the dashed 1px used for drop zones, the block inserter, empty image blocks and system events in the discussion thread. The current progress segment is drawn as a 1.5px inset ring. The navigation drawer has square corners against the screen edge. Full-bleed E-magazine images drop their radius.

## Components

### Buttons
Plain, quiet, and named in words.
- **Shape:** 6px radius, 36px tall (32px small), 14px side padding (10px small), 500 weight, optional 16px leading icon with a 6px gap.
- **Default:** white with a 1px n-300 border, near-black text, Button Lift shadow; hover fills n-100.
- **Primary:** near-black fill and border, Primary Ink text; hover moves to Graphite. Used for "Viết bài", "Gửi duyệt", dialog confirms, and the first list row's action when that row waits on the viewer; other rows stay default.
- **Danger:** white with red text and a red-edge border; hover takes the red wash. Used for "Trả bài…", "Gỡ bài", "Khóa".
- **Ghost:** no border, fill or shadow, muted text; hover fills n-100. Used for back links, "Xem trên web" and "Đánh dấu đã đọc".
- **Icon button:** 36px square, 6px radius, transparent, muted icon; hover fills n-100 with near-black icon. Used for the menu button, the drawer and dialog close buttons, and the bell. The bell is a link to Tòa soạn whose `aria-label` is computed from the unread count ("Thông báo: 2 chưa đọc"); while anything is unread it carries an 8px red dot with a 2px white ring in its top-right corner.
- **Disabled:** 45% opacity, not-allowed cursor.
- **Hover / Focus:** 0.15s colour transitions on `cubic-bezier(.16,1,.3,1)`; focus shows the Focus Ring.

### Status pill and tags
- **Status pill:** 22px, fully round, white with a 1px n-200 border, 12px n-700 text and a 6px dot in the status colour (draft n-400, returned red, pending amber, ready blue, scheduled violet, published green, taken down n-700, trash n-300). Used in search results across statuses, the "Lịch xuất bản" panel and the members table.
- **Tag:** 20px, 4px radius, 1px n-300 border, 12px 600 n-700 text; carries the article type.
- **Counts:** the only navigation counts are the plain 12px numbers right-aligned in the status sub-menu. Parent sidebar items carry no count badge.

### Cards / Containers
- **Corner Style:** 8px.
- **Background:** white on the #fafafa ground.
- **Shadow Strategy:** none (see Elevation & Depth).
- **Border:** 1px n-200 outside; n-100 hairlines between rows inside.
- **Internal Padding:** 20px; panels with a header use 16px × 20px for the header and 12px × 20px rows.

### Dashboard panels
- **Panel:** white, 8px radius, 1px n-200 border. A header row (16px × 20px, bottom hairline) holds a 16px 600 heading followed by a 13px 500 muted count ("2 chưa đọc", "3 bài"), with an optional small ghost action on the right.
- **Thông báo:** a list of notifications, each a three-column row (32px icon chip, text, unread dot) with 12px gaps and n-100 hairlines between rows. The icon chip is a 32px circle: n-100 with an n-700 icon by default, red wash with a deep-red icon for a return, green wash with a deep-green icon for a publish. The text is body with the article title as a 600 link and the time on its own 13px muted line. Unread rows end in an 8px red dot, the same red as the bell's dot, read out as "Chưa đọc"; read rows hide the dot and mute their text. "Đánh dấu đã đọc" marks all as read.
- **Lịch xuất bản:** scheduled articles and articles with a proposed time, one per row: a 64px time column (13px 600 time, the date beneath in muted 400) beside the title (500 link) and its status pill. Empty state: muted text "Chưa có bài nào được hẹn giờ."

### Thumbnails and image blocks
- **List thumbnail:** 88 × 58px (72 × 48 at ≤1100px, 64 × 44 at ≤860px), 6px radius, n-100 fill, hairline border, a centred 18px n-400 image icon. Non-article types carry a near-black 4px-radius type badge in the bottom-left corner (Video with icon, E-mag, EN).
- **Image block (editor stand-in):** 16:9 (4:5 in an image pair, 21:9 full-bleed), 6px radius, n-100 fill with a muted label; empty blocks use n-50 with a dashed n-300 border. The cover preview uses n-200.

### Inputs / Fields
- **Style:** 36px, white, 1px n-300 border, 6px radius, 10px side padding; textareas start at 88px with 1.5 line height. Labels are 13px 600 above the field with a right-aligned character counter; help text is 13px muted below.
- **Topbar search:** 36px, n-50 fill, 1px n-200 border, 6px radius, a 16px search icon inset 10px from the left and 34px left padding; 240–420px wide.
- **Focus:** the Focus Ring.
- **Error:** red border plus a 3px red-wash halo; required marks and over-limit counters turn red.
- **Disabled:** n-100 fill, muted text.
- **Filter checkbox ("Gửi cho tôi"):** a 36px bordered box like a select, holding a 16px native checkbox tinted near-black and its label. BTV only. The filter is always called "Gửi cho tôi" in the list and the PV's help text, and "Gửi cho bạn" when addressing the BTV (the dashboard queue of that name); the queue's "Mở danh sách" link opens the list with the box checked.

### Article list rows
- **Meta line:** muted 14px items with 4px × 14px gaps: category, author, update time, then role-specific facts ("Gửi cho …", "Duyệt bởi …"). Pending and approved articles with a proposed time add a 13px clock icon and "Hẹn đăng <time>"; scheduled articles show "Xuất bản lúc <time>" in place of the update time. Flags (Nổi bật, Đọc nhiều, Tin ảnh) follow in 600 n-800 with muted icons.
- **Progress column:** the compact workflow progress, then the status pill when searching across statuses, then the SEO bar for BTV/QTV.
- **Action column:** one named small button, right-aligned; only the first row may be primary.

### Members table
- **Table:** inside a white 8px-radius surface with a 1px n-200 border. Header cells are 13px 600 muted with a hairline beneath; body cells have 12px vertical padding, 12px side padding and n-100 hairlines between rows. The first cell pairs a 30px avatar with the name (600) and the email (13px muted); the role is a select, the state a status pill ("Đang hoạt động" green dot, "Đã khóa" n-700 dot); actions are small named buttons ("Đặt lại MK", "Khóa" in danger). Locked rows mute their text.
- **≤860px:** stacked cards, as described in Layout.

### Navigation
- **Sidebar:** white, 240px, logo mark (32px near-black square, 6px radius, "PG") and product name at top, account block at the bottom above a hairline. Items are 36px, 6px radius, n-600 text with an 18px line icon; hover and current fill n-100 with near-black text, current at 500 weight. Parent items have no count badge.
- **Status sub-menu:** directly under "Bài viết", indented 21px behind a 1px n-200 guide line. Each status is a 30px, 13px n-500 item with its count right-aligned in 12px 500 muted; the current status fills n-100 with near-black 600 text and count and takes `aria-current` in place of "Bài viết". The order is the fixed workflow order (Đang viết, Bị trả lại, Chờ duyệt, Chờ xuất bản, Hẹn giờ, Đã xuất bản, Gỡ xuống, Thùng rác); each role sees its subset and lands on the queue that needs it (PV Đang viết, BTV Chờ duyệt, QTV Chờ xuất bản). Hidden in the editor rail on wide screens.
- **Navigation drawer (≤960px):** the same sidebar, full labels and sub-menu, sliding in from the left at min(300px, 86vw) with the Overlay shadow over the backdrop scrim. Opened by the menu button in the topbar or editor header, which moves focus into the drawer; closed by the scrim, Escape or navigating. Closed, it is `inert`. The menu buttons carry `aria-controls` and a live `aria-expanded`.
- **Panel tabs (editor stand-in):** text tabs with a 2px near-black inset underline on the selected tab, for Thông tin / Trang chủ / SEO / Trao đổi; a count shows as a near-black 11px pill.

### Workflow Progress (signature)
- **Compact form (list rows, dashboard queues):** a header row with the status label (13px 600, near-black) and "Bước n/3" (muted) on the right, over three equal 6px segments with 3px gaps and 4px radius. Each segment carries an 11px caption beneath it naming who holds that step: PV, BTV, QTV; the full role names (Phóng viên, Biên tập viên, Quản trị viên) are read out in the element's `aria-label`. Done segments fill near-black; the current segment, the one holding the article now, is white with a 1.5px near-black inset outline and a bold near-black caption; empty segments are n-200. A segment that sent the article back or took it down fills solid red with a bold deep-red caption, and the label turns red. Returned: the label reads "BTV trả lại" with "Bước 1/3"; the PV segment fills near-black (the reporter finished writing) and the BTV segment is solid red (`aria-label` "Tiến độ bài: BTV trả lại, bước 1 trên 3 (Phóng viên)"). Taken down: PV and BTV done, the QTV segment solid red, label "Đã gỡ khỏi trang". Published: every segment turns green, the label deep green, and the step text reads "Hoàn tất". Trash: all segments empty and the label greyed.
- **Editor form (header stepper, editor stand-in):** an ordered list Viết bài → Biên tập duyệt → Xuất bản, three 20px round dots joined by 28px × 2px connectors. Done dots fill near-black with a check and darken the connector after them; the current dot is outlined near-black with a 3px n-200 halo and bold label; a red dot with a white × and a red label marks the step that sent the article back or took it down. Returned: Viết bài is done (near-black check) and Biên tập duyệt is red with ×. Taken down: Xuất bản is red with ×. The published state turns done dots and connectors green. Where this stepper appears inside the native WordPress editor is not settled.

### Callouts and banners
- **Return reason:** a 6px-radius red-wash box with a red-edge border and deep-red 13px text, spanning the title-to-action columns of the list row (and plain red text in dashboard queues), with the editor's name in bold.
- **Banners (editor stand-in):** 12px × 14px padding, 6px radius, 1px border, a leading line icon; danger (red wash: who returned the article, when, and the reason), info (n-50), neutral (n-100) and scheduled (violet wash, violet edge, deep violet text, clock icon). The scheduled banner shows on Chờ duyệt and Chờ xuất bản articles with a proposed time, for BTV and QTV: "Giờ đăng đề xuất: <time>", then for the QTV "Bấm “Lên lịch” để bài tự xuất bản lúc đó." and for the BTV "QTV sẽ lên lịch khi xuất bản." On a Hẹn giờ article it reads "Bài sẽ tự xuất bản lúc <time>."
- **WordPress and plugin notices** [`.notice`, `.update-nag`, `div.updated`, `div.error` inside the shell and the PGDS meta box]: drawn as banners, never with WordPress's coloured left bar or blue links. Updates, warnings, info and success use the info banner (n-50 fill, n-200 border, 6px radius, 12px × 14px, 13px n-800 text, near-black underlined links); errors use the danger banner (red wash, red edge, deep red text). Core's dismiss button stays, recoloured to n-500 / n-900.
### Editor screen (mockup stand-ins)
These record the mockup only. Production uses the native WordPress control named in brackets.
- **Settings panel** [Gutenberg document sidebar and the PGDS meta box]: #fafafa panel with white tabs, sections divided by hairlines, 14px 700 section titles, standard fields, a two-column segmented type picker, a 1–4 rank picker and switches, all near-black when pressed or on.
- **Thời gian xuất bản** [the native publish/schedule panel and the `_pgds_proposed_date` field in the PGDS meta box]: shown to BTV and QTV on Chờ duyệt, Chờ xuất bản and Hẹn giờ, as the section directly under the readiness card at the top of the Thông tin tab. A radio group with 6px gaps ("Ngay khi QTV xuất bản", "Hẹn giờ"), native radios tinted near-black with 14px labels; choosing "Hẹn giờ" reveals a standard 36px datetime field, and help text sits beneath. When a time is set on a Chờ duyệt or Chờ xuất bản article, the QTV's primary publish button reads "Lên lịch <time>" (e.g. "Lên lịch 06:00 · 30/11") instead of "Xuất bản"; the native WordPress button it stands for reads "Lên lịch".
- **Canvas, blocks and inserter** [the block editor and its inserter]: see Typography, Image blocks and the Popover shadow.
- **Discussion thread** [WordPress Notes]: 28px avatars, white bordered bubbles, dashed muted bubbles for system events, red-wash bubbles for return reasons.

### Overlays
- **Modal:** white, 12px radius, 24px padding, max 560px, Overlay shadow over the backdrop, footer buttons right-aligned (Hủy, then the primary or danger confirm).
- **Member drawer:** right-side, max 460px, white, Overlay shadow over the backdrop, hairline-separated head and foot.
- **Toast:** near-black, white text, 6px radius, bottom centre, Overlay shadow; red for errors; slides up 8px over 0.3s.

## Do's and Don'ts

### Do:
- **Do** keep working surfaces white on the #fafafa ground, separated by 1px n-200 borders.
- **Do** use near-black (n-900) for the primary action, current selection, filled progress and the focus ring, and n-700 for its hover.
- **Do** show workflow status as a neutral pill with a 6px status dot, and the full workflow as the labelled 3-step progress with "Bước n/3".
- **Do** caption the compact progress by role (PV · BTV · QTV) and keep the editor stepper named by the work (Viết bài → Biên tập duyệt → Xuất bản).
- **Do** fill solid red the step that sent an article back or took it down, and fill near-black every step finished before it ("BTV trả lại": PV near-black, BTV red).
- **Do** put article status navigation in the sidebar sub-menu under "Bài viết", in the fixed workflow order, with counts that match the list; on narrow screens open the same sidebar as a drawer from the menu button, and toggle the list filters with "Bộ lọc".
- **Do** keep the closed drawer inert, close it on Escape, and keep `aria-expanded` / `aria-controls` on every button that opens it.
- **Do** keep counts in the status sub-menu only; parent sidebar items carry none.
- **Do** let the filter row wrap from the list's left edge, with the search field taking the free width.
- **Do** give each list row one named action, with at most the first row's action filled.
- **Do** write the reason for a return or take-down in a red-wash callout next to the article.
- **Do** show a proposed publish time in words with a clock icon: "Hẹn đăng <time>" on the list row and "Giờ đăng đề xuất: <time>" in the violet banner of the editor.
- **Do** keep thumbnails and image blocks as neutral grey placeholders with a line icon.
- **Do** keep controls at 36px (32px small) and use the Focus Ring on every focusable element.
- **Do** treat the mockup's editor screen as a stand-in for the native WordPress editor; style only what PGDS builds itself.

### Don't:
- **Don't** introduce brand or decorative colour on working screens; hue is for status and errors only.
- **Don't** reintroduce the warm cream/brown/gold or lacquer palettes the user rejected.
- **Don't** fill status labels with colour or use colour alone to convey a status; the label text is always present.
- **Don't** put article status tabs on the list page; status navigation belongs to the sidebar.
- **Don't** reorder the status sub-menu by role; the order is the workflow's.
- **Don't** add count badges to parent sidebar items.
- **Don't** show workflow progress as unlabelled marks; every step has words.
- **Don't** tint thumbnails or image placeholders by category or type.
- **Don't** add shadows to lists, cards, queues or panels.
- **Don't** add a second typeface.
- **Don't** build a custom editor shell, panel or action bar from the editor stand-ins.
