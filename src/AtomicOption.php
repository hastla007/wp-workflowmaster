<?php
/**
 * Options used as a lock or as a value that must be created exactly once (WF-AUD-K-05).
 *
 * add_option() is no lock: after its own existence check it writes with INSERT … ON DUPLICATE KEY UPDATE, so two
 * parallel requests both "add" and the later one overwrites the value of the earlier one. Here a plain INSERT on the
 * unique option_name decides, the same way as InboundGuard::wp_remember(); the value is then read from the table, not
 * from the option cache. The rows are not autoloaded.
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain;

defined( 'ABSPATH' ) || exit;

final class AtomicOption {

	/** Creates the option only if it does not exist; true when this request created it. */
	public static function add( string $name, string $value ): bool {
		global $wpdb;
		$errors = $wpdb->suppress_errors( true );
		$added  = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the unique option_name makes this the atomic test.
			$wpdb->options,
			array(
				'option_name'  => $name,
				'option_value' => $value,
				'autoload'     => 'off',
			)
		);
		$wpdb->suppress_errors( $errors );
		self::forget( $name );
		return false !== $added;
	}

	/** The stored value straight from the table (no cache), or null when the option does not exist. */
	public static function read( string $name ): ?string {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- must see the row of a parallel request.
		return null === $value ? null : (string) $value;
	}

	/** Replaces the value only if it still is $expected (compare and set); true when this request replaced it. */
	public static function swap( string $name, string $expected, string $value ): bool {
		global $wpdb;
		$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, $name, $expected ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- conditional write, no cache by design.
		self::forget( $name );
		return 1 === (int) $changed;
	}

	/** Drops the cached option and the "does not exist" note, so get_option() and delete_option() see the row. */
	private static function forget( string $name ): void {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $name, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}
}
