<?php
/**
 * Directory on WordPress functions.
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain\Engine;

defined( 'ABSPATH' ) || exit;

final class WpDirectory implements MessageFooter, Directory, SiteMembers, Marketing, UserLocale {

	public function user_can( int $user_id, string $capability ): bool {
		return $user_id > 0 && false !== get_userdata( $user_id ) && user_can( $user_id, $capability );
	}

	public function email_of( int $user_id ): ?string {
		$user = get_userdata( $user_id );
		return $user && is_email( $user->user_email ) ? (string) $user->user_email : null;
	}

	public function emails_with_capability( string $capability ): array {
		$emails = array();
		foreach ( get_users(
			array(
				'capability' => $capability,
				'fields'     => array( 'user_email' ),
				'number'     => 50,
			)
		) as $user ) {
			if ( is_email( $user->user_email ) ) {
				$emails[] = (string) $user->user_email;
			}
		}
		return array_values( array_unique( $emails ) );
	}

	public function emails_with_role( string $role ): array {
		$emails = array();
		foreach ( get_users(
			array(
				'role'   => $role,
				'fields' => array( 'user_email' ),
				'number' => 50,
			)
		) as $user ) {
			if ( is_email( $user->user_email ) ) {
				$emails[] = (string) $user->user_email;
			}
		}
		return array_values( array_unique( $emails ) );
	}

	/** Language the user chose in the profile, else the site's (SET-WC-18). */
	public function locale_of( int $user_id ): ?string {
		$locale = $user_id > 0 && false !== get_userdata( $user_id ) ? (string) get_user_locale( $user_id ) : '';
		return '' === $locale ? null : $locale;
	}

	public function site_locale(): string {
		return (string) get_locale();
	}

	public function is_member( int $user_id ): bool {
		return $user_id > 0 && ( ! is_multisite() || is_user_member_of_blog( $user_id, get_current_blog_id() ) );
	}

	public function site_admin_email(): string {
		return (string) get_option( 'admin_email' );
	}

	public function mail( string $to, string $subject, string $message ): bool {
		if ( \WorkflowCaptain\TestMode::REDIRECT === \WorkflowCaptain\TestMode::mode() ) {
			// SET-WC-14: the message goes to the catch address; the original recipient is not named anywhere.
			$to      = \WorkflowCaptain\TestMode::catch_address();
			$subject = '[Test] ' . $subject;
		}
		return (bool) wp_mail( $to, $subject, $message, \WorkflowCaptain\Messages::headers( \WorkflowCaptain\Messages::config() ) );
	}

	/** Footer of messages to customers (SET-WC-10); empty when none is set. */
	public function footer(): string {
		return \WorkflowCaptain\Messages::site_footer();
	}

	/**
	 * Consent comes from another plugin (shop, newsletter, form) through the filter; Workflow Captain stores none.
	 * Only a strict true counts (E-S2: no consent, no promotional message).
	 */
	public function has_consent( int $user_id, array $context ): bool {
		/**
		 * Whether a user consented to promotional messages from this site.
		 *
		 * @since 0.3.0 (contract 0.2.0)
		 * @param bool  $consent Default false.
		 * @param int   $user_id WordPress user ID.
		 * @param array $context workflow_id and event (type of the triggering event).
		 */
		return true === apply_filters( 'workflow_captain_has_consent_v1', false, $user_id, $context );
	}

	public function unsubscribed( int $user_id ): bool {
		return \WorkflowCaptain\Unsubscribe::is_unsubscribed( $user_id );
	}

	public function unsubscribe_url( int $user_id ): string {
		if ( \WorkflowCaptain\TestMode::REDIRECT === \WorkflowCaptain\TestMode::mode() ) {
			return \WorkflowCaptain\Unsubscribe::test_url();
		}
		return \WorkflowCaptain\Unsubscribe::url( $user_id );
	}

	public function unsubscribe_line( string $url, string $locale ): string {
		$switched = '' !== $locale && function_exists( 'switch_to_locale' ) && determine_locale() !== $locale && switch_to_locale( $locale );
		try {
			/* translators: %s: unsubscribe link */
			return sprintf( __( 'To stop receiving these messages: %s', 'workflow-captain' ), $url );
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	public function mail_promotional( string $to, string $subject, string $message, string $unsubscribe_url ): bool {
		if ( \WorkflowCaptain\TestMode::REDIRECT === \WorkflowCaptain\TestMode::mode() ) {
			$to      = \WorkflowCaptain\TestMode::catch_address();
			$subject = '[Test] ' . $subject;
		}
		$list = array( 'List-Unsubscribe: <' . esc_url_raw( $unsubscribe_url ) . '>' );
		// One-click (RFC 8058) needs an https link; mail programs ignore it otherwise (round 2, P4).
		if ( str_starts_with( $unsubscribe_url, 'https://' ) ) {
			$list[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
		}
		$headers = array_merge( \WorkflowCaptain\Messages::headers( \WorkflowCaptain\Messages::config() ), $list );
		// PHPMailer's mail() transport folds header values longer than 47 bytes into RFC 2047 words, which breaks the
		// List-Unsubscribe value (no unsubscribe button in mail programs). For this one message, hand the mail to the
		// same sendmail binary mail() would use, which keeps the header on one line (round 2, P2). SMTP is unchanged.
		$raw = static function ( $phpmailer ): void {
			$path = (string) ini_get( 'sendmail_path' );
			if ( 'mail' === $phpmailer->Mailer && '' !== $path && 'Windows' !== PHP_OS_FAMILY ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property names.
				$phpmailer->Mailer   = 'sendmail'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property names.
				$phpmailer->Sendmail = $path; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property names.
			}
		};
		add_action( 'phpmailer_init', $raw, PHP_INT_MAX );
		try {
			return (bool) wp_mail( $to, $subject, $message, $headers );
		} finally {
			remove_action( 'phpmailer_init', $raw, PHP_INT_MAX );
		}
	}
}
