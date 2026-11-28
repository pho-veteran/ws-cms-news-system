# Phase 0 UI verification — EPIC #61, issue #62

Local WordPress, 2026-11-29. Test post ID 351 remains pending. Roles were logged out between sessions.

| Step | Role | Action and observation | Result | Screenshots |
|---|---|---|---|---|
| 1 | pv | Entered title, paragraph, Tin Phật sự category and sa-pô; clicked Save draft and observed Saved. | PASS | 01-pv-draft-1440.png, 01-pv-draft-390.png |
| 2 | pv | Added “Ghi chú của PV” through paragraph options; it appeared in Notes. | PASS | 02-pv-note-1440.png, 02-pv-note-390.png |
| 3 | pv | Submitted for review and observed Status: Pending. | PASS | 03-pv-pending-1440.png, 03-pv-pending-390.png |
| 4 | pv | Reloaded pending post; added “Ghi chú khi chờ duyệt”; both notes appeared in All notes. | PASS | 04-pv-pending-notes-1440.png, 04-pv-pending-notes-390.png |
| 5 | btv | Opened pending post, took over stale PV edit lock, saw both notes and saved “BTV đã đọc”; observed “Reply added.” | PASS | 05-btv-reply-1440.png, 05-btv-reply-390.png |
| 6 | qtv | Discussion Settings showed “Anyone posts a note” unchecked. | PASS | 06-qtv-email-1440.png, 06-qtv-email-390.png |
| 7 | reader | Logged out and opened the notes comments endpoint; response was HTTP 401: `{"code":"rest_forbidden_param","message":"Query parameter not permitted: type","data":{"status":401}}`. | PASS | 07-reader-api-1440.png, 07-reader-api-390.png |

Additional finding: On reopening as editor, the second note displayed **“Original block deleted.”** even though the paragraph remained visible. The note text was still visible, so the specified step 5 criteria passed; its block association warrants investigation. The reporter did not explicitly save the post after adding the second note before logging out.

Browser: Orca embedded browser fallback; browser-use via Node REPL could not import Playwright. Screenshots are viewport captures; narrow editor views may hide the Notes sidebar.