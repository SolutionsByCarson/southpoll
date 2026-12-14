<?php
/**
 * Farm lifecycle helpers that span repositories (farm + owner row + membership row).
 *
 * @package SouthPoll\Membership
 */

declare( strict_types=1 );

namespace SouthPoll\Membership\Farms;

use SouthPoll\Membership\Members\FarmUserRepository;
use SouthPoll\Membership\Memberships\MembershipRepository;
use SouthPoll\Membership\Support\Str;
use WP_Error;

final class FarmService {

	public function __construct(
		private FarmRepository $farms,
		private FarmUserRepository $farm_users,
		private MembershipRepository $memberships
	) {}

	/**
	 * Create the farm shell for a new member: farm row, owner attachment, membership row (status none).
	 *
	 * @param array<string, mixed> $data Extra farm columns (state, city, phone…)
	 */
	public function create_for_owner( int $user_id, string $name, array $data = [] ): \stdClass|WP_Error {
		$name = trim( $name );
		if ( '' === $name ) {
			return new WP_Error( 'sp_farm_name_required', __( 'Please enter your farm or ranch name.', 'southpoll-membership' ) );
		}
		if ( $this->farm_users->for_user( $user_id ) ) {
			return new WP_Error( 'sp_already_attached', __( 'This account already belongs to a farm.', 'southpoll-membership' ) );
		}
		$farm = $this->farms->create( $user_id, $name, $data );
		$this->farm_users->add_owner( (int) $farm->id, $user_id );
		$this->memberships->ensure( (int) $farm->id );
		return $farm;
	}

	/**
	 * Round 3 (R3.4): the fields of the paper New Membership Application that a member farm must give at sign-up —
	 * phone, street address, city, state, ZIP and at least one herd-letter choice (2–6 letters/numbers each, up to three).
	 * Adds one error per field to $errors and returns the cleaned farm columns (phone, address1, city, state, zip, herd_letters).
	 *
	 * @param array<string, mixed> $in phone, address1, city, state, zip, herd_1, herd_2, herd_3 (or herd_letters)
	 * @return array<string, string>
	 */
	public static function validate_details( array $in, WP_Error $errors ): array {
		$out = [];
		foreach ( [ 'phone', 'address1', 'city', 'state', 'zip' ] as $k ) {
			$out[ $k ] = trim( sanitize_text_field( (string) ( $in[ $k ] ?? '' ) ) );
		}
		if ( '' === $out['phone'] ) {
			$errors->add( 'phone', __( 'Please enter a phone number for the registry office.', 'southpoll-membership' ) );
		}
		if ( '' === $out['address1'] ) {
			$errors->add( 'address1', __( 'Please enter your street or mailing address.', 'southpoll-membership' ) );
		}
		if ( '' === $out['city'] ) {
			$errors->add( 'city', __( 'Please enter your city.', 'southpoll-membership' ) );
		}
		if ( ! isset( Str::us_states()[ Str::state( $out['state'] ) ] ) ) {
			$errors->add( 'state', __( 'Please choose your state.', 'southpoll-membership' ) );
		}
		if ( ! preg_match( '/^\d{5}(-\d{4})?$/', $out['zip'] ) ) {
			$errors->add( 'zip', __( 'Please enter a 5-digit ZIP code.', 'southpoll-membership' ) );
		}
		$raw = [];
		foreach ( [ 'herd_1', 'herd_2', 'herd_3' ] as $k ) {
			$raw[] = trim( (string) ( $in[ $k ] ?? '' ) );
		}
		if ( '' === implode( '', $raw ) && ! empty( $in['herd_letters'] ) ) {
			$raw = Str::herd_letter_choices( (string) $in['herd_letters'] );
		}
		$given = array_values( array_filter( $raw, static fn( $c ) => '' !== $c ) );
		if ( ! $given ) {
			$errors->add( 'herd_letters', __( 'Please give at least one choice of herd letters (2–6 letters or numbers).', 'southpoll-membership' ) );
		} else {
			$clean = Str::herd_letter_choices( $given );
			if ( count( $clean ) !== count( array_unique( array_map( 'strtoupper', $given ) ) ) || count( array_filter( $clean, [ Str::class, 'herd_letters_valid' ] ) ) !== count( $clean ) ) {
				$errors->add( 'herd_letters', __( 'Each herd-letter choice is 2–6 letters or numbers, for example ABC, BAC, CAB.', 'southpoll-membership' ) );
			}
		}
		$out['herd_letters'] = Str::herd_letters( $given );
		return $out;
	}

	public function farm_for_user( int $user_id ): ?object {
		$row = $this->farm_users->for_user( $user_id );
		return $row ? $this->farms->find( (int) $row->farm_id ) : null;
	}
}
