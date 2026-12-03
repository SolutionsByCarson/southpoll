# Prompt for the ops agent — restore the deleted member photos (2026-12-03)

Copy everything below the line to the agent. Companion to `temp/12-ops-handoff-2026-12-02.md` Item 7 and
`temp/13-image-restore-plan.md`.

---

You are restoring member-uploaded photos that were deleted from the southpoll.com production file system, a WordPress site
hosted at WP Engine (environment name "southpollgr", production). Work only in the WP Engine portal, WP Engine support chat
and SFTP. Do not touch wp-admin, the database, plugins or themes. Do not run a WP Engine "restore" of any kind yourself.

## What happened

Two files-only pushes from Local mirrored `wp-content/uploads` from the developer's machine and deleted every file that
existed only on production:

| Push | Window of uploads deleted (UTC) | Where the files still exist |
|---|---|---|
| 2026-11-25, about 20:00–20:45 UTC | 2026-11-19 → 2026-11-25 20:00 | any backup point taken between 11-25 00:00 and 11-25 20:00 (the automatic daily point), or the last point before 20:00 |
| 2026-12-03, about 02:10 UTC | 2026-12-02 16:08 → 2026-12-03 02:10 | the manual backup point named "before 0.3.2" taken 12-02 evening, or any automatic point in that window |

The database still references the files, so affected listing and farm pages show broken images. Only the files are missing.
Known affected paths are under `wp-content/uploads/2026/11/` and `wp-content/uploads/2026/12/` with names like
`farm-191-listing-XXXXXX-….jpg` (plus WordPress size variants `-300x200`, `-768x512`, `-1024x683`, `-150x150`).

## What you must NOT do

- Never run a full "Restore" or a "files" restore of a backup point. It would replace the whole file tree, roll the plugin
  back to an older version and delete everything uploaded since that point.
- Never delete or overwrite any existing file on production. This is an additive copy only.
- Never restore or touch the database.
- Do not push or deploy anything.

## Do this

### 1. Identify the two source backup points
WP Engine User Portal → Sites → southpollgr → Production → Backup points.
- Source A (November): the latest backup point BEFORE 2026-11-25 20:00 UTC. Note its name and timestamp.
- Source B (December): the manual point named "before 0.3.2" from 2026-12-02 (or, if absent, the latest automatic point
  BEFORE 2026-12-03 02:10 UTC and AFTER 2026-12-02 16:08 UTC).
Record both names/timestamps for the report.

### 2. Preferred route: ask WP Engine support to do a folder-level additive restore
Open the support chat from the portal and send this request (adjust the point names):

> Please copy the folders `wp-content/uploads/2026/11` and `wp-content/uploads/2026/12` from backup point
> "<Source A name/time>" and from backup point "<Source B name/time>" into the live Production environment of
> southpollgr. Add missing files only. Do not delete, overwrite or replace any file that currently exists on the
> environment, and do not restore anything else (no database, no plugins, no themes, no other folders).
> Two files-only deploys on 2026-11-25 and 2026-12-03 removed member-uploaded images that existed only on production.
> Please confirm when the copy is complete and tell me how many files were added from each point.

If support confirms they did it, skip step 3 and go to step 4. Keep the chat transcript or ticket number.

### 3. Fallback route: partial download + SFTP upload (only if support cannot do step 2)
1. For Source A and Source B: backup point → Download ZIP → **Partial backup** → tick only **Uploads** → request. An
   e-mail with a download link arrives for each.
2. Download both ZIPs into a new empty folder outside any site folder. Extract each into its own subfolder (A and B).
3. From each extract keep only `wp-content/uploads/2026/11` and `wp-content/uploads/2026/12`.
4. Portal → Production → SFTP users → create a user for this task (or use an existing one). Host
   `southpollgr.sftp.wpengine.com`, port 2222, protocol SFTP.
5. Connect with WinSCP or FileZilla. Set the transfer rule to **skip existing files** before uploading anything
   (FileZilla: Edit → Settings → Transfers → File exists action → Download/Upload = Skip; WinSCP: on the first overwrite
   prompt choose Skip with "apply to all"). Confirm the rule is active.
6. Upload the kept folders from A into `wp-content/uploads/` (so files land in `wp-content/uploads/2026/11/…`), then the
   kept folders from B. Count files transferred versus skipped and record both numbers.
7. Delete the SFTP user you created and delete the downloaded ZIPs and extracts when done.

### 4. Spot-check
Open https://southpoll.com/classifieds/ and https://southpoll.com/members/ in a browser and confirm no listing or farm
card shows a broken image. Then WP Engine portal → Production → Caching → Clear all caches, and reload both pages once more.

### 5. Report back
Reply with: the two backup points used (name + timestamp), which route you used (support or SFTP), the support ticket or
chat reference, the number of files added per source, the number skipped, whether the cache was cleared, and anything that
did not go as described. Finish with the words "images restored" so the developer session can run its full photo check.

## Addendum (2026-12-03, after the developer check)

- November: 56 attachments (402 files, originals plus size variants) are missing, all uploaded between 2026-11-19 14:48 and
  2026-11-25 19:54 UTC, all under `wp-content/uploads/2026/11/`. File names start with `farm-31-`, `farm-47-`, `farm-124-`,
  `farm-139-`, `farm-191-`, `farm-217-`, `farm-271-`, `farm-286-`, `farm-371-`, `farm-515-`, `farm-734-`, `farm-918-` and
  `feedback-12-`.
- Source A must therefore be a backup point taken AFTER 2026-11-25 19:54 UTC and BEFORE the push (about 20:00 UTC). Look
  first for a manual point named like "before 0.3.1" from 11-25. If no point exists in that window, use the latest point
  before the push anyway and state its timestamp in the report; files uploaded after it cannot be recovered.
- December: the developer cannot list these (they are not in the local database copy), but at least one listing photo for
  farm 47 under `wp-content/uploads/2026/12/` is missing. Source B as described above covers them.
- Spot-check after the copy: https://southpoll.com/wp-content/uploads/2026/11/farm-124-logo-tYapWv.jpg and
  https://southpoll.com/wp-content/uploads/2026/11/farm-139-gallery-BYOAWY.jpg must load (not 404).
