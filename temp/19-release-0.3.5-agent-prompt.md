# Prompt for the ops agent — push plugin release 0.3.5 to southpoll.com

Context for Carson: production runs 0.3.4 / schema 0.5.5 since 2026-12-28. Local holds **0.3.5 / schema 0.5.6**, built and
tested on 2026-12-28 (lint, seven suites 40 / 44 / 61 / 58 / 107 / 125 / 189). It is a clean-up release, nothing members
must do: old half-finished Stripe checkouts are marked "Not completed", the 21 farms whose web address was built from their
website URL get readable addresses with a 301 from the old one, a subscription change that reaches us before its checkout is
finished is applied instead of logged as unknown, staff get "Resend receipt" / "Resend confirmation" buttons on payment rows,
and the plugin itself drops every outgoing e-mail on a `*.wpenginepowered.com` host. **Recommended timing: on or after
2027-01-02**, once the January 1 membership turnover has run on the proven 0.3.4; there is no deadline. Paste everything below
the line to the agent.

---

You are releasing a WordPress plugin update to a live site. Site: southpoll.com, hosted at WP Engine, environment name
"southpollgr" (Production). The developer copy runs in the **Local by WP Engine** desktop app on this computer, site name
"south-poll-grass-cattle-association". The plugin folder is `wp-content/plugins/southpoll-membership`.

## Hard rules
- **Never push the database.** Production holds members' registrations, listings and payments; the Local database is a
  month-old copy. Files only.
- **Never include `wp-content/uploads` in a push.** Member photos exist only on production; a push mirrors Local and would
  delete them. If the push preview lists any file under `wp-content/uploads`, cancel.
- Push **only** the folder `wp-content/plugins/southpoll-membership`. No theme, no mu-plugins, nothing else.
- Do not edit any file, any plugin setting, or any Stripe setting. Do not run WP-CLI commands that write. Do not touch the
  staging environment.
- You will not need any password or API key except the wp-admin login Carson gives you for step 5.5; if anything else seems
  to need one, stop and report.

## Do this, in order

### 1. Backup point
WP Engine User Portal → Sites → southpollgr → **Production** → Backup points → **Create backup** → description
`pre-0.3.5 <today's date>`. Wait until it shows as completed.

### 2. Push the plugin folder from Local
1. Open the Local app → site "south-poll-grass-cattle-association". The site must be **running** (green). Start it if not.
2. **Connect** → WP Engine "southpollgr" → **Push to WP Engine** → environment **Production**.
3. **Uncheck "Include database"**. Confirm that only files will be pushed.
4. Deselect everything, then tick **only** `wp-content/plugins/southpoll-membership`. `wp-content/uploads` must be unticked.
5. Read the preview before confirming. Required: no database, no `wp-content/uploads`, no `temp/`, no `.claude/`, no
   `CLAUDE.md`. If any appear, cancel and report; do not retry.
6. Confirm the push and wait for Local to report success.

### 3. Clear the cache
WP Engine User Portal → southpollgr → Production → **Caching** → **Clear all caches**.

### 4. Trigger the one-time data step
Open https://southpoll.com/members/login/ once in a normal browser window. The first request after the files land runs data
step 0.5.6 (voids stale pending checkouts, re-slugs the 21 URL-shaped farm addresses). No login needed. Wait ten seconds,
reload once.

### 5. Verify (read-only)
1. https://southpoll.com/wp-json/sp/v1/ping → JSON shows `"version":"0.3.5"`. If it still says 0.3.4 after clearing the
   cache again and waiting a minute, report and stop.
2. https://southpoll.com/members/login/ loads with no PHP warning text; view source: asset URLs contain `ver=0.3.5`.
3. https://southpoll.com/farms/https-www-3jfarmsok-com/ must **redirect (301)** to https://southpoll.com/farms/3j-farms-ok/,
   and that page must load the farm "3J Farms OK". Also check https://southpoll.com/farms/www-blueduckranch-com/ →
   /farms/blue-duck-ranch/. If either returns "Farm not found" instead of redirecting, report.
4. https://southpoll.com/classifieds/ and https://southpoll.com/members/ load with cards and filters working.
5. Log in to https://southpoll.com/wp-admin/ with the administrator account Carson gives you (ask him; do not guess).
   SouthPoll → **Status**: schema version **0.5.6**; "E-mail sending" healthy and **not** showing "BLOCKED on this staging
   host" (that text may only ever appear on staging); the Stripe webhook shows recent events without errors; the log tail
   has a line "Voided N stale pending Stripe checkout rows (0.5.6)" and "Re-slugged 21 URL-shaped farm slugs (0.5.6)" —
   write down both numbers.
   SouthPoll → **Memberships** → **Payments** tab: a succeeded row shows the buttons **Resend receipt** and **Resend
   confirmation** next to Note / Refunded. Do not press them.
6. https://southpoll.com/temp/ returns **404**.

### 6. Report back
Reply with: backup point name and time; what the push preview listed (confirm "files only, plugin folder only"); the ping
JSON; each verification line as pass/fail with the value seen; the two numbers from the log tail. If anything failed, say
exactly which step and what the screen showed, and do not attempt a fix: Carson can restore the backup point from step 1.
