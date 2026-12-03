# Prompt for the ops agent — stop the staging site from e-mailing members (2026-12-03)

Context for Carson: a member received a branded e-mail whose links pointed at the staging host
(`southpollgrstg.wpenginepowered.com`), tried to log in / reset their password there, and reported it as phishing. Staging is
a stale copy of the live site (database from October) that still holds real member addresses and a working mail sender, and
its scheduled jobs keep running. The pre-launch checklist (`temp/migration/06-staging-push.md`, "Outgoing mail on staging")
flagged this and it was never done. Not a plugin bug; not a security breach.

---

You are stopping a WordPress staging environment from sending e-mail to real people. The site is southpoll.com, hosted at
WP Engine, environment name "southpollgr". The staging environment is at https://southpollgrstg.wpenginepowered.com/. It is
an old copy of the live site that contains real member e-mail addresses, and its background jobs are sending members
branded e-mails (renewal reminders, password resets, verification links) whose links point at the staging address.
A member has already reported one as a phishing attempt.

Work only on the STAGING environment. Do not change anything on Production.

## Do this, in order

### 1. Block all outgoing mail on staging (the fix)
Upload one must-use plugin file over SFTP so that every call to wp_mail on staging is dropped and logged.

1. WP Engine User Portal → Sites → southpollgr → **Staging** → SFTP users → create a user (or reuse one). Host
   `southpollgrstg.sftp.wpengine.com`, port 2222, protocol SFTP. Make sure the user is for the Staging environment, not
   Production.
2. Create a file named `zz-staging-mail-block.php` with exactly this content:

```php
<?php
/**
 * Plugin Name: Staging outgoing-mail block
 * Description: Drops every outgoing e-mail on this non-production copy and logs it. Remove only if this environment ever becomes production.
 */
add_filter( 'pre_wp_mail', static function ( $short, $atts ) {
	$to = $atts['to'] ?? '';
	$to = is_array( $to ) ? implode( ',', $to ) : (string) $to;
	error_log( 'staging-mail-block: blocked mail to ' . $to . ' (' . (string) ( $atts['subject'] ?? '' ) . ')' );
	return false;
}, 0, 2 );
```

3. Upload it to `wp-content/mu-plugins/` on staging (create the `mu-plugins` folder if it does not exist). Must-use plugins
   run automatically; nothing to activate.
4. Verify: log in to staging wp-admin (https://southpollgrstg.wpenginepowered.com/wp-admin/) → Plugins → the "Must-Use"
   tab lists "Staging outgoing-mail block". Then SouthPoll → Status → "Send test email" to your own address: it must NOT
   arrive. If the Status page is not there, use WP Mail SMTP → Tools → Email Test instead: it must fail or not arrive.

### 2. Keep people out of staging
WP Engine User Portal → southpollgr → Staging → Utilities → **Password protection** → enable it with a password. Keep the
password in the ops notes. This stops members who still have old links from logging in or requesting password resets
there. (If the portal offers it, also untick "Allow search engines to index" / confirm staging is set to discourage
indexing.)

### 3. Remove the sender credentials on staging (belt and braces)
Staging wp-admin → WP Mail SMTP → Settings → Mailer: switch to "Default (none)" and delete any API key shown
(Mailgun or SendGrid). Save. Also SouthPoll → Integrations → Email: clear any key there if one exists.

### 4. Find out who received staging e-mails
We need to know who to reassure. Check, in this order, and record what you find:
- Staging wp-admin → WP Mail SMTP → Email Log (only present if logging was on).
- The sending account's activity log: Mailgun (the account staging was configured with in October) or SendGrid, filtered to
  the last 30 days; staging e-mails are the ones whose links contain `wpenginepowered.com`. Export the list of recipient
  addresses, subjects and dates if the dashboard allows it.
- Staging wp-admin → SouthPoll → Status: note the "last run" times of the hourly, daily, queue and digest jobs.
Do not e-mail any member yourself.

### 5. Report back
Reply with: confirmation the mu-plugin is in place and the test e-mail did not arrive, password protection on (yes/no),
mailer set to none (yes/no), the list of recipients/subjects/dates you could find (or "no log available"), and anything
that did not go as described. Finish with the words "staging mail stopped".

## If you have no staging wp-admin login
Steps 1 and 2 need only the WP Engine portal and SFTP and are enough to stop the problem. Do them, skip 3 and 4, and say
so in the report.
