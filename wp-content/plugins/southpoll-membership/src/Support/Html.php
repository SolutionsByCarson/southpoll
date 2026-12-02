<?php
/**
 * HTML output helpers.
 *
 * @package SouthPoll\Membership
 */

declare( strict_types=1 );

namespace SouthPoll\Membership\Support;

final class Html {

	/**
	 * JSON for an HTML attribute that Alpine evaluates as JavaScript (x-data="spThing(<json>)").
	 *
	 * esc_attr() alone is not enough: it does not double-encode entities, so an `&quot;` or `&amp;` that already sits
	 * inside the JSON (pre-rendered card HTML, summaries escaped with esc_html) comes back out of the attribute as a raw
	 * `"` / `&` inside the JavaScript source and the whole expression fails (feedback round 2, F2.1: a listing summary
	 * containing "forage" killed /classifieds/ on production). The JSON_HEX_* flags turn every quote, ampersand and angle
	 * bracket into a \u00xx escape first, so nothing entity-like can survive into the attribute.
	 *
	 * @param mixed $data
	 */
	public static function json_attr( $data, int $flags = 0 ): string {
		$json = wp_json_encode( $data, $flags | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_APOS );
		return esc_attr( false === $json ? 'null' : (string) $json );
	}
}
