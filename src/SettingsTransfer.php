<?php
/**
 * Export, import, reset and undo of the settings (SET-WC-11, SET-WC-12, SET-WC-23). Works on the register
 * (SettingsRegistry): an export holds only fields marked as exportable (no addresses, no secrets), an import is
 * checked field by field and reports errors instead of correcting values silently, and every change that is not a
 * normal form save keeps a backup of the previous values for 30 days, so it can be undone once.
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain;

defined( 'ABSPATH' ) || exit;

final class SettingsTransfer {

	const PLUGIN        = 'workflow-captain';
	const BACKUP_OPTION = 'workflow_captain_settings_backup';
	const BACKUP_DAYS   = 30;

	/**
	 * Stored values of all fields (without filters): what the operator set.
	 *
	 * @return array<string,mixed>
	 */
	public static function current(): array {
		return Settings::stored() + Notifications::stored() + Messages::stored();
	}

	/** @return array<string,mixed> Default of every field. */
	public static function defaults(): array {
		$out = array();
		foreach ( array_keys( SettingsRegistry::SPEC ) as $key ) {
			$out[ $key ] = SettingsRegistry::field( $key )['default'];
		}
		return $out;
	}

	/**
	 * Export document: format number, plugin, version and the exportable values.
	 *
	 * @param array<string,mixed> $values
	 */
	public static function export( array $values, string $version ): array {
		$out = array();
		foreach ( array_keys( SettingsRegistry::SPEC ) as $key ) {
			if ( SettingsRegistry::field( $key )['export'] && array_key_exists( $key, $values ) ) {
				$out[ $key ] = $values[ $key ];
			}
		}
		return array(
			'format'   => SettingsRegistry::FORMAT,
			'plugin'   => self::PLUGIN,
			'version'  => $version,
			'settings' => $out,
		);
	}

	/**
	 * Checks one value strictly: returns array( ok, stored value, error code ).
	 *
	 * @return array{0:bool,1:mixed,2:string}
	 */
	public static function check( string $key, $value ): array {
		$f = SettingsRegistry::field( $key );
		if ( null === $f ) {
			return array( false, null, 'unknown' );
		}
		switch ( $f['type'] ) {
			case SettingsRegistry::TYPE_INT:
			case SettingsRegistry::TYPE_BOOL:
				if ( is_bool( $value ) && SettingsRegistry::TYPE_BOOL === $f['type'] ) {
					$value = (int) $value;
				}
				if ( ! is_int( $value ) && ! ( is_string( $value ) && preg_match( '/^-?\d+$/', trim( $value ) ) ) ) {
					return array( false, null, 'not_a_number' );
				}
				$value = (int) $value;
				if ( $value < $f['min'] || $value > $f['max'] ) {
					return array( false, null, 'out_of_range' );
				}
				return array( true, $value, '' );
			case SettingsRegistry::TYPE_DAYS:
				// A number (bit mask, as exported) or a list of ISO weekdays 1 to 7 (WP-CLI: "1,2,3,4,5").
				if ( is_array( $value ) ) {
					if ( count( array_filter( $value, static fn( $d ): bool => is_scalar( $d ) && 1 === preg_match( '/^[1-7]$/', trim( (string) $d ) ) ) ) !== count( $value ) ) {
						return array( false, null, 'unknown_day' );
					}
					$value = SettingsRegistry::days_mask( $value );
				}
				if ( ! is_int( $value ) && ! ( is_string( $value ) && preg_match( '/^\d+$/', trim( $value ) ) ) ) {
					return array( false, null, 'not_a_number' );
				}
				$value = (int) $value;
				return $value < $f['min'] || $value > $f['max'] ? array( false, null, 'out_of_range' ) : array( true, $value, '' );
			case SettingsRegistry::TYPE_EMAIL:
				if ( ! is_scalar( $value ) ) {
					return array( false, null, 'invalid_address' );
				}
				$clean = SettingsRegistry::clean( $key, $value );
				return '' === trim( (string) $value ) || '' !== $clean ? array( true, $clean, '' ) : array( false, null, 'invalid_address' );
			case SettingsRegistry::TYPE_TIMEZONE:
				if ( ! is_string( $value ) ) {
					return array( false, null, 'unknown_timezone' );
				}
				$clean = SettingsRegistry::clean( $key, $value );
				return '' === trim( $value ) || '' !== $clean ? array( true, $clean, '' ) : array( false, null, 'unknown_timezone' );
			case SettingsRegistry::TYPE_TEXT:
			case SettingsRegistry::TYPE_TEXTAREA:
				if ( ! is_string( $value ) ) {
					return array( false, null, 'not_text' );
				}
				if ( ( function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value ) ) > $f['max'] ) {
					return array( false, null, 'too_long' );
				}
				return array( true, SettingsRegistry::clean( $key, $value ), '' );
			case SettingsRegistry::TYPE_EMAILS:
				if ( ! is_scalar( $value ) ) {
					return array( false, null, 'invalid_address' );
				}
				// The same address twice is one address (as the form stores it), not an error.
				$parts = preg_split( '/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY );
				$given = array_unique( array_map( 'strtolower', is_array( $parts ) ? $parts : array() ) );
				$valid = array_filter( $given, static fn( string $a ): bool => false !== filter_var( $a, FILTER_VALIDATE_EMAIL ) );
				if ( count( $valid ) !== count( $given ) ) {
					return array( false, null, 'invalid_address' );
				}
				if ( count( $given ) > $f['max'] ) {
					return array( false, null, 'too_many' );
				}
				return array( true, SettingsRegistry::clean( $key, $value ), '' );
			case SettingsRegistry::TYPE_ROLES:
				if ( ! is_array( $value ) ) {
					return array( false, null, 'not_a_list' );
				}
				$clean = SettingsRegistry::clean( $key, $value );
				return count( $clean ) === count( array_unique( array_map( 'strval', $value ) ) ) ? array( true, $clean, '' ) : array( false, null, 'unknown_role' );
			case SettingsRegistry::TYPE_KINDS:
				if ( ! is_array( $value ) || count( $value ) !== count( array_filter( $value, 'is_string' ) ) ) {
					return array( false, null, 'not_a_list' );
				}
				if ( count( array_filter( $value, 'is_scalar' ) ) !== count( $value ) ) {
					// Nested lists or objects from a manipulated file are no kind (no "Array to string" warning).
					return array( false, null, 'unknown_kind' );
				}
				$clean = SettingsRegistry::clean( $key, $value );
				return count( $clean ) === count( array_unique( array_map( 'strval', $value ) ) ) ? array( true, $clean, '' ) : array( false, null, 'unknown_kind' );
		}
		return array( false, null, 'unknown' );
	}

	/**
	 * Reads an export document. Never writes.
	 *
	 * @param mixed $document Decoded JSON (array) or JSON text.
	 * @return array{values:array<string,mixed>,errors:array<string,string>,ignored:string[]}
	 */
	public static function parse( $document ): array {
		$result = array(
			'values'  => array(),
			'errors'  => array(),
			'ignored' => array(),
		);
		if ( is_string( $document ) ) {
			$document = json_decode( $document, true );
		}
		if ( ! is_array( $document ) || ! isset( $document['settings'] ) || ! is_array( $document['settings'] ) ) {
			$result['errors']['_file'] = 'not_a_settings_file';
			return $result;
		}
		if ( self::PLUGIN !== ( $document['plugin'] ?? '' ) ) {
			$result['errors']['_file'] = 'other_plugin';
			return $result;
		}
		if ( ! is_int( $document['format'] ?? null ) || $document['format'] < 1 ) {
			$result['errors']['_file'] = 'no_format';
			return $result;
		}
		if ( $document['format'] > SettingsRegistry::FORMAT ) {
			$result['errors']['_file'] = 'newer_format';
			return $result;
		}
		foreach ( $document['settings'] as $key => $value ) {
			$key = (string) $key;
			$f   = SettingsRegistry::field( $key );
			if ( null === $f || ! $f['export'] ) {
				$result['ignored'][] = $key;
				continue;
			}
			list( $ok, $clean, $code ) = self::check( $key, $value );
			if ( $ok ) {
				$result['values'][ $key ] = $clean;
			} else {
				$result['errors'][ $key ] = $code;
			}
		}
		return $result;
	}

	/**
	 * Keys whose value would change: key => array( old, new ).
	 *
	 * @return array<string,array{0:mixed,1:mixed}>
	 */
	public static function diff( array $current, array $incoming ): array {
		$out = array();
		foreach ( $incoming as $key => $value ) {
			if ( ( $current[ $key ] ?? null ) !== $value ) {
				$out[ $key ] = array( $current[ $key ] ?? null, $value );
			}
		}
		return $out;
	}

	/**
	 * Fields of $incoming whose new value would not take effect as given: key => array( reason, value in effect ).
	 * Reason "locked": an add-on locks the field (SET-WC-20), apply() leaves it as it is; "filtered": the value is
	 * written, but the filter workflow_captain_setting_<key> sets another one. Every preview (WP-CLI, import, country
	 * profile, setup assistant) says so instead of announcing a change that does not happen (final review P1/P3).
	 *
	 * @param array<string,mixed>      $incoming
	 * @param array<string,mixed>|null $current  Stored values; null reads them.
	 * @return array<string,array{0:string,1:mixed}>
	 */
	public static function held( array $incoming, ?array $current = null ): array {
		$current = $current ?? self::current();
		$out     = array();
		foreach ( $incoming as $key => $value ) {
			$key = (string) $key;
			$f   = SettingsRegistry::field( $key );
			if ( null === $f ) {
				continue;
			}
			if ( SettingsRegistry::locked( $key ) ) {
				$out[ $key ] = array( 'locked', SettingsRegistry::filtered( $key, array_key_exists( $key, $current ) ? $current[ $key ] : $f['default'] ) );
				continue;
			}
			$effective = SettingsRegistry::filtered( $key, $value );
			if ( $effective !== $value ) {
				$out[ $key ] = array( 'filtered', $effective );
			}
		}
		return $out;
	}

	/**
	 * The values without the locked fields: what apply() really writes.
	 *
	 * @param array<string,mixed> $values
	 * @return array<string,mixed>
	 */
	public static function writable( array $values ): array {
		return array_filter( $values, static fn( $key ): bool => ! SettingsRegistry::locked( (string) $key ), ARRAY_FILTER_USE_KEY );
	}

	/**
	 * Default values for one tab of the settings page, or for all fields.
	 *
	 * @return array<string,mixed>
	 */
	public static function reset_values( ?string $tab ): array {
		$defaults = self::defaults();
		if ( null === $tab || '' === $tab ) {
			return $defaults;
		}
		return array_intersect_key( $defaults, array_flip( SettingsRegistry::tab( $tab ) ) );
	}

	/**
	 * Writes values (already checked) to their options, keeps a backup of the previous values and records the change.
	 * Returns the changed keys.
	 *
	 * @param array<string,mixed> $values
	 * @return array<string,array{0:mixed,1:mixed}>
	 */
	public static function apply( array $values, string $source ): array {
		$current = self::current();
		// SET-WC-20: a field locked by an add-on (network default) is not changed by import, reset, undo or WP-CLI.
		foreach ( array_keys( $values ) as $key ) {
			if ( SettingsRegistry::locked( (string) $key ) ) {
				unset( $values[ $key ] );
			}
		}
		// S10: "delete data on uninstall" is switched on only with the typed word (form, or WP-CLI set --confirm, which
		// calls this with the source "cli"). Undo, import, reset, wizard and profiles never switch it on (round 2, P1).
		if ( 'cli' !== $source && 1 === ( $values['delete_data_on_uninstall'] ?? 0 ) && 1 !== ( $current['delete_data_on_uninstall'] ?? 0 ) ) {
			unset( $values['delete_data_on_uninstall'] );
		}
		$changed = self::diff( $current, $values );
		if ( array() === $changed ) {
			return array();
		}
		// "set": a fingerprint of each value this change wrote, so undo only reverts fields that still hold it (a later
		// form save or WP-CLI change is kept, final review P1). A fingerprint, not the value: no second copy of addresses.
		$set = array();
		foreach ( $changed as $key => $pair ) {
			$set[ $key ] = self::fingerprint( $pair[1] );
		}
		update_option(
			self::BACKUP_OPTION,
			array(
				'at'     => time(),
				'user'   => (int) get_current_user_id(),
				'source' => $source,
				'values' => $current,
				'set'    => $set,
			),
			false
		);
		$new = array_merge( $current, $values );
		// The audit hooks of the form would record the same change without its source.
		$hooked = Audit::watching_settings();
		if ( $hooked ) {
			Audit::watch_settings( false );
		}
		foreach ( SettingsRegistry::GROUPS as $option => $group ) {
			$own = array();
			foreach ( SettingsRegistry::keys( $option ) as $key ) {
				$own[ $key ] = $new[ $key ];
			}
			update_option( $option, $own, in_array( $option, Install::AUTOLOADED, true ) );
		}
		if ( $hooked ) {
			Audit::watch_settings( true );
		}
		$logged = array();
		foreach ( $changed as $key => $pair ) {
			// Addresses are personal data: the log names the field, not the value.
			$logged[ $key ] = in_array( SettingsRegistry::field( $key )['type'], array( SettingsRegistry::TYPE_EMAILS, SettingsRegistry::TYPE_EMAIL ), true ) ? array( '…', '…' ) : $pair;
		}
		Audit::record( 'settings_' . $source, $logged );
		return $changed;
	}

	/** @return array{at:int,user:int,source:string,values:array}|null The backup that undo would restore. */
	public static function backup(): ?array {
		$b = function_exists( 'get_option' ) ? get_option( self::BACKUP_OPTION, null ) : null;
		if ( ! is_array( $b ) || ! isset( $b['at'], $b['values'] ) || ! is_array( $b['values'] ) ) {
			return null;
		}
		if ( (int) $b['at'] >= time() - self::BACKUP_DAYS * 86400 ) {
			return $b;
		}
		// The backup holds the recipient addresses: after the undo period it is removed, not only hidden.
		if ( function_exists( 'delete_option' ) ) {
			delete_option( self::BACKUP_OPTION );
		}
		return null;
	}

	/**
	 * Deletes a backup that can no longer be restored (daily maintenance). It may hold the notification addresses,
	 * so it should not outlive the 30 days the page promises (P3).
	 */
	public static function purge_expired_backup(): bool {
		if ( ! function_exists( 'get_option' ) || false === get_option( self::BACKUP_OPTION, false ) || null !== self::backup() ) {
			return false;
		}
		delete_option( self::BACKUP_OPTION );
		return true;
	}

	/** Fingerprint of a stored value (keyed hash where WordPress is loaded): compares without keeping the value. */
	public static function fingerprint( $value ): string {
		$text = function_exists( 'wp_json_encode' ) ? (string) wp_json_encode( $value ) : (string) json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- fallback outside WordPress (tests).
		return function_exists( 'wp_hash' ) ? wp_hash( $text ) : hash( 'sha256', $text );
	}

	/**
	 * What undo would do, without writing: "revert" key => array( current, restored ) for the fields the last change
	 * set and that still hold that value; "kept" key => array( current, value before the change ) for fields changed
	 * again since then, which undo leaves alone; "locked" the same for fields an add-on locks. A backup from before
	 * this distinction (no "set") restores every differing field, as before. Null when there is nothing to undo.
	 *
	 * @param array<string,mixed>|null $current Stored values; null reads them.
	 * @return array{revert:array<string,array{0:mixed,1:mixed}>,kept:array<string,array{0:mixed,1:mixed}>,locked:array<string,array{0:mixed,1:mixed}>}|null
	 */
	public static function undo_plan( ?array $current = null ): ?array {
		$b = self::backup();
		if ( null === $b ) {
			return null;
		}
		$current = $current ?? self::current();
		$set     = isset( $b['set'] ) && is_array( $b['set'] ) ? $b['set'] : null;
		$plan    = array(
			'revert' => array(),
			'kept'   => array(),
			'locked' => array(),
		);
		foreach ( $b['values'] as $key => $value ) {
			$key = (string) $key;
			if ( ! array_key_exists( $key, $current ) || ( null !== $set && ! isset( $set[ $key ] ) ) ) {
				continue; // Not part of the register any more, or not changed by the last import, reset or profile.
			}
			list( $ok, $clean ) = self::check( $key, $value );
			if ( ! $ok || $clean === $current[ $key ] ) {
				continue;
			}
			if ( SettingsRegistry::locked( $key ) ) {
				$plan['locked'][ $key ] = array( $current[ $key ], $clean );
			} elseif ( null !== $set && ! hash_equals( (string) $set[ $key ], self::fingerprint( $current[ $key ] ) ) ) {
				$plan['kept'][ $key ] = array( $current[ $key ], $clean );
			} else {
				$plan['revert'][ $key ] = array( $current[ $key ], $clean );
			}
		}
		return $plan;
	}

	/**
	 * Restores the backup once: only the fields of undo_plan()'s "revert". Returns the changed keys, or null when there
	 * is nothing to undo. With an empty "revert" nothing is written and the backup is kept.
	 */
	public static function undo(): ?array {
		$plan = self::undo_plan();
		if ( null === $plan ) {
			return null;
		}
		$values = array();
		foreach ( $plan['revert'] as $key => $pair ) {
			$values[ $key ] = $pair[1];
		}
		if ( array() === $values ) {
			return array(); // Nothing to restore: the backup is kept, like WP-CLI and the settings page (recheck P1).
		}
		$changed = self::apply( $values, 'undo' );
		delete_option( self::BACKUP_OPTION );
		return $changed;
	}
}
