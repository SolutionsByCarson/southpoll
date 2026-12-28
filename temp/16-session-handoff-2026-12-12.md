# Session hand-off — 2026-12-12 (resume here after clearing the thread)

Read with `CLAUDE.md` → `temp/06-build-log.md` (top entries, Session 16). This file is the short version of where things stand
and what the next session does first. Everything named below is in the repo except the git-ignored member-data drafts in
`temp/feedback/`.

## Update 2026-12-28
**0.3.4 / 0.5.5 is live on production** (pushed 2026-12-28 by Carson's ops agent from `temp/18-release-0.3.4-agent-prompt.md`,
verified by Claude over HTTPS; build log Session 18). Registry login `spgca-registry` exists; the first Monday summary in the new
format is due 2027-01-04 08:00 Central. What remains is `temp/17-go-live-checklist-2026-12.md` §4–5: Stripe
`checkout.session.expired`, office look-ups F3.8–F3.12, Feedback statuses for ids 12–23, the January member communication.
Same day, **0.3.5 / 0.5.6 was built and committed on Local** (build log Session 19): stale-checkout cleanup, R2.7 slug 301s,
R2.8 deferred subscription updates, R2.9 resend buttons, plugin-side staging mail guard. Push prompt
`temp/19-release-0.3.5-agent-prompt.md`; recommended on/after 2027-01-02.
## Update 2026-12-14
Feedback round 3 built on Local as **0.3.4 / 0.5.5** (`temp/11-feedback-round-3.md`; build log Session 17). It supersedes the
unpushed 0.3.3 and carries the grace window, so the 12-15 deadline now applies to the 0.3.4 push. New: `/southpoll-context` skill +
`temp/docs/southpoll-knowledge-base.md` for triage. After the push Carson creates the "SPGCA Registry Office" login.

## Where things stand

| Thing | State | Who moves it |
|---|---|---|
| Production | plugin **0.3.2 / schema 0.5.2** (pushed 2026-12-02 evening, verified) | — |
| **0.3.3 / 0.5.3 — R2.4 grace window** | Built, lint + seven suites green (34 / 44 / 53 / 45 / 100 / 125 / 166), committed `86244f3`. **Not pushed.** Must be live before **2026-12-15** (811 memberships end 2027-01-01). | Carson: WP Engine backup point "before 0.3.3" → Local → Connect → Push → Production, tick only `wp-content/plugins/southpoll-membership`, no DB, cancel if the preview deletes anything under `uploads` → clear cache → say "pushed". Claude then verifies read-only over HTTPS (ping shows 0.3.3, Settings → Memberships shows the switch, Status shows schema 0.5.3). Bump `launch_popup_version` if the popup should re-show. |
| Deleted member photos | 56 attachments / 402 files from 2026-11-19 → 11-25 19:54 UTC + unknown December ones (list: `temp/reports/media-check-20261203-215630.csv`, git-ignored; plan `temp/13-image-restore-plan.md`; agent prompt `temp/14-image-restore-agent-prompt.md` incl. the backup-point timing caveat). | Ops agent restores additively from two backup points → says "images restored" → Claude re-runs `./wp-run.sh media-check.php` and logs the result. |
| Staging e-mails members | Stale staging copy sends branded mail with staging links; a member reported it as phishing. Not fixed as of 12-03. Agent prompt `temp/15-staging-mail-agent-prompt.md` (mu-plugin drops all mail, password-protect staging, clear mailer keys, list recipients). | Ops agent → "staging mail stopped". Carson replies to the member (legit, from our test copy, nothing to do). Optional follow-up for Claude: plugin-side guard refusing to send from `*.wpenginepowered.com` unless a constant allows it. |
| SendGrid plan | Credits exceeded 2026-12-02; hand-off Item 1. | Ops agent / Carson. Claude: once mail is back, Status → "Retry queued e-mails now" (Carson) and verify Kevin Coggin's verification mail (hand-off Item 4C). |
| Member e-mails about receipts / terms | Drafts in `temp/feedback/2026-12-02-member-emails.md` (git-ignored, member data). | Carson / Kathy send. |
| Kathy how-tos | `temp/docs/kathy-howto-create-listing-for-member.md`, `temp/docs/kathy-howto-claims-and-offline-member.md`; member note `temp/docs/member-howto-auto-renew.md`. | Carson's agent sends. |
| Local | DB = production pull of 2026-12-02, Stripe test mode, suites have run on it (farm 1021 etc. are suite artefacts). | — |

## Decisions taken since the last hand-off
- 2026-12-03: 30-day grace window approved (option 2 of the Jan-1 cliff decision) and built as one switch + one number:
  `membership_grace_enabled` (default on) + `membership_grace_days` (30). Carson turns the switch off before the end of 2027.
- 2026-12-03: from now on push **only changed folders**, never `wp-content/uploads` (also in `.wpe-push-ignore`).
- 2026-12-03: members without e-mail get an office-controlled address and the office holds the login (assumption, in the
  Kathy how-to; confirm with Kathy).

## Still open for Kathy
- Registry digest in January: one Jan-1 list or a weekly summary through January? (`temp/12-ops-handoff-2026-12-02.md` Item 5)
- R2.6 claims → Kathy (3 pending as of 12-02).

## Backlog (unchanged)
R2.7 URL-shaped farm slugs (21), R2.8 `subscription.updated` ordering, R2.9 resend-receipt actions, R1.5 orphan feedback
screenshots, R1.6 `/website-faq/` 301 (Carson, 301 Redirects plugin), legacy `×` filename image (farm photo rename), Running
Double H subscription bills 2028-01-01 while the paid term ends 2028-12-31 (hand-off Item 4A note).

## First actions next session
1. Ask whether 0.3.3 was pushed; if yes, verify over HTTPS and log it; if no, repeat the push steps (deadline 12-15).
2. Ask for the two agent reports ("images restored", "staging mail stopped"); run `media-check.php` after the first.
3. Append the session entry to `temp/06-build-log.md`, update `temp/03-build-todo.md`, commit.

## Deployment rethink (opened 2026-12-12 — Carson: "I want your files to not make it to the server")

Today: Local → Connect → Push mirrors the web root (`app/public`) minus `.wpe-push-ignore`. That file is the only thing keeping
`temp/`, `.claude/`, `CLAUDE.md`, the mail guard and `wp-content/uploads/` off production. Verified 2026-12-12 over HTTPS: `/temp/`,
`/CLAUDE.md`, `/temp/06-build-log.md`, the mail guard all 404; `/.claude/` returns 403, the same as any non-existent dot-path on
WP Engine, so nothing of ours is on the server. The risk is procedural (someone edits or forgets the ignore file), not current.
**One check still open:** `/.claude/anything` answers 403 while `/.foo/bar.json` answers 404, so WP Engine either blocks `.claude` by name (as it does `.git`, `.env`, `.htaccess`) or the folder exists there. HTTP cannot tell. Carson or the ops agent: over SFTP on Production look for `/.claude`, `/temp`, `/CLAUDE.md` in the web root and delete them if present (they hold no secrets, only docs and permission settings, but they do not belong there).

Options, cheapest first:
- **A. Move Claude's files out of the web root.** `app/public/temp/` → `app/temp/`, `.claude/` → `app/.claude/`, `CLAUDE.md` →
  `app/CLAUDE.md`; re-root the git repo at `app/` (public/ becomes a subfolder; `.gitignore` keeps ignoring core, vendor plugins,
  uploads, data). Local only ever syncs `app/public`, so the push cannot see them regardless of any ignore file. Cost: one session
  (move, fix `wp-run.sh` paths — it already resolves the site root — and the script README, update CLAUDE.md paths, re-commit).
  Keeps `.wpe-push-ignore` for `uploads/`, the mail guard and `.git/`.
- **B. Deploy from GitHub instead of Local Connect.** WP Engine's official GitHub Action (`wpengine/github-action-wpe-site-deploy`)
  with `SRC_PATH: wp-content/plugins/southpoll-membership` and `REMOTE_PATH: wp-content/plugins/southpoll-membership`, triggered
  by a tag or a manual workflow run, with the SSH key stored as a GitHub secret (Carson creates it in the WP Engine portal).
  Only the plugin folder ever moves; `uploads`, `temp/`, `.claude/` are never in the picture; every release is a commit. Needs
  WP Engine SSH gateway enabled for the environment. Theme / mu-plugins get their own `SRC_PATH` jobs when they change.
- **C. WP Engine Git Push** (`git.wpengine.com`) with a deploy branch that contains only the plugin. Same effect as B with
  more branch bookkeeping; B is simpler.

Recommendation: do A now (removes the hazard entirely, no process change for the 0.3.3 release), then adopt B for 0.3.4+ and
retire Local → Connect → Push for code. Carson decides; Claude builds A in one session and writes the workflow file for B.

## Feedback round 3
Not yet collected. Carson exports SouthPoll → Feedback (CSV) and pastes the e-mailed items (incl. the staging "phishing" report);
Claude runs `/feedback-round` → `temp/11-feedback-round-3.md`.
