# Feedback round 3 — registry weekly summary, comprehensive Create Account, registry role, knowledge base (2026-12-12)

Intake: Carson pasted two items on 2026-12-12 (chat) and added a third ask mid-session (a knowledge base / skill so feedback
can be judged "user problem vs. system problem"). **No CSV export yet** — Claude cannot reach production wp-admin; Carson
exports SouthPoll → Feedback → "Export CSV" into `temp/feedback/2026-12-12.csv` (git-ignored) and the remaining rows are
triaged into this file as F3.4+. Sources read before triage: `RegistryDigest.php`, `RegistryDigestEmail.php`,
`AuthController.php`, `AccountService.php`, `templates/auth/login.php`, `Capabilities.php`, `Menu.php`, the admin
REST controllers, the paper form `uploads/2026/07/SP-NEW-MEMBERSHIP-FORM-July-2026.pdf` and the old Gravity Forms
junior-membership field list (`temp/research/db-theme-gf-raw.md`).

## Items

| id | who | screen | expected | actual | severity | decision | step |
|---|---|---|---|---|---|---|---|
| F3.1 | Carson (for the registry office) | Registry digest e-mail | One weekly summary on Monday; nothing when nothing changed; a summary (add these / remove these), each person with name, e-mail, phone, farm and a link the office can open after logging in with a **registry** role to see the member and their membership status; new members told apart from returning ones | The digest already is one summary e-mail with ADD / REMOVE / RENEWED tables and a CSV, but it runs **daily** at 08:00 (S9 decision of 2026-11-18); it skips quiet days only because `registry_digest_send_empty` is off (a setting Kathy could switch); rows show farm, owner (+ phone), breeder #, e-mail, state, term, paid-via — no link into wp-admin, no new-vs-returning flag; there is **no registry role**: wp-admin is administrators + editors (`sp_manage`) only | normal | fix now | R3.1 (cadence), R3.2 (e-mail content), R3.3 (registry role + link) |
| F3.2 | Carson | `/members/login/` → Create account | Comprehensive form like the paper New Membership Application: farm/ranch, first, last, address, city, state, zip, phone, e-mail, **herd letters: three choices, 2–6 letters/numbers**; the farm page pre-populated from it | Member sign-up asks first, last, e-mail, phone (optional), password, farm name, state (optional), breeder # (optional). No address, city, zip, no herd letters; the farm shell gets only state, phone, breeder #, and the member profile only phone + state. The Manage Membership "name your farm" step (buyer upgrading) is thinner still | normal | fix now | R3.4 |
| F3.3 | Carson (mid-session) | Claude's process | A skill / knowledge base about the association, the site, the plugin and the member journeys so feedback can be sorted into "user needs help" vs "system needs a fix" | Knowledge lives in `temp/` build docs written for building, not for triage; the `feedback-round` skill describes the loop, not the domain | normal | fix now | R3.5 |
| F3.4 | Nathan Hahn (user 310), feedback 12, 2026-11-19 | My Listings → Publish | No publishing without a title | "Untitled Listing" could be published | normal | **already fixed** in round 1 (R1.3, 0.3.1) | — |
| F3.5 | Kathy (user 12), feedback 13–16, 2026-11-20 | Checkout receipt, payment history, membership term | One $100 payment = one year | Term extended twice (phantom renewal) | high | **already fixed** in round 1 (R1.1 / R1.2, data step 0.5.1; farm 253 repaired on production) | — |
| F3.6 | Bailey Hickman (user 11358), feedback 17, 2026-12-02 | `/classifieds/` | Filters and cards work | Alpine never initialised | blocker | **already fixed** in round 2 (R2.1, 0.3.2, verified live 2026-12-02) | — |
| F3.7 | Jeff Culver (user 134), feedback 18, 2026-12-03 | Listing / farm photos | Photos show | Many pictures missing | high | **ops** — the pre-12-03 file pushes deleted production uploads; restore plan `temp/13-image-restore-plan.md`, agent prompt `temp/14-*`; not code. Carson confirms the restore ran. | — |
| F3.8 | Katie Hurst (not logged in; address in the CSV), feedback 19, 2026-12-04 | Login → Forgot password | Reset link arrives | No link | high | **configuration + data**: 12-04 is inside the SendGrid outage (credits exceeded from 12-02 13:17 UTC; queued mails retried after Status → "Retry queued e-mails now"). Also confirm the address has an account at all (user_id 0 = not logged in; the 37 no-e-mail registry rows). Office: look her up in Users; if absent, create per `kathy-howto-claims-and-offline-member.md`; if present, she retries "Forgot your password?" now that mail is back. | needs Carson. **Local (pull of 12-02):** account exists (user 96, owner of farm 776 Hunt Hill Cattle Company, active to 2027-01-01), **never verified, never logged in**. Her 12-04 reset fell in the outage: ask her to use "Forgot your password?" again; if login then asks for verification, Users → her drawer → Resend verification. |
| F3.9 | Dennis Sammet (not logged in; address in the CSV), feedback 20, 2026-12-04 | Login after reset | Logs in | "Can not log with reset password" | high | same as F3.8. **Local:** user 104, verified, owner of farm 279 (active to 2027-01-01), never logged in. Ask him to request the reset again now that mail works. | needs Carson |
| F3.10 | Brian Stanton (user 8357), feedback 21, 2026-12-05 | Manage Membership | "I should be a member" → publish a listing | Membership not active on his farm | high | **data**: check his farm's membership (registry term not matched, pending check claim, or paid under another e-mail). **Local:** user 8357 exists and is verified but has **no farm at all** (not matched to any registry row, so no membership). Office: find him in the registry; if he is a paid member, create the farm (Farms CSV or let him finish Manage Membership → name your farm) and Record offline payment per `kathy-howto-claims-and-offline-member.md`; otherwise he pays online. | needs Carson |
| F3.11 | Susan Grier (user 60, Grier Farms), feedback 22, 2026-12-07 | My Farm → Users | Add a second **owner** instead of a manager | One owner per farm (decision D-19) | low | **user / by design**: a manager can edit the farm page and listings; only billing and removing people stay with the owner. Reply with that; a "co-owner" label is a feature request for a later round if asked again. **Local:** user 60 (Marvin) owns farm 261 Grier Farms; Susan would be invited as a manager from My Farm → Users. | won't (reply) |
| F3.12 | Leslie Gray (user 11170), feedback 23, 2026-12-08 | Manage Membership → Pay & auto-renew → Stripe Checkout | One subscription, one row | Card refused once (missing CVC), tried again, now **two rows** in payment history | high | **code + data**: each Checkout attempt created a `pending` payment row and the abandoned one stayed visible as a second "Pending" order. Fix R3.7 (void superseded / cancelled / expired checkouts, label "Not completed"). Carson checks Stripe → Customers that she has **one** subscription and one charge; if two, cancel the duplicate and refund. **Local (12-02, before her attempt):** farm 642, active to 2027-01-01, auto-renew off, so the 12-08 rows exist only on production. | R3.7 + needs Carson |

Severity: blocker / high / normal / low / idea. Decision: fix now / next round / won't / needs Carson.

CSV `temp/feedback/2026-12-14.csv` (export of 2026-12-14 20:04, 12 rows, ids 12–23) triaged 2026-12-14 through `/southpoll-context`:
six rows were already closed by rounds 1–2 or are the ops photo item; three are account/data look-ups for the office; one is
"works as designed"; one is new code (R3.7).

Checked before calling anything new: `10-code-review.md` residuals (digest REMOVE timing with the grace window — unchanged by
this round, noted in R3.2), `07-open-questions.md` (no open decision on the digest cadence; Kathy's "January: one list or
weekly?" question in `12-ops-handoff` Item 5 is answered by R3.1: weekly).

## Steps

- **R3.1 Weekly Monday digest, silent when empty.** Defaults: `registry_digest_days` = `mon` (was daily), `registry_digest_send_empty`
  stays off. Data step **0.5.4** `weekly_registry_digest()` writes `mon` + off into the stored settings once (production stores the
  daily value, so a default change alone would not take effect), clears the scheduled single event so the next slot is recomputed.
  Settings help text and the Status "Send registry digest now" tooltip say "weekly". Also the first ever window stays 7 days.
  Touchpoints: `Core/Settings.php`, `Core/SettingsSchema.php`, `Core/Migrator.php`, `southpoll-membership.php` (0.3.4 / 0.5.4),
  `Admin/Pages/StatusPage.php`, cron suite §9 (defaults check).
- **R3.2 Digest e-mail = weekly summary with per-person detail.** `RegistryDigest::build()` returns `add_new`, `add_returning`,
  `remove`, `renewed`. A row = member name, e-mail, phone (member profile, then farm), farm, breeder #, herd letters, state, term,
  current membership status, `admin_url` = `admin.php?page=southpoll-users&user=<owner id>` (opens the user drawer: profile +
  membership + payments), `member_type` + `reason`. **New** = the membership row was activated from `none` and the farm has no
  earlier history (no legacy store id, no earlier succeeded payment, no earlier activation event); otherwise **returning**
  (reactivated after expiry/cancellation, migrated farm, paid before). E-mail: subject "Registry weekly summary — add N (X new,
  Y returning), remove M (week of …)", four sections, each person on one row with a "View member" link; CSV gets
  `member_type`, `herd_letters`, `admin_link`. Residual (unchanged, from 10-code-review): REMOVE appears when the grace window
  ends, not on the end date. Touchpoints: `Memberships/RegistryDigest.php`, `Email/Messages/RegistryDigestEmail.php`, cron suite §9.
- **R3.3 Registry role (view-only wp-admin).** New WP role `sp_registry` "SPGCA Registry Office" with `read` + new cap
  `sp_view` (administrators and editors get `sp_view` too, so every check is a superset). `sp_view` opens SouthPoll →
  Dashboard, Users, Farms, Memberships (menu + page guards) and the matching **GET** REST endpoints (stats, users, farms,
  memberships, payments). Every write (PATCH/POST/DELETE, bulk, claims, CSV import/export, Settings, Status…) stays `sp_manage`;
  the drawers hide the action / edit forms for view-only users (profile shown as a read-only list). `is_staff()` is unchanged
  (registry users cannot edit farms or listings on the front end). Carson creates the office login in wp-admin → Users → Add New
  → role "SPGCA Registry Office" (or changes Kathy's role). Touchpoints: `Core/Capabilities.php`, `Admin/Menu.php`,
  `Admin/Pages/{AdminPage,DashboardPage,UsersPage,FarmsPage,MembershipsPage}.php`, `Rest/BaseController.php`,
  `Rest/Admin/{AdminStats,AdminUsers,AdminFarms,AdminMemberships}Controller.php`, `templates/admin/drawers/*.php`,
  `Admin/Tables/AdminTables.php` (role label), admin suite (new §: registry user 200 on GET, 403 on writes, no action forms).
- **R3.4 Comprehensive Create Account + herd letters.** Member sign-up asks (all required for member accounts): farm / ranch,
  first, last, e-mail, phone, street address, city, state, ZIP, password, herd letters choice 1 (choices 2 and 3 optional;
  each 2–6 letters/numbers, stored upper-case as "ABC, BAC, CAB"), breeder # optional; buyers unchanged (phone optional).
  New column `sp_farms.herd_letters varchar(60)` (schema 0.5.4). The farm shell is created with address1, city, state, zip,
  phone, e-mail, owner name, breeder #, herd letters; the member profile with phone, address1, city, state, zip. Herd letters
  show in My Farm (owner-only field "Herd letters (requested)", like breeder #), the admin farm drawer, the Farms CSV, the
  "new account" office e-mail and the digest. The Manage Membership "name your farm" step (buyer upgrading) gets the same
  address + herd-letter fields. Touchpoints: `Core/Schema.php`, `Farms/{FarmRepository,FarmEditor}.php`, `Support/Str.php`
  (`herd_letters()` validator), `Auth/AccountService.php`, `Frontend/Controllers/AuthController.php`, `templates/auth/login.php`,
  `Frontend/Sections/{MyFarm,ManageMembership}.php`, `templates/dashboard/{partials/farm-editor,manage-membership}.php`,
  `Rest/Admin/AdminFarmsController.php`, `templates/admin/drawers/farm.php`, `Admin/Csv/FarmsResource.php`, auth suite
  (validation + pre-population), farms suite (editor field), admin suite (drawer + CSV).
- **R3.7 Abandoned Stripe checkouts (F3.12).** `CheckoutService::start()` voids every older `pending` Stripe row of the farm
  (note "Superseded by a new checkout") before creating the new one; `cancel_session()` voids instead of failing; new webhook
  handler `checkout.session.expired` → void. `PaymentRepository::member_status_label()`: a void row that was never paid reads
  **"Not completed"** (muted badge) in the member's payment history; round-1 phantom rows keep "Void" in admin. A superseded
  session that Stripe later reports paid is still fulfilled (`claim()` accepts any status but succeeded/processing). Touchpoints:
  `Payments/CheckoutService.php`, `Payments/PaymentRepository.php`, `templates/dashboard/manage-membership.php`, payments suite §3b.
- **R3.6 Release note (Carson, 12-14).** Login notice + dashboard popup copy rewritten (thanks, what changed, keep reporting),
  popup version `2026-12`, data step 0.5.5 `release_notes_round3()`.
- **R3.5 Knowledge base + skill.** `temp/docs/southpoll-knowledge-base.md` (the association, the site and its pages, the
  plugin's parts, every member journey with the screens and e-mails involved, "looks like a bug but is expected" list, the
  triage decision tree: user / data / configuration / code) and `.claude/skills/southpoll-context/SKILL.md` that loads it and
  states how to classify a report. `feedback-round` step 2 points at it. Recommendation and reasoning in the build log.

## Decisions (reversible; say so if wrong)
- Weekly digest on **Monday 08:00 site time**; nothing is sent when nothing changed (the "send empty" switch stays available).
- "Returning" is decided from the site's own history (previous term, migrated farm, earlier payment); the office remains the
  authority — the e-mail shows the reason so it can be overruled.
- Registry role is **view-only**; office edits still happen through an editor/administrator account.
- Herd letters are **requested** choices stored on the farm; the registry assigns the final letters outside the site (the breeder
  number field remains the registry's identifier).
- Member accounts must give a full postal address at sign-up (the paper form requires it); buyer accounts are unchanged.

## Progress log
- 2026-12-12 — triage written; build starts with R3.4 (schema), then R3.1 / R3.2, R3.3, R3.5.
- 2026-12-12 — R3.4 built (schema 0.5.4 `sp_farms.herd_letters`, `FarmService::validate_details`, sign-up + Manage Membership farm
  step, My Farm / admin drawer / Farms CSV fields). Auth suite 40, farms suite +2 checks.
- 2026-12-12 — R3.1 + R3.2 built (`RegistryDigest` rewrite with new / returning classification and reasons, `RegistryDigestEmail`
  summary layout with "View member →" links, data step 0.5.4 `weekly_registry_digest()`, Settings / Status wording). Cron suite 52
  (slot math Monday-only, defaults, data step, e-mail body). Lesson: `sp-integrations.php setting <key>` with no value *writes* ''.
- 2026-12-12 — R3.3 built (`sp_registry` role + `sp_view` cap, `require_viewer()` on the admin GET endpoints, `can_manage` in the
  drawer payloads, pages hide exports / bulk / actions for view-only users). Admin suite 186 after fixing the `%sp_registry%`
  LIKE literal (`$wpdb->prepare` ate the `%s`; now `%%sp_registry%%`).
- 2026-12-14 — R3.5 built: `temp/docs/southpoll-knowledge-base.md` (association from the live site, portal roles / screens /
  lifecycle / e-mails / cron, 15 member journeys with usual causes, 15 "expected, not a bug" items, triage tree, numbers) +
  `.claude/skills/southpoll-context/SKILL.md`; `feedback-round` step 2 now classifies through it.
- 2026-12-14 — Round closed on Local: lint clean; suites auth 40 / render 44 / payments 53 / cron 52 / farms 102 / listings 125 /
  admin 186, all 0 failed; `contrast-check.php --shipped` all pairs pass. Committed; `/wpe-rollout` for 0.3.4 (supersedes the
  unpushed 0.3.3). Still waiting on the Feedback CSV export (`temp/feedback/2026-12-12.csv`) for any items the pasted two missed.
- 2026-12-14 — **R3.6 release note on login + dashboard** (Carson): schema 0.5.5 `release_notes_round3()` rewrites the login notice
  and popup copy (thank you, what changed, keep reporting), popup version `2026-12` re-shows it to everyone, notice end date
  cleared. Defaults in `Core/Settings.php`; cron suite check added. Suites to re-run once the Local site is started again.
- 2026-12-14 — CSV export triaged (F3.4–F3.12, above); Kathy confirmed the Monday summary. **R3.7 built** (void superseded /
  cancelled / expired checkouts, "Not completed" label, payments suite §3b). Go-live checklist written:
  `temp/17-go-live-checklist-2026-12.md`. Blocked on the Local site (MySQL stopped) for migrate + suites + commit.
- 2026-12-14 (later) — Local restarted; `migrate` to 0.5.5, lint clean, suites auth 40 / render 44 / payments 56 / cron 53 / farms 102 /
  listings 125 / admin 186, contrast green; committed `9f1cc9a`. Ops-agent push prompt `temp/18-release-0.3.4-agent-prompt.md` (`ef51ede`).
- 2026-12-28 — **Released.** Ops agent pushed the plugin folder files-only (backup point `pre-0.3.4 2026-12-28`), cleared caches,
  data steps 0.5.3–0.5.5 ran; Status / Settings read-out matched; registry login `spgca-registry` created; "Send summary now" →
  add 5 (1 new, 4 returning), remove 0. Claude verified over HTTPS (ping 0.3.4, notice, `ver=0.3.4`, 301s, 404s). Round 3 closed;
  after-push items live in `temp/17-go-live-checklist-2026-12.md` §4–5.
