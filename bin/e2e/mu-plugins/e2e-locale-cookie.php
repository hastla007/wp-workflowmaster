<?php
/**
 * Plugin Name: E2E language from a cookie (test site only, never ship)
 * The accessibility audit (bin/e2e/a11y-audit.js) checks every page in several languages in one run: the cookie
 * wfc_a11y_locale (e.g. de_DE, de_DE_formal) sets the locale of the request, also of logged-out pages and of the admin.
 */
$e2e_locale = static function ( $locale ) {
	$cookie = isset( $_COOKIE['wfc_a11y_locale'] ) ? preg_replace( '/[^A-Za-z_]/', '', (string) $_COOKIE['wfc_a11y_locale'] ) : '';
	return '' !== $cookie ? $cookie : $locale;
};
add_filter( 'locale', $e2e_locale, 99 );
add_filter( 'determine_locale', $e2e_locale, 99 );
add_filter( 'get_user_locale', $e2e_locale, 99 );
add_filter(
	'get_available_languages',
	static function ( $languages ) {
		return array_values( array_unique( array_merge( (array) $languages, array( 'de_DE', 'de_DE_formal' ) ) ) );
	}
);
