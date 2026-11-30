<?php
/**
 * Child process for the locale switch tests (final review P5-1): a small model of the translation loading of
 * WordPress 6.7+ (just-in-time loading by exact locale, switch_to_locale() unloads and reloads every domain and then
 * fires change_locale), the plugin's init and change_locale hooks and the unsubscribe page and line.
 *
 * Prints one JSON object with the texts seen. Called by tests/i18n-tests.php.
 *
 * @package WorkflowCaptain
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'WORKFLOW_CAPTAIN_PATH', dirname( __DIR__, 2 ) . '/' );

spl_autoload_register(
	static function ( string $class ): void {
		$file = WORKFLOW_CAPTAIN_PATH . 'src/' . str_replace( '\\', '/', substr( $class, 16 ) ) . '.php';
		if ( str_starts_with( $class, 'WorkflowCaptain\\' ) && is_readable( $file ) ) {
			require_once $file;
		}
	}
);

$GLOBALS['site_locale']  = $argv[1] ?? 'en_US';
$GLOBALS['user_locales'] = array( 2 => 'de_AT', 3 => 'de_CH_informal', 4 => 'de_DE_formal', 5 => '' );
$GLOBALS['locales']      = array( $GLOBALS['site_locale'] );
$GLOBALS['l10n']         = array();
$GLOBALS['hooks']        = array();

function add_action( $hook, $callback, $priority = 10 ) {
	$GLOBALS['hooks'][ $hook ][] = $callback;
	return true;
}
function do_action( $hook, ...$args ) {
	foreach ( $GLOBALS['hooks'][ $hook ] ?? array() as $callback ) {
		$callback( ...$args );
	}
}
function determine_locale() {
	return end( $GLOBALS['locales'] );
}
function get_user_locale( $user_id ) {
	$locale = $GLOBALS['user_locales'][ $user_id ] ?? '';
	return '' !== $locale ? $locale : $GLOBALS['site_locale'];
}
/** Loads the .l10n.php next to the .mo, as WordPress prefers it. */
function load_textdomain( $domain, $mofile, $locale = null ) {
	$php = substr( $mofile, 0, -3 ) . '.l10n.php';
	if ( ! is_readable( $php ) ) {
		return false;
	}
	$GLOBALS['l10n'][ $domain ] = ( require $php )['messages'];
	return true;
}
function unload_textdomain( $domain, $reloadable = false ) {
	unset( $GLOBALS['l10n'][ $domain ] );
	return true;
}
function is_textdomain_loaded( $domain ) {
	return isset( $GLOBALS['l10n'][ $domain ] ) && false !== $GLOBALS['l10n'][ $domain ];
}
/** Just in time: only a file named exactly after the current locale; nothing found leaves an empty placeholder. */
function translations( $domain ) {
	if ( ! isset( $GLOBALS['l10n'][ $domain ] ) ) {
		$file = WORKFLOW_CAPTAIN_PATH . 'languages/' . $domain . '-' . determine_locale() . '.mo';
		if ( ! load_textdomain( $domain, $file ) ) {
			$GLOBALS['l10n'][ $domain ] = false;
		}
	}
	return $GLOBALS['l10n'][ $domain ] ?: array();
}
function __( $text, $domain = 'default' ) {
	$messages = translations( $domain );
	return isset( $messages[ $text ] ) && '' !== $messages[ $text ] ? $messages[ $text ] : $text;
}
function esc_html__( $text, $domain = 'default' ) {
	return __( $text, $domain );
}
function esc_html( $text ) {
	return (string) $text;
}
function esc_attr( $text ) {
	return (string) $text;
}
function esc_url( $url ) {
	return (string) $url;
}
function change_locale( $locale ) {
	foreach ( array_keys( $GLOBALS['l10n'] ) as $domain ) {
		unload_textdomain( $domain, true );
		translations( $domain );
	}
	do_action( 'change_locale', $locale );
}
function switch_to_locale( $locale ) {
	$GLOBALS['locales'][] = $locale;
	change_locale( $locale );
	return true;
}
function switch_to_user_locale( $user_id ) {
	return switch_to_locale( get_user_locale( $user_id ) );
}
function restore_previous_locale() {
	array_pop( $GLOBALS['locales'] );
	change_locale( determine_locale() );
	return determine_locale();
}
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . $path;
}
function add_query_arg( $args, $url ) {
	return $url . '?' . http_build_query( $args );
}
function absint( $value ) {
	return abs( (int) $value );
}
function wp_unslash( $value ) {
	return $value;
}
function sanitize_text_field( $value ) {
	return trim( (string) $value );
}
function get_userdata( $user_id ) {
	return isset( $GLOBALS['user_locales'][ $user_id ] ) ? (object) array( 'ID' => $user_id ) : false;
}
function wp_die( $message, $title = '', $args = array() ) {
	$GLOBALS['page'] = $message;
}

// The two hooks of workflow-captain.php (that file stops early below PHP 8.5; i18n-tests.php checks it registers them).
add_action(
	'init',
	static function (): void {
		\WorkflowCaptain\Plugin::load_german_fallback( determine_locale() );
	}
);
add_action( 'change_locale', array( '\WorkflowCaptain\Plugin', 'load_german_fallback' ) );
do_action( 'init' );

$out = array( 'site' => __( 'Unsubscribe', 'workflow-captain' ) );

// The unsubscribe page in the recipient's language.
$_SERVER['REQUEST_METHOD'] = 'GET';
foreach ( array( 2, 3, 4, 5 ) as $user_id ) {
	$_REQUEST = array(
		'u' => (string) $user_id,
		't' => \WorkflowCaptain\Unsubscribe::token( $user_id ),
	);
	$GLOBALS['page'] = '';
	\WorkflowCaptain\Unsubscribe::handle();
	$out[ 'page_' . $user_id ] = $GLOBALS['page'];
	restore_previous_locale();
}

// The link line of a promotional message.
$directory = new \WorkflowCaptain\Engine\WpDirectory();
foreach ( array( 'de_AT', 'de_CH', 'de_CH_informal', 'de_DE', 'en_US' ) as $locale ) {
	$out[ 'line_' . $locale ] = $directory->unsubscribe_line( 'X', $locale );
}
$out['after'] = __( 'Unsubscribe', 'workflow-captain' );

echo json_encode( $out );
