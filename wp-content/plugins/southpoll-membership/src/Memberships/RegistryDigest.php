<?php
/**
 * Registry summary (T6.8, weekly since round 3 / R3.1): on the configured days/time (default Monday 08:00 site time)
 * e-mail the office one summary of the memberships that became active since the previous run ("ADD to the cattle
 * registry", split into new and returning members), the ones that expired or were cancelled ("REMOVE") and the renewals
 * that need no action — one row per person with name, e-mail, phone, farm, herd letters and a link to their record in
 * SouthPoll → Users (readable with the registry role, R3.3) — plus the same list as a CSV attachment.
 *
 * Source of truth: sp_events rows written by MembershipEvents, so Stripe renewals, offline claims and staff actions all count.
 * The window always runs from the previous *successful* send (option sp_registry_digest_last) to now, so a missed cron run
 * catches up instead of skipping changes; a run with nothing to report advances the window without sending (unless
 * `registry_digest_send_empty` is on). Each run (re)schedules the next single `sp_registry_digest` event.
 *
 * @package SouthPoll\Membership
 */

declare( strict_types=1 );

namespace SouthPoll\Membership\Memberships;

use SouthPoll\Membership\Core\Cron;
use SouthPoll\Membership\Core\Logger;
use SouthPoll\Membership\Core\Service;
use SouthPoll\Membership\Core\Settings;
use SouthPoll\Membership\Email\Mailer;
use SouthPoll\Membership\Email\Messages\RegistryDigestEmail;
use SouthPoll\Membership\Farms\FarmRepository;
use SouthPoll\Membership\Members\MemberRepository;
use SouthPoll\Membership\Support\Dates;

final class RegistryDigest implements Service {

	public const OPTION_LAST = 'sp_registry_digest_last';   // UTC MySQL datetime of the last successful send
	public const OPTION_INFO = 'sp_registry_digest_info';   // summary of the last run for the Status page
	private const FIRST_WINDOW_DAYS = 7;                     // first ever run looks back a week

	public function __construct(
		private Settings $settings,
		private MembershipEvents $events,
		private MembershipRepository $memberships,
		private FarmRepository $farms,
		private TierRepository $tiers,
		private MemberRepository $members,
		private StatusEngine $engine,
		private Mailer $mailer,
		private Logger $logger
	) {}

	public function register(): void {
		add_action( 'sp/cron/digest', [ $this, 'run' ] );
		add_action( 'sp/cron/schedule', [ $this, 'schedule' ] );
		add_action( 'sp/settings/updated', [ $this, 'reschedule' ] );
	}

	/* ------------------------------------------------------------ schedule */

	/** Make sure the next single event exists (and matches the settings). */
	public function schedule(): void {
		if ( ! (bool) $this->settings->get( 'registry_digest_enabled', true ) ) {
			wp_clear_scheduled_hook( Cron::DIGEST );
			return;
		}
		$next = $this->next_slot();
		$have = wp_next_scheduled( Cron::DIGEST );
		if ( $have && abs( $have - $next->getTimestamp() ) < MINUTE_IN_SECONDS ) {
			return;
		}
		wp_clear_scheduled_hook( Cron::DIGEST );
		wp_schedule_single_event( $next->getTimestamp(), Cron::DIGEST );
	}

	public function reschedule(): void {
		wp_clear_scheduled_hook( Cron::DIGEST );
		$this->schedule();
	}

	/** Next configured day/time strictly after $from (site time). */
	public function next_slot( ?\DateTimeImmutable $from = null ): \DateTimeImmutable {
		$tz   = wp_timezone();
		$from = $from ? $from->setTimezone( $tz ) : new \DateTimeImmutable( 'now', $tz );
		$days = $this->days();
		$time = \SouthPoll\Membership\Email\Notifier::parse_time( (string) $this->settings->get( 'registry_digest_time', '08:00' ) ) ?: [ 8, 0 ];
		for ( $i = 0; $i <= 7; $i++ ) {
			$day = $from->modify( "+$i day" )->setTime( $time[0], $time[1] );
			if ( in_array( strtolower( $day->format( 'D' ) ), $days, true ) && $day > $from ) {
				return $day;
			}
		}
		return $from->modify( '+1 day' )->setTime( $time[0], $time[1] );
	}

	/** @return string[] lower-case 3-letter day names (default: Monday only, R3.1) */
	public function days(): array {
		$list = array_values( array_filter( array_map( static fn( $d ) => strtolower( substr( trim( $d ), 0, 3 ) ), explode( ',', (string) $this->settings->get( 'registry_digest_days', 'mon' ) ) ) ) );
		return $list ?: [ 'mon' ];
	}

	/* ------------------------------------------------------------ run */

	/**
	 * Build and send the summary for (last send, now]. Returns what happened; always reschedules.
	 *
	 * @param bool $force send even when disabled / nothing to report (Status page "Send now").
	 * @return array{sent:bool, add:int, add_new:int, add_returning:int, remove:int, renewed:int, since:string, until:string, reason:string}
	 */
	public function run( bool $force = false ): array {
		$until  = Dates::now();
		$since  = (string) get_option( self::OPTION_LAST, '' ) ?: Dates::add_days( $until, -self::FIRST_WINDOW_DAYS );
		$result = [ 'sent' => false, 'add' => 0, 'add_new' => 0, 'add_returning' => 0, 'remove' => 0, 'renewed' => 0, 'since' => $since, 'until' => $until, 'reason' => '' ];
		try {
			if ( ! $force && ! (bool) $this->settings->get( 'registry_digest_enabled', true ) ) {
				$result['reason'] = 'disabled';
				return $result;
			}
			$to = (array) $this->settings->get( 'registry_digest_emails', [] );
			if ( empty( $to ) ) {
				$to = (array) $this->settings->get( 'admin_notification_emails', [] );
			}
			if ( empty( $to ) ) {
				$result['reason'] = 'no recipients';
				$this->logger->warning( 'Registry summary skipped: no recipient address (Settings → Cattle registry weekly summary).' );
				return $result;
			}
			$lists                   = $this->build( $since, $until );
			$result['add_new']       = count( $lists['add_new'] );
			$result['add_returning'] = count( $lists['add_returning'] );
			$result['add']           = $result['add_new'] + $result['add_returning'];
			$result['remove']        = count( $lists['remove'] );
			$result['renewed']       = count( $lists['renewed'] );
			if ( ! $force && ! $result['add'] && ! $result['remove'] && ! (bool) $this->settings->get( 'registry_digest_send_empty', false ) ) {
				$result['reason'] = 'nothing to report';
				update_option( self::OPTION_LAST, $until, false ); // the window still advances
				return $result;
			}
			$csv = $this->csv( $lists );
			$tz  = wp_timezone();
			$fmt = static fn( string $utc ) => Dates::utc( $utc )->setTimezone( $tz )->format( 'D j M Y, g:i a' );
			$msg = ( new RegistryDigestEmail() )->to( $to )->with( [
				'period_start'  => $fmt( $since ),
				'period_end'    => $fmt( $until ),
				'period_label'  => Dates::utc( $until )->setTimezone( $tz )->format( 'D j M' ),
				'add'           => $lists['add'],
				'add_new'       => $lists['add_new'],
				'add_returning' => $lists['add_returning'],
				'remove'        => $lists['remove'],
				'renewed'       => $lists['renewed'],
				'csv_path'      => $csv,
				'admin_url'     => admin_url( 'admin.php?page=southpoll-memberships' ),
				'users_url'     => admin_url( 'admin.php?page=southpoll-users' ),
				'settings_url'  => admin_url( 'admin.php?page=southpoll-settings' ),
			] );
			$sent = $this->mailer->send( $msg );
			if ( $csv && file_exists( $csv ) ) {
				wp_delete_file( $csv );
			}
			$result['sent'] = $sent;
			if ( $sent ) {
				update_option( self::OPTION_LAST, $until, false );
			} else {
				$result['reason'] = 'send failed';
			}
			$this->logger->info( sprintf( 'Registry summary %s: add %d (%d new, %d returning), remove %d, renewed %d (%s → %s)', $sent ? 'sent' : 'FAILED', $result['add'], $result['add_new'], $result['add_returning'], $result['remove'], $result['renewed'], $since, $until ) );
		} finally {
			update_option( self::OPTION_INFO, $result + [ 'at' => Dates::now() ], false );
			$this->reschedule();
		}
		return $result;
	}

	/**
	 * The four lists for the window (last relevant event per membership wins, so a lapse followed by a renewal nets out
	 * to "add"). `add` is `add_new` + `add_returning` in one sorted list, for the CSV and older callers.
	 *
	 * @return array{add:array<int, array<string, string>>, add_new:array<int, array<string, string>>, add_returning:array<int, array<string, string>>, remove:array<int, array<string, string>>, renewed:array<int, array<string, string>>}
	 */
	public function build( string $since, string $until ): array {
		$rows  = $this->events->between( $since, $until, [ 'membership.activated', 'membership.expired', 'membership.cancelled' ] );
		$state = [];
		foreach ( $rows as $r ) {
			$state[ (int) $r->object_id ] = $r;
		}
		$lists = [ 'add' => [], 'add_new' => [], 'add_returning' => [], 'remove' => [], 'renewed' => [] ];
		foreach ( $state as $mid => $ev ) {
			$m = $this->memberships->find( $mid );
			if ( ! $m ) {
				continue;
			}
			$row = $this->row( $m, $ev );
			if ( 'membership.activated' === $ev->event ) {
				if ( ! empty( $ev->meta['extend'] ) ) {
					$lists['renewed'][] = $row;
					continue;
				}
				[ $type, $reason ]  = $this->classify( $m, $ev );
				$row['member_type'] = $type;
				$row['reason']      = $reason;
				$lists[ 'new' === $type ? 'add_new' : 'add_returning' ][] = $row;
				$lists['add'][] = $row;
			} else {
				$row['note']       = 'membership.cancelled' === $ev->event ? __( 'Cancelled', 'southpoll-membership' ) . ( ! empty( $ev->meta['reason'] ) ? ': ' . $ev->meta['reason'] : '' ) : __( 'Expired', 'southpoll-membership' );
				$lists['remove'][] = $row;
			}
		}
		foreach ( $lists as &$l ) {
			usort( $l, static fn( $a, $b ) => strcasecmp( $a['farm'], $b['farm'] ) );
		}
		return $lists;
	}

	/**
	 * New member or returning one? (R3.2) The site's own history decides; the e-mail shows the reason so the office can overrule.
	 *
	 * @return array{0:string, 1:string} [ 'new'|'returning', reason ]
	 */
	public function classify( object $m, object $ev ): array {
		$was = (string) ( $ev->meta['was'] ?? '' );
		if ( in_array( $was, [ 'expired', 'cancelled' ], true ) ) {
			return [ 'returning', sprintf( /* translators: %s: previous status */ __( 'reactivated after being %s', 'southpoll-membership' ), $was ) ];
		}
		$farm = $this->farms->find( (int) $m->farm_id );
		if ( $farm && ! empty( $farm->legacy_store_id ) ) {
			return [ 'returning', __( 'farm migrated from the old site', 'southpoll-membership' ) ];
		}
		if ( $this->earlier_history( $m, $ev ) ) {
			return [ 'returning', __( 'had an earlier membership term', 'southpoll-membership' ) ];
		}
		if ( $farm && '' !== trim( (string) ( $farm->breeder_number ?? '' ) ) ) {
			return [ 'returning', __( 'already has a breeder number', 'southpoll-membership' ) ];
		}
		return [ 'new', __( 'first membership for this farm', 'southpoll-membership' ) ];
	}

	/** An earlier activation / expiry event for the same membership, or a succeeded payment that ended before this term started. */
	private function earlier_history( object $m, object $ev ): bool {
		global $wpdb;
		$events = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sp_events WHERE object_type = 'membership' AND object_id = %d AND event IN ('membership.activated','membership.expired','membership.cancelled') AND id < %d", (int) $m->id, (int) $ev->id ) );
		if ( $events > 0 ) {
			return true;
		}
		$starts = (string) ( $m->starts_at ?? '' );
		if ( '' === $starts ) {
			return false;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}sp_payments WHERE farm_id = %d AND status = 'succeeded' AND term_end IS NOT NULL AND term_end < %s", (int) $m->farm_id, $starts ) ) > 0;
	}

	/** @return array<string, string> one person / farm per row */
	private function row( object $m, object $ev ): array {
		$farm    = $this->farms->find( (int) $m->farm_id );
		$owner   = $farm ? get_userdata( (int) $farm->owner_user_id ) : null;
		$profile = $owner ? $this->members->find_by_user( (int) $owner->ID ) : null;
		$tier    = $m->tier_id ? $this->tiers->find( (int) $m->tier_id ) : null;
		$method  = $this->last_method( (int) $m->farm_id );
		$status  = $this->engine->effective_status( $m );
		return [
			'farm'           => $farm ? (string) $farm->name : sprintf( 'farm #%d', (int) $m->farm_id ),
			'farm_id'        => (string) (int) $m->farm_id,
			'owner'          => $owner ? ( trim( $owner->first_name . ' ' . $owner->last_name ) ?: $owner->display_name ) : ( $farm ? (string) $farm->owner_name : '' ),
			'user_id'        => $owner ? (string) (int) $owner->ID : '',
			'breeder_number' => $farm ? (string) ( $farm->breeder_number ?? '' ) : '',
			'herd_letters'   => $farm ? (string) ( $farm->herd_letters ?? '' ) : '',
			'email'          => $owner ? (string) $owner->user_email : ( $farm ? (string) $farm->email : '' ),
			'phone'          => ( $profile && '' !== (string) $profile->phone ) ? (string) $profile->phone : ( $farm ? (string) ( $farm->phone ?? '' ) : '' ),
			'state'          => $farm ? (string) ( $farm->state ?? '' ) : '',
			'starts'         => Dates::display( $m->starts_at ?? null ),
			'ends'           => Dates::display( $m->ends_at ?? null ),
			'tier'           => $tier ? (string) $tier->name : '',
			'method'         => $method,
			'status'         => $status,
			'status_label'   => self::status_label( $status ),
			'event_at'       => Dates::display_datetime( (string) $ev->created_at ),
			'note'           => '',
			'member_type'    => '',
			'reason'         => '',
			// Opens the person's record (profile, membership status, payments) in SouthPoll → Users; readable with the registry role (R3.3).
			'admin_url'      => $owner ? admin_url( 'admin.php?page=southpoll-users&user=' . (int) $owner->ID ) : ( $farm ? admin_url( 'admin.php?page=southpoll-farms&farm=' . (int) $farm->id ) : '' ),
		];
	}

	public static function status_label( string $status ): string {
		return match ( $status ) {
			'active'    => __( 'Active', 'southpoll-membership' ),
			'expiring'  => __( 'Active — expiring soon', 'southpoll-membership' ),
			'pending'   => __( 'Payment pending', 'southpoll-membership' ),
			'expired'   => __( 'Expired', 'southpoll-membership' ),
			'cancelled' => __( 'Cancelled', 'southpoll-membership' ),
			'none'      => __( 'No membership', 'southpoll-membership' ),
			default     => ucfirst( $status ),
		};
	}

	private function last_method( int $farm_id ): string {
		global $wpdb;
		$m = (string) $wpdb->get_var( $wpdb->prepare( "SELECT method FROM {$wpdb->prefix}sp_payments WHERE farm_id = %d AND status = 'succeeded' ORDER BY paid_at DESC, id DESC LIMIT 1", $farm_id ) );
		return match ( $m ) {
			'stripe' => __( 'card', 'southpoll-membership' ),
			'check'  => __( 'check', 'southpoll-membership' ),
			'cash'   => __( 'cash', 'southpoll-membership' ),
			'comp'   => __( 'comp', 'southpoll-membership' ),
			''       => '',
			default  => $m,
		};
	}

	/** Write the lists to a temp CSV; returns the path ('' on failure). */
	private function csv( array $lists ): string {
		$path = wp_tempnam( 'registry-summary.csv' );
		if ( ! $path ) {
			return '';
		}
		$fh = fopen( $path, 'w' );
		if ( ! $fh ) {
			return '';
		}
		fwrite( $fh, "\xEF\xBB\xBF" );
		fputcsv( $fh, [ 'action', 'member_type', 'owner', 'email', 'phone', 'farm', 'breeder_number', 'herd_letters', 'state', 'membership_status', 'term_starts', 'term_ends', 'plan', 'paid_via', 'changed_at', 'note', 'reason', 'admin_link' ] );
		foreach ( [ 'add_new' => 'ADD', 'add_returning' => 'ADD', 'remove' => 'REMOVE', 'renewed' => 'RENEWED' ] as $k => $label ) {
			foreach ( $lists[ $k ] as $r ) {
				fputcsv( $fh, [ $label, $r['member_type'], $r['owner'], $r['email'], $r['phone'], $r['farm'], $r['breeder_number'], $r['herd_letters'], $r['state'], $r['status_label'], $r['starts'], $r['ends'], $r['tier'], $r['method'], $r['event_at'], $r['note'], $r['reason'], $r['admin_url'] ] );
			}
		}
		fclose( $fh );
		$named = dirname( $path ) . '/registry-summary-' . gmdate( 'Ymd-Hi' ) . '.csv';
		return @rename( $path, $named ) ? $named : $path;
	}

	/** @return array<string, mixed> last run summary + next run for the Status page */
	public static function status(): array {
		return [
			'last'      => (string) get_option( self::OPTION_LAST, '' ),
			'last_info' => (array) get_option( self::OPTION_INFO, [] ),
			'next'      => wp_next_scheduled( Cron::DIGEST ),
		];
	}
}
