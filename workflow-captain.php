<?php
/**
 * Plugin Name:       Workflow Captain
 * Plugin URI:        https://github.com/hastla007/wp-workflowmaster
 * Description:       Automatisierungsbaukasten der Captain Suite. Diese Fassung enthält den Ereignis-Abnehmer (Consumer): Speicher, Wiederholung, Schleifenschutz und die Anmeldeschnittstelle für Adapter.
 * Version:           0.2.0
 * Requires at least: 7.0
 * Requires PHP:      8.5
 * Author:            Captain Suite
 * Text Domain:       workflow-captain
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

defined( 'ABSPATH' ) || exit;

/*
 * Minimum platform (MINVER-1): PHP 8.5 and WordPress 7.0. Below that only a notice is loaded and activation is
 * refused; the stored data stays untouched. Checked before anything else, so this part must parse on old PHP.
 */
require_once __DIR__ . '/src/Requirements.php';
if ( array() !== \WorkflowCaptain\Requirements::unmet( PHP_VERSION, (string) get_bloginfo( 'version' ) ) ) {
	\WorkflowCaptain\Requirements::refuse( __FILE__, PHP_VERSION, (string) get_bloginfo( 'version' ) );
	return;
}

define( 'WORKFLOW_CAPTAIN_VERSION', '0.2.0' );
define( 'WORKFLOW_CAPTAIN_DB_VERSION', '5' );
/*
 * Version of the interface at which adapters register (docs/SPEC-suite-events.md, R-13.7; name confirmed in F-03 on 30.11.2026).
 * Independent of the plugin version. MAJOR = generation of the adapter interface, MINOR rises when methods or hooks are
 * added. The specification is stable since 1.0.0 (R-13.2): changes follow R-13.1, removals need a deprecation per R-3.7.
 */
define( 'WORKFLOW_CAPTAIN_CONTRACT_VERSION', '0.2.0' );
define( 'WORKFLOW_CAPTAIN_FILE', __FILE__ );
define( 'WORKFLOW_CAPTAIN_PATH', plugin_dir_path( __FILE__ ) );

// Own PSR-4 autoloader: the plugin needs no Composer at runtime.
spl_autoload_register(
	static function ( string $class ): void {
		if ( ! str_starts_with( $class, 'WorkflowCaptain\\' ) ) {
			return;
		}
		$file = WORKFLOW_CAPTAIN_PATH . 'src/' . str_replace( '\\', '/', substr( $class, 16 ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * Status of Workflow Captain for one product, for the admin of a core plugin (counts and links only).
 *
 * @since 0.2.0
 * @return array<string,mixed>|null Null before Workflow Captain has booted.
 */
function workflow_captain_status_for( string $product ): ?array {
	if ( ! did_action( 'workflow_captain_loaded' ) ) {
		return null;
	}
	$plugin = \WorkflowCaptain\Plugin::instance();
	return \WorkflowCaptain\SuiteStatus::for_product( $product, $plugin->adapters(), $plugin->store(), $plugin->engine()->store() );
}

register_activation_hook( __FILE__, array( '\WorkflowCaptain\Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\WorkflowCaptain\Install', 'deactivate' ) );
add_filter( 'wpmu_drop_tables', array( '\WorkflowCaptain\Install', 'drop_site_tables' ), 10, 1 );
// After WordPress has created the new site's own tables (priority 10) and its roles.
add_action( 'wp_initialize_site', array( '\WorkflowCaptain\Install', 'initialize_site' ), 200, 1 );

add_action(
	'plugins_loaded',
	static function (): void {
		\WorkflowCaptain\Plugin::instance()->boot();
	}
);

// English source strings; German as de_DE (du) and de_DE_formal (Sie) in languages/ (SET-WC-06, decision S4).
// Translations from translate.wordpress.org in wp-content/languages/plugins/ take precedence.
add_action(
	'init',
	static function (): void {
		load_plugin_textdomain( 'workflow-captain', false, dirname( plugin_basename( WORKFLOW_CAPTAIN_FILE ) ) . '/languages' );
		// Other German locales (de_AT, de_CH, de_CH_informal …) have no file of their own; WordPress would show English.
		// "informal" variants get du (de_DE), all others Sie (de_DE_formal), round 2 P6. Own files still win.
		$locale = determine_locale();
		if ( ! is_textdomain_loaded( 'workflow-captain' ) && str_starts_with( $locale, 'de_' ) ) {
			load_textdomain( 'workflow-captain', WORKFLOW_CAPTAIN_PATH . 'languages/workflow-captain-' . \WorkflowCaptain\Plugin::german_fallback( $locale ) . '.mo', $locale );
		}
	},
	0
);
