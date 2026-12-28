# Go-live checklist — release 0.3.4 / schema 0.5.5 (feedback round 3), December 2026

**Status 2026-12-28: released.** §1–§3 done; §4 done except the Stripe webhook event, the office look-ups, the staging reply and the Feedback statuses; §5 is the watch list. Details: build log Session 18. The open §4–5 items (minus member correspondence) are written up for the ops agent in `temp/20-ops-followups-agent-prompt.md`; 0.3.5 push in `temp/19-release-0.3.5-agent-prompt.md`.

Owner of each line in brackets. Tick in order. Everything Claude does is on Local or read-only over HTTPS.

## 1. Before the push
- [x] [Carson] Start the South Poll site in Local (MySQL on 10011 was stopped on 2026-12-14).
- [x] [Claude] `./wp-run.sh sp-plugin.php lint`; `sp-plugin.php migrate` (runs 0.5.5 on Local); seven suites in order; `contrast-check.php --shipped`; commit + push to GitHub `main`.
- [x] [Claude] Confirm `SP_VERSION` 0.3.4 / `SP_DB_VERSION` 0.5.5 and that `.wpe-push-ignore` still lists `temp/`, `.claude/`, `CLAUDE.md`, the mail guard, `wp-content/uploads/`.
- [ ] [Carson] Confirm the photo-restore agent finished ("images restored") — otherwise the push must still exclude `wp-content/uploads/` (it does by the ignore file; do not tick that folder).
- [ ] [Carson] Confirm the staging-mail agent finished ("staging mail stopped").

## 2. Push (Carson) — deadline 2026-12-15 (grace window must be live before the January 1 expiries)
- [x] WP Engine portal → Production → Backup points → manual backup "pre-0.3.4".
- [x] Local → Connect → Push to WP Engine → Production → **files only**, database unchecked; tick only `wp-content/plugins/southpoll-membership`. Cancel if the preview shows any change under `wp-content/uploads`.
- [x] WP Engine → Caching → clear all caches. (No new routes: Permalinks need no save.)
- [x] Open https://southpoll.com/members/login/ once (this first request runs the 0.5.3 → 0.5.5 data steps: grace window on, digest → Monday, release-note copy + popup version 2026-12).
- [x] Tell Claude "pushed".

## 3. Verify (Claude, read-only)
- [x] `/wp-json/sp/v1/ping` → version 0.3.4.
- [x] `/members/login/` shows the new notice ("Thank you for your feedback…"), the feedback button, asset `ver=0.3.4`, no PHP warnings.
- [x] `/classifieds/`, `/classifieds/cows/`, one farm page, one listing, `/listing-category/heifers/` (301), `/my-account/` (301), `/temp/` + `/temp/00-README.md` (404).
- [x] Log the result in `temp/06-build-log.md`; update CLAUDE.md "Current production state" (0.3.4 / 0.5.5, popup 2026-12, digest Monday).

## 4. After the push (Carson / Kathy in production wp-admin)
- [x] SouthPoll → Status: schema 0.5.5, next cron runs, digest next run = next Monday 08:00 Central, webhook healthy, log tail clean.
- [x] SouthPoll → Settings → Memberships: grace window **on**, 30 days (set by 0.5.3). Settings → Cattle registry weekly summary: days = Monday, "send when empty" off, recipients registry@southpoll.com. Launch & feedback: notice on, popup on, version 2026-12.
- [x] Users → Add New → role **SPGCA Registry Office** for the registry login (or switch Kathy's role); log in as it once and open SouthPoll → Users → a member → confirm read-only.
- [x] Status → "Send registry summary now" once so the office sees the new format before Monday (optional).
- [ ] Stripe Dashboard → Webhooks: add event **checkout.session.expired** to the endpoint `https://southpoll.com/sp-webhook/stripe/` if it is not already in the subscribed list (otherwise abandoned checkouts are voided only when the member starts again or cancels).
- [ ] Office look-ups from the feedback CSV (`temp/11-feedback-round-3.md` F3.8–F3.12): Katie Hurst and Dennis Sammet accounts + ask them to reset again; Brian Stanton's membership (activate or record payment); Leslie Gray — one subscription and one charge in Stripe; reply to Susan Grier (managers vs. a second owner).
- [ ] Reply to the member who reported the staging "phishing" e-mail.
- [ ] Clear the Feedback table statuses (new → seen/closed) for ids 12–23.

## 5. Watch for the first week
- [ ] Monday 08:00 Central: registry summary arrives at registry@southpoll.com in the new format; Kathy confirms the links open the member drawer with the registry login.
- [ ] Any member reporting two rows in payment history → the older reads "Not completed"; otherwise check Stripe.
- [ ] Feedback button submissions → `/feedback-round` round 4 with `/southpoll-context`.
- [ ] Before 2026-12-31: decide the January communication (reminder e-mails already go 30/7/1 days before 2027-01-01).

## Open items carried (not in this release)
~~R2.7 URL-shaped farm slugs · R2.8 `subscription.updated` ordering · R2.9 resend-receipt actions~~ (built in 0.3.5 on 2026-12-28,
awaiting push: `temp/19-release-0.3.5-agent-prompt.md`) · R1.5 orphan feedback screenshots · R1.6 `/website-faq/` 301 (Carson, 301 Redirects plugin) · legacy `×` filename photo · Running Double H subscription
date · deployment rethink (move `temp/` + `.claude/` out of the web root, then deploy from GitHub) — `temp/16-session-handoff-2026-12-12.md`.
