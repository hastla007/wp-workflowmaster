<?php
/**
 * Owner decisions of 23.11.2026 on the settings findings: SET-WC-29 (privacy of notice recipients and the settings
 * backup), SET-WC-30 (one right for all settings pages), SET-WC-35 (autoload no for every option), SET-WC-36 (WP-CLI
 * process uses the batch setting).
 *
 * @package WorkflowCaptain
 */

use WorkflowCaptain\Privacy\Privacy;

echo "\n# Decisions SET-WC-29/-30/-35/-36\n";

check( 'SET-WC-29 an address is found in a comma list regardless of case and spaces', Privacy::in_list( 'a@x.example, Shop@X.example', 'shop@x.example' ) && ! Privacy::in_list( 'a@x.example', 'b@x.example' ) && ! Privacy::in_list( 'a@x.example', '' ) );
check( 'SET-WC-29 erasing keeps the other addresses in the stored form', 'a@x.example, c@x.example' === Privacy::without( 'a@x.example, B@x.example, c@x.example', 'b@x.example' ) && '' === Privacy::without( 'b@x.example', 'B@X.example' ) );
$wfc_priv = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Privacy/Privacy.php' );
check( 'SET-WC-29 exporter and eraser are registered for the notice recipients and cover the settings backup', str_contains( $wfc_priv, "\$exporters['workflow-captain-settings']" ) && str_contains( $wfc_priv, "\$erasers['workflow-captain-settings']" ) && 2 === substr_count( $wfc_priv, 'SettingsTransfer::BACKUP_OPTION, null' ) );
$wfc_sp = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/SettingsPage.php' );
check( 'SET-WC-30 saving any settings group needs manage_workflow_captain (filter option_page_capability_<group>)', str_contains( $wfc_sp, "add_filter( 'option_page_capability_' . \$group, array( self::class, 'settings_capability' ) )" ) && 'manage_workflow_captain' === \WorkflowCaptain\Admin\SettingsPage::settings_capability() && ! preg_match( "/current_user_can\\(\\s*'manage_options'/", $wfc_sp ) );
$wfc_all = '';
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WORKFLOW_CAPTAIN_PATH . 'src' ) ) as $wfc_f ) {
	if ( str_ends_with( (string) $wfc_f, '.php' ) ) {
		$wfc_all .= (string) file_get_contents( (string) $wfc_f );
	}
}
preg_match_all( '/\bupdate_option\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)/s', $wfc_all, $wfc_m );
// Final review P6-3 (decision of the owner 30.11.2026): only the five options of Install::AUTOLOADED are written autoloaded.
$wfc_hot  = '/(Install::DB_OPTION|self::DB_OPTION|EmergencyPause::OPTION|self::OPTION,\s*\$active|Settings::OPTION|ADAPTERS_OPTION|SEEN_OPTION)/';
$wfc_auto = array_filter( $wfc_m[0], static fn( $c ) => ! preg_match( '/,\s*false\s*\)$/', $c ) && ! ( preg_match( '/,\s*true\s*\)$/', $c ) && preg_match( $wfc_hot, $c ) ) && ! str_contains( $c, 'AUTOLOADED, true )' ) );
check( 'SET-WC-35 every update_option of the core passes autoload false, except the five autoloaded options (P6-3)' . ( $wfc_auto ? ': ' . implode( ' | ', array_map( static fn( $c ) => substr( preg_replace( '/\s+/', ' ', $c ), 0, 80 ), $wfc_auto ) ) : '' ), array() === $wfc_auto );
check( 'SET-WC-35 the settings options are created non-autoloaded before options.php can create them', str_contains( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Install.php' ), 'wp_set_options_autoload( $names, false )' ) );
check( 'P6-3 exactly five options are autoloaded: schema version, emergency pause, settings, adapters, registered connectors', array( 'workflow_captain_db_version', 'workflow_captain_emergency_pause', 'workflow_captain_settings', 'workflow_captain_adapters', 'workflow_captain_connectors_registered' ) === \WorkflowCaptain\Install::AUTOLOADED && \WorkflowCaptain\Install::DB_OPTION === \WorkflowCaptain\Install::AUTOLOADED[0] && \WorkflowCaptain\EmergencyPause::OPTION === \WorkflowCaptain\Install::AUTOLOADED[1] && \WorkflowCaptain\Settings::OPTION === \WorkflowCaptain\Install::AUTOLOADED[2] && \WorkflowCaptain\Plugin::ADAPTERS_OPTION === \WorkflowCaptain\Install::AUTOLOADED[3] && \WorkflowCaptain\Connector\ConnectorRegistry::SEEN_OPTION === \WorkflowCaptain\Install::AUTOLOADED[4] );
$wfc_inst = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Install.php' );
check( 'P6-3 an updated site switches the five options without a schema change (maybe_upgrade, settings group not switched off)', str_contains( $wfc_inst, "self::grant_admin_caps();\n\t\tself::autoload_hot_options();" ) && str_contains( $wfc_inst, 'array_diff( array_keys( SettingsRegistry::GROUPS ), self::AUTOLOADED )' ) && str_contains( $wfc_inst, 'wp_set_options_autoload( $missing, true )' ) );
check( 'SET-WC-36 wp workflow-captain process without --limit uses the batch setting', str_contains( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Cli/Command.php' ), "\$assoc['limit'] ?? \\WorkflowCaptain\\Settings::get()['batch']" ) );

check( 'Decision 24.11.2026: sender and reply-to address are named in the export, case-insensitive', array( 'Sender address of the messages', 'Reply-to address of the messages' ) === Privacy::sender_roles( array( 'sender_email' => 'Shop@X.example', 'reply_to' => 'shop@x.example' ), ' shop@x.example ' ) && array() === Privacy::sender_roles( array( 'sender_email' => 'a@x.example', 'reply_to' => '' ), 'b@x.example' ) && array() === Privacy::sender_roles( array( 'sender_email' => '', 'reply_to' => '' ), '' ) );
check( 'Decision 24.11.2026: the eraser keeps the sender settings and reports them as retained', str_contains( $wfc_priv, "'items_retained' => \$kept" ) && ! preg_match( '/update_option\(\s*\\\\?WorkflowCaptain\\\\Messages::OPTION/', $wfc_priv ) );

// P1-1/P3-1: a former sender or reply-to address kept in the settings backup for "undo" is exported and erased there.
$wfc_bk_saved = array_intersect_key( $GLOBALS['wfc_test_options'], array_flip( array( \WorkflowCaptain\Messages::OPTION, \WorkflowCaptain\Notifications::OPTION, \WorkflowCaptain\SettingsTransfer::BACKUP_OPTION ) ) );
$GLOBALS['wfc_test_options'][ \WorkflowCaptain\Messages::OPTION ]                = array( 'sender_email' => 'shop@example.org', 'reply_to' => '' );
$GLOBALS['wfc_test_options'][ \WorkflowCaptain\Notifications::OPTION ]           = array( 'recipients' => 'ops@example.org' );
$GLOBALS['wfc_test_options'][ \WorkflowCaptain\SettingsTransfer::BACKUP_OPTION ] = array( 'at' => time() - 60, 'user' => 1, 'source' => 'setup', 'values' => array( 'sender_email' => 'Old@Example.org', 'reply_to' => 'old@example.org', 'recipients' => 'ops@example.org' ) );
$wfc_bk_export = Privacy::export_settings( 'old@example.org' );
check( 'P1-1 the export names a sender or reply-to address in the settings backup', 1 === count( $wfc_bk_export['data'] ) && str_contains( (string) $wfc_bk_export['data'][0]['data'][1]['value'], 'backup' ) );
$wfc_bk_erase = Privacy::erase_settings( 'old@example.org' );
$wfc_bk       = $GLOBALS['wfc_test_options'][ \WorkflowCaptain\SettingsTransfer::BACKUP_OPTION ]['values'];
check( 'P1-1 erasure clears sender and reply-to address in the backup, so undo cannot bring them back', true === $wfc_bk_erase['items_removed'] && false === $wfc_bk_erase['items_retained'] && '' === $wfc_bk['sender_email'] && '' === $wfc_bk['reply_to'] && 'ops@example.org' === $wfc_bk['recipients'] );
check( 'P1-1 after erasure the export finds the address no more', array() === Privacy::export_settings( 'old@example.org' )['data'] );
$GLOBALS['wfc_test_options'][ \WorkflowCaptain\SettingsTransfer::BACKUP_OPTION ]['values']['sender_email'] = 'shop@example.org';
$wfc_bk_erase = Privacy::erase_settings( 'shop@example.org' );
check( 'P1-1 the current sender address stays (operating setting), the one in the backup is cleared', true === $wfc_bk_erase['items_removed'] && true === $wfc_bk_erase['items_retained'] && 'shop@example.org' === $GLOBALS['wfc_test_options'][ \WorkflowCaptain\Messages::OPTION ]['sender_email'] && '' === $GLOBALS['wfc_test_options'][ \WorkflowCaptain\SettingsTransfer::BACKUP_OPTION ]['values']['sender_email'] );
unset( $GLOBALS['wfc_test_options'][ \WorkflowCaptain\Messages::OPTION ], $GLOBALS['wfc_test_options'][ \WorkflowCaptain\Notifications::OPTION ], $GLOBALS['wfc_test_options'][ \WorkflowCaptain\SettingsTransfer::BACKUP_OPTION ] );
$GLOBALS['wfc_test_options'] = array_merge( $GLOBALS['wfc_test_options'], $wfc_bk_saved );
// Final review P6-5 and P6-6: the changelog names the features and the contract, carries no internal note, the German
// readme has the same section, and the release checklist blocks on the legal review.
$wfc_rm      = (string) file_get_contents( dirname( __DIR__ ) . '/readme.txt' );
$wfc_rm_de   = (string) file_get_contents( dirname( __DIR__ ) . '/docs/readme-de.txt' );
$wfc_unrel   = (string) strstr( (string) strstr( $wfc_rm, '== Changelog ==' ), '= 0.2.0 =', true );
$wfc_unrel_d = (string) strstr( (string) strstr( $wfc_rm_de, '== Changelog ==' ), '= 0.2.0 =', true );
$wfc_missing = array();
foreach ( array( 'quiet time', 'sending days', 'per customer and day', 'reply-to address and a footer', 'Own time zone', 'Detailed step log', 'language versions', 'Pro hints', 'fields of add-ons', 'Developer: adapter contract 0.5.0', 'workflow_captain_action_unavailable_text_v1', 'WorkflowCaptain\\Api', 'workflow_captain_connector_runtime_allowed_v1', 'workflow_captain_waiting_v1', 'workflow_captain_settings_fields_v1', 'workflow_captain_setting_source_v1', 'workflow_captain_setting_locked_v1', 'workflow_captain_unsubscribed_v1', 'workflow_captain_has_consent_v1' ) as $wfc_term ) {
	if ( ! str_contains( $wfc_unrel, $wfc_term ) ) {
		$wfc_missing[] = $wfc_term;
	}
}
check( 'P6-5 the changelog of the coming version names the new features and contracts 0.2.0 and 0.3.0' . ( $wfc_missing ? ': ' . implode( ', ', $wfc_missing ) : '' ), array() === $wfc_missing );
check( 'P6-5 no internal legal-review note in the public changelog', ! str_contains( $wfc_rm, 'legal review before publishing' ) );
check( 'P6-5 docs/readme-de.txt has the section of the coming version with the same contract line', '' !== $wfc_unrel_d && str_contains( $wfc_unrel_d, 'Adapter-Vertrag 0.5.0' ) && str_contains( $wfc_unrel_d, 'workflow_captain_action_unavailable_text_v1' ) && str_contains( $wfc_unrel_d, 'Ruhezeit' ) && ! str_contains( $wfc_rm_de, 'legal review before publishing' ) );
check( 'P6-6 the release checklist has a blocking line for the legal review (unsubscribe, privacy text, retention periods)', 1 === preg_match( '/^- \[ \] \*\*Rechtsprüfung beantwortet und eingetragen \(blockierend\):\*\*.*RP-05.*RP-09.*RP-08/m', (string) file_get_contents( dirname( __DIR__ ) . '/docs/RELEASE-CHECKLIST.md' ) ) );
