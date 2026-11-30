<?php
/**
 * Window title of a part of an admin page (WF-SET-15, WF-BUILDER-09; WCAG 2.4.2): the tabs of the settings, a run,
 * the workflow editor and the steps of the setup assistant are their own views, but WordPress names them all after the
 * menu entry ("Settings ‹ Site — WordPress"). The title is the first thing a screen reader says after a page load,
 * so the part comes first: "Execution ‹ Settings ‹ Site — WordPress".
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain\Admin;

defined( 'ABSPATH' ) || exit;

final class PageTitle {

	/** "$part ‹ $title"; the title unchanged without a part. WordPress escapes the result when it prints it. */
	public static function prefix( string $title, string $part ): string {
		$part = trim( wp_strip_all_tags( $part ) );
		return '' === $part ? $title : $part . ' ‹ ' . $title;
	}

	/**
	 * Puts the part returned by $part in front of the title of the admin page $slug. $part runs only on that page, once
	 * WordPress builds the title (after the request has been checked), and may return ''.
	 *
	 * @param callable():string $part
	 */
	public static function register( string $slug, callable $part ): void {
		add_filter(
			'admin_title',
			static function ( $title ) use ( $slug, $part ) {
				$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- names the page only.
				return $slug === $page ? self::prefix( (string) $title, (string) $part() ) : $title;
			}
		);
	}
}
