<?php
/**
 * Test mode of the site (SET-WC-14): off, every message to a catch address, or nothing executed (steps are only
 * logged as "skipped: test_mode"). The constant WORKFLOW_CAPTAIN_TEST_MODE in wp-config.php ("off", "redirect",
 * "dry") wins over the setting, so a copy of a live site can never send by accident; the filter
 * `workflow_captain_test_mode` lets an add-on read or set it.
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain;

defined( 'ABSPATH' ) || exit;

final class TestMode {

	const OFF      = 0;
	const REDIRECT = 1;
	const DRY      = 2;

	const NAMES = array(
		'off'      => self::OFF,
		'redirect' => self::REDIRECT,
		'dry'      => self::DRY,
	);

	/** Mode of the run whose step is executing (set by the engine through during()), or null outside a step. */
	private static ?int $run_mode = null;

	/** Key in the context of a run that holds the mode the run started in (final review P2-4). */
	const CONTEXT_KEY = 'test_mode';

	/** The mode in effect: inside a step the mode of its run, else the mode of the site. */
	public static function mode(): int {
		return self::$run_mode ?? self::site_mode();
	}

	/**
	 * Mode of a run: the mode stored when it started, so a test run stays a test run to its end, even when test mode is
	 * switched off meanwhile. The site's mode wins when it is stricter (DRY over REDIRECT over OFF), so switching test
	 * mode on, or a copy of a live site with the constant set, never lets an older run send. Runs without a stored mode
	 * (started before this was stored, or runs of another site of the network) use the site's mode.
	 *
	 * @param array<string,mixed> $context Context of the run.
	 */
	public static function of_run( array $context ): int {
		$site   = self::mode();
		$stored = $context[ self::CONTEXT_KEY ] ?? null;
		return is_int( $stored ) && in_array( $stored, self::NAMES, true ) ? max( $stored, $site ) : $site;
	}

	/**
	 * Runs $fn with $mode in effect for mode(), so mail and other effects inside a step follow the mode of its run.
	 *
	 * @template T
	 * @param callable():T $fn
	 * @return T
	 */
	public static function during( int $mode, callable $fn ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.fnFound -- public parameter name kept; renaming it would break callers using named arguments.
		$previous       = self::$run_mode;
		self::$run_mode = $mode;
		try {
			return $fn();
		} finally {
			self::$run_mode = $previous;
		}
	}

	private static function site_mode(): int {
		if ( defined( 'WORKFLOW_CAPTAIN_TEST_MODE' ) ) {
			$c    = constant( 'WORKFLOW_CAPTAIN_TEST_MODE' );
			$mode = is_int( $c ) ? $c : ( self::NAMES[ strtolower( (string) $c ) ] ?? self::DRY );
		} else {
			$mode = (int) Settings::get()['test_mode'];
		}
		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Test mode of the site (SET-WC-14): 0 off, 1 redirect messages, 2 run nothing.
			 *
			 * @since 0.3.0 (contract 0.2.0)
			 * @param int $mode From the constant WORKFLOW_CAPTAIN_TEST_MODE or the setting.
			 */
			$mode = (int) apply_filters( 'workflow_captain_test_mode', $mode );
		}
		return in_array( $mode, array( self::OFF, self::REDIRECT, self::DRY ), true ) ? $mode : self::DRY;
	}

	/** Whether the constant fixes the mode (the settings page then shows it read-only). */
	public static function forced(): bool {
		return defined( 'WORKFLOW_CAPTAIN_TEST_MODE' );
	}

	/** Catch address: the first recipient of the daily notice, else the address of the site. */
	public static function catch_address(): string {
		$list = array_filter( array_map( 'trim', explode( ',', (string) Notifications::config()['recipients'] ) ) );
		if ( $list ) {
			return (string) reset( $list );
		}
		return function_exists( 'get_option' ) ? (string) get_option( 'admin_email' ) : '';
	}
}
