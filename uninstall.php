<?php
/**
 * Removes tables, options and capabilities of Workflow Captain on every site whose operator switched on
 * „Daten beim Löschen entfernen“ (SET-WC-05, E-S6); on all other sites only the worker plan is cleared.
 *
 * @package WorkflowCaptain
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

define( 'WORKFLOW_CAPTAIN_PATH', __DIR__ . '/' );
if ( ! defined( 'WORKFLOW_CAPTAIN_DB_VERSION' ) ) {
	define( 'WORKFLOW_CAPTAIN_DB_VERSION', '7' );
}
require_once __DIR__ . '/src/Store/EventStore.php';
require_once __DIR__ . '/src/Store/WpdbEventStore.php';
require_once __DIR__ . '/src/Engine/EngineStore.php';
require_once __DIR__ . '/src/Engine/WpdbEngineStore.php';
require_once __DIR__ . '/src/Install.php';
require_once __DIR__ . '/src/Migrator.php';
// Install::uninstall_site() ends with deactivate_site(), which clears the worker plan; the plugin's autoloader is not loaded here.
require_once __DIR__ . '/src/Scheduler.php';

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $workflow_captain_blog_id ) {
		switch_to_blog( (int) $workflow_captain_blog_id );
		try {
			\WorkflowCaptain\Install::uninstall_site();
		} finally {
			restore_current_blog();
		}
	}
} else {
	\WorkflowCaptain\Install::uninstall_site();
}
