<?php
/**
 * Sends Messages through wp_mail with the branded template and the optional From override.
 *
 * @package SouthPoll\Membership
 */

declare( strict_types=1 );

namespace SouthPoll\Membership\Email;

use SouthPoll\Membership\Core\Integrations;
use SouthPoll\Membership\Core\Logger;
use SouthPoll\Membership\Core\Service;
use SouthPoll\Membership\Core\Settings;
use SouthPoll\Membership\Support\Dates;

final class Mailer implements Service {

	public const OPTION_LAST_OK    = 'sp_mail_last_ok';
	public const OPTION_LAST_ERROR = 'sp_mail_last_error';

	private bool $sending = false;
	/** wp_mail failures in this request (the queue worker uses it to tell an outage from a bad address). */
	private int $failures = 0;
	private string $last_error = '';

	public function __construct(
		private Settings $settings,
		private Integrations $integrations,
		private Template $template,
		private Logger $logger
	) {}

	/** Hosts whose outgoing mail is dropped unless SP_ALLOW_STAGING_MAIL is defined true (WP Engine staging copies). */
	public const STAGING_HOST_SUFFIX = '.wpenginepowered.com';

	/**
	 * True on a WP Engine staging copy: a stale clone of production once e-mailed members branded reminders with staging links
	 * (reported as phishing, 2026-12-03). Nothing leaves such a host unless wp-config defines SP_ALLOW_STAGING_MAIL as true.
	 */
	public static function staging_blocked(): bool {
		if ( defined( 'SP_ALLOW_STAGING_MAIL' ) && SP_ALLOW_STAGING_MAIL ) {
			return false;
		}
		return str_ends_with( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), self::STAGING_HOST_SUFFIX );
	}

	/** pre_wp_mail: drop every wp_mail() on a staging host (core password resets included), not only this plugin's messages. */
	public function block_staging_mail( $short, array $atts ) {
		if ( null !== $short || ! self::staging_blocked() ) {
			return $short;
		}
		$this->logger->info( 'Outgoing mail blocked on staging host', [ 'subject' => (string) ( $atts['subject'] ?? '' ) ] );
		return false;
	}

	public function register(): void {
		add_filter( 'pre_wp_mail', [ $this, 'block_staging_mail' ], 0, 2 );
		add_filter( 'wp_mail_from', [ $this, 'from_email' ], 20 );
		add_filter( 'wp_mail_from_name', [ $this, 'from_name' ], 20 );
		add_action( 'wp_mail_failed', [ $this, 'on_failed' ] );
	}

	/**
	 * Send a message. Returns false when there is no recipient or wp_mail reports failure.
	 */
	public function send( Message $message ): bool {
		if ( self::staging_blocked() ) {
			$this->logger->info( 'Email suppressed on staging host: ' . $message->key() );
			return false;
		}
		/**
		 * Short-circuit or alter a message before sending. Return false to suppress.
		 *
		 * @param Message|false $message
		 */
		$message = apply_filters( 'sp/email/before_send', $message );
		if ( ! $message instanceof Message ) {
			return false;
		}
		$to = $message->recipients();
		if ( empty( $to ) ) {
			$this->logger->warning( 'Email skipped: no recipient', [ 'key' => $message->key() ] );
			return false;
		}

		$subject = $message->subject();
		$html    = $this->template->render( $message );
		$headers = [ 'Content-Type: text/html; charset=UTF-8' ];
		if ( '' !== $message->reply_to() && is_email( $message->reply_to() ) ) {
			$headers[] = 'Reply-To: ' . $message->reply_to();
		}

		$this->sending = true;
		try {
			$sent = wp_mail( $to, $subject, $html, $headers, $message->attachments() );
		} finally {
			$this->sending = false;
		}

		// Health bookkeeping (round 2, F2.2/F2.5): the Status page and the admin notice read these two options.
		if ( $sent ) {
			update_option( self::OPTION_LAST_OK, Dates::now(), false );
		} else {
			$this->failures++;
			update_option( self::OPTION_LAST_ERROR, [ 'at' => Dates::now(), 'error' => $this->last_error ?: 'wp_mail returned false', 'key' => $message->key() ], false );
		}

		$mask = static fn( string $e ): string => preg_replace_callback( '/^(.)[^@]*(@.*)$/', static fn( $m ) => $m[1] . '***' . $m[2], $e ) ?? $e;
		$this->logger->log( $sent ? 'info' : 'error', ( $sent ? 'Email sent' : 'Email failed' ) . ': ' . $message->key(), [ 'to' => array_map( $mask, (array) $to ), 'subject' => $subject ] );

		/**
		 * @param Message $message
		 * @param bool    $sent
		 */
		do_action( 'sp/email/sent', $message, $sent );

		return $sent;
	}

	/**
	 * Apply the From override only while this plugin is sending, and only when enabled in settings.
	 */
	public function from_email( string $email ): string {
		if ( ! $this->sending || ! $this->settings->get( 'email_from_override', false ) ) {
			return $email;
		}
		$override = (string) $this->integrations->get( 'email.from_email', '' );
		return is_email( $override ) ? $override : $email;
	}

	public function from_name( string $name ): string {
		if ( ! $this->sending ) {
			return $name;
		}
		$override = (string) $this->integrations->get( 'email.from_name', '' );
		return '' !== $override ? $override : ( $name ?: get_bloginfo( 'name' ) );
	}

	public function on_failed( \WP_Error $error ): void {
		if ( $this->sending ) {
			$this->last_error = $error->get_error_message();
			$this->logger->error( 'wp_mail failed: ' . $error->get_error_message() );
		}
	}

	/** wp_mail failures seen in this request. */
	public function failures(): int {
		return $this->failures;
	}

	public function last_error(): string {
		return $this->last_error;
	}

	/**
	 * @return array{last_ok:?string, last_error:?array{at:string,error:string,key:string}, down:bool}
	 *   down = the most recent send failed (a later success clears it).
	 */
	public static function health(): array {
		$ok  = (string) get_option( self::OPTION_LAST_OK, '' );
		$err = get_option( self::OPTION_LAST_ERROR, null );
		$err = is_array( $err ) && ! empty( $err['at'] ) ? $err : null;
		return [ 'last_ok' => $ok ?: null, 'last_error' => $err, 'down' => null !== $err && ( '' === $ok || $err['at'] > $ok ) ];
	}
}
