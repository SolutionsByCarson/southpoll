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

Severity: blocker / high / normal / low / idea. Decision: fix now / next round / won't / needs Carson.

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
