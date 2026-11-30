<?php
/**
 * Daily notice to the operator when something needs attention (WF-SET-06): decisions waiting, failed events,
 * hanging work, emergency pause. Counts and links only, no event content.
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain;

defined( 'ABSPATH' ) || exit;

final class Notifications {

	const OPTION = 'workflow_captain_notify';

	/** Kinds of notices the operator can choose (WF-SET-06). */
	const KINDS = array( 'decisions', 'paused', 'failed', 'stuck', 'pause', 'providers' );

	/** @return array{recipients:string,kinds:string[],notify_admin_roles:string[]} What the operator stored, without filters (shown and saved by the form). */
	public static function stored(): array {
		$c = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		return self::sanitize( is_array( $c ) ? $c : array() );
	}

	/** @return array{recipients:string,kinds:string[],notify_admin_roles:string[]} The values in effect, with the filter of each field applied. */
	public static function config(): array {
		$config = self::stored();
		foreach ( $config as $key => $value ) {
			$config[ $key ] = SettingsRegistry::filtered( $key, $value );
		}
		return $config;
	}

	/** Keeps valid addresses (at most 10) and known kinds; all kinds when none is stored yet (rules in the register). */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		return array(
			'recipients'         => SettingsRegistry::clean( 'recipients', $input['recipients'] ?? '' ),
			'kinds'              => SettingsRegistry::clean( 'kinds', $input['kinds'] ?? null ),
			'notify_admin_roles' => SettingsRegistry::clean( 'notify_admin_roles', $input['notify_admin_roles'] ?? null ),
		);
	}

	/**
	 * Addresses of the input that are not kept: invalid ones and those after the tenth.
	 *
	 * @return string[]
	 */
	public static function dropped_addresses( $input ): array {
		$raw  = is_array( $input ) && is_scalar( $input['recipients'] ?? null ) ? (string) $input['recipients'] : '';
		$kept = array_filter( explode( ', ', SettingsRegistry::clean( 'recipients', $raw ) ) );
		$out  = array();
		foreach ( preg_split( '/[\s,;]+/', $raw ) ?: array() as $address ) {
			$address = trim( $address );
			if ( '' !== $address && ! in_array( strtolower( $address ), $kept, true ) && ! in_array( $address, $out, true ) ) {
				$out[] = $address;
			}
		}
		return $out;
	}

	/** Sanitize callback of the settings page: like sanitize(), and says which addresses were not kept (P5). */
	public static function sanitize_and_report( $input ): array {
		$clean   = self::sanitize( $input );
		$dropped = self::dropped_addresses( $input );
		if ( array() !== $dropped && function_exists( 'add_settings_error' ) ) {
			// WordPress may run the callback twice (add_option after update_option); report once.
			$codes = function_exists( 'get_settings_errors' ) ? array_column( get_settings_errors( Settings::OPTION ), 'code' ) : array();
			if ( ! in_array( 'wfc-recipients', $codes, true ) ) {
				// settings_errors() prints the message as HTML: the entered addresses are escaped here (P4-3).
				/* translators: %s: list of addresses */
				add_settings_error( Settings::OPTION, 'wfc-recipients', sprintf( __( 'Not saved (invalid or more than ten addresses): %s. The other addresses were saved.', 'workflow-captain' ), esc_html( implode( ', ', $dropped ) ) ), 'error' );
			}
		}
		return $clean;
	}

	/** @return string[] The chosen addresses, else the address of the site administrator. */
	public static function recipients( array $config, string $fallback ): array {
		$list = array_filter( array_map( 'trim', explode( ',', $config['recipients'] ) ) );
		return $list ? array_values( $list ) : array( $fallback );
	}

	/**
	 * Sender: WooCommerce's sender when WooCommerce is active, else WordPress' default (no header).
	 *
	 * @return string[]
	 */
	public static function headers(): array {
		if ( function_exists( 'get_option' ) && class_exists( 'WooCommerce' ) ) {
			$address = sanitize_email( (string) get_option( 'woocommerce_email_from_address' ) );
			$name    = wp_specialchars_decode( (string) get_option( 'woocommerce_email_from_name' ), ENT_QUOTES );
			if ( '' !== $address ) {
				return array( 'From: ' . str_replace( array( "\r", "\n", '<', '>' ), '', $name ) . ' <' . $address . '>' );
			}
		}
		return array();
	}

	/**
	 * @param string[]|null $kinds Kinds to report; null for all.
	 * @return array{subject:string,message:string}|null Null when nothing needs attention.
	 */
	public static function digest( array $d, string $admin_url, ?array $kinds = null ): ?array {
		$kinds = $kinds ?? self::KINDS;
		$lines = array();
		$add   = static function ( string $kind, int $n, string $text ) use ( &$lines, $kinds ): void {
			if ( $n > 0 && in_array( $kind, $kinds, true ) ) {
				$lines[] = sprintf( '- %d %s', $n, $text );
			}
		};
		$add( 'decisions', (int) ( $d['runs']['action_required'] ?? 0 ), __( 'Runs need a decision', 'workflow-captain' ) );
		$add( 'paused', (int) ( $d['runs']['paused'] ?? 0 ), __( 'Runs are paused', 'workflow-captain' ) );
		$add( 'failed', (int) ( $d['events']['dead_letter'] ?? 0 ), __( 'Events have failed', 'workflow-captain' ) );
		$add( 'stuck', (int) ( $d['stuck']['expired_leases'] ?? 0 ) + (int) ( $d['stuck']['runs_without_steps'] ?? 0 ), __( 'Steps or runs are stuck', 'workflow-captain' ) );
		$add( 'providers', count( (array) ( $d['adapters']['refused'] ?? array() ) ), __( 'Providers were rejected (for example, mismatched contract version)', 'workflow-captain' ) );
		if ( ! empty( $d['environment']['emergency_pause'] ) && in_array( 'pause', $kinds, true ) ) {
			$lines[] = '- ' . __( 'The emergency pause is active.', 'workflow-captain' );
		}
		if ( array() === $lines ) {
			return null;
		}
		return array(
			'subject' => __( 'Workflow Captain: Please check', 'workflow-captain' ),
			'message' => implode( "\n", $lines ) . "\n\n" . $admin_url . "\n\n" . __( 'This message is sent once a day as long as something is pending. Turn it off under Settings → Notifications.', 'workflow-captain' ),
		);
	}

	/** Test mail: no content of events, no secrets (WF-SET-06). */
	public static function test_mail( string $site_name ): array {
		return array(
			/* translators: %s: site name */
			'subject' => sprintf( __( 'Workflow Captain: Test message from %s', 'workflow-captain' ), $site_name ),
			'message' => __( 'This test message shows that notices from Workflow Captain arrive. It contains no data from events or runs.', 'workflow-captain' ),
		);
	}
}
