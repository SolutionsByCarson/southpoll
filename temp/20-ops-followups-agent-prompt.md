# Prompt for the ops agent — follow-ups after release 0.3.4 (written 2026-12-28)

Context for Carson: everything below is the manual remainder from `temp/17-go-live-checklist-2026-12.md` §4–5 plus the two
January checks, in the order they fall due. Part A is for now, B on January 1, C on or after January 2 (it hands the agent
`temp/19-release-0.3.5-agent-prompt.md`), D on Monday January 4. Nothing in it sends e-mail to members; the office look-ups
are read-only fact-finding so Kathy can act. Paste everything below the line to the agent.

---

You are doing operations follow-ups for a live WordPress site: southpoll.com (WP Engine, environment "southpollgr",
Production), its Stripe account, and its WordPress admin. The developer copy lives in the Local by WP Engine app on this
computer (site "south-poll-grass-cattle-association"). Work in the order given; each part has its own date.

## Hard rules
- **Never push the database** to WP Engine, and **never include `wp-content/uploads`** in any push.
- **Send nothing to members.** Do not e-mail, text or message any member or the office. Do not press any "Resend",
  "Send", "Notify" or "Retry" button unless a step below names it.
- Change only what a step names. Everything else is read-only: look, write it down, report.
- Never write a password, API key, webhook signing secret or member e-mail address into your report. Refer to members by
  the name given here and the user id shown in wp-admin.
- Ask Carson for the production wp-admin administrator login and the Stripe Dashboard login; do not guess, do not create
  new logins.
- If a screen does not match these instructions, stop that step and report what you saw. Do not improvise a fix.

## A. Now (before 2026-12-31)

### A1. Stripe webhook: add the expired-checkout event
Stripe Dashboard → **Developers → Webhooks** → the endpoint whose URL is `https://southpoll.com/sp-webhook/stripe/`
(live mode, not test mode). Open it → "Events to send" / "Listening to". If `checkout.session.expired` is **not** in the
list, choose "Update details" / "Add events", tick exactly `checkout.session.expired`, save. Change no other event, do not
roll or reveal the signing secret, do not touch any other endpoint. Report the final event list.

### A2. WordPress redirect for the deleted FAQ page
Production wp-admin → the **301 Redirects** plugin (left menu "Redirects" or Settings → 301 Redirects). Add one rule:
source `/website-faq/` → destination `https://southpoll.com/members/help/`, type 301. Save. Verify in a browser that
https://southpoll.com/website-faq/ lands on the members help page. Add nothing else.

### A3. Feedback table statuses
wp-admin → **SouthPoll → Feedback**. Set status **closed** on ids 12, 13, 14, 15, 16, 17, 18, 22, 23. Set status **seen**
on ids 19, 20, 21 (the office still has to contact those three members). Do not delete rows, do not export.

### A4. Read-only office look-ups (report facts only; change nothing)
wp-admin → **SouthPoll → Users**, search by name, open the drawer, and for each person write down: user id, "verified"
yes/no, last login date, farm name and farm id (or "no farm"), membership status and end date, auto-renew on/off, and the
payment rows (date, amount, status) on the Payments tab.
1. **Katie Hurst** (expect user 96, farm Hunt Hill Cattle Company).
2. **Dennis Sammet** (expect user 104).
3. **Brian Stanton** (expect user 8357, expect "no farm").
4. **Leslie Gray** (expect user 11170, farm id 642). Also, in the Stripe Dashboard → **Customers**, search her name:
   report how many **subscriptions** (and their status) and how many **successful charges** in December 2026 the
   customer has. Do not cancel, refund or change anything; Carson decides.
5. **Susan Grier** and **Marvin Grier** (expect Marvin as owner of farm 261 Grier Farms, user 60): report whether Susan
   appears under My Farm → Users for that farm as a manager, or not at all.

### A5. Confirm two earlier jobs finished
1. **Member photos**: WP Engine User Portal → southpollgr → Production → Backup points: report whether a partial restore of
   `wp-content/uploads` was performed in December (date). In wp-admin → Media, report the total item count and whether the
   newest items open (not broken images). Do not run a restore.
2. **Staging mail**: WP Engine portal → **southpollgrstg** (staging): report whether the environment is password-protected.
   If you can open its wp-admin, report whether `wp-content/mu-plugins/` contains a file whose name mentions mail/guard
   (Plugins → Must-Use), and whether WP Mail SMTP there shows a mailer configured or "Default (none)". Change nothing on
   staging. (Note: plugin release 0.3.5, part C, makes the plugin itself drop all staging mail; this step only records the
   current state.)

### A6. Report part A
Send Carson one message: A1 final event list; A2 rule added and verified yes/no; A3 the ids changed; A4 one block per
person with the facts above; A5 findings. Then stop until January 1.

## B. January 1, 2027, between 08:00 and 10:00 Central (read-only)
The 811 memberships that ended at 2027-01-01 05:59 UTC have just passed their end date. The 30-day grace window must keep
those farms visible. Check and report:
1. https://southpoll.com/wp-json/sp/v1/ping → `"ok":true`, version 0.3.4 (or 0.3.5 if part C already ran).
2. https://southpoll.com/members/ → the directory still lists **roughly 940 farms** (the count is shown near the filters).
   If it shows a few hundred, report immediately: the grace window did not hold.
3. wp-admin → SouthPoll → **Status**: "E-mail sending" healthy; the hourly cron ran within the last hour; the membership
   counts line shows a large "in grace" number (hundreds) and a small "expired" number; the log tail has no burst of
   "expired" lines. Write down the counts.
4. wp-admin → SouthPoll → **Memberships**, status filter **Grace**: report the total.
Send Carson the four results. Press nothing.

## C. On or after January 2, 2027: release 0.3.5
Carson will give you the prompt `temp/18`-style file named `temp/19-release-0.3.5-agent-prompt.md`. Run it exactly as
written (backup point, files-only push of the plugin folder only, cache clear, one page load, verification, report). Do not
start it before Carson says the January 1 check (part B) was clean.

## D. Monday January 4, 2027, after 09:00 Central (read-only)
The first weekly registry summary in the new format was due at 08:00 Central.
1. wp-admin → SouthPoll → **Status**: report the registry summary's "last sent" time and its next scheduled run (should be
   Monday January 11, 08:00).
2. Ask Carson to confirm with the office that registry@southpoll.com received "Registry weekly summary — …" that morning
   and that the "View member" links open a member's record when logged in as `spgca-registry` (that login sees records but
   has no edit buttons). You cannot check the mailbox yourself; do not try to log in as the office.
Report both.

## Report format
For every part: the date and time you ran it, each step as pass / fail / not applicable with the value seen, and anything
that did not match the expectation. Never include passwords, keys, secrets or member e-mail addresses.
