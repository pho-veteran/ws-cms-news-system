# Phase 0 verification notes (EPIC #61, issue #62)

Date: 29/11/2026. Environment: `infra/local` (Docker), WordPress 7.1.5, PHP 8.3.
Read with `docs/plans/admin-cms-redesign.md` (sections 7 and 8) and
`docs/plans/admin-cms-migration-audit.md` (sections 0 and 4).

## 1. WordPress 7.1.5

- `infra/local` now pins `wordpress:7.1.5-php8.3-apache` (it was the floating `php8.3-apache` tag), so CI
  and local runs test the same core. `wp core version` reports `7.1.5`.
- The theme header declares `Requires at least: 6.9` (Notes ship in 6.9) and `Tested up to: 7.1`.
- Regression run on 7.1.5: `php -l` (lint.sh), `cms-editor-regression.sh` (CMS editor, schedule, workflow,
  notes) and `compatibility-regression.sh` (EPIC #3 contracts, pending menu) all pass.
- Production core is updated by the operator through WordPress itself; deploys only ship the theme
  (see `RUNBOOK.md`). Nothing in this phase touches production.

## 2. Notes with `pgds_reporter` and on `pending` posts

Covered by `tools/tests/notes-regression.php` (runs inside `cms-editor-regression.sh`):

| Check | Result |
|---|---|
| `post` declares `editor` support with `notes => true` | pass |
| Reporter creates a note (REST `POST /wp/v2/comments`, `type=note`) on own `draft` and own `pending` article | pass (201) |
| Reporter lists notes on own pending article (`context=edit`) | pass |
| Reporter cannot create or read notes on another reporter's article | pass (403) |
| Editor replies to the reporter's note and reads all notes | pass |
| Notes do not change `comment_count`, default `get_comments()`, or `pgds_reader_comments()` | pass |
| Anonymous `GET /wp/v2/comments?type=note` is refused | pass |
| No email is sent when notes are created or answered | pass |

Core gates notes on `edit_post` of the parent post, so a reporter sees notes only on articles they can edit:
their own drafts and pending articles (plan D5, risk 3).

UI check of the same flow (PV adds notes, submits, BTV replies) is done by the Codex browser run attached to
the Phase 0 PR: all seven steps passed (evidence branch `evidence/epic-61`, folder `phase0/`).

Observations from that run, both core behavior and not blockers:

- A note's link to its block is stored in the block attributes (`metadata.noteId`) and saved with the post.
  A note added to a pending article and left without saving the article shows "Original block deleted"
  to the next reader, although the note itself is kept. The one-page guide (Phase 6) should say "save the
  article after adding a note".
- Below the medium breakpoint Gutenberg shortens "Submit for Review" to "Publish" for users without
  `publish_posts`; the button still submits for review (`pending`).

## 3. Notes email

WordPress 7.1 has one option for every notes email (post-author notice and @mentions): `wp_notes_notify`
(Settings › Discussion › "Anyone posts a note"). The theme forces it off with
`pre_option_wp_notes_notify` (`inc/comments.php`, `pgds_disable_notes_email()`), so a fresh install or a
changed setting cannot re-enable it (plan D6).

## 4. Risk 2: editing a published post without `publish_posts`

**The assumption in the plan is wrong for WordPress 7.1.5.** Source: `wp-includes/js/dist/editor.js`,
`PublishButtonLabel()` and `PostPublishButton`:

```js
if (!hasPublishAction) {
  return isSmallerThanMediumViewport ? __("Publish") : __("Submit for Review");
}
if (... || isPublished || ...) {
  return __("Save");
}
...
let publishStatus = "publish";
if (postStatusHasChanged) {
  publishStatus = postStatus;
} else if (!hasPublishAction) {
  publishStatus = "pending";
}
```

`hasPublishAction` is the `wp:action-publish` link in the REST response, which core adds only when the user
has the post type's `publish_posts`. The check for it comes before the check for `isPublished`. So once the
editor role loses `publish_posts` (Phase 1, D4), an editor opening a live article sees "Submit for Review"
("Gửi duyệt") instead of "Save"/"Update", and clicking it saves the article as `pending`: the article leaves
the site. REST accepts that change because moving to `pending` needs no publish capability.

Consequence for Phase 1 (must ship together with removing `publish_posts` from the editor role):

1. Add the `wp:action-publish` link to the REST response of an already published (or scheduled) post when
   the user can edit it (`edit_published_posts`). Gutenberg then labels the primary button "Save"
   ("Cập nhật"/"Lưu") and sends `status=publish`.
2. Accept that request on the server: when the post is already `publish` and the request repeats
   `status=publish`, drop the status change so core's `rest_cannot_publish` check does not reject a plain
   update. Any real status change (draft/pending → publish/future) still requires `publish_posts`.
3. Keep a server-side guard: a user without `publish_posts` cannot move a live article to `pending`
   through the editor; taking an article down goes through "Gỡ bài" with a reason.

Phase 1 tests must cover all three, and the Phase 1 Codex run must show the editor's button on a live
article.

## 5. Audit section 4 assumptions

| Assumption | Status after this redesign |
|---|---|
| New statuses must be registered with `exclude_from_search=false` | Not applicable: no custom status (plan section 4) |
| `post_date_gmt` freezes when a post leaves draft/pending | Avoided by design: the proposed date stays in `_pgds_proposed_date` until the administrator schedules (risk 5, Phase 4) |
| Cache purge on publish → draft | Still valid: `pgds-cache-flush.php` purges on any transition from `publish`; "Gỡ bài" must use `wp_update_post` (Phase 1) |
| Featured/Most-read slots of an unpublished post | Still valid: warn in the republish flow (Phase 3) |
| SEO box and SEO bar | The SEO Framework is not installed locally (`infra/local/README.md`); verify on staging in Phase 6 |
| No `@wordpress/*` import, globals only | Confirmed by the plan (D1, D2): admin JS stays vanilla and only reads `window.wp.data` |
