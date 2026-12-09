<?php
/**
 * Unsubscribe from promotional messages (SET-WC-04, decision S11): the one public address of Workflow Captain.
 *
 * The link goes to wp-admin/admin-post.php?action=workflow_captain_unsubscribe with the user ID and a signature
 * (HMAC-SHA256 with the plugin's own key of the site, site ID signed too), so nobody can unsubscribe someone else. Opening the link
 * shows a button; only the POST unsubscribes, so link scanners in mail programs do not unsubscribe by opening it.
 * Mail programs that support one-click unsubscribe (RFC 8058) send that POST themselves.
 *
 * The result is the user option workflow_captain_unsubscribed (time in UTC, per site in a network). Messages of the kind "transaction" are
 * not affected. The wording of the pages and of the link line is a placeholder until the legal review (TODO SET-WC-04).
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain;

defined( 'ABSPATH' ) || exit;

final class Unsubscribe {

	const ACTION = 'workflow_captain_unsubscribe';
	const META   = 'workflow_captain_unsubscribed';

	public static function register(): void {
		add_action( 'admin_post_nopriv_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'wp_uninitialize_site', array( self::class, 'site_deleted' ) );
	}

	const KEY_OPTION = 'workflow_captain_unsubscribe_key';

	/**
	 * Signature of the link for one user on this site. The key is the plugin's own per site (not the WordPress salts,
	 * so rotating the salts does not break links already sent), and the site ID is signed too, so a link of one site
	 * of a network does not work on another (round 2, P1/P3/P4).
	 */
	public static function token( int $user_id ): string {
		$site = function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : 1;
		return hash_hmac( 'sha256', 'workflow-captain-unsubscribe|' . $site . '|' . $user_id, self::key() );
	}

	public static function verify( int $user_id, string $token ): bool {
		return $user_id > 0 && '' !== $token && hash_equals( self::token( $user_id ), $token );
	}

	/**
	 * Link for messages in test mode "redirect messages" (SET-WC-14): it names no user and changes nothing, so a tester
	 * or the unsubscribe button of the test inbox cannot unsubscribe the real recipient (round 2, P1/P2/P4).
	 */
	public static function test_url(): string {
		return add_query_arg(
			array(
				'action' => self::ACTION,
				'test'   => 1,
			),
			admin_url( 'admin-post.php' )
		);
	}

	public static function url( int $user_id ): string {
		return add_query_arg(
			array(
				'action' => self::ACTION,
				'u'      => $user_id,
				't'      => self::token( $user_id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/** Per site: a user option (in a network the meta key carries the prefix of the site). */
	public static function is_unsubscribed( int $user_id ): bool {
		return '' !== (string) get_user_option( self::META, $user_id );
	}

	/** Records the unsubscribe; returns false when it was already recorded. */
	public static function unsubscribe( int $user_id ): bool {
		if ( self::is_unsubscribed( $user_id ) ) {
			return false;
		}
		$at = gmdate( 'Y-m-d\TH:i:s\Z' );
		update_user_option( $user_id, self::META, $at );
		if ( function_exists( 'do_action' ) ) {
			/**
			 * A user unsubscribed from promotional messages of this site through the signed link. A plugin that holds
			 * the consent (shop, ticket, newsletter) can withdraw it on its side (F-13, S11). No address is passed.
			 *
			 * @since 0.3.0 (contract 0.3.0)
			 * @param int   $user_id WordPress user ID.
			 * @param array $context site_id and at (UTC, ISO 8601).
			 */
			do_action(
				'workflow_captain_unsubscribed_v1',
				$user_id,
				array(
					'site_id' => function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : 1,
					'at'      => $at,
				)
			);
		}
		return true;
	}

	/** GET shows a confirmation button, POST unsubscribes (also the one-click POST of mail programs). */
	public static function handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- the signed link is the check; anonymous visitors have no nonce.
		$user_id = isset( $_REQUEST['u'] ) ? absint( wp_unslash( $_REQUEST['u'] ) ) : 0;
		$token   = isset( $_REQUEST['t'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['t'] ) ) : '';
		// phpcs:enable
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'Referrer-Policy: no-referrer' );
		}
		if ( isset( $_REQUEST['test'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- changes nothing.
			self::page( __( 'This is the link of a test message. Nothing was changed.', 'workflow-captain' ), 200 );
			return;
		}
		$member = ! function_exists( 'is_multisite' ) || ! is_multisite() || is_user_member_of_blog( $user_id, get_current_blog_id() );
		if ( ! self::verify( $user_id, $token ) || false === get_userdata( $user_id ) || ! $member ) {
			self::page( __( 'This unsubscribe link is not valid (anymore).', 'workflow-captain' ), 400 );
			return; // A wp_die handler of another plugin may not stop.
		}
		// The link is signed for this user: the page speaks the recipient's language (du/Sie included), round 2 P5.
		if ( function_exists( 'switch_to_user_locale' ) ) {
			switch_to_user_locale( $user_id );
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'POST' === $method ) {
			self::unsubscribe( $user_id );
			self::page( __( 'You will no longer receive promotional messages from this site. Messages about your orders and bookings are not affected.', 'workflow-captain' ), 200 );
			return;
		}
		$title = __( 'Unsubscribe', 'workflow-captain' );
		$form  = '<main><h1>' . esc_html( $title ) . '</h1><p>' . esc_html__( 'Do you want to stop receiving promotional messages from this site?', 'workflow-captain' ) . '</p>'
			. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">'
			. '<input type="hidden" name="u" value="' . (int) $user_id . '">'
			. '<input type="hidden" name="t" value="' . esc_attr( $token ) . '">'
			. '<button type="submit" class="button button-primary">' . esc_html__( 'Unsubscribe', 'workflow-captain' ) . '</button></form></main>';
		wp_die( $form, esc_html( $title ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
	}

	/**
	 * Minimal page with a heading (screen readers, WCAG 2.4.6) and one paragraph, in a main landmark: the page of
	 * wp_die() has none, so screen readers found no main content (axe landmark-one-main/region, a11y run 30.11.2026).
	 */
	private static function page( string $text, int $status ): void {
		$title = __( 'Unsubscribe', 'workflow-captain' );
		wp_die( '<main><h1>' . esc_html( $title ) . '</h1><p>' . esc_html( $text ) . '</p></main>', esc_html( $title ), array( 'response' => $status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
	}

	/** The plugin's own signing key of this site, created on first use (not autoloaded). */
	private static function key(): string {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'add_option' ) || ! isset( $GLOBALS['wpdb'] ) ) {
			return 'workflow-captain-test-key';
		}
		$key = get_option( self::KEY_OPTION, '' );
		if ( is_string( $key ) && strlen( $key ) >= 64 ) {
			return $key;
		}
		// Created once with a plain INSERT, then read back: add_option() overwrote the key of a parallel request, whose
		// links stayed invalid for good (WF-AUD-K-05). A broken value is replaced only if it is still the same.
		$fresh  = bin2hex( random_bytes( 32 ) );
		$stored = AtomicOption::read( self::KEY_OPTION );
		if ( null === $stored ) {
			AtomicOption::add( self::KEY_OPTION, $fresh );
		} elseif ( strlen( $stored ) < 64 ) {
			AtomicOption::swap( self::KEY_OPTION, $stored, $fresh );
		}
		return AtomicOption::read( self::KEY_OPTION ) ?? $fresh;
	}

	/** A deleted site of a network takes its unsubscribe records with it (round 2, P1). */
	public static function site_deleted( $site ): void {
		global $wpdb;
		if ( is_object( $site ) && isset( $site->id ) && $wpdb instanceof \wpdb ) {
			$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => $wpdb->get_blog_prefix( (int) $site->id ) . self::META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		}
	}
}
