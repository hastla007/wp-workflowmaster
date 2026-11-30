<?php
/**
 * Where an envelope (stored event or run context) names a WordPress user (R-12.5, C-13): as actor (actor_user_id), as
 * object (subject of type "user") or in a data field whose name ends in "user_id" (for example customer_user_id of
 * WooCommerce or author_user_id of WordPress; the same fields notify.user can address).
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain\Privacy;

defined( 'ABSPATH' ) || exit;

final class UserRef {

	/** Not found. */
	const NONE = 0;
	/** Only as actor: removing actor_user_id is enough. */
	const ACTOR = 1;
	/** As object or in data: actor and data are cleared (like affiliate.affiliate.erased). */
	const OBJECT = 2;

	/** How $envelope names user $user_id: NONE, ACTOR or OBJECT (OBJECT wins over ACTOR). */
	public static function find( array $envelope, int $user_id ): int {
		if ( $user_id <= 0 ) {
			return self::NONE;
		}
		$id      = (string) $user_id;
		$subject = is_array( $envelope['subject'] ?? null ) ? $envelope['subject'] : array();
		if ( 'user' === (string) ( $subject['type'] ?? '' ) && self::same( $subject['id'] ?? null, $id ) ) {
			return self::OBJECT;
		}
		foreach ( is_array( $envelope['data'] ?? null ) ? $envelope['data'] : array() as $name => $value ) {
			if ( self::is_user_field( (string) $name ) && self::same( $value, $id ) ) {
				return self::OBJECT;
			}
		}
		return self::same( $envelope['actor_user_id'] ?? null, $id ) ? self::ACTOR : self::NONE;
	}

	/** A data field that holds a user ID: its name ends in "user_id" (as notify.user's user_field, data.…_user_id). */
	public static function is_user_field( string $name ): bool {
		return 1 === preg_match( '/^[a-z0-9_]*user_id$/', $name );
	}

	/**
	 * LIKE patterns that find every JSON text with a "…user_id" field of this user (as number or string). Only a
	 * prefilter: find() decides. JSON written by json_encode has no blanks between key and value.
	 *
	 * @return list<string>
	 */
	public static function like_patterns( int $user_id ): array {
		return array( '%user_id":' . $user_id . ',%', '%user_id":' . $user_id . '}%', '%user_id":"' . $user_id . '"%' );
	}

	/** An integer or a string of digits equal to $id; never true/false or a float. */
	private static function same( $value, string $id ): bool {
		return ( is_int( $value ) || ( is_string( $value ) && 1 === preg_match( '/^[0-9]+$/', $value ) ) ) && (string) $value === $id;
	}
}
