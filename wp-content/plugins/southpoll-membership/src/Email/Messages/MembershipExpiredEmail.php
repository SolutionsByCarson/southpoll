<?php
declare( strict_types=1 );

namespace SouthPoll\Membership\Email\Messages;

use SouthPoll\Membership\Email\Message;
use SouthPoll\Membership\Support\Dates;

/**
 * membership.expired — data: farm_name, ends_at, days_after (0, 7, 30 …), renew_url, grace_until (MySQL UTC or null).
 * With grace_until set the term has ended but the farm page and listings stay visible until that date (R2.4).
 */
final class MembershipExpiredEmail extends Message {

	/** Queued for the send window (see Notifier). */
	public function deferrable(): bool {
		return true;
	}

	public function key(): string {
		return 'membership.expired';
	}

	private function grace_until(): string {
		return (string) ( $this->get( 'grace_until' ) ?? '' );
	}

	public function subject(): string {
		$days = (int) $this->get( 'days_after', 0 );
		if ( $days > 0 ) {
			return sprintf( /* translators: %s: farm name */ __( 'Reminder: the SPGCA membership for %s has lapsed', 'southpoll-membership' ), (string) $this->get( 'farm_name' ) );
		}
		return '' !== $this->grace_until()
			? sprintf( /* translators: %s: farm name */ __( 'The SPGCA membership for %s has ended — please renew', 'southpoll-membership' ), (string) $this->get( 'farm_name' ) )
			: sprintf( /* translators: %s: farm name */ __( 'The SPGCA membership for %s has expired', 'southpoll-membership' ), (string) $this->get( 'farm_name' ) );
	}

	public function heading(): string {
		return '' !== $this->grace_until() ? __( 'Your membership has ended', 'southpoll-membership' ) : __( 'Your membership has expired', 'southpoll-membership' );
	}

	public function body(): string {
		$farm  = esc_html( (string) $this->get( 'farm_name' ) );
		$ended = esc_html( Dates::display( (string) $this->get( 'ends_at' ) ) );
		if ( '' !== $this->grace_until() ) {
			return $this->p( sprintf( /* translators: 1: farm name, 2: date, 3: date */ __( 'The SPGCA membership for <strong>%1$s</strong> ended on <strong>%2$s</strong>. Your farm page and classified listings stay visible until <strong>%3$s</strong>; after that they leave the member directory until the membership is renewed.', 'southpoll-membership' ), $farm, $ended, esc_html( Dates::display( $this->grace_until() ) ) ) )
				. $this->p( __( 'Renew now and the new year is added to the end of your last term, so you lose nothing. Nothing is deleted either way.', 'southpoll-membership' ) );
		}
		return $this->p( sprintf( /* translators: 1: farm name, 2: date */ __( 'The SPGCA membership for <strong>%1$s</strong> ended on <strong>%2$s</strong>. Your farm page has been removed from the member directory and your classified listings are paused.', 'southpoll-membership' ), $farm, $ended ) )
			. $this->p( __( 'Nothing has been deleted. Renew and everything comes back exactly as you left it, with whatever time your listings had remaining.', 'southpoll-membership' ) );
	}

	public function cta(): ?array {
		return [ 'label' => __( 'Renew my membership', 'southpoll-membership' ), 'url' => (string) $this->get( 'renew_url', home_url( '/' ) ) ];
	}
}
