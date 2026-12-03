# Image restoration gameplan (2026-12-03)

## What happened
Local → Connect → Push copies the whole file tree, including `wp-content/uploads`, and makes production match Local. Files
that existed only on production were deleted. Two pushes did this:

| Push | Local held uploads as of | Deleted on production |
|---|---|---|
| Round 1, 2026-11-25 (0.3.1) | the 11-19 launch snapshot | everything members uploaded 11-19 → 11-25 |
| Round 2, 2026-12-02 evening (0.3.2) | the 12-02 16:08 UTC pull | everything uploaded 12-02 16:08 → 12-03 02:10 UTC |

Confirmed so far from the live site: 4 listing photos (farms 191, 286, 515 from November; farm 47 from December). The
database still points at the files, so the pages show broken images. Nothing in the database was lost.

A fifth broken image is unrelated: a legacy RTCL photo with `×` in its file name that the browser cannot request
(`uploads/classified-listing/2026/09/Copy-of-Farm-Photos-1.0-500-×-350-px-2026-09-19T050311.001.jpg`). It needs a rename
or the listing's photo re-set; park it.

## Why not restore the WP Engine backup
A WP Engine restore is all-or-nothing per type: "files" puts back the entire file tree of that point, so the 11-24 backup
would roll the plugin back to 0.3.0 and delete every file uploaded after 11-24. There is no "merge". The backups are the
right *source*; the uploads folder must be *added* to production, not restored over it.

## The plan

### Step 0 — exact list (Claude, 10 minutes, needs Local running)
Start the site in Local. Claude runs `temp/scripts/media-check.php`: it takes every image attachment created since launch
from the Local copy of the production database, every size, and HEAD-checks each URL on southpoll.com. Output:
`temp/reports/media-check-<date>.csv` (missing URL, farm / listing, upload date → which backup has it). That list is also
the acceptance test at the end.

**Result (2026-12-03, `temp/reports/media-check-20261203-215630.csv`):** 56 attachments = 402 files missing, every one uploaded between
2026-11-19 14:48 and 2026-11-25 19:54 UTC (so all deleted by the 11-25 push). Farms 31, 47, 124, 139, 191, 217, 271, 286, 371,
515, 734, 918 plus 5 feedback screenshots from 11-20. The check cannot see uploads made after the 12-02 16:08 UTC DB pull, so
the December window (12-02 16:08 → 12-03 02:10) is known only from the live scan (farm 47 listing photo in `uploads/2026/12`).
**Timing caveat:** the newest missing files (farms 918, 217, 124 at 19:12–19:54 UTC on 11-25) exist only in a backup point
taken after 19:54 UTC and before the push. If the only point before the push is the daily automatic one from earlier that day,
those three farms' photos are gone and the members must re-upload. The manual "before 0.3.1" point, if one was taken, is
the right source.

### Step 1 — get the two backup points (Carson, WP Engine portal)
WP Engine → southpollgr (production) → Backup points.
1. The automatic backup closest *before* the 11-25 push (the 11-25 daily backup runs around midnight, so the 11-24/11-25
   point before ~19:00 UTC on 11-25; the build log has the push time). Holds the November uploads.
2. The manual backup "before 0.3.2" from 12-02 evening (or the automatic 12-02 point). Holds the December uploads.
For each: Download ZIP → **Partial backup** → tick only **Uploads** (wp-content/uploads) → an e-mail arrives with the link.
Download both ZIPs to a scratch folder on your machine (not into the Local site folder).

Option A (less work, same result): open a WP Engine support chat and ask them to copy `wp-content/uploads/2026/11` and
`wp-content/uploads/2026/12` from each of those two backup points into the live environment, adding missing files only,
no deletions. They do folder-level restores on request. If they do it, skip Step 2.

### Step 2 — add the missing files over SFTP (Carson, ~20 minutes)
1. Extract both ZIPs. From each, keep only `wp-content/uploads/2026/11` and `wp-content/uploads/2026/12` (plus any other
   folder the Step 0 list names).
2. WP Engine portal → production → SFTP users → create or reuse one; connect with FileZilla / WinSCP to
   `southpollgr.sftp.wpengine.com`, port 2222.
3. Upload the folders into `wp-content/uploads/` with the transfer rule **"skip existing files"** (FileZilla: Edit →
   Settings → Transfers → File exists action → Skip; WinSCP: "Skip" in the overwrite dialog, "apply to all"). Member
   photos have unique random names (`farm-191-listing-OGcg2A-…`), so nothing legitimate is ever overwritten.
4. Upload the 12-02 ZIP's folders second: it is the newer snapshot of the same months.

### Step 3 — verify (Claude)
Tell Claude "images restored". It re-runs `media-check.php` (0 missing expected) and reloads the four known broken pages.
WP Engine → Caching → Clear all caches if a page still shows a stale broken image.

### Step 4 — never again (already half done)
- `wp-content/uploads/` is in `.wpe-push-ignore` as of commit f813c19, so a push now leaves member photos alone even if
  the whole tree is pushed.
- From now on push **only the folders we change**. In Local → Connect → Push, the file list lets you tick folders: tick
  `wp-content/plugins/southpoll-membership`, and `wp-content/themes/pro-child` or `wp-content/mu-plugins` only when the
  release notes say they changed. Leave everything else unticked, database unticked.
- Before confirming any push, read Local's preview: if it lists deletions under `wp-content/uploads`, cancel.
- The release checklist (`.claude/skills/wpe-rollout/SKILL.md`) and CLAUDE.md say the same from this session on.

## Who does what
| Who | What |
|---|---|
| Carson | start Local; download the two partial backups (or ask WP Engine support); SFTP the folders with skip-existing |
| Claude | Step 0 list; Step 3 verification; log in build log |
| Kathy | nothing; optionally tell the four affected members their photos are back |
