<?php
/**
 * Plugin Name: Screenreader test helpers (test site only, never ship)
 * Description: For the manual screen reader test (docs/SCREENREADER-TEST.md): locks one setting, sets one by a filter,
 * names the source and adds a page under Tools with the unsubscribe links and a button that fills the change log.
 *
 * Install: copy this file into wp-content/mu-plugins/ of the TEST site. Remove: delete the file there again (the
 * settings show their stored values again at once; the test entries stay in the change log until they age out).
 * Never on a live site: the locks change what the settings page shows and saves.
 *
 * - "Run time per worker pass in seconds" (max_seconds) and "Sender name" (sender_name) are locked via
 *   workflow_captain_setting_locked_v1; their values in effect are 30 and "Testshop (gesperrt)". "batch", "max_site" and
 *   "max_workflow" stay editable: their help texts are part of the test (SET-WC-26).
 * - "Catch-up limit in hours" (catch_up_hours) is only set by a filter to 48, not locked (note "Festgelegt von …").
 * - workflow_captain_setting_source_v1 names "der Netzwerkverwaltung" as the source of all three.
 *
 * @package WorkflowCaptain
 */

defined( 'ABSPATH' ) || exit;

const WFC_SR_TEST_LOCKED = array( 'max_seconds', 'sender_name' );

add_filter(
	'workflow_captain_setting_locked_v1',
	static function ( $locked, $key ) {
		return in_array( $key, WFC_SR_TEST_LOCKED, true ) ? true : $locked;
	},
	10,
	2
);

add_filter(
	'workflow_captain_setting_source_v1',
	static function ( $source, $key ) {
		return in_array( $key, array( 'max_seconds', 'sender_name', 'catch_up_hours' ), true ) ? 'der Netzwerkverwaltung' : $source;
	},
	10,
	2
);

add_filter( 'workflow_captain_setting_max_seconds', static fn() => 30 );
add_filter( 'workflow_captain_setting_sender_name', static fn() => 'Testshop (gesperrt)' );
add_filter( 'workflow_captain_setting_catch_up_hours', static fn() => 48 );

/*
 * Tools → "Screenreader-Test": the unsubscribe links of the test recipient (user "sr-empfaenger") and a button that
 * writes 30 entries into the change log, so that its page links ("Ältere Einträge") appear.
 */
add_action(
	'admin_menu',
	static function () {
		add_management_page( 'Screenreader-Test', 'Screenreader-Test', 'manage_workflow_captain', 'wfc-screenreader-test', 'wfc_sr_test_page' );
	}
);

add_action(
	'admin_post_wfc_sr_test_fill_log',
	static function () {
		if ( ! current_user_can( 'manage_workflow_captain' ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		check_admin_referer( 'wfc_sr_test_fill_log' );
		if ( class_exists( '\WorkflowCaptain\Audit' ) ) {
			for ( $i = 0; $i < 30; $i++ ) {
				\WorkflowCaptain\Audit::record( 'settings', array( 'max_site' => array( 5, 6 ) ) );
			}
		}
		wp_safe_redirect( admin_url( 'tools.php?page=wfc-screenreader-test&filled=1' ) );
		exit;
	}
);

/** The page under Tools; plain markup of WordPress, nothing of the plugin under test. */
function wfc_sr_test_page(): void {
	$user = get_user_by( 'login', 'sr-empfaenger' );
	echo '<div class="wrap"><h1>Screenreader-Test</h1>';
	if ( isset( $_GET['filled'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		echo '<div class="notice notice-success"><p>30 Einträge geschrieben.</p></div>';
	}
	echo '<h2>Abmelde-Links</h2>';
	if ( false === $user || ! class_exists( '\WorkflowCaptain\Unsubscribe' ) ) {
		echo '<p>Es gibt keinen Benutzer „sr-empfaenger“. Bitte zuerst anlegen (siehe Protokoll, Vorbereitung).</p>';
	} else {
		$links = array(
			'Gültiger Link für sr-empfaenger' => \WorkflowCaptain\Unsubscribe::url( (int) $user->ID ),
			'Link einer Testnachricht'         => \WorkflowCaptain\Unsubscribe::test_url(),
			'Ungültiger Link'                  => add_query_arg( array( 'action' => \WorkflowCaptain\Unsubscribe::ACTION, 'u' => (int) $user->ID, 't' => 'falsch' ), admin_url( 'admin-post.php' ) ),
		);
		echo '<p>In einem privaten Fenster öffnen (nicht angemeldet). Adresse kopieren: Rechtsklick bzw. Kontextmenü auf den Link.</p><ul>';
		foreach ( $links as $label => $url ) {
			echo '<li><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></li>';
		}
		echo '</ul>';
		if ( \WorkflowCaptain\Unsubscribe::is_unsubscribed( (int) $user->ID ) ) {
			echo '<p>sr-empfaenger ist bereits abgemeldet. Für einen neuen Durchgang: Benutzer löschen und neu anlegen.</p>';
		}
	}
	echo '<h2>Änderungsprotokoll füllen</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wfc_sr_test_fill_log">';
	wp_nonce_field( 'wfc_sr_test_fill_log' );
	echo '<p><button class="button">30 Testeinträge schreiben</button></p></form></div>';
}
