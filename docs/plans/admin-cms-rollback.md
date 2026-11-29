# Rollback checklist: admin CMS redesign (EPIC #61)

Use this when the newsroom admin from EPIC #61 (Tòa soạn, Bài viết lists, review meta box,
Thành viên, route guard) has to be taken back to the pre-EPIC admin on production.
Owner and trigger: RUNBOOK.md section 9.

## 1. What a deploy changes

- `.github/workflows/deploy.yml` runs on every push to `main` (and on manual dispatch). It
  builds the theme assets and promotes a release containing the `pgds` theme, the
  `pgds-lunar-calendar` plugin and the two mu-plugins `pgds-cache-flush.php` and
  `pgds-lunar-loader.php` (RUNBOOK.md section 1). It then reloads php-fpm, flushes the
  FastCGI cache and purges Cloudflare.
- EPIC #61 changes **only the theme** (`wp-content/themes/pgds`) among the deployed paths,
  plus tests, docs and the local Docker stack, which are not deployed. Check before
  merging: `git diff --stat origin/main origin/dev -- wp-content/plugins wp-content/mu-plugins`
  must be empty.
- The deploy never touches WordPress core, third-party plugins (The SEO Framework,
  two-factor, WP Mail SMTP, redis-cache), uploads, or the database. Everything the new
  admin stores in the database is written at runtime by the theme (section 4).

## 2. Before merging dev → main (backups)

RUNBOOK.md records that the origin has **no application backup**. The export below is the
only recovery point for data, so take it every time.

On the origin (WordPress root `/var/www/pgds`, run WP-CLI as the web user):

```bash
cd /var/www/pgds
STAMP=$(date -u +%Y%m%dT%H%M%SZ)
mkdir -p ~/pgds-pre-epic61 && cd ~/pgds-pre-epic61

# 1. Full database export.
wp --path=/var/www/pgds db export "db-$STAMP.sql"

# 2. Roles and capabilities as stored in the database.
wp --path=/var/www/pgds option get wp_user_roles --format=json > "roles-$STAMP.json"
for r in administrator editor pgds_reporter author contributor; do
  wp --path=/var/www/pgds cap list "$r" > "caps-$r-$STAMP.txt" 2>/dev/null
done
wp --path=/var/www/pgds option get pgds_roles_version > "roles-version-$STAMP.txt"

# 3. Who holds which role.
wp --path=/var/www/pgds user list --fields=ID,user_login,user_email,roles --format=csv > "users-$STAMP.csv"

# 4. The theme commit that is live now.
git -C <repo checkout> rev-parse origin/main > "main-$STAMP.txt"
```

Copy the folder off the instance (S3 or a workstation) before merging.

Capability notes for the record:

- **Biên tập viên (`editor`) loses `publish_posts`** compared with `main`. On both branches
  editors already lack `publish_pages`, `delete_published_posts` and
  `delete_published_pages` and keep `edit_published_posts`. On `dev` editors also gain
  `pgds_review_posts` plus the Lời Phật dạy / lunar-note capabilities
  (`pgds_restrict_publishing_caps()` in `inc/editorial-roles.php`). This happens **at
  runtime** through the `user_has_cap` filter; the stored `editor` role is not rewritten,
  so the revert gives `publish_posts` back without a database change.
- The **Phóng viên** role (`pgds_reporter`) already exists on `main`.
  `PGDS_ROLES_VERSION` is `'1'` on both branches, so `pgds_sync_editorial_roles()` does not
  rebuild the stored role on deploy or on revert. If a later change bumps
  `PGDS_ROLES_VERSION`, the role is rebuilt once from `pgds_reporter_capabilities()` and the
  option `pgds_roles_version` changes; record both values before such a merge.

## 3. How to revert

1. Find the merge of `dev` into `main` that shipped EPIC #61:
   `git log --first-parent --oneline origin/main` (the merge or squash commit of the
   dev → main PR).
2. Revert it on a branch from `main` and open a PR to `main`:
   - merge commit: `git revert -m 1 <merge-sha>`
   - squash commit: `git revert <squash-sha>`
3. Merge the revert PR. The push to `main` runs `deploy.yml`, which builds and promotes the
   previous theme, reloads php-fpm, flushes FastCGI and purges Cloudflare. No manual cache
   purge is needed.
4. If the pipeline is unavailable, restage the previous retained release through the
   restricted deploy boundary (RUNBOOK.md section 1, break-glass). Do not copy files as root.

Plugins and core are untouched by the EPIC, so nothing else is rolled back. Do **not**
restore the database export for a code rollback: it would also discard every article,
comment and account created since the merge. Restore it only for data loss.

## 4. Data the new admin leaves behind

All keys are written by the theme at runtime. After a revert the old theme ignores them.

### Post meta (articles)

| Key | Written when | After revert |
| --- | --- | --- |
| `_pgds_return_note`, `_pgds_returned_by`, `_pgds_returned_at` | BTV returns an article (Bị trả lại) | Harmless. The article is a native `draft`; it shows as an ordinary draft. |
| `_pgds_approved_by`, `_pgds_approved_at` | BTV approves (Chờ xuất bản) | Harmless. The article stays native `pending`, so it appears in the old pending queue. |
| `_pgds_proposed_date` | BTV proposes a publication time | Harmless. Never copied into `post_date` until QTV schedules; the old admin ignores it. Tell editors to schedule these by hand: `wp post list --post_status=pending --meta_key=_pgds_proposed_date --fields=ID,post_title` |
| `_pgds_unpublished_note`, `_pgds_unpublished_by`, `_pgds_unpublished_at` | BTV takes an article down (Gỡ xuống) | Harmless, but these articles become ordinary drafts with no visible reason. List them for the editors: `wp post list --post_status=draft --meta_key=_pgds_unpublished_note --fields=ID,post_title` |
| `_pgds_assignee` | PV picks "Gửi cho" | Harmless. |
| `_pgds_submitted_at`, `_pgds_scheduled_at`, `_pgds_scheduled_by`, `_pgds_published_at`, `_pgds_published_by` | Status transitions (notification feed) | Harmless. |

All of these start with `_`, so WordPress hides them from the Custom Fields box. None is
read by the reader-facing templates.

### Notes (comments)

Return and take-down reasons are also saved as WordPress **Notes** (`comment_type = 'note'`)
anchored to the first block of the article (a `noteId` in the block's metadata). Notes are a
WordPress core feature, so they keep working after a revert and stay private to editors.
Only the theme's `pgds_disable_notes_email` filter goes away; core may then email the post
author about new notes. Harmless.

### User meta and options

| Key | Meaning | After revert |
| --- | --- | --- |
| `_pgds_locked` (user meta, `1`) | Account locked on Thành viên | **Not harmless, see below.** |
| `_pgds_group` | Nhóm / lớp label | Harmless. |
| `_pgds_last_login` | Last sign-in time for the members table | Harmless. |
| `pgds_notifications_read_at` | When the user last marked notifications read | Harmless. |
| `pgds_notifications_version` (option) | Cache key of the notification feed | Harmless. |
| `session_tokens` | Cleared when an account is locked | Harmless. |

The brief that requested this checklist named `pgds_locked`, `pgds_locked_at` and
`pgds_locked_by`; the code stores only `_pgds_locked`. There is no lock timestamp or
author.

**Locked accounts can sign in again after a revert.** The lock is enforced by theme hooks
(`pgds_member_refuse_locked_login`, the password-reset refusals). Once the old theme is live,
a locked account signs in with its last password and can request a password reset. Before
merging the revert, list them:

```bash
wp --path=/var/www/pgds user list --meta_key=_pgds_locked --meta_value=1 \
  --fields=ID,user_login,user_email,roles
```

Then, for each account that must stay out, do one of these right after the revert deploys:

```bash
# Remove every role: the account can sign in but reaches nothing.
wp --path=/var/www/pgds user remove-role <ID>
# And give it an unknown password, ending its sessions.
wp --path=/var/www/pgds user update <ID> --user_pass="$(openssl rand -base64 24)" --skip-email
wp --path=/var/www/pgds user session destroy <ID> --all
```

Keep the account (do not delete it) so its articles keep their author.

## 5. Restore roles and capabilities

Normally nothing to do: the editor restriction is a runtime filter and the stored roles were
not changed (section 2). After the revert deploys, check:

```bash
wp --path=/var/www/pgds cap list editor | grep -E '^(publish_posts|edit_published_posts)$'
wp --path=/var/www/pgds eval 'echo user_can( <editor user ID>, "publish_posts" ) ? "editor can publish\n" : "editor CANNOT publish\n";'
wp --path=/var/www/pgds option get pgds_roles_version     # expect the pre-merge value
diff <(wp --path=/var/www/pgds option get wp_user_roles --format=json) ~/pgds-pre-epic61/roles-<STAMP>.json
```

If the stored roles differ from the backup (for example after a manual change on Kỹ thuật
→ Users), restore the one role from the JSON backup rather than the whole database:

```bash
wp --path=/var/www/pgds option update wp_user_roles --format=json < ~/pgds-pre-epic61/roles-<STAMP>.json
```

Then compare `wp user list --fields=ID,user_login,roles` with `users-<STAMP>.csv` and fix
role changes made on Thành viên that should not survive (`wp user set-role <ID> <role>`).

## 6. Smoke checks after rollback

Reader site (anonymous, with a cache-busting query on the origin as in RUNBOOK.md section 2):

- [ ] Home page 200, 11 zones render, no PHP notice in the HTML.
- [ ] One published article 200; one Lời Phật dạy link redirects to its YouTube video.
- [ ] Hashed CSS and JS URLs in the page resolve (200).

Admin:

- [ ] An administrator signs in and lands on the native Dashboard; the black admin bar and
      the native menu are back.
- [ ] `wp-admin/admin.php?page=pgds-newsroom` is no longer a PGDS page.
- [ ] An editor opens a pending article and sees **Publish** again (section 5).
- [ ] A reporter (Phóng viên) can still create a draft and **Submit for Review**.
- [ ] Locked accounts from section 4 cannot reach anything.
- [ ] Scheduled articles still publish: `wp cron event list --fields=hook,next_run_gmt | grep publish_future_post`.
- [ ] The php-fpm and nginx error logs on the origin show no new fatal errors since the
      revert deployed.
- [ ] Tell the newsroom which articles were in Bị trả lại, Chờ xuất bản with a proposed time,
      and Gỡ xuống (section 4 queries), since the old admin does not show those states.
