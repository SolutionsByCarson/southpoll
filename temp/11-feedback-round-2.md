# Feedback round 2 — production scan after the fresh pull (2026-12-02)

Intake: Carson's report "classifieds are erroring" + a full production pull into Local on 2026-12-02 (files + DB; Local
backup `app/backups/20261202-163235-production-pull-2026-12-02.sql.gz`; Stripe mode set back to **test** on Local; mail
guard present). Sources: live HTTPS pages loaded in headless Chrome (console captured), the pulled plugin logs
`uploads/sp-logs-…/sp-2026-11-19 … 12-02.log`, and the pulled database. No new rows in SouthPoll → Feedback since round 1.

## Items

| id | source | screen | expected | actual | severity | decision | step |
|---|---|---|---|---|---|---|---|
| F2.1 | Carson; headless Chrome console | `/classifieds/` and every category page that lists listing #7261 | Filters, view switch, map and cards work | Alpine never initialises: `Alpine Expression Error: Unexpected identifier 'forage'` followed by `view / values / facetCount … is not defined` on every binding. Cause: the `x-data="spClassifieds(…json…)"` config embeds pre-rendered card HTML and summaries; `esc_attr()` does not double-encode entities, so an `&quot;` produced by `esc_html` inside the JSON (listing #7261's summary contains `"forage"`) comes back as a raw `"` inside a JS string and the whole expression fails. Reproduced on Local with the pulled data (`json_decode` of the attribute fails on both). 8 published listings contain a double quote; the same pattern (`esc_attr( wp_json_encode( … ) )`) is used in 12 templates + the admin pages, so any farm name / about / listing with `"` or `&` can break the directory, farm page, listing page, My Listings, editors | **blocker** | **fix now** | R2.1 |
| F2.2 | production log | All e-mail | Reminders, receipts, verification mails go out | Since 2026-12-02 13:17 UTC every send fails: `wp_mail failed: Maximum credits exceeded` (SendGrid daily/trial credit cap). The 06:21 cron queued 779 thirty-day reminders + 16 auto-renew notices for the 811 memberships ending 2027-01-01 (= Dec 31 Central); 97 reminders + 2 notices went out at 13:02, then the cap hit. Queue now: 700 unsent rows, **650 at the 3-attempt limit (dead)**, 50 still retrying; `reminders_sent` already carries `before_30` for 793 memberships so cron will not resend. Lost outright (sent immediately, not queued): 3 renewal confirmations + 3 receipts (coleman grass fed, Double R Cattle Services, Briar Creek Ranch), 1 welcome + 1 verification (user #11526, 16:01 UTC), 2 claim acknowledgements, 3 admin notices to registry@ (2 claims, 1 new account). The 7-day reminders for the same 811 fall on **Dec 25** and expiry mails on **Jan 1**: same outcome unless the mail plan changes | **blocker** | **Carson today** (plan) + **fix now** (code) | R2.2 |
| F2.3 | pulled DB | Membership terms | Each pre-0.3.1 phantom renewal fully undone by the 0.5.1 repair | 9 phantom rows voided on production (not 1): farms 162, 253, 576, 1009, 544, 969, 30, 157, 559. 8 terms are now right. **Farm 162 (Collin Road Farms)** is not: there the phantom event was processed *before* the checkout fulfilment, so the real payment extended from the phantom end; `ends_at` is 2028-12-31 and should be 2028-01-01 (registry year + the one paid year); payment #1008's term shows 2028-01-01 → 2028-12-31 instead of 2027-01-01 → 2028-01-01. All 9 members received a bogus "automatic renewal" receipt on their payment day | high | **fix now** (data step for farm 162) + Carson e-mails the 9 | R2.3 |
| F2.4 | pulled DB | Jan 1 | — | **811 active memberships end 2027-01-01 05:59:59 (792 without auto-renew).** On Jan 1 the hourly cron will expire every unpaid one in a single run: ~700+ farms leave the directory and lose their listings at once, ~700 "expired" e-mails, one registry digest with ~700 REMOVE rows for the office. That is the calendar-year registry rule working as designed, but the office may want a grace window (farm stays listed N days past the end date with a renew banner) and the mail plan must take the volume | high | **needs Carson / Kathy decision** before Dec 25 | R2.4 |
| F2.5 | production log | Status page / admin | Staff learn when mail stops working | Nothing on the Status page or dashboard; the queue burned all 3 attempts per row within 3 hours of the outage (40 runs × 50 failures) and the admin notice about it cannot be e-mailed either | normal | **fix now** with R2.2 | R2.5 |
| F2.6 | pulled DB | Office | Check / cash claims reach Kathy | 3 claims await verification ($100 each): Howdy Hills Farm (claimed 12-01, paid 11-16), PLUM CREEK (12-02, paid 11-18), Coggin Ranch (12-02, check #1171, paid 11-10). The admin notice for the last two failed (F2.2), so registry@ does not know | normal | Carson tells Kathy; SouthPoll → Memberships → claims | — |
| F2.7 | pulled DB | Farm page URLs | Readable slugs | 21 farms have slugs made from their website URL by the migration (`/farms/https-www-3jfarmsok-com/`, `/farms/http-forestvalleyfarm-com/` …) | low | next round (needs a farm rename + 301 path; farms have no old-slug support yet) | R2.7 |
| F2.8 | production log | Webhook | — | `customer.subscription.updated → unknown_subscription` ×6: the update event arrives before `checkout.session.completed` stores the subscription id. Harmless unless the first update already carried `cancel_at_period_end` | low | next round | R2.8 |
| F2.9 | production log | Webhook health | — | Round-1 fix confirmed live: `invoice.paid → already` ×31 since the push, `renewed` only for the 9 pre-fix cases, `fulfilled` ×17, `auto_renew` ×23. 7 one-time payments ($700) and 9 auto-renew set-ups since 2026-11-25 | — | no action | — |
| F2.10 | carry-over | | | R1.4 visibility grace, R1.5 orphan screenshots, R1.6 `/website-faq/` 301 (still open) | low | R1.4 folds into R2.4; others next round | — |

Severity: blocker / high / normal / low / idea. Decision: fix now / next round / won't / needs Carson.

## Steps (proposed; build starts on Carson's go)

- **R2.1 Safe JSON in attributes (blocker).** `Support\Html::json_attr( $data )` = `esc_attr( wp_json_encode( $data,
  JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS ) )` (quotes and ampersands become `"` / `&`, so no
  entity sequence can survive into the JS source); replace the 12 template call sites + `AdminPage::config_attr`. Checks in the
  render / listings / farms suites: for each component attribute on the rendered page, `html_entity_decode` → `json_decode`
  must succeed, with a listing whose summary contains `"forage"` and `&amp;`. `SP_VERSION` 0.3.2.
- **R2.2 Mail outage recovery (blocker, code half).** (a) `NotificationQueue`: when a whole batch fails with the same
  mailer error, treat it as an outage — do not count the attempt, push the batch's `send_after` one hour out, log once, stop
  the run; (b) data step `0.5.2` `requeue_dead_mail()`: rows with `sent_at IS NULL`, `attempts >= 3`, error "mailer returned
  false", created 2026-12-02 → `attempts = 0`, `send_after = now + 1 day` (so they do not burn the day's credits before
  Carson has changed the plan; the Status-page button below sends sooner); (c) Status page: "E-mail: last send OK /
  FAILED at <time> (<error>); N queued, M dead" + a **"Retry dead e-mails (N)"** button; (d) a dashboard admin notice when the
  last send failed. The 11 lost transactional mails are listed for Carson to resend by hand (verification: the member uses
  "Resend verification" on the login screen).
- **R2.3 Farm 162 (high).** Data step `0.5.2` (same version as R2.2): for every voided phantom row whose membership
  `ends_at` was *not* restored because a later real payment started at the phantom's `term_end`, move `ends_at` back by the
  phantom's duration and shift that later payment's term by the same amount; note both rows. Generic and idempotent, but on
  production it matches exactly farm 162. Carson e-mails the 9 affected members (list above) with the round-1 Kathy wording.
- **R2.4 Jan 1 cliff (decision).** Options for Carson / Kathy: (1) keep the rule, warn the office, make sure mail capacity
  exists; (2) `membership_grace_days` setting (e.g. 30): farm page, directory and listings stay visible until end + grace
  with a "membership lapsed — renew" banner on the dashboard, e-mails unchanged, digest REMOVE only when the grace ends
  (this also closes R1.4 by making the grace the visibility rule); (3) staged expiry over several days (only spreads the
  e-mails; not recommended). Claude recommends (2) with 30 days; build in round 2 if chosen (touches four visibility
  queries, `StatusEngine`, cron, digest; suites render / cron / farms / listings).
- **R2.5** is part of R2.2 (c)/(d). **R2.6** Carson → Kathy. **R2.7 / R2.8** round 3.
- **R2.9 (idea, cheap)** admin actions "Resend receipt" / "Resend confirmation" on a payment row — would cover F2.2's losses.

## What Carson must do today (no code)
1. **SendGrid**: the account hit "Maximum credits exceeded" (free / trial cap, 100 mails per day). Upgrade the plan (Essentials
   50K/month covers Dec 25 and Jan 1) or move to the SPGCA-owned account (S11). Until then nothing leaves the site: no receipts,
   no verification mails, no reminders. Check WP Mail SMTP → Email Log / SendGrid → Activity for the exact plan message.
2. Tell Kathy about the 3 pending check claims (F2.6) and that registry@ notices stopped at 13:17 UTC today.
3. Decide R2.4 (grace window or not) and give the go on R2.1 / R2.2 / R2.3 so the build starts.

## Decisions (reversible — say so if wrong)
- Dead queue rows are re-queued by code (not re-generated by cron), because the queued payloads already hold the right
  farm, dates and recipient; `reminders_sent` markers stay as they are.
- The outage detector keys on "same error for every row in a batch"; a single bad address still counts as that row's attempt.

## Progress log
- 2026-12-02 — pull landed (files + DB); Stripe → test on Local; backup taken; live scan + log/DB analysis done; backlog
  written. Waiting for Carson's go and the SendGrid decision.
- 2026-12-02 — Carson: "proceed with all fixes you can apply". **R2.1 built**: `src/Support/Html.php` `json_attr()`; call
  sites: `templates/classifieds/index.php`, `directory/index.php`, `farm/single.php`, `listing/single.php`,
  `dashboard/{edit-listing,my-favorites,my-listings,saved-searches}.php`, `dashboard/partials/{farm-editor,farm-users}.php`,
  `ui-kit/index.php`, `src/Admin/Pages/AdminPage.php`. Checks: listings §9 (archive + listing page, excerpt with `"`/`&`),
  farms §9 (directory). Headless Chrome on Local with the production data: 0 Alpine errors.
- 2026-12-02 — **R2.2 + R2.5 built**: `src/Email/Mailer.php` (health options, failure counter), `src/Engagement/
  NotificationQueue.php` (`count_dead`, `defer_all_pending`, `release_deferred`, `revive_dead`), `src/Engagement/
  AlertDispatcher.php` (outage detection, `OUTAGE_THRESHOLD` 5), `src/Admin/Pages/StatusPage.php` (health row, `mail_retry`
  button), `src/Admin/Menu.php` (`mail_notice`), `src/Core/Migrator.php` `requeue_dead_mail()` in data step 0.5.2. Checks:
  cron §9b (5), admin +1. On the Local copy the step re-queued the 650 dead reminders a day out.
- 2026-12-02 — **R2.3 built**: `Migrator::repair_chained_phantoms()` in 0.5.2; payments §5d (3). Local copy: farm 162 ends
  2028-01-01, payment #1008 term 2027-01-01 → 2028-01-01, second run 0. `SP_VERSION` 0.3.2, `SP_DB_VERSION` 0.5.2.
- 2026-12-02 — Regression: lint clean; 34 / 41 / 53 / 35 / 98 / 125 / 161. Committed + pushed. Next: Carson's SendGrid plan
  change → files-only push → Claude verifies → Carson presses **Status → Retry queued e-mails now** (or waits one day for the
  automatic re-send) → ops items in `temp/12-ops-handoff-2026-12-02.md`.
- 2026-12-02 — Incident on Local, no production impact: an aborted cron-suite run (closure name clash in the new §9b)
  skipped the suite's restore step and left 1,008 production memberships parked as status "none" on the Local copy. Fixed
  by restoring `20261202-163235-production-pull-2026-12-02.sql.gz` with the new `temp/scripts/restore-db.php`, setting
  Stripe back to test, letting 0.5.2 run again (farm 162 + 650 re-queued) and re-running all seven suites on the clean
  copy: 34 / 41 / 53 / 35 / 93 / 125 / 161 (farms shows 93 on a fresh DB and 98 once the listings/admin suites have
  created their second test farm). The cron suite now restores parked memberships and queue rows on shutdown as well.
  Memberships after: 933 active, 811 ending 2027-01-01 — identical to the pull.
- 2026-12-02 (evening) — **Released.** Carson pushed files only; ping 0.3.2; headless Chrome on `/classifieds/` and `/members/`: 0
  console errors, cards + map rendered; assets `?ver=0.3.2`; ignored files 404; legacy 301 OK. Member e-mail drafts for Item 4
  in `temp/feedback/2026-12-02-member-emails.md`. Round 2 code complete; R2.4 decision, R2.6 (Kathy), R2.7–R2.9 stay open.
- 2026-12-03 — **R2.4 approved and built** (0.3.3 / 0.5.3, 30-day grace; see the build log for the touchpoints). Semantics: in
  grace = stored active, end date passed, end + 30 d not yet reached → public visibility and member rights unchanged, dashboard
  banner + farm-page alert "ended … renew", day-0 "ended" e-mail with the visible-until date, +7 / +30 prompts as before,
  expiry (hide, listings paused, digest REMOVE) when the grace ends with no extra e-mail; renewing in grace extends from the
  old end date (calendar-year alignment kept). Admin sees a separate "grace" status. Tests written; lint + suites pending the
  Local restart. Next: run the gate, commit, files-only push of the plugin folder before 12-15.
- 2026-12-03 later: lint + seven suites green (cron 44, farms 100, render 44, admin 166), committed; release pending Carson's plugin-folder push.
- 2026-12-03 later still: Carson asked for a single on/off switch + duration → `membership_grace_enabled` (default on) + `membership_grace_days` (30); the switch is what gets turned off before the end of 2027. Cron suite +1.
