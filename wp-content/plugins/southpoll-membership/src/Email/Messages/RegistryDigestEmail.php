<?php
/**
 * Registry weekly summary (round 3, R3.2): who to add to / remove from the cattle registry since the previous run,
 * one row per person with a link to their record in SouthPoll → Users. Sent to the office.
 *
 * Data: period_start, period_end, period_label (display strings), add_new, add_returning, remove, renewed (rows),
 *       add (new + returning), csv_path (attachment), admin_url (SouthPoll → Memberships), users_url, settings_url.
 *       Row keys: owner, email, phone, farm, breeder_number, herd_letters, state, starts, ends, tier, method,
 *       status_label, note, member_type, reason, admin_url.
 *
 * @package SouthPoll\Membership
 */

declare( strict_types=1 );

namespace SouthPoll\Membership\Email\Messages;

use SouthPoll\Membership\Email\Message;

final class RegistryDigestEmail extends Message {

	public function key(): string {
		return 'admin.registry_digest';
	}

	public function subject(): string {
		$new       = count( (array) $this->get( 'add_new', [] ) );
		$returning = count( (array) $this->get( 'add_returning', [] ) );
		$remove    = count( (array) $this->get( 'remove', [] ) );
		if ( ! $new && ! $returning && ! $remove ) {
			return sprintf( /* translators: %s: period */ __( 'Registry weekly summary — no changes (%s)', 'southpoll-membership' ), (string) $this->get( 'period_label' ) );
		}
		return sprintf( /* translators: 1: adds, 2: new, 3: returning, 4: removals, 5: period */ __( 'Registry weekly summary — add %1$d (%2$d new, %3$d returning), remove %4$d (%5$s)', 'southpoll-membership' ), $new + $returning, $new, $returning, $remove, (string) $this->get( 'period_label' ) );
	}

	public function heading(): string {
		return __( 'Cattle registry: weekly membership summary', 'southpoll-membership' );
	}

	public function preheader(): string {
		return sprintf( /* translators: 1: new, 2: returning, 3: removals */ __( '%1$d new · %2$d returning · %3$d to remove', 'southpoll-membership' ), count( (array) $this->get( 'add_new', [] ) ), count( (array) $this->get( 'add_returning', [] ) ), count( (array) $this->get( 'remove', [] ) ) );
	}

	public function body(): string {
		$new       = (array) $this->get( 'add_new', [] );
		$returning = (array) $this->get( 'add_returning', [] );
		$remove    = (array) $this->get( 'remove', [] );
		$renewed   = (array) $this->get( 'renewed', [] );
		$out       = $this->p( sprintf( /* translators: 1: from, 2: to */ __( 'Membership changes between <strong>%1$s</strong> and <strong>%2$s</strong> (site time). "View member" opens the person\'s record in SouthPoll admin — profile, membership status and payments — after you log in with your registry login. The same list is attached as a CSV.', 'southpoll-membership' ), esc_html( (string) $this->get( 'period_start' ) ), esc_html( (string) $this->get( 'period_end' ) ) ) );
		$out      .= $this->section( __( 'ADD to the registry — new members', 'southpoll-membership' ), $new, '#1e8e3e', __( 'No new memberships this week.', 'southpoll-membership' ) );
		$out      .= $this->section( __( 'ADD to the registry — returning members', 'southpoll-membership' ), $returning, '#1e8e3e', __( 'No returning memberships this week.', 'southpoll-membership' ) );
		$out      .= $this->section( __( 'REMOVE from the registry', 'southpoll-membership' ), $remove, '#a71000', __( 'No memberships expired or were cancelled this week.', 'southpoll-membership' ) );
		if ( $renewed ) {
			$out .= $this->section( __( 'Renewed (already on the registry — no action)', 'southpoll-membership' ), $renewed, '#5b6770', '' );
		}
		return $out;
	}

	public function cta(): ?array {
		return [ 'label' => __( 'Open Memberships in SouthPoll', 'southpoll-membership' ), 'url' => (string) $this->get( 'admin_url', admin_url( 'admin.php?page=southpoll-memberships' ) ) ];
	}

	public function footer_note(): string {
		return sprintf( /* translators: %s: settings url */ __( 'You receive this because your address is listed under SouthPoll → Settings → Cattle registry weekly summary (%s). Nothing is sent on weeks without changes.', 'southpoll-membership' ), (string) $this->get( 'settings_url', '' ) );
	}

	public function attachments(): array {
		$csv = (string) $this->get( 'csv_path', '' );
		return '' !== $csv && file_exists( $csv ) ? [ $csv ] : [];
	}

	/** @param array<int, array<string, string>> $rows */
	private function section( string $title, array $rows, string $color, string $empty ): string {
		$html = '<h3 style="margin:20px 0 8px;font-size:15px;color:' . esc_attr( $color ) . ';">' . esc_html( $title ) . ' <span style="font-weight:400;color:#5b6770;">(' . count( $rows ) . ')</span></h3>';
		if ( ! $rows ) {
			return $html . ( '' !== $empty ? $this->p( '<em>' . esc_html( $empty ) . '</em>' ) : '' );
		}
		$td    = 'padding:6px 8px;border-bottom:1px solid #eee;vertical-align:top;';
		$small = 'display:block;font-size:12px;color:#5b6770;';
		$html .= '<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin:0 0 8px;font-size:13px;">';
		$html .= '<tr>' . implode( '', array_map( static fn( $h ) => '<th align="left" style="padding:6px 8px;border-bottom:2px solid #d9d9d9;color:#5b6770;font-weight:600;">' . esc_html( $h ) . '</th>', [ __( 'Member', 'southpoll-membership' ), __( 'Contact', 'southpoll-membership' ), __( 'Farm', 'southpoll-membership' ), __( 'Membership', 'southpoll-membership' ) ] ) ) . '</tr>';
		foreach ( $rows as $r ) {
			$name  = (string) ( $r['owner'] ?? '' ) ?: (string) ( $r['email'] ?? '' );
			$link  = ! empty( $r['admin_url'] ) ? ' <a href="' . esc_url( (string) $r['admin_url'] ) . '" style="font-size:12px;white-space:nowrap;">' . esc_html__( 'View member', 'southpoll-membership' ) . ' &rarr;</a>' : '';
			$note  = ! empty( $r['note'] ) ? '<span style="' . $small . '">' . esc_html( (string) $r['note'] ) . '</span>' : '';
			$why   = ! empty( $r['reason'] ) ? '<span style="' . $small . '">' . esc_html( (string) $r['reason'] ) . '</span>' : '';
			$farm  = '<strong>' . esc_html( (string) ( $r['farm'] ?? '' ) ) . '</strong>'
				. ( ! empty( $r['state'] ) ? ' <span style="color:#5b6770;">(' . esc_html( (string) $r['state'] ) . ')</span>' : '' )
				. ( ! empty( $r['breeder_number'] ) ? '<span style="' . $small . '">' . esc_html( sprintf( /* translators: %s: number */ __( 'Breeder #%s', 'southpoll-membership' ), (string) $r['breeder_number'] ) ) . '</span>' : '' )
				. ( ! empty( $r['herd_letters'] ) ? '<span style="' . $small . '">' . esc_html( sprintf( /* translators: %s: choices */ __( 'Herd letters requested: %s', 'southpoll-membership' ), (string) $r['herd_letters'] ) ) . '</span>' : '' );
			$term  = trim( (string) ( $r['starts'] ?? '' ) . ' → ' . (string) ( $r['ends'] ?? '' ), ' →' );
			$paid  = trim( (string) ( $r['tier'] ?? '' ) . ' ' . ( ! empty( $r['method'] ) ? sprintf( /* translators: %s: method */ __( 'via %s', 'southpoll-membership' ), (string) $r['method'] ) : '' ) );
			$html .= '<tr>'
				. '<td style="' . $td . '"><strong>' . esc_html( $name ) . '</strong>' . $link . $why . '</td>'
				. '<td style="' . $td . '">' . ( ! empty( $r['email'] ) ? '<a href="mailto:' . esc_attr( (string) $r['email'] ) . '">' . esc_html( (string) $r['email'] ) . '</a>' : '' ) . ( ! empty( $r['phone'] ) ? '<span style="' . $small . '">' . esc_html( (string) $r['phone'] ) . '</span>' : '' ) . '</td>'
				. '<td style="' . $td . '">' . $farm . '</td>'
				. '<td style="' . $td . 'white-space:nowrap;"><strong>' . esc_html( (string) ( $r['status_label'] ?? '' ) ) . '</strong>' . $note . ( '' !== $term ? '<span style="' . $small . '">' . esc_html( $term ) . '</span>' : '' ) . ( '' !== $paid ? '<span style="' . $small . '">' . esc_html( $paid ) . '</span>' : '' ) . '</td>'
				. '</tr>';
		}
		return $html . '</table>';
	}
}
