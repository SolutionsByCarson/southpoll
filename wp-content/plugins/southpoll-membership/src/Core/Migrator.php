<?php
/**
 * Versioned, idempotent schema + data migrations.
 *
 * Runs dbDelta for every table on each version change (dbDelta only applies differences), then
 * any data steps whose version is newer than the stored one.
 *
 * @package SouthPoll\Membership
 */

declare( strict_types=1 );

namespace SouthPoll\Membership\Core;

use SouthPoll\Membership\Routing\Redirects;
use SouthPoll\Membership\Support\Dates;

final class Migrator {

	public const OPTION_VERSION = 'sp_db_version';
	public const OPTION_ERROR   = 'sp_db_error';

	public function __construct( private Logger $logger, private Seeder $seeder ) {}

	public function current_version(): string {
		return (string) get_option( self::OPTION_VERSION, '0' );
	}

	public function needs_migration(): bool {
		return version_compare( $this->current_version(), SP_DB_VERSION, '<' ) || ! empty( Schema::missing_tables() );
	}

	/**
	 * Called on every request (cheap option read); migrates only when needed.
	 */
	public function maybe_migrate(): void {
		if ( $this->current_version() === SP_DB_VERSION ) {
			return;
		}
		$this->migrate();
	}

	/**
	 * Apply schema and data migrations. Safe to call repeatedly.
	 */
	public function migrate(): void {
		global $wpdb;

		if ( 'yes' === get_transient( 'sp_migrating' ) ) {
			return;
		}
		set_transient( 'sp_migrating', 'yes', 5 * MINUTE_IN_SECONDS );

		try {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';

			$wpdb->hide_errors();
			foreach ( Schema::tables() as $short => $sql ) {
				dbDelta( $sql );
			}
			$wpdb->show_errors();

			$missing = Schema::missing_tables();
			if ( ! empty( $missing ) ) {
				$message = 'Schema migration failed; missing tables: ' . implode( ', ', $missing ) . ( $wpdb->last_error ? ' — ' . $wpdb->last_error : '' );
				$this->logger->error( $message );
				update_option( self::OPTION_ERROR, $message, false );
				return;
			}

			$from = $this->current_version();
			foreach ( $this->data_steps() as $version => $callback ) {
				if ( version_compare( $from, $version, '<' ) ) {
					$callback();
					$this->logger->info( "Data migration step {$version} applied." );
				}
			}

			update_option( self::OPTION_VERSION, SP_DB_VERSION, true );
			delete_option( self::OPTION_ERROR );
			Plugin::request_rewrite_flush(); // new versions usually ship new routes
			$this->logger->info( "Migrated database from {$from} to " . SP_DB_VERSION . '.' );
		} finally {
			delete_transient( 'sp_migrating' );
		}
	}

	/**
	 * Data migrations keyed by the version that introduced them. Each must be idempotent.
	 *
	 * @return array<string, callable>
	 */
	private function data_steps(): array {
		return [
			'0.1.0' => function (): void {
				$this->seeder->seed_settings();
				$this->seeder->seed_default_tier();
				$this->seeder->seed_farm_meta_fields();
				$this->seeder->import_legacy_integrations();
			},
			'0.3.0' => function (): void {
				$this->seeder->seed_settings();
				$this->seeder->seed_offerings();
				$this->seeder->backfill_farm_regions();
			},
			'0.4.0' => function (): void {
				$this->seeder->seed_settings();
				$this->seeder->seed_listing_categories();
			},
			'0.5.1' => function (): void {
				$this->repair_phantom_renewals();
			},
			'0.5.2' => function (): void {
				$this->repair_chained_phantoms();
				$this->requeue_dead_mail();
			},
			'0.5.3' => function (): void {
				$this->enable_grace_window();
			},
			'0.5.4' => function (): void {
				$this->weekly_registry_digest();
			},
			'0.5.5' => function (): void {
				$this->release_notes_round3();
			},
			'0.5.6' => function (): void {
				$this->void_stale_checkouts();
				$this->reslug_url_farms();
			},
		];
	}

	/**
	 * 0.5.6 (R3.7 follow-up, 2026-12-28): Stripe checkouts that were started but never finished before 0.3.4 shipped still sit as
	 * "pending" in members' payment history (feedback 23). Stripe expires a Checkout Session after 24 hours, so anything pending
	 * longer than a day is dead: mark it void so members read "Not completed". A late payment is still recorded — claim() accepts
	 * void rows.
	 */
	public function void_stale_checkouts(): int {
		global $wpdb;
		$table  = Schema::table( 'sp_payments' );
		$now    = Dates::now();
		$cutoff = Dates::add_days( $now, -1 );
		$note   = "\n[" . $now . '] Checkout never completed (voided by data step 0.5.6)';
		$n      = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'void', notes = TRIM(CONCAT(COALESCE(notes, ''), %s)), updated_at = %s WHERE method = 'stripe' AND status = 'pending' AND created_at < %s", $note, $now, $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$this->logger->info( "Voided {$n} stale pending Stripe checkout rows (0.5.6)." );
		return $n;
	}

	/**
	 * 0.5.6 (R2.7): the migration built 21 farm slugs from the farm's website URL (/farms/https-www-3jfarmsok-com/). Re-slug those
	 * farms from their name and remember the old slug in the farm-slug redirect map, so the old address answers with a 301
	 * (Routing\Redirects::resolve_farm_slug). Idempotent: a second run finds no URL-shaped slugs.
	 */
	public function reslug_url_farms(): int {
		global $wpdb;
		$table = Schema::table( 'sp_farms' );
		$rows  = $wpdb->get_results( "SELECT id, name, slug FROM {$table} WHERE slug LIKE 'http-%' OR slug LIKE 'https-%' OR slug LIKE 'www-%' ORDER BY id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$map   = (array) get_option( Redirects::OPTION_FARM_SLUGS, [] );
		$n     = 0;
		foreach ( $rows as $row ) {
			$base = substr( sanitize_title( (string) $row->name ) ?: 'farm', 0, 180 );
			$try  = $base;
			$i    = 2;
			while ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE slug = %s AND id <> %d", $try, (int) $row->id ) ) > 0 ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$try = $base . '-' . $i++;
			}
			if ( $try === (string) $row->slug ) {
				continue;
			}
			$wpdb->update( $table, [ 'slug' => $try ], [ 'id' => (int) $row->id ] );
			$map[ (string) $row->slug ] = $try;
			$n++;
		}
		if ( $n > 0 ) {
			update_option( Redirects::OPTION_FARM_SLUGS, $map, false );
		}
		$this->logger->info( "Re-slugged {$n} URL-shaped farm slugs (0.5.6)." );
		return $n;
	}

	/**
	 * Round 3 release note (Carson, 2026-12-14): the login notice and the dashboard popup thank members for their feedback, list
	 * the user-facing changes and ask them to keep reporting. Production stores the launch copy, so the defaults alone would not
	 * show: write the current default copy once and bump the popup version so every account sees the popup again (the dismissal
	 * is user meta keyed by version). The enabled switches and the feedback button are left as the office set them.
	 */
	public function release_notes_round3(): int {
		$defaults = Settings::defaults();
		$stored   = (array) get_option( Settings::OPTION, [] );
		foreach ( [ 'launch_notice_title', 'launch_notice_text', 'launch_popup_title', 'launch_popup_text', 'launch_popup_version' ] as $key ) {
			$stored[ $key ] = $defaults[ $key ];
		}
		$stored['launch_notice_until'] = '';
		update_option( Settings::OPTION, $stored, true );
		sp_membership()->get( Settings::class )->flush();
		$this->logger->info( 'Release-note copy written to the login notice and dashboard popup; popup version ' . $defaults['launch_popup_version'] . ' (0.5.5).' );
		return 1;
	}

	/**
	 * Round 3 / R3.1 (Carson, 2026-12-12): the registry summary goes out weekly on Monday and only when something changed.
	 * Production stores the S9 daily value, so the new default alone would not apply: set both values once and drop the
	 * scheduled single event so the next slot is recomputed (Cron::schedule → sp/cron/schedule on the next request).
	 */
	public function weekly_registry_digest(): int {
		$stored = (array) get_option( Settings::OPTION, [] );
		$before = (string) ( $stored['registry_digest_days'] ?? '' );
		$stored['registry_digest_days']       = 'mon';
		$stored['registry_digest_send_empty'] = false;
		update_option( Settings::OPTION, $stored, true );
		sp_membership()->get( Settings::class )->flush();
		wp_clear_scheduled_hook( Cron::DIGEST );
		$this->logger->info( 'Registry summary set to weekly (Monday 08:00, nothing on quiet weeks); days were "' . $before . '" (0.5.4).' );
		return 1;
	}

	/**
	 * R2.4 (decision 2026-12-03): memberships stay visible 30 days past their end date. The setting existed as "reserved"
	 * with 0 stored on production, so the new default alone would not take effect; set it once, keep any non-zero value.
	 */
	public function enable_grace_window(): int {
		$stored = (array) get_option( Settings::OPTION, [] );
		if ( (int) ( $stored['membership_grace_days'] ?? 0 ) > 0 && array_key_exists( 'membership_grace_enabled', $stored ) ) {
			return 0;
		}
		if ( (int) ( $stored['membership_grace_days'] ?? 0 ) <= 0 ) {
			$stored['membership_grace_days'] = 30;
		}
		if ( ! array_key_exists( 'membership_grace_enabled', $stored ) ) {
			$stored['membership_grace_enabled'] = true; // the switch Carson turns off before the end of 2027
		}
		update_option( Settings::OPTION, $stored, true );
		$this->logger->info( 'Grace window enabled: membership_grace_enabled = on, membership_grace_days = ' . (int) $stored['membership_grace_days'] . ' (0.5.3).' );
		return 1;
	}

	/**
	 * Feedback round 2 (F2.3 / R2.3): when Stripe delivered the phantom invoice.paid BEFORE checkout.session.completed,
	 * the real payment extended the term from the phantom's end, so 0.5.1 could not restore `ends_at` (it no longer
	 * matched the phantom's term_end). Pattern: a voided phantom P and a succeeded payment Q on the same membership with
	 * Q.term_start = P.term_end while ends_at > P.term_end. Fix: move ends_at and Q's term back by P's length.
	 * Idempotent: afterwards Q.term_start = P.term_start, so the pattern no longer matches.
	 *
	 * @return int memberships corrected
	 */
	public function repair_chained_phantoms(): int {
		global $wpdb;
		$payments    = Schema::table( 'sp_payments' );
		$memberships = Schema::table( 'sp_memberships' );
		$fixed       = 0;
		foreach ( $wpdb->get_results( "SELECT * FROM {$payments} WHERE status = 'void' AND recurring = 1 AND method = 'stripe' AND term_start IS NOT NULL AND term_end IS NOT NULL ORDER BY id" ) as $p ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$m = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$memberships} WHERE id = %d", (int) $p->membership_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $m || (string) $m->ends_at <= (string) $p->term_end ) {
				continue;
			}
			$q = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$payments} WHERE membership_id = %d AND status = 'succeeded' AND term_start = %s AND id <> %d ORDER BY id LIMIT 1", (int) $m->id, (string) $p->term_end, (int) $p->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $q ) {
				continue;
			}
			$days = (int) round( ( strtotime( $p->term_end . ' UTC' ) - strtotime( $p->term_start . ' UTC' ) ) / DAY_IN_SECONDS );
			if ( $days < 1 ) {
				continue;
			}
			$now      = Dates::now();
			$new_end  = Dates::add_days( (string) $m->ends_at, -$days );
			$q_start  = (string) $p->term_start;
			$q_end    = Dates::add_days( (string) $q->term_end, -$days );
			$wpdb->update( $payments, [ 'term_start' => $q_start, 'term_end' => $q_end, 'notes' => trim( (string) $q->notes . "\n[{$now}] Term corrected to {$q_start} – {$q_end}: the voided phantom renewal #{$p->id} had been applied first" ), 'updated_at' => $now ], [ 'id' => (int) $q->id ] );
			$wpdb->update( $memberships, [ 'ends_at' => $new_end, 'status' => Dates::is_past( $new_end, $now ) ? 'expired' : 'active', 'notes' => trim( (string) $m->notes . "\n[{$now}] Phantom renewal #{$p->id} (applied before the real payment #{$q->id}) undone: end date moved from {$m->ends_at} to {$new_end}" ), 'updated_at' => $now ], [ 'id' => (int) $m->id ] );
			$this->logger->info( "Chained phantom renewal undone: membership #{$m->id} (farm #{$m->farm_id}) ends {$new_end}, payment #{$q->id} term {$q_start} – {$q_end}" );
			$fixed++;
		}
		return $fixed;
	}

	/**
	 * Feedback round 2 (F2.2): the SendGrid credit outage of 2026-12-02 let 650 queued reminders burn all three attempts.
	 * Give every dead row that died on "mailer returned false" a fresh set of attempts, starting one day after the files
	 * land (time for the mail plan to be fixed; Status → "Retry queued e-mails now" sends sooner).
	 *
	 * @return int rows re-queued
	 */
	public function requeue_dead_mail(): int {
		global $wpdb;
		$table = Schema::table( 'sp_notification_queue' );
		$n     = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET attempts = 0, send_after = %s WHERE sent_at IS NULL AND attempts >= %d AND error LIKE %s", Dates::add_days( Dates::now(), 1 ), 3, 'mailer returned false%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $n ) {
			$this->logger->info( "Re-queued {$n} dead e-mails (send from " . Dates::add_days( Dates::now(), 1 ) . ')' );
		}
		return $n;
	}

	/**
	 * Feedback round 1 (F1.1 / R1.2): before 0.3.1 the invoice.paid event of a one-time Checkout Session ran the
	 * recurring-renewal path, which added a second "automatic renewal" payment row, extended the term a second year and
	 * switched auto-renew on without a Stripe subscription. Such rows are recognisable: method stripe, recurring, no
	 * subscription id, the "Automatic renewal (invoice …)" note. Each one is voided, the membership's end date goes back
	 * to the row's term_start (the end date before the phantom extension) when it still equals the row's term_end, and
	 * auto-renew is cleared when the membership has no subscription. Idempotent (voided rows are skipped).
	 *
	 * @return int rows repaired
	 */
	public function repair_phantom_renewals(): int {
		global $wpdb;
		$payments    = Schema::table( 'sp_payments' );
		$memberships = Schema::table( 'sp_memberships' );
		$rows        = $wpdb->get_results( "SELECT * FROM {$payments} WHERE method = 'stripe' AND recurring = 1 AND status = 'succeeded' AND (stripe_subscription_id IS NULL OR stripe_subscription_id = '') AND notes LIKE '%Automatic renewal (invoice%' ORDER BY id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$fixed       = 0;
		foreach ( $rows as $p ) {
			$now  = Dates::now();
			$m    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$memberships} WHERE id = %d", (int) $p->membership_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$note = "[{$now}] Voided: not a payment — Stripe's invoice.paid for the one-time checkout was recorded as an automatic renewal (fixed in 0.3.1)";
			$wpdb->update( $payments, [ 'status' => 'void', 'notes' => trim( (string) $p->notes . "\n" . $note ), 'updated_at' => $now ], [ 'id' => (int) $p->id ] );
			if ( $m ) {
				$data = [];
				$what = [];
				if ( '' !== (string) $p->term_start && (string) $m->ends_at === (string) $p->term_end ) {
					$data['ends_at'] = (string) $p->term_start;
					$data['status']  = Dates::is_past( (string) $p->term_start, $now ) ? 'expired' : 'active';
					$what[]          = "end date restored from {$m->ends_at} to {$data['ends_at']}";
				}
				if ( (int) $m->auto_renew === 1 && '' === (string) $m->stripe_subscription_id ) {
					$data['auto_renew'] = 0;
					$what[]             = 'auto-renew cleared (no Stripe subscription)';
				}
				if ( ! empty( $data ) ) {
					$data['notes']      = trim( (string) $m->notes . "\n[{$now}] Phantom renewal from payment #{$p->id} undone: " . implode( '; ', $what ) );
					$data['updated_at'] = $now;
					$wpdb->update( $memberships, $data, [ 'id' => (int) $m->id ] );
				}
			}
			$this->logger->info( "Phantom renewal voided: payment #{$p->id} (membership #{$p->membership_id}, farm #{$p->farm_id})" );
			$fixed++;
		}
		return $fixed;
	}
}
