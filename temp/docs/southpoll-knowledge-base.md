# SouthPoll.com knowledge base — the association, the site, the plugin, and how to read a feedback report

Written 2026-12-12 (feedback round 3, step R3.5). Loaded by the `southpoll-context` skill. Purpose: give any session enough
context to tell, for each feedback item, whether the **user** is stuck, the **data** is wrong, a **setting** is off, or the
**code** is wrong, before anything is built. Facts here were checked against the live site (public pages over HTTPS) and the
plugin on that date; when the plugin and this page disagree, the plugin wins and this page gets fixed.

Companion files: `CLAUDE.md` (rules, environments, release path), `temp/16-session-handoff-2026-12-12.md` (where things
stand), `temp/10-code-review.md` (known residual risks), `temp/07-open-questions.md` (every design decision and its status),
`temp/docs/kathy-howto-*.md` and `member-howto-auto-renew.md` (how staff and members are told to do things).

---

## 1. The association (from southpoll.com, 2026-12-12)

- **South Poll Grass Cattle Association (SPGCA)**, 501(c)(3) non-profit founded 2008. Promotes the South Poll breed: a
  four-way cross (Hereford, Red Angus, Senepol, Barzona) started by Teddy Gentry (of the band Alabama) at Bent Tree Farms in the
  late 1980s/1990s. Bred slick-haired, moderate-framed (frame 3–4, cows ~1,000–1,100 lb), heat-tolerant, gentle, fertile,
  grass-finished and tender. Members are mostly small to mid-size grazing operations across the Southeast and Midwest.
- **Office = "SPGCA Registry"**: PO Box 260, Kearney, MO 64060 · 816-629-8010 · registry@southpoll.com. The office
  (Kathy, Executive Secretary / Office Manager) handles membership, cattle registration, transfers and DNA questions. It is
  the same office that receives the plugin's weekly registry summary e-mail.
- **Board**: President Teddy Gentry (Bent Tree Farms), VP Bruce Shanks (Sassafras Valley Ranch, MO), Secretary Josh Erickson
  (Erickson Cattle Co., MO), plus directors listed on `/board/`. Paul and Nathan (named in the soft-launch feedback) are on the
  web/board side; Carson (Solutions by Carson) built and runs the member portal.
- **Membership (Rules & Regulations)**: Regular (Active) member **$100/year, expires December 31 every year**; unpaid by
  Dec 31 → inactive. Junior member 8–21 years, **no fee** (handled by a Gravity Forms / PDF process, not the plugin). Fees
  non-refundable. Membership name = person, farm/ranch name or corporation. New members fill in the membership application
  (paper PDF `SP-NEW-MEMBERSHIP-FORM-July-2026.pdf`: farm/ranch, first/last, address, city/state/zip, phone, e-mail, **herd
  letters: three choices of 2–6 letters/numbers**). The online Create Account form mirrors it since 0.3.4.
- **Why membership matters to members**: discounted cattle registration ($20 under 2 yr / $35 over vs $40 non-member),
  discounted transfers ($20 vs $40), free classifieds on southpoll.com, directory listing, community e-mails, Field Day, Crisis
  Fund eligibility ($200/yr per household for members in good standing).
- **The cattle registry itself is a separate system** (Registry login, Animal Search, Member Search, DNA ordering, linked from
  `/cattle-registrations/` and `/tutorials/`). The plugin does **not** register cattle; it only tells the registry office who to
  add/remove as a paid member. Since June 1 2025 all calves must be sire-verified by DNA (Neogen / Zoetis). Questions about
  registering animals, DNA kits, breeder ID numbers or the herd book are **office questions, not portal bugs**.
- **Other site content** (WordPress pages, not the plugin): about, history, board, regional associations (independent
  Missouri / Mid States / Northeast groups), member forums (Facebook page + forum), e-mail announcements sign-up (Gravity
  Forms), newsletters, magazine, podcast, videos, photos, articles, upcoming events, SPGCA Field Day, scholarship, crisis fund,
  advertising, contact (Gravity Forms). The theme is "pro-child" (child of the Pro/X theme); 301 Redirects plugin, WP Mail
  SMTP → SendGrid, reCAPTCHA v3.

## 2. The member portal (plugin `southpoll-membership`) — what it is and who uses it

Replaced the Classified Listing (RadiusTheme) plugins on 2026-11-19. One plugin, namespace `SouthPoll\Membership`, own tables
(`sp_members`, `sp_farms`, `sp_farm_users`, `sp_memberships`, `sp_payments`, `sp_events`, `sp_feedback`, `sp_redirects`, …),
WP users/roles for login, Alpine.js UI, Stripe Checkout + Customer Portal, cron, e-mail queue.

**People and roles**
| Who | WP role / plugin flag | Can |
|---|---|---|
| Guest | — | Browse directory, farm pages (no contact details, rounded map pins), classifieds; contact a seller through the relay form (captcha) |
| Buyer | `sp_buyer`, verified e-mail | + see contact details and exact pins, favorites, saved searches with alerts, share links |
| Farm owner | `sp_buyer` + row in `sp_farm_users` role owner (one farm per user) | + My Farm, My Listings, My Membership (pay, claim check payment, auto-renew, cancel), invite managers |
| Account manager | `sp_farm_users` role manager | Edit the farm page and listings; no billing, no removing the owner |
| Staff | WP administrator / editor (`sp_manage`) | SouthPoll admin menu, all tables and drawers, CSV import/export, offline claims, record payments, "log in as" |
| Registry office (0.3.4) | `sp_registry` (`sp_view`) | **Read-only**: Dashboard, Users, Farms, Memberships pages and drawers; no Export, no edits (writes answer 403) |
| Administrator only | `sp_manage_settings`, `sp_manage_integrations` | Settings, Integrations (Stripe/Maps/reCAPTCHA keys), Status |

**Member-facing screens** (all under `/members/`, standalone dashboard chrome; login/verify/reset/invite use the theme):
login + Create Account (`/members/login/`), verify, reset-password, invite, unsubscribe · dashboard · my-farm · my-listings ·
edit-listing · manage-membership · account-details · my-favorites · saved-searches · help (`/members/help/`, the Help Center
FAQ with live settings values) · checkout/{result}. Public: `/members/` directory (+ map), `/farms/{slug}/`,
`/classifieds/`, `/classifieds/{category}/`, `/classifieds/listing/{slug}/`, `/favorites/{token}/`, `/search/{token}/`.
Legacy `/store/{slug}/` and `/rtcl_listing/…` URLs 301 via `sp_redirects`. Since 0.3.5 a farm whose slug changed (rename, or the
0.5.6 re-slug of the 21 URL-shaped addresses) answers at its old `/farms/{old}/` address with a 301 (`sp_farm_slug_redirects`).
Staff can re-send a receipt or the "membership active" confirmation from a payment row (Memberships → Payments, or the drawer).

**Admin screens** (wp-admin → SouthPoll): Dashboard (stats) · Users · Farms · Listings · Memberships (tabs memberships /
claims / tiers) · Taxonomies (listing classes: Bulls · Cows · Heifers · Steers · Semen; farm offerings use the same list) ·
Meta Fields (farm fields: Primary Forage Type, Cover Crops, Supplemental Feed, Hay Type, Grazing Style, Additional Info; listing
field groups) · Settings (groups: Classified listings, Memberships, Accounts & protection, Membership admin & email, Cattle
registry weekly summary, Member directory & farms, Pages & URLs, Email alerts, Launch & feedback, Advanced) · Integrations ·
Import / Export (Users / Farms / Listings CSV) · Status (cron, mail queue, "Retry queued e-mails now", "Send registry summary
now", geocode) · Feedback (the floating-button submissions; export CSV).

**Membership lifecycle** (`Memberships\StatusEngine`): statuses `pending` (claimed check/cash, not yet confirmed), `active`,
`expired`, `cancelled`, `none`. Effective status flips `active → expired` once `ends_at` passes **and** the grace window is
over (`membership_grace_enabled` + `membership_grace_days`, default on / 30 since 0.3.3; the Help Center quotes it). Renewing
while active extends from the current end date; after expiry a fresh year from payment. Auto-renew = Stripe subscription;
the hourly cron skips auto-renewing rows for 3 days past `ends_at` while Stripe settles the invoice. Cancel = auto-renew off,
term runs to its end, no refund. Reminders at 30/7/1 days (`membership_reminder_days`). Most migrated terms end
**2026-12-31**, so January is the first mass-renewal month.

**Payments**: Stripe Checkout (card data never touches the site), webhook `/sp-webhook/stripe/`, receipts by e-mail, payment
history on My Membership. "I paid by check / cash" creates an **offline claim** → `pending` until the office approves it in
Memberships → Claims (how-to in `temp/docs/kathy-howto-claims-and-offline-member.md`).

**Listings**: publish immediately (no moderation), 60 days then expire (`listing_duration_days`), reminder 7 days before with
one-click renew, up to 10 live per farm (`listing_limit_default`, tier can override), statuses draft / published / paused /
sold (visible 14 days with badge) / expired (kept, renewable). A lapsed membership hides listings immediately and freezes
their clocks; renewal restores them. Office gets an e-mail on every first publish.

**E-mails the plugin sends** (`src/Email/Messages/`): Verify, Welcome, PasswordReset, MembershipActivated / Reminder /
Expired / Cancelled / AutoRenewOff, PaymentReceipt / PaymentFailed, RecurringNotice, OfflineClaim (to office), ListingPublished /
Expiring / Expired / Renewed, ListingInquiry + FarmInquiry (buyer → seller relay, Reply-To buyer), FavoriteFarmAlert /
FavoriteListingAlert / SavedSearchAlert (queued, throttled 1/hour per search, unsubscribe link), FarmUserInvite /
FarmUserChanged, Feedback (to carson@), AdminNotice / AdminBroadcast / Alert (to office), RegistryDigest (weekly Monday summary,
0.3.4), Test. All go through WP Mail SMTP → SendGrid from wordpress@southpoll.com; failures queue and retry; wp-admin shows a red
notice when sending has been failing. On Local the mail guard blocks everyone except `@example.test` and
solutionsbycarson.com.

**Cron**: `sp_hourly` (membership expiry/reminders, listing expiry), `sp_daily`, `sp_queue` every 5 min (alerts + mail
retries), `sp_registry_digest` single event rescheduled to the next Monday 08:00 Central. WP Engine runs WP-Cron on traffic;
Status shows the next run times.

**Registry summary e-mail (0.3.4)**: Monday 08:00 Central to `registry_digest_emails` (registry@southpoll.com). Sections
ADD — new members · ADD — returning members · REMOVE · Renewed (no action). Each row: name, "View member →" link into
wp-admin (works for the `sp_registry` role), e-mail, phone, farm, state, breeder #, herd letters requested, membership
status + term + payment method, and *why* the member is classed new or returning. Nothing is sent when the week had no
changes (`registry_digest_send_empty` off). The CSV attachment carries the same columns.

## 3. Member journeys and where they break

| Journey | Screens / e-mails | Typical report | Usual cause |
|---|---|---|---|
| New member joins online | Create Account (member) → Verify e-mail → Welcome → dashboard → My Membership → Pay by card (Stripe) → Receipt + Activated → farm appears in directory | "I registered but can't see my farm" | Membership not paid or still `pending` (check claim) → **user / data**, not code. Check Memberships for the farm. |
| Existing member first login | "Forgot your password?" with the e-mail SPGCA has → reset link | "Site says no account with that e-mail" | Registry e-mail differs from what they typed, or one of the 37 rows with no e-mail → **data**; office updates the e-mail in Users. 72 accounts were created without passwords: expected. |
| Verification | Verify e-mail with link; "Resend verification" on the login screen | "Never got the e-mail" | SendGrid outage/queue (Status page), spam folder, typo'd address → **configuration / user**. Round 2 added the queue retry. |
| Pay / renew | My Membership → Stripe Checkout → return page → receipt | "Paid but still shows expired" / "it shows twice" | Webhook delay (minutes), or paid in Stripe under a different e-mail → **data**; look at Payments tab, Stripe Dashboard. Double charges were fixed pre-launch (claim lock). A backed-out Checkout attempt shows as "Not completed" (0.3.4+), never as a second charge; confirm in Stripe when a member reports two rows. |
| Auto-renew | "Renew automatically" switch → Stripe subscription with trial to current end date | "Will I be charged now?" | No; see `member-howto-auto-renew.md` → **user**. Known: one subscription bills 2028-01-01 while term ends 2028-12-31 (hand-off 4A). |
| Paid by check | "I paid by check / cash" claim → pending → office approves | "Still pending" | Office has not approved → **process**; Memberships → Claims. |
| Farm page | My Farm (owner/manager), map pin from address | "Not on the map" | Address incomplete or not geocodable (118 farms have no usable address) → **data**; Status → geocode button after fixing. |
| Farm hidden | Directory shows only active (+grace) farms | "My farm disappeared" | Membership lapsed, or the few-hour auto-renew settlement gap (residual, `10-code-review.md`) → **data / known residual**. |
| Listings | My Listings → New listing → Publish | "Publish greyed out / stuck Draft" | Needs active membership and a free slot; a draft is never public → **user**; editor says why. |
| Photos | Logo square ≥400 px, banner ~1600×600, gallery JPG/PNG/WebP | "Photos broken" | Pushes before 2026-12-03 deleted production uploads (restore plan `temp/13-image-restore-plan.md`) → **ops**, not new code. |
| Contact a seller | Relay form (captcha for guests), seller gets Inquiry e-mail | "Seller never answered" | Relay worked if the e-mail log shows it; seller's spam → **user**. Contact details show only to verified logged-in accounts: expected. |
| Favorites / saved searches | Star, "Save this search", alerts, share links | "Too many / no alert e-mails" | Throttled 1/hour per search; "optional e-mails" switch on Account Details; unsubscribe link → **user / configuration**. |
| Account managers | My Farm → Users → invite by e-mail → accept with same e-mail | "Invite link didn't work" | Accepted with a different e-mail, or already attached to another farm (one farm per user) → **data / rule**. |
| Lockout | Several wrong passwords → short pause | "Locked out" | Expected protection → **user**; wait or reset. |
| Feedback button | Bottom-right on member pages and login | — | Submissions → SouthPoll → Feedback + e-mail to carson@. |

## 4. Looks like a bug but is expected (check before building anything)

- Farm invisible for minutes–hours around an auto-renewal (visibility SQL vs Stripe invoice timing). Accepted residual.
- Guests see no phone/e-mail and rounded pins (~7 miles); verified accounts see exact. By design (D-15, D-21).
- Sold listings stay 14 days with a badge; expired listings are kept and renewable, never deleted.
- Draft listings are visible only to their farm; favorites of another farm's draft are refused (404).
- Cancel does not refund and does not end access early; the button is disabled when auto-renew is already off.
- Members without e-mail (37 registry rows) have no web account; members created from the registry (72) must use "Forgot your
  password?" first.
- Herd letters on the farm page are *requested* letters, not the registry's assigned prefix; the office assigns the final one.
- Junior memberships are not in the plugin at all.
- Staging (`southpollgrstg.wpenginepowered.com`) is a stale copy; any e-mail with staging links is the staging incident
  (`temp/15-staging-mail-agent-prompt.md`), not production. From 0.3.5 the plugin itself drops every outgoing e-mail on a
  `*.wpenginepowered.com` host (Status shows "BLOCKED on this staging host") unless `SP_ALLOW_STAGING_MAIL` is defined.
- A member's payment history shows an old "Not completed" row: an abandoned Stripe checkout; 0.5.6 voided every one older than
  a day, and new ones are voided when the member starts again, cancels, or the session expires.
- Registry summary now arrives only on Mondays and only when something changed.
- A "Not completed" row in a member's payment history is a Stripe Checkout they backed out of, retried or let expire; no money moved.
- One owner per farm (D-19): a second person is added as an account manager, who can edit everything except billing and the people list.
- Non-recurring members get reminders 30 / 7 / 1 days before the end date; auto-renewing members get **one** "your card will be
  charged" notice at the 30-day mark, nothing at 7 / 1.
- "Membership not active" page on a direct farm URL for a lapsed farm (`noindex`), not a 404.
- Old `/website-faq/` page was deleted; the Help Center is `/members/help/` (needs login). A 301 is Carson's to add.
- The grace window (30 days, on) is temporary for the January 1 cliff; Carson turns it off before end-2027.

## 5. Triage decision tree (apply to every feedback item)

1. **Reproduce the facts first.** Who (role, farm, membership status in Memberships), which screen (page URL in the feedback
   row), when (compare with the e-mail log on Status, `sp_events`, Stripe Dashboard). Never trust the description alone.
2. **User** — the system did what it is built to do and the person did not know. Signs: matches a row in §3/§4; Help Center
   already answers it. Action: reply/how-to (Kathy or Carson), maybe copy change in the Help Center or on the screen. No release.
3. **Data** — the record is wrong (e-mail, address, term dates, duplicate accounts, missing photo, unapproved claim). Signs:
   one member affected; fixing the row fixes the report. Action: office edits in wp-admin (Users / Farms / Memberships drawers,
   CSV import) or a one-off `Migrator` data step when many rows share the fault. Log it in the round file.
4. **Configuration** — a setting or integration: SendGrid credits, Stripe mode/webhook, Maps key, reCAPTCHA, digest days, grace
   switch, launch popup version, mail guard, WP Engine cache. Signs: everyone affected at once, started at a known time. Action:
   Carson in production wp-admin or the provider's dashboard; nothing to build.
5. **Code** — reproducible on Local with the suites or a seeded account, contradicts the spec/decision log, or a security or
   data-integrity risk. Action: an `R<n>.<k>` step with touchpoints, a suite check, lint, build-log entry, `SP_VERSION` bump,
   release via `/wpe-rollout`.
6. **Feature request** — works as designed but the office or members want different behaviour. Action: write it up in the
   round file with a decision for Carson (fix now / next round / won't), build only after the decision.

Severity: blocker (money, access, data loss, mass e-mail), high (a journey in §3 fails for a class of users), normal, low, idea.
Record every item in `temp/11-feedback-round-<n>.md` with the classification and the evidence, even when the answer is "user".

## 6. Numbers worth knowing (Local = production pull of 2026-12-02)

1,196 users · 999 farms (876 geocoded, 118 without a usable address) · 930 active memberships, most ending 2026-12-31 · 93 migrated
listings with 312 photos · 811 memberships end 2027-01-01 after the registry term sync. Production plugin 0.3.4 / schema 0.5.5
since 2026-12-28 (round 3 + grace window + release-note popup `2026-12`; 0.3.3 was never pushed). 943 farms were listed in the
directory on release day. Registry office login `spgca-registry` (view-only role) exists since 2026-12-28. 0.3.5 / 0.5.6 built 2026-12-28 on Local,
awaiting push (`temp/19-release-0.3.5-agent-prompt.md`).

## 7. Keeping this page true

Update it whenever a release changes a journey, a default or a rule; whenever a feedback round classifies something new as
"expected"; and after each production pull (section 6). Verify any site fact that is more than a quarter old against
southpoll.com before quoting it to the office.
