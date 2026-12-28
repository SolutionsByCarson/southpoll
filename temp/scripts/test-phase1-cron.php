<?php
/**
 * test-phase1-cron.php — Membership cron: expiry, before/after reminders, recurring notice, idempotency.
 * Uses the test owner's farm (run test-phase1-auth.php first). Manipulates end dates instead of the clock.
 *
 * Run: ./wp-run.sh test-phase1-cron.php
 */
if ( ! defined( 'SP_WP_RUN' ) ) { die( "Run via wp-run.sh\n" ); }

use SouthPoll\Membership\Memberships\MembershipCron;
use SouthPoll\Membership\Memberships\MembershipRepository;
use SouthPoll\Membership\Memberships\StatusEngine;
use SouthPoll\Membership\Memberships\TierRepository;
use SouthPoll\Membership\Support\Dates;

$c     = sp_membership();
$pass  = 0; $fail = 0;
$check = function ( string $label, bool $ok, string $detail = '' ) use ( &$pass, &$fail ) { $ok ? $pass++ : $fail++; echo ( $ok ? 'PASS ' : 'FAIL ' ), $label, $detail ? " — $detail" : '', "\n"; };
$sent  = [];
add_filter( 'sp/email/before_send', function ( $msg ) use ( &$sent ) { $sent[] = $msg->key() . ( $msg->get( 'days' ) !== null ? '(' . $msg->get( 'days' ) . 'd)' : '' ) . ( $msg->get( 'days_after' ) !== null ? '(+' . $msg->get( 'days_after' ) . 'd)' : '' ); return false; } );

global $wpdb;
$owner_id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->users} WHERE user_email LIKE 'sp-owner-new-%@example.test' ORDER BY ID DESC LIMIT 1" );
$farm_id  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sp_farms WHERE owner_user_id = %d", $owner_id ) );
if ( ! $farm_id ) { die( "Run test-phase1-auth.php first.\n" ); }

$cron   = $c->get( MembershipCron::class );
$queue  = $c->get( SouthPoll\Membership\Engagement\AlertDispatcher::class );
$settings_svc = $c->get( SouthPoll\Membership\Core\Settings::class );
$saved_window = (string) $settings_svc->get( 'email_window_start', '' );
$settings_svc->set( 'email_window_start', '' ); // send immediately: the checks below read what the mailer sends right after a run
$saved_grace    = (int) $settings_svc->get( 'membership_grace_days', 0 );
$saved_grace_on = (bool) $settings_svc->get( 'membership_grace_enabled', true );
$settings_svc->set( 'membership_grace_days', 0 ); // §1–§9 describe the no-grace behaviour; §10 turns the R2.4 grace window on
$settings_svc->set( 'membership_grace_enabled', true );
$wpdb->delete( $wpdb->prefix . 'sp_notification_queue', [ 'email_key' => 'message', 'user_id' => $owner_id ] ); // stale notices from an aborted run
// Park everything else that is waiting in the queue (the site's own cron may have queued notices for other farms) so the drains below only send this farm's mail.
// Their original send_after is restored afterwards (Local holds production's re-queued reminders since 2026-12-02; they must stay a day out).
$parked = $wpdb->get_results( "SELECT id, send_after FROM {$wpdb->prefix}sp_notification_queue WHERE sent_at IS NULL AND send_after <> '2099-01-01 00:00:00'", OBJECT_K ) ?: [];
if ( $parked ) { $wpdb->query( "UPDATE {$wpdb->prefix}sp_notification_queue SET send_after = '2099-01-01 00:00:00' WHERE id IN (" . implode( ',', array_map( 'intval', array_keys( $parked ) ) ) . ')' ); }
$unpark = function () use ( $wpdb, $parked ) { foreach ( $parked as $id => $row ) { $wpdb->update( $wpdb->prefix . 'sp_notification_queue', [ 'send_after' => (string) $row->send_after ], [ 'id' => (int) $id ] ); } };
$run    = function ( ?string $at = null ) use ( $cron, $queue ) { $s = $cron->run( $at ); $queue->process(); return $s; }; // reminders are queued (T6.9): drain after every run
$mrepo  = $c->get( MembershipRepository::class );
$engine = $c->get( StatusEngine::class );
$tier   = $c->get( TierRepository::class )->default();
$now    = Dates::now();

// Isolate: only this farm should be affected, so park every other membership far in the future / mark reminders sent.
$others = $wpdb->get_results( $wpdb->prepare( "SELECT id, status, ends_at, reminders_sent FROM {$wpdb->prefix}sp_memberships WHERE farm_id <> %d", $farm_id ) );
foreach ( $others as $o ) { $wpdb->update( $wpdb->prefix . 'sp_memberships', [ 'status' => 'none' ], [ 'id' => $o->id ] ); }
$restore_others = function () use ( $wpdb, $others ) { foreach ( $others as $o ) { $wpdb->update( $wpdb->prefix . 'sp_memberships', [ 'status' => $o->status, 'ends_at' => $o->ends_at, 'reminders_sent' => $o->reminders_sent ], [ 'id' => $o->id ] ); } };
// A fatal mid-run must not leave 1,000 production memberships parked as "none" (happened 2026-12-02): restore on shutdown too (idempotent).
register_shutdown_function( function () use ( $restore_others, $unpark, $settings_svc, $saved_grace, $saved_grace_on, $saved_window ) { $restore_others(); $unpark(); $settings_svc->set( 'membership_grace_days', $saved_grace ); $settings_svc->set( 'membership_grace_enabled', $saved_grace_on ); $settings_svc->set( 'email_window_start', $saved_window ); } );

$engine->activate( $farm_id, $tier, [ 'source' => 'offline', 'actor' => 8, 'auto_renew' => false ] );
$m = $mrepo->for_farm( $farm_id );
$set_end = function ( int $days_from_now, string $status = 'active' ) use ( $mrepo, $m, $now ) { $mrepo->update( (int) $m->id, [ 'status' => $status, 'ends_at' => Dates::add_days( $now, $days_from_now ), 'starts_at' => Dates::add_days( $now, $days_from_now - 365 ), 'reminders_sent' => [], 'expired_at' => null ] ); };

echo "== 1. Quiet run: 200 days left → nothing ==\n";
$set_end( 200 ); $sent = [];
$s = $run( $now );
$check( 'no emails, no expiries', 0 === array_sum( $s ) && empty( $sent ), json_encode( $s ) );

echo "\n== 2. 25 days left → one 30-day reminder, then idempotent ==\n";
$set_end( 25 ); $sent = [];
$s = $run( $now );
$check( 'one reminder sent', 1 === $s['reminders'] && [ 'membership.reminder(25d)' ] === $sent, implode( ',', $sent ) );
$sent = []; $s = $run( $now );
$check( 'second run sends nothing', 0 === $s['reminders'] && empty( $sent ) );
$check( 'reminders_sent records before_30', in_array( 'before_30', $mrepo->reminders_sent( $mrepo->for_farm( $farm_id ) ), true ) );

echo "\n== 3. Same membership reaches 6 days → 7-day reminder; 1 day → final reminder ==\n";
$mrepo->update( (int) $m->id, [ 'ends_at' => Dates::add_days( $now, 6 ) ] ); $sent = [];
$run( $now );
$check( '7-day reminder', [ 'membership.reminder(6d)' ] === $sent, implode( ',', $sent ) );
$mrepo->update( (int) $m->id, [ 'ends_at' => Dates::add_days( $now, 1 ) ] ); $sent = [];
$run( $now );
$check( '1-day reminder', [ 'membership.reminder(1d)' ] === $sent, implode( ',', $sent ) );

echo "\n== 4. Fresh membership already inside all windows → a single (most urgent) reminder ==\n";
$set_end( 3 ); $sent = [];
$run( $now );
$check( 'only one email, all thresholds marked', 1 === count( $sent ) && count( array_intersect( [ 'before_30', 'before_7' ], $mrepo->reminders_sent( $mrepo->for_farm( $farm_id ) ) ) ) === 2, implode( ',', $sent ) );

echo "\n== 5. Recurring membership → one notice at 30 days, no plain reminders ==\n";
$set_end( 20 ); $mrepo->update( (int) $m->id, [ 'auto_renew' => 1 ] ); $sent = [];
$run( $now ); $run( $now );
$check( 'recurring notice once', [ 'membership.recurring_notice(20d)' ] === $sent, implode( ',', $sent ) );
$mrepo->update( (int) $m->id, [ 'auto_renew' => 0 ] );

echo "\n== 6. Expiry → status expired, member + admin emails, lapsed action ==\n";
$lapsed = 0; add_action( 'sp/membership/lapsed', function () use ( &$lapsed ) { $lapsed++; } );
$set_end( -1 ); $sent = [];
$s = $run( $now );
$mm = $mrepo->for_farm( $farm_id );
$check( 'expired', 1 === $s['expired'] && 'expired' === $mm->status && ! empty( $mm->expired_at ) && 1 === $lapsed );
$check( 'expired emails: member (+0d) + admin', in_array( 'membership.expired(+0d)', $sent, true ) && in_array( 'admin.expired', $sent, true ), implode( ',', $sent ) );
$sent = []; $run( $now );
$check( 'no repeat on next run', empty( $sent ) );

echo "\n== 7. Post-expiry prompts at +7 and +30, none after +37 ==\n";
$mrepo->update( (int) $m->id, [ 'ends_at' => Dates::add_days( $now, -8 ) ] ); $sent = [];
$run( $now ); $run( $now );
$check( '+7 prompt once', [ 'membership.expired(+7d)' ] === $sent, implode( ',', $sent ) );
$mrepo->update( (int) $m->id, [ 'ends_at' => Dates::add_days( $now, -31 ) ] ); $sent = [];
$run( $now );
$check( '+30 prompt', [ 'membership.expired(+30d)' ] === $sent, implode( ',', $sent ) );
$mrepo->update( (int) $m->id, [ 'ends_at' => Dates::add_days( $now, -60 ), 'reminders_sent' => [] ] ); $sent = [];
$run( $now );
$check( 'old expiries are left alone', empty( $sent ) );

echo "\n== 8. Renewal after expiry resets reminders and restores ==\n";
$restored = 0; add_action( 'sp/membership/restored', function () use ( &$restored ) { $restored++; } );
$engine->activate( $farm_id, $tier, [ 'source' => 'offline', 'actor' => 8 ] );
$mm = $mrepo->for_farm( $farm_id );
$check( 'active again, fresh 365-day term from now, reminders cleared', 'active' === $mm->status && abs( Dates::days_until( $mm->ends_at ) - 365 ) <= 1 && [] === $mrepo->reminders_sent( $mm ) && 1 === $restored );

echo "\n== 9. Send window (T6.9) + registry digest (T6.8) ==\n";
$notifier = $c->get( SouthPoll\Membership\Email\Notifier::class );
$settings_svc->set( 'email_window_start', '07:00' ); $settings_svc->set( 'email_window_end', '20:00' );
$tz   = wp_timezone();
$at   = fn( string $t ) => new DateTimeImmutable( 'today ' . $t, $tz );
$utc  = fn( DateTimeImmutable $d ) => $d->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
$check( 'send window: 03:00 → today 07:00', $notifier->send_after( $at( '03:00' ) ) === $utc( $at( '07:00' ) ), $notifier->send_after( $at( '03:00' ) ) );
$check( 'send window: 12:00 → now', abs( strtotime( $notifier->send_after( $at( '12:00' ) ) . ' UTC' ) - time() ) < 5 );
$check( 'send window: 22:00 → tomorrow 07:00', $notifier->send_after( $at( '22:00' ) ) === $utc( $at( '07:00' )->modify( '+1 day' ) ) );
$set_end( 25 ); $sent = [];
$s = $cron->run( $now );
$pending = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sp_notification_queue WHERE email_key = 'message' AND sent_at IS NULL" );
$check( 'reminder is queued, not sent, while a window is set', 1 === $s['reminders'] && empty( $sent ) && $pending >= 1, "pending=$pending sent=" . implode( ',', $sent ) );
$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}sp_notification_queue SET send_after = '2000-01-01 00:00:00' WHERE email_key = 'message' AND sent_at IS NULL AND user_id = %d", $owner_id ) ); // only this farm's rows: Local also holds production's re-queued reminders since 2026-12-02
$queue->process();
$check( 'queue worker rebuilds the message and sends it', [ 'membership.reminder(25d)' ] === $sent, implode( ',', $sent ) );
$settings_svc->set( 'email_window_start', '' );

echo "\n== 9b. Round 2 (F2.2 / F2.5): mail outage handling ==\n";
// The suite's before_send capture never reaches wp_mail; park it so the mailer really calls wp_mail (short-circuited by pre_wp_mail).
$nq         = $c->get( SouthPoll\Membership\Engagement\NotificationQueue::class );
$migr       = $c->get( SouthPoll\Membership\Core\Migrator::class );
$wpdb->query( "DELETE FROM {$wpdb->prefix}sp_notification_queue WHERE recipient LIKE 'sp-outage-%@example.test' OR recipient = 'sp-dead@example.test'" ); // leftovers of an aborted run
$saved_hook = $GLOBALS['wp_filter']['sp/email/before_send'] ?? null;
unset( $GLOBALS['wp_filter']['sp/email/before_send'] );
$mail_fail = function () { return false; }; // ($fail is the suite's failure counter)
add_filter( 'pre_wp_mail', $mail_fail, 1 );
delete_option( 'sp_mail_last_ok' ); delete_option( 'sp_mail_last_error' );
$ids = [];
for ( $i = 0; $i < 6; $i++ ) {
	$ids[] = $notifier->queue( ( new SouthPoll\Membership\Email\Messages\TestEmail() )->to( "sp-outage-{$i}@example.test" )->with( [ 'sent_by' => 'suite', 'dashboard_url' => home_url( '/' ) ] ), $owner_id, '2000-01-01 00:00:00' );
}
$in = implode( ',', array_map( 'intval', $ids ) );
$r  = $queue->process();
$attempts = (int) $wpdb->get_var( "SELECT MAX(attempts) FROM {$wpdb->prefix}sp_notification_queue WHERE id IN ($in)" );
$deferred = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sp_notification_queue WHERE id IN ($in) AND send_after > UTC_TIMESTAMP()" );
$check( 'five transport failures with no success = outage: batch parked an hour, no attempts spent', 5 === $r['failed'] && 0 === $r['sent'] && ( $r['deferred'] ?? 0 ) >= 6 && 0 === $attempts && 6 === $deferred, json_encode( $r ) . " attempts=$attempts deferred=$deferred" );
$mh = SouthPoll\Membership\Email\Mailer::health();
$check( 'Mailer::health() reports down with time + error', $mh['down'] && ! empty( $mh['last_error']['at'] ), json_encode( $mh ) );
remove_filter( 'pre_wp_mail', $mail_fail, 1 );
$okf = function () { return true; };
add_filter( 'pre_wp_mail', $okf, 1 );
$wpdb->query( "UPDATE {$wpdb->prefix}sp_notification_queue SET send_after = '2000-01-01 00:00:00' WHERE id IN ($in)" ); // release only this test's rows (release_deferred() would also wake the suite's parked rows)
$r = $queue->process();
$sent_mine = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sp_notification_queue WHERE id IN ($in) AND sent_at IS NOT NULL" );
$check( 'provider back: the parked batch goes out, health up', 6 === $sent_mine && $r['sent'] >= 6 && ! SouthPoll\Membership\Email\Mailer::health()['down'], json_encode( $r ) . " mine=$sent_mine" );
$dead = $nq->enqueue( 'message', $owner_id, 'sp-dead@example.test', [], '2000-01-01 00:00:00' );
$wpdb->update( $wpdb->prefix . 'sp_notification_queue', [ 'attempts' => 3, 'error' => 'mailer returned false' ], [ 'id' => $dead ] );
$check( 'count_dead sees the exhausted row', $nq->count_dead() >= 1 );
$n = $migr->requeue_dead_mail();
$row = $wpdb->get_row( $wpdb->prepare( "SELECT attempts, send_after FROM {$wpdb->prefix}sp_notification_queue WHERE id = %d", $dead ) );
$check( '0.5.2 requeue_dead_mail: attempts reset, scheduled a day out', $n >= 1 && 0 === (int) $row->attempts && $row->send_after > Dates::now(), "n=$n attempts={$row->attempts} send_after={$row->send_after}" );
$wpdb->update( $wpdb->prefix . 'sp_notification_queue', [ 'attempts' => 3 ], [ 'id' => $dead ] );
$check( 'revive_dead gives fresh attempts now', $nq->revive_dead() >= 1 && 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT attempts FROM {$wpdb->prefix}sp_notification_queue WHERE id = %d", $dead ) ) );
remove_filter( 'pre_wp_mail', $okf, 1 );
if ( $saved_hook ) { $GLOBALS['wp_filter']['sp/email/before_send'] = $saved_hook; }
$wpdb->query( "DELETE FROM {$wpdb->prefix}sp_notification_queue WHERE id IN ($in,$dead)" );

$digest    = $c->get( SouthPoll\Membership\Memberships\RegistryDigest::class );
$since     = Dates::add_days( Dates::now(), -1 );
$names     = fn( array $rows ) => array_column( $rows, 'farm' );
$farm_name = (string) $c->get( SouthPoll\Membership\Farms\FarmRepository::class )->find( $farm_id )->name;
$lists     = $digest->build( $since, Dates::now() );
$check( 'digest: farm reactivated in §8 is in ADD', in_array( $farm_name, $names( $lists['add'] ), true ), implode( '|', $names( $lists['add'] ) ) );
$check( 'digest: a lapse followed by a renewal nets out (not in REMOVE)', ! in_array( $farm_name, $names( $lists['remove'] ), true ) );
$check( 'R3.2 reactivated farm is a RETURNING member with the reason', in_array( $farm_name, $names( $lists['add_returning'] ), true ) && ! in_array( $farm_name, $names( $lists['add_new'] ), true ) && str_contains( (string) ( array_values( array_filter( $lists['add_returning'], fn( $r ) => $r['farm'] === $farm_name ) )[0]['reason'] ?? '' ), 'reactivated' ), implode( '|', array_map( fn( $r ) => $r['farm'] . ':' . $r['member_type'] . ':' . $r['reason'], $lists['add_returning'] ) ) );
$row0 = array_values( array_filter( $lists['add_returning'], fn( $r ) => $r['farm'] === $farm_name ) )[0] ?? [];
$check( 'R3.2 row carries owner, e-mail, phone, herd letters, status and the Users deep link', ! empty( $row0['owner'] ) && str_ends_with( (string) ( $row0['email'] ?? '' ), '@example.test' ) && '816-629-8010' === ( $row0['phone'] ?? '' ) && 'ABC, BAC, CAB' === ( $row0['herd_letters'] ?? '' ) && 'Active' === ( $row0['status_label'] ?? '' ) && str_contains( (string) ( $row0['admin_url'] ?? '' ), 'page=southpoll-users&user=' . $owner_id ), json_encode( $row0 ) );
// A brand-new farm (no breeder #, no history) activated from "none" is NEW; expired and activated again it is RETURNING.
$fresh = $c->get( SouthPoll\Membership\Farms\FarmRepository::class )->create( $owner_id, 'Digest Fresh Farm ' . time(), [ 'state' => 'MO' ] );
$mrepo->ensure( (int) $fresh->id );
$engine->activate( (int) $fresh->id, $tier, [ 'source' => 'offline', 'actor' => 8, 'auto_renew' => false ] );
$lists = $digest->build( $since, Dates::now() );
$check( 'R3.2 first-ever activation of a fresh farm is a NEW member', in_array( $fresh->name, $names( $lists['add_new'] ), true ), implode( '|', array_map( fn( $r ) => $r['farm'] . ':' . $r['reason'], $lists['add_new'] ) ) );
$engine->expire( $mrepo->for_farm( (int) $fresh->id ), 'digest test' );
$engine->activate( (int) $fresh->id, $tier, [ 'source' => 'offline', 'actor' => 8, 'auto_renew' => false ] );
$lists = $digest->build( $since, Dates::now() );
$check( 'R3.2 the same farm activated again after expiry is RETURNING', in_array( $fresh->name, $names( $lists['add_returning'] ), true ) && ! in_array( $fresh->name, $names( $lists['add_new'] ), true ) );
$wpdb->delete( $wpdb->prefix . 'sp_events', [ 'object_type' => 'membership', 'object_id' => (int) $mrepo->for_farm( (int) $fresh->id )->id ] );
$wpdb->delete( $wpdb->prefix . 'sp_memberships', [ 'farm_id' => (int) $fresh->id ] );
$wpdb->delete( $wpdb->prefix . 'sp_farms', [ 'id' => (int) $fresh->id ] );
$engine->expire( $mrepo->for_farm( $farm_id ), 'digest test' );
$lists = $digest->build( $since, Dates::now() );
$check( 'digest: after expiry the farm moves to REMOVE', in_array( $farm_name, $names( $lists['remove'] ), true ) && ! in_array( $farm_name, $names( $lists['add'] ), true ) );
$saved_digest = (array) $settings_svc->get( 'registry_digest_emails', [] ); $settings_svc->set( 'registry_digest_emails', [ 'registry-test@example.test' ] );
$saved_enabled = $settings_svc->get( 'registry_digest_enabled', true ); $settings_svc->set( 'registry_digest_enabled', true ); // the admin suite's settings form may have left it off
$saved_last   = get_option( SouthPoll\Membership\Memberships\RegistryDigest::OPTION_LAST, '' ); update_option( SouthPoll\Membership\Memberships\RegistryDigest::OPTION_LAST, $since, false );
$captured = null; $captured_obj = null;
// This suite's own before_send filter (priority 10) suppresses every send; capture the digest before it and hand the object back after it.
$grab = function ( $m ) use ( &$captured, &$captured_obj ) { if ( $m instanceof SouthPoll\Membership\Email\Message && 'admin.registry_digest' === $m->key() ) { $captured_obj = $m; $captured = [ 'to' => $m->recipients(), 'subject' => $m->subject(), 'att' => $m->attachments(), 'body' => $m->body() ]; } return $m; };
$give = function ( $m ) use ( &$captured_obj ) { return ( false === $m && $captured_obj ) ? $captured_obj : $m; };
add_filter( 'sp/email/before_send', $grab, 5 ); add_filter( 'sp/email/before_send', $give, 20 );
add_filter( 'pre_wp_mail', '__return_true' ); // Local has no mail transport
$r = $digest->run( true );
remove_filter( 'pre_wp_mail', '__return_true' ); remove_filter( 'sp/email/before_send', $grab, 5 ); remove_filter( 'sp/email/before_send', $give, 20 );
$check( 'digest run: sent to the configured address with a CSV attached and both lists in the body', $r['sent'] && $captured && [ 'registry-test@example.test' ] === $captured['to'] && 1 === count( $captured['att'] ) && str_contains( $captured['body'], 'REMOVE from the registry' ) && str_contains( $captured['body'], $farm_name ), json_encode( $r ) );
$check( 'digest run: subject carries the counts', str_contains( (string) ( $captured['subject'] ?? '' ), 'remove ' . $r['remove'] ), (string) ( $captured['subject'] ?? '' ) );
$check( 'R3.2 summary e-mail: weekly wording, new/returning split, per-person "View member" link into SouthPoll → Users, herd letters', str_contains( (string) ( $captured['subject'] ?? '' ), 'Registry weekly summary' ) && str_contains( (string) ( $captured['subject'] ?? '' ), 'new' ) && str_contains( $captured['body'], 'new members' ) && str_contains( $captured['body'], 'returning members' ) && str_contains( $captured['body'], 'View member' ) && str_contains( $captured['body'], 'page=southpoll-users&#038;user=' . $owner_id ) && str_contains( $captured['body'], 'Herd letters requested: ABC, BAC, CAB' ), substr( strip_tags( $captured['body'] ), 0, 300 ) );
$check( 'digest run: window advanced, next run scheduled on a configured day', get_option( SouthPoll\Membership\Memberships\RegistryDigest::OPTION_LAST ) === $r['until'] && wp_next_scheduled( SouthPoll\Membership\Core\Cron::DIGEST ) && in_array( strtolower( wp_date( 'D', (int) wp_next_scheduled( SouthPoll\Membership\Core\Cron::DIGEST ) ) ), $digest->days(), true ) );
$saved_days = $settings_svc->get( 'registry_digest_days' );
$settings_svc->set( 'registry_digest_days', 'mon,thu' );
$check( 'digest slot math: Tuesday 09:00 → Thursday 08:00 (mon,thu @ 08:00)', 'Thu 08:00' === $digest->next_slot( new DateTimeImmutable( 'next tuesday 09:00', $tz ) )->format( 'D H:i' ), $digest->next_slot( new DateTimeImmutable( 'next tuesday 09:00', $tz ) )->format( 'D H:i' ) );
$settings_svc->set( 'registry_digest_days', 'mon,tue,wed,thu,fri,sat,sun' );
$check( 'S9 digest slot math: daily → Tuesday 09:00 runs Wednesday 08:00, Tuesday 07:00 runs the same day', 'Wed 08:00' === $digest->next_slot( new DateTimeImmutable( 'next tuesday 09:00', $tz ) )->format( 'D H:i' ) && 'Tue 08:00' === $digest->next_slot( new DateTimeImmutable( 'next tuesday 07:00', $tz ) )->format( 'D H:i' ) );
$settings_svc->set( 'registry_digest_days', 'mon' );
$check( 'R3.1 weekly slot math: Monday only → Tuesday 09:00 runs next Monday 08:00, Monday 07:00 runs the same day', 'Mon 08:00' === $digest->next_slot( new DateTimeImmutable( 'next tuesday 09:00', $tz ) )->format( 'D H:i' ) && 5 === (int) $digest->next_slot( new DateTimeImmutable( 'next tuesday 09:00', $tz ) )->diff( new DateTimeImmutable( 'next tuesday 09:00', $tz ) )->days && 'Mon 08:00' === $digest->next_slot( new DateTimeImmutable( 'next monday 07:00', $tz ) )->format( 'D H:i' ) );
$settings_svc->set( 'registry_digest_days', $saved_days );
$check( 'R3.1 defaults: Monday 08:00, quiet weeks send nothing', 'mon' === \SouthPoll\Membership\Core\Settings::defaults()['registry_digest_days'] && false === \SouthPoll\Membership\Core\Settings::defaults()['registry_digest_send_empty'] && '08:00' === \SouthPoll\Membership\Core\Settings::defaults()['registry_digest_time'] );
$mig_days = $settings_svc->get( 'registry_digest_days' ); $settings_svc->set( 'registry_digest_days', 'mon,tue,wed,thu,fri,sat,sun' ); $settings_svc->set( 'registry_digest_send_empty', true );
$c->get( SouthPoll\Membership\Core\Migrator::class )->weekly_registry_digest();
$check( 'R3.1 data step 0.5.4 turns a stored daily schedule into Monday-only with "send empty" off', 'mon' === $settings_svc->get( 'registry_digest_days' ) && false === (bool) $settings_svc->get( 'registry_digest_send_empty' ) );
$stored_launch = (array) get_option( SouthPoll\Membership\Core\Settings::OPTION, [] );
$stored_launch['launch_popup_version'] = '2026-11';
$stored_launch['launch_popup_text']    = 'old launch copy';
$stored_launch['launch_notice_until']  = '2026-12-01';
update_option( SouthPoll\Membership\Core\Settings::OPTION, $stored_launch, true );
$settings_svc->flush();
$c->get( SouthPoll\Membership\Core\Migrator::class )->release_notes_round3();
$check( 'Release note data step 0.5.5 rewrites the popup/notice copy, bumps the popup version to 2026-12 and clears the notice end date', '2026-12' === $settings_svc->get( 'launch_popup_version' ) && str_contains( (string) $settings_svc->get( 'launch_popup_text' ), 'herd-letter' ) && str_contains( (string) $settings_svc->get( 'launch_notice_title' ), 'Thank you' ) && '' === (string) $settings_svc->get( 'launch_notice_until' ) );
$settings_svc->set( 'registry_digest_days', $mig_days ); $settings_svc->set( 'registry_digest_send_empty', false );
$settings_svc->set( 'registry_digest_emails', $saved_digest ); $settings_svc->set( 'registry_digest_enabled', (bool) $saved_enabled ); update_option( SouthPoll\Membership\Memberships\RegistryDigest::OPTION_LAST, $saved_last, false );
echo "\n== 10. R2.4 grace window: term ends → still visible 30 days, 'ended' e-mail once, expiry when the grace ends ==\n";
$settings_svc->set( 'membership_grace_days', 30 );
$engine->activate( $farm_id, $tier, [ 'source' => 'offline', 'actor' => 8, 'auto_renew' => false ] );
$m = $mrepo->for_farm( $farm_id );
$mrepo->update( (int) $m->id, [ 'ends_at' => Dates::add_days( $now, -1 ), 'reminders_sent' => [] ] ); $sent = []; $lapsed = 0; $ended_mail = null;
add_filter( 'sp/email/before_send', function ( $msg ) use ( &$ended_mail ) { if ( $msg instanceof SouthPoll\Membership\Email\Message && 'membership.expired' === $msg->key() ) { $ended_mail = $msg; } return $msg; }, 5 );
$s  = $run( $now );
$mm = $mrepo->for_farm( $farm_id );
$check( 'grace: day-0 "ended" e-mail + admin notice, status stays active, no lapsed action', 1 === $s['lapsed'] && 0 === $s['expired'] && 'active' === $mm->status && 0 === $lapsed && in_array( 'membership.expired(+0d)', $sent, true ) && in_array( 'admin.expired', $sent, true ), json_encode( $s ) . ' ' . implode( ',', $sent ) );
$check( 'grace: engine says active + in_grace, grace ends 30 days after the end date', $engine->is_active( $mm ) && $engine->in_grace( $mm ) && Dates::add_days( (string) $mm->ends_at, 30 ) === $engine->grace_ends_at( $mm ) && 'expired' !== $engine->effective_status( $mm ) );
$check( 'grace: e-mail says the page stays visible until the grace end', $ended_mail && str_contains( $ended_mail->body(), 'stay visible until' ) && str_contains( $ended_mail->body(), Dates::display( $engine->grace_ends_at( $mm ) ) ) && str_contains( $ended_mail->subject(), 'has ended' ), $ended_mail ? $ended_mail->subject() : 'no mail' );
$ctx_grace = $c->get( SouthPoll\Membership\Members\ContextProvider::class ); $ctx_grace->forget(); $cg = $ctx_grace->for_user( $owner_id );
$check( 'grace: member context active + in_grace, keeps farm pages and listing rights', 'active' === $cg->membership_status() && $cg->in_grace() && $cg->can( 'view_farm_pages' ) && $cg->can( 'publish_listing' ) && $engine->grace_ends_at( $mm ) === $cg->grace_ends_at() );
$dq = $c->get( SouthPoll\Membership\Farms\DirectoryQuery::class );
$in_dir = fn() => in_array( $farm_id, array_map( fn( $f ) => (int) $f->id, $dq->run( [ 'q' => $farm_name, 'per_page' => 'all' ] )['items'] ), true );
$check( 'grace: farm still in the directory query', $in_dir() );
$sent = []; $s = $run( $now );
$check( 'grace: second run sends nothing, still active', empty( $sent ) && 0 === $s['lapsed'] && 0 === $s['expired'] && 'active' === $mrepo->for_farm( $farm_id )->status, implode( ',', $sent ) );
$mrepo->update( (int) $mm->id, [ 'ends_at' => Dates::add_days( $now, -8 ) ] ); $sent = []; $run( $now );
$check( 'grace: +7 prompt goes out while still visible', [ 'membership.expired(+7d)' ] === $sent && 'active' === $mrepo->for_farm( $farm_id )->status && $in_dir(), implode( ',', $sent ) );
$ev_before = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sp_events WHERE event = 'membership.expired' AND object_id = %d", (int) $mm->id ) );
$mrepo->update( (int) $mm->id, [ 'ends_at' => Dates::add_days( $now, -31 ) ] ); $sent = []; $s = $run( $now );
$ev_after = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sp_events WHERE event = 'membership.expired' AND object_id = %d", (int) $mm->id ) );
$check( 'grace over: expired + lapsed action + digest event, only the +30 prompt (no second day-0 mail)', 1 === $s['expired'] && 'expired' === $mrepo->for_farm( $farm_id )->status && 1 === $lapsed && $ev_after === $ev_before + 1 && [ 'membership.expired(+30d)' ] === $sent && ! $in_dir(), json_encode( $s ) . ' ' . implode( ',', $sent ) );
$settings_svc->set( 'membership_grace_days', 30 ); $settings_svc->set( 'membership_grace_enabled', false ); // the master switch (Carson: off before the end of 2027)
$engine->activate( $farm_id, $tier, [ 'source' => 'offline', 'actor' => 8 ] );
$mrepo->update( (int) $mm->id, [ 'ends_at' => Dates::add_days( $now, -1 ), 'reminders_sent' => [] ] ); $sent = []; $s = $run( $now );
$check( 'grace switch off (days still 30): no grace — expiry on the end date, engine reports 0 days', 1 === $s['expired'] && 0 === $s['lapsed'] && 'expired' === $mrepo->for_farm( $farm_id )->status && 0 === $engine->grace_days() && ! $engine->in_grace( $mrepo->for_farm( $farm_id ) ), json_encode( $s ) );
$settings_svc->set( 'membership_grace_enabled', true ); $settings_svc->set( 'membership_grace_days', 0 );
$engine->activate( $farm_id, $tier, [ 'source' => 'offline', 'actor' => 8 ] );
$mrepo->update( (int) $mm->id, [ 'ends_at' => Dates::add_days( $now, -1 ), 'reminders_sent' => [] ] ); $sent = []; $s = $run( $now );
$check( 'grace 0: expiry on the end date as before (§6 semantics)', 1 === $s['expired'] && 0 === $s['lapsed'] && 'expired' === $mrepo->for_farm( $farm_id )->status && in_array( 'membership.expired(+0d)', $sent, true ), json_encode( $s ) );
$settings_svc->set( 'membership_grace_days', $saved_grace ); $settings_svc->set( 'membership_grace_enabled', $saved_grace_on );

$engine->activate( $farm_id, $tier, [ 'source' => 'offline', 'actor' => 8 ] ); // leave the farm active for the later suites

echo "\n== 11. Staging mail guard (0.3.5): nothing leaves a *.wpenginepowered.com host ==\n";
$mailer_g = $c->get( SouthPoll\Membership\Email\Mailer::class );
$check( 'guard is off on this host', ! SouthPoll\Membership\Email\Mailer::staging_blocked() );
$stage_host = static fn( $url ) => 'https://southpollgrstg.wpenginepowered.com' . ( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) ?: '/' );
add_filter( 'home_url', $stage_host, 99 );
$sent = [];
$ok_g = $mailer_g->send( ( new SouthPoll\Membership\Email\Messages\TestEmail() )->to( 'sp-staging-guard@example.test' )->with( [ 'sent_by' => 'suite', 'dashboard_url' => '/' ] ) );
$check( 'Mailer::send() is suppressed on the staging host before any filter runs', SouthPoll\Membership\Email\Mailer::staging_blocked() && false === $ok_g && [] === $sent );
$check( 'core wp_mail() is dropped too (pre_wp_mail)', false === wp_mail( 'sp-staging-guard@example.test', 'guard', 'x' ) );
remove_filter( 'home_url', $stage_host, 99 );
$check( 'guard releases when the host is normal again', ! SouthPoll\Membership\Email\Mailer::staging_blocked() );

echo "\n== 12. Data step 0.5.6: stale pending Stripe checkouts are voided, fresh ones kept ==\n";
$prepo_g  = $c->get( SouthPoll\Membership\Payments\PaymentRepository::class );
$row_g    = [ 'membership_id' => (int) $mrepo->for_farm( $farm_id )->id, 'farm_id' => $farm_id, 'user_id' => $owner_id, 'tier_id' => (int) $tier->id, 'amount_cents' => 10000, 'currency' => 'USD', 'method' => 'stripe', 'status' => 'pending', 'recurring' => 0 ];
$stale_g  = $prepo_g->create( $row_g );
$fresh_g  = $prepo_g->create( $row_g );
$wpdb->update( $wpdb->prefix . 'sp_payments', [ 'created_at' => Dates::add_days( $now, -2 ) ], [ 'id' => (int) $stale_g->id ] );
$n_g = $c->get( SouthPoll\Membership\Core\Migrator::class )->void_stale_checkouts();
$check( 'two-day-old pending row voided with a 0.5.6 note; today\'s pending row untouched', $n_g >= 1 && 'void' === $prepo_g->find( (int) $stale_g->id )->status && str_contains( (string) $prepo_g->find( (int) $stale_g->id )->notes, '0.5.6' ) && 'pending' === $prepo_g->find( (int) $fresh_g->id )->status, "n=$n_g" );
$wpdb->delete( $wpdb->prefix . 'sp_payments', [ 'id' => (int) $stale_g->id ] );
$wpdb->delete( $wpdb->prefix . 'sp_payments', [ 'id' => (int) $fresh_g->id ] );

$restore_others();
$unpark();
$settings_svc->set( 'email_window_start', $saved_window );
echo "\n== Summary: $pass passed, $fail failed ==\n";
exit( $fail ? 1 : 0 );
