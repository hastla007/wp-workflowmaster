<?php
/**
 * Child process for final review P6-3: which calls Plugin::schedule_events_on_init() makes on a front-end page, in the
 * admin, in cron and in WP-CLI, with Action Scheduler present. Argument: frontend, admin, cron or cli.
 * Prints the calls as JSON. Called by tests/engine-tests.php.
 *
 * @package WorkflowCaptain
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'WORKFLOW_CAPTAIN_PATH', dirname( __DIR__, 2 ) . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
$wfc_where = $argv[1] ?? 'frontend';
if ( 'cli' === $wfc_where ) {
	define( 'WP_CLI', true );
}

spl_autoload_register(
	static function ( string $class ): void {
		$file = WORKFLOW_CAPTAIN_PATH . 'src/' . str_replace( '\\', '/', substr( $class, 16 ) ) . '.php';
		if ( str_starts_with( $class, 'WorkflowCaptain\\' ) && is_readable( $file ) ) {
			require_once $file;
		}
	}
);

$GLOBALS['calls'] = array();
function is_admin() {
	return 'admin' === $GLOBALS['wfc_where'];
}
function wp_doing_cron() {
	return 'cron' === $GLOBALS['wfc_where'];
}
function add_filter( $hook, $callback ) {
	return true;
}
function did_action( $hook ) {
	return 0;
}
function doing_action( $hook ) {
	return 'init' === $hook;
}
function wp_next_scheduled( $hook ) {
	$GLOBALS['calls'][] = 'wp_next_scheduled:' . $hook;
	return 'workflow_captain_daily_maintenance' === $hook ? 123 : false;
}
function wp_clear_scheduled_hook( $hook ) {
	$GLOBALS['calls'][] = 'wp_clear_scheduled_hook:' . $hook;
}
function wp_schedule_event( $time, $recurrence, $hook ) {
	$GLOBALS['calls'][] = 'wp_schedule_event:' . $hook;
}
function as_schedule_recurring_action( ...$args ) {
	$GLOBALS['calls'][] = 'as_schedule_recurring_action';
}
function as_next_scheduled_action( ...$args ) {
	$GLOBALS['calls'][] = 'as_next_scheduled_action';
	return 456;
}

\WorkflowCaptain\Plugin::schedule_events_on_init();
echo json_encode( $GLOBALS['calls'] );
