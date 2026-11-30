<?php
/**
 * Final review (30.11.2026), settings: locked and filtered fields are never announced as changes (P1-2, P3-2), the
 * quiet time is taken over as a pair (P3-5), the time zone of WordPress is named and not proposed again (P3-6), the
 * whole change log is reachable (P1-3), undo keeps later changes (P1-4), a locked log level writes no false log entry
 * (P1-5), a tab save keeps the other tabs (P1-6), labels and plural forms (P5-6, P5-7). Required by tests/run.php
 * last (in-memory options of the connector tests).
 *
 * @package WorkflowCaptain
 */

use WorkflowCaptain\Admin\SettingsPage;
use WorkflowCaptain\Admin\SetupWizard;
use WorkflowCaptain\Audit;
use WorkflowCaptain\CountryProfiles;
use WorkflowCaptain\LogLevel;
use WorkflowCaptain\Messages;
use WorkflowCaptain\Settings;
use WorkflowCaptain\SettingsTransfer;

echo "\n# Final review: settings (P1-2..6, P3-2/5/6, P5-6/7)\n";

$GLOBALS['wfc_fs_zone'] = 'Europe/Berlin';
if ( ! function_exists( 'wp_timezone_string' ) ) {
	function wp_timezone_string() {
		return $GLOBALS['wfc_fs_zone'];
	}
}

$wfc_fs_reset = static function (): void {
	$GLOBALS['wfc_test_options'][ Settings::OPTION ] = Settings::defaults();
	$GLOBALS['wfc_test_options'][ Messages::OPTION ] = Messages::sanitize( array() );
	unset( $GLOBALS['wfc_test_options'][ SettingsTransfer::BACKUP_OPTION ], $GLOBALS['wfc_test_options'][ Audit::OPTION ], $GLOBALS['wfc_test_filters']['workflow_captain_setting_locked_v1'] );
};
$wfc_fs_lock = static function ( array $keys ): void {
	$GLOBALS['wfc_test_filters']['workflow_captain_setting_locked_v1'] = array( static fn( $l, $k ) => in_array( $k, $keys, true ) ? true : $l );
};

// --- P1-2 / P3-2: locked and filtered fields -----------------------------------------------------------------
$wfc_fs_reset();
$GLOBALS['wfc_test_options'][ Settings::OPTION ]['quiet_hours_start'] = 22;
$wfc_fs_lock( array( 'quiet_hours_start', 'batch' ) );
$GLOBALS['wfc_test_filters']['workflow_captain_setting_daily_limit'] = array( static fn( $v ) => 5 );

$wfc_fs_held = SettingsTransfer::held( array( 'batch' => 50, 'daily_limit' => 2, 'max_site' => 9 ) );
check( 'P1-2 held(): a locked field is named with the value in effect, a filtered one with the filter\'s value', array( 'locked', 25 ) === ( $wfc_fs_held['batch'] ?? null ) && array( 'filtered', 5 ) === ( $wfc_fs_held['daily_limit'] ?? null ) && ! isset( $wfc_fs_held['max_site'] ) );
check( 'P1-2 writable(): what apply() really writes, without the locked fields', array( 'max_site' => 9 ) === SettingsTransfer::writable( array( 'batch' => 50, 'max_site' => 9 ) ) );

$wfc_fs_diff = CountryProfiles::diff( 'DE', SettingsTransfer::current() );
check( 'P3-2 profile diff: a locked field is marked with the value in effect (22), not the stored one hidden behind it', 'locked' === ( $wfc_fs_diff['quiet_hours_start'][3] ?? '' ) && 22 === $wfc_fs_diff['quiet_hours_start'][4] && 20 === $wfc_fs_diff['quiet_hours_start'][1] );
check( 'P3-2 profile diff: a filtered field is marked with the filter\'s value', 'filtered' === ( $wfc_fs_diff['daily_limit'][3] ?? '' ) && 5 === $wfc_fs_diff['daily_limit'][4] && '' === $wfc_fs_diff['quiet_hours_end'][3] );
check( 'P3-2 profile diff: locked and filtered rows are never preselected', ! CountryProfiles::preselected( 'quiet_hours_start', $wfc_fs_diff['quiet_hours_start'] ) && ! CountryProfiles::preselected( 'daily_limit', array( 2, 2, true, 'filtered', 5 ) ) && CountryProfiles::preselected( 'daily_limit_action', array( 1, 0, true, '', 1 ) ) );
list( $wfc_fs_vals, $wfc_fs_errs ) = CountryProfiles::selection( 'DE', array( 'quiet_hours_start', 'quiet_hours_end' ), SettingsTransfer::current() );
check( 'P3-2 selection: a locked field is the error "locked", not a silent cut', 'locked' === ( $wfc_fs_errs['quiet_hours_start'] ?? '' ) && ! isset( $wfc_fs_vals['quiet_hours_start'] ) );
$wfc_fs_before = SettingsTransfer::current();
list( $wfc_fs_changed, $wfc_fs_errs ) = CountryProfiles::apply( 'DE', array( 'quiet_hours_start', 'quiet_hours_end' ) );
check( 'P3-2 apply: with a locked field in the selection nothing is written (no quiet time 22-8 instead of 20-8)', array() === $wfc_fs_changed && isset( $wfc_fs_errs['quiet_hours_start'] ) && $wfc_fs_before === SettingsTransfer::current() );
$wfc_fs_lock( array() );
$GLOBALS['wfc_test_options'][ Settings::OPTION ]['batch'] = 25;
$wfc_fs_lock( array( 'quiet_hours_start' ) );
$GLOBALS['wfc_test_options'][ Settings::OPTION ]['quiet_hours_start'] = 20;
check( 'P3-2 profile diff: a locked field whose value in effect is the proposal is not listed', ! isset( CountryProfiles::diff( 'DE', SettingsTransfer::current() )['quiet_hours_start'] ) );
unset( $GLOBALS['wfc_test_filters']['workflow_captain_setting_daily_limit'] );
check( 'P1-2 the WP-CLI import counts the changes from apply(), not from the preview', str_contains( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Cli/Command.php' ), "\$changed = \\WorkflowCaptain\\SettingsTransfer::apply( \$parsed['values'], 'import' );" ) && ! str_contains( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Cli/Command.php' ), "'%d changes imported. Undo: wp workflow-captain settings undo', count( \$diff )" ) );
$wfc_fs_cli = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Cli/Command.php' );
check( 'P1-2 WP-CLI set on a locked field ends with an error; list and get show the lock', str_contains( $wfc_fs_cli, "'%s is locked by an add-on (in effect: %s). Nothing was changed.'" ) && str_contains( $wfc_fs_cli, "'locked'  => \\WorkflowCaptain\\SettingsRegistry::locked( \$key ) ? 'yes' : ''," ) && str_contains( $wfc_fs_cli, "'Locked by an add-on: set, import, reset and undo do not change it.'" ) );
$wfc_fs_page = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/SettingsPage.php' );
check( 'P1-2 the import preview marks locked and filtered fields and cannot apply a file of locked fields only', str_contains( $wfc_fs_page, "\\WorkflowCaptain\\SettingsTransfer::held( array_intersect_key( \$preview['values'], \$preview['diff'] ) )" ) && str_contains( $wfc_fs_page, "array() === \$writable ? array( 'disabled' => 'disabled' )" ) );
check( 'P1-2 held_note(): readable texts for locked and filtered', str_contains( SettingsPage::held_note( 'batch', 'locked', 25 ), '“25”' ) && str_contains( SettingsPage::held_note( 'batch', 'filtered', 40 ), '“40”' ) && '' === SettingsPage::held_note( 'batch', '', 1 ) );

// --- P3-5: quiet time as a pair --------------------------------------------------------------------------------
$wfc_fs_reset();
$wfc_fs_cur = SettingsTransfer::current();
check( 'P3-5 only the start of the quiet time selected: error pair_incomplete at the end, nothing to write', array( array( 'quiet_hours_start' => 20 ), array( 'quiet_hours_end' => 'pair_incomplete' ) ) === CountryProfiles::selection( 'DE', array( 'quiet_hours_start' ), $wfc_fs_cur ) );
check( 'P3-5 only the end selected: error at the start', array( 'quiet_hours_start' => 'pair_incomplete' ) === CountryProfiles::selection( 'DE', array( 'quiet_hours_end' ), $wfc_fs_cur )[1] );
check( 'P3-5 both selected: no error', array() === CountryProfiles::selection( 'DE', array( 'quiet_hours_start', 'quiet_hours_end' ), $wfc_fs_cur )[1] );
$wfc_fs_cur8 = array( 'quiet_hours_end' => 8 ) + $wfc_fs_cur;
check( 'P3-5 one end alone is fine when the other already has the proposed value', array( array( 'quiet_hours_start' => 20 ), array() ) === CountryProfiles::selection( 'DE', array( 'quiet_hours_start' ), $wfc_fs_cur8 ) );
list( $wfc_fs_changed, $wfc_fs_errs ) = CountryProfiles::apply( 'DE', array( 'quiet_hours_start' ) );
check( 'P3-5 apply with one end only writes nothing (no 20/-1 that leaves the quiet time off)', array() === $wfc_fs_changed && 'pair_incomplete' === ( $wfc_fs_errs['quiet_hours_end'] ?? '' ) && -1 === Settings::stored()['quiet_hours_start'] );
check( 'P3-5 the setup assistant refuses one end alone as well', 'pair_incomplete' === ( SetupWizard::values( array( 'profile' => 'DE', 'keys' => array( 'quiet_hours_end' ), 'messages' => null, 'recipe' => '' ), $wfc_fs_cur )[1]['quiet_hours_start'] ?? '' ) );
check( 'P3-5 the error has a text', str_contains( SettingsPage::import_error( 'pair_incomplete' ), 'together' ) && str_contains( SettingsPage::import_error( 'locked' ), 'locked' ) );

// --- P3-6: time zone ------------------------------------------------------------------------------------------
check( 'P3-6 an empty time zone is shown as the one of WordPress', 'WordPress time zone (Europe/Berlin)' === SettingsPage::display_value( 'timezone', '' ) && 'Europe/Vienna' === SettingsPage::display_value( 'timezone', 'Europe/Vienna' ) );
check( 'P3-6 no time zone proposal when the one in effect is already the proposed one', ! isset( CountryProfiles::diff( 'DE', $wfc_fs_cur )['timezone'] ) );
$wfc_fs_at = CountryProfiles::diff( 'AT', $wfc_fs_cur );
check( 'P3-6 another time zone is proposed but never preselected (it ends the coupling to WordPress)', isset( $wfc_fs_at['timezone'] ) && ! CountryProfiles::preselected( 'timezone', $wfc_fs_at['timezone'] ) );
$GLOBALS['wfc_fs_zone'] = 'America/New_York';
check( 'P3-6 with WordPress on another zone, DE proposes Europe/Berlin', isset( CountryProfiles::diff( 'DE', $wfc_fs_cur )['timezone'] ) );
$GLOBALS['wfc_fs_zone'] = 'Europe/Berlin';

// --- P1-3: whole change log -----------------------------------------------------------------------------------
check( 'P1-3 change log pages: 25 per page, a page outside the range shows the nearest one', array( 1, 1 ) === SettingsPage::audit_page( 0, 1 ) && array( 2, 2 ) === SettingsPage::audit_page( 50, 9 ) && array( 1, 20 ) === SettingsPage::audit_page( 500, 0 ) && array( 3, 3 ) === SettingsPage::audit_page( 51, 3 ) );
check( 'P1-3 the Status tab shows every kept entry (Audit::keep()), not only 20', ! str_contains( $wfc_fs_page, 'array_slice( Audit::entries(), 0, 20 )' ) && str_contains( $wfc_fs_page, 'array_slice( Audit::entries(), 0, Audit::keep() )' ) && str_contains( $wfc_fs_page, "'wfc_audit_page' => \$p" ) );

// --- P1-4: undo keeps later changes ---------------------------------------------------------------------------
$wfc_fs_reset();
$GLOBALS['wfc_test_options'][ Settings::OPTION ]['max_site'] = 9;
SettingsTransfer::apply( array( 'max_site' => 12, 'max_workflow' => 4 ), 'import' );
$GLOBALS['wfc_test_options'][ Settings::OPTION ]['batch']        = 99; // A later form save of another field.
$GLOBALS['wfc_test_options'][ Settings::OPTION ]['max_workflow'] = 3; // The same field changed again after the import.
$wfc_fs_plan = SettingsTransfer::undo_plan();
check( 'P1-4 undo plan: reverts what the import set, keeps a field changed again since, ignores fields the import did not touch', array( 'max_site' => array( 12, 9 ) ) === $wfc_fs_plan['revert'] && array( 'max_workflow' => array( 3, 2 ) ) === $wfc_fs_plan['kept'] && ! isset( $wfc_fs_plan['revert']['batch'] ) );
check( 'P1-4 the backup holds fingerprints of the written values, not a second copy of them', isset( SettingsTransfer::backup()['set']['max_site'] ) && 12 !== SettingsTransfer::backup()['set']['max_site'] && 64 === strlen( SettingsTransfer::backup()['set']['max_site'] ) );
$wfc_fs_undo = SettingsTransfer::undo();
check( 'P1-4 undo: max_site back to 9, the later batch 99 and max_workflow 3 stay', array( 'max_site' ) === array_keys( (array) $wfc_fs_undo ) && 9 === Settings::stored()['max_site'] && 99 === Settings::stored()['batch'] && 3 === Settings::stored()['max_workflow'] && null === SettingsTransfer::backup() );
$GLOBALS['wfc_test_options'][ SettingsTransfer::BACKUP_OPTION ] = array( 'at' => time(), 'user' => 0, 'source' => 'import', 'values' => array( 'batch' => 30 ) + Settings::stored() );
check( 'P1-4 a backup from before (no fingerprints) restores every differing field, as before', array( 'batch' => array( 99, 30 ) ) === SettingsTransfer::undo_plan()['revert'] );
unset( $GLOBALS['wfc_test_options'][ SettingsTransfer::BACKUP_OPTION ] );
check( 'P1-4 WP-CLI undo shows the list and asks (--yes skips)', str_contains( $wfc_fs_cli, '$plan = \\WorkflowCaptain\\SettingsTransfer::undo_plan( $current );' ) && str_contains( $wfc_fs_cli, "\\WP_CLI::confirm( sprintf( 'Restore %d settings? After that, there is no further undo.', count( \$plan['revert'] ) ), \$assoc );" ) && str_contains( $wfc_fs_cli, ': For reset and undo: no confirmation.' ) );
check( 'P1-4 the confirmation of the settings page no longer says later changes are lost', ! str_contains( $wfc_fs_page, 'Later changes will be lost.' ) && str_contains( $wfc_fs_page, 'Settings changed again since then keep their current value.' ) );

// --- P1-5: locked log level -----------------------------------------------------------------------------------
$wfc_fs_reset();
$GLOBALS['wfc_test_options'][ Settings::OPTION ]['log_level'] = 1;
$GLOBALS['wfc_test_options'][ LogLevel::OPTION_SINCE ]         = time() - 8 * DAY_IN_SECONDS;
$wfc_fs_lock( array( 'log_level' ) );
$wfc_fs_r1 = LogLevel::revert_if_expired( time() );
$wfc_fs_r2 = LogLevel::revert_if_expired( time() );
check( 'P1-5 a locked log level is not "reverted" every day: no change, no log entry', false === $wfc_fs_r1 && false === $wfc_fs_r2 && 1 === Settings::stored()['log_level'] && array() === Audit::entries() );
$wfc_fs_lock( array() );
$wfc_fs_r1 = LogLevel::revert_if_expired( time() );
$wfc_fs_r2 = LogLevel::revert_if_expired( time() );
check( 'P1-5 unlocked: switched back once and logged once', true === $wfc_fs_r1 && false === $wfc_fs_r2 && 0 === Settings::stored()['log_level'] && 1 === count( Audit::entries() ) && 'log_level_reverted' === Audit::entries()[0]['what'] );
check( 'P1-5 the log entry is written only after the stored value really is normal', str_contains( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/LogLevel.php' ), "if ( self::NORMAL !== (int) ( Settings::stored()['log_level'] ?? 0 ) ) {\n\t\t\treturn false;" ) );

// --- P1-6: a tab save keeps the other tabs --------------------------------------------------------------------
$wfc_fs_reset();
$GLOBALS['wfc_test_options'][ Settings::OPTION ]['retention_finished']       = 14; // Changed by WP-CLI after the page was loaded.
$GLOBALS['wfc_test_options'][ Settings::OPTION ]['delete_data_on_uninstall'] = 1;
$wfc_fs_saved = Settings::sanitize_and_report( array( '_tab' => 'execution', 'batch' => '50', 'retention_finished' => '30', 'delete_data_on_uninstall' => '0' ) );
check( 'P1-6 saving the execution tab takes only its fields; retention (another tab) stays as stored now', 50 === $wfc_fs_saved['batch'] && 14 === $wfc_fs_saved['retention_finished'] && 1 === $wfc_fs_saved['delete_data_on_uninstall'] && ! isset( $wfc_fs_saved['_tab'] ) );
$GLOBALS['wfc_test_options'][ Settings::OPTION ]['delete_data_on_uninstall'] = 0;
$wfc_fs_saved = Settings::sanitize_and_report( array( '_tab' => 'privacy', 'delete_data_on_uninstall' => '1' ) );
check( 'P1-6 the typed word still guards "delete data on uninstall" on its own tab', 0 === $wfc_fs_saved['delete_data_on_uninstall'] && 14 === $wfc_fs_saved['retention_finished'] );
$wfc_fs_saved = Settings::sanitize_and_report( array( '_tab' => 'privacy', 'delete_data_on_uninstall' => '1', 'delete_data_on_uninstall_confirm' => 'DELETE' ) );
check( 'P1-6 with the typed word it is switched on', 1 === $wfc_fs_saved['delete_data_on_uninstall'] );
check( 'P1-6 input without _tab (apply(), add_option) is taken as it is', array( 'batch' => 7 ) === Settings::scope_to_tab( array( 'batch' => 7 ) ) && 'x' === Settings::scope_to_tab( 'x' ) );
check( 'P1-6 the form sends _tab instead of hidden copies of the other tabs', str_contains( $wfc_fs_page, "Settings::OPTION . '[_tab]'" ) && ! str_contains( $wfc_fs_page, 'Keep the values of the other tab' ) );
$wfc_fs_reset();

// --- P3-2 setup assistant: locked step-2 field ---------------------------------------------------------------
$wfc_fs_lock( array( 'sender_name' ) );
check( 'P3-2 setup assistant: a changed locked field of step 2 is the error "locked", not a skipped change', array( 'sender_name' => 'locked' ) === SetupWizard::values( array( 'profile' => '', 'keys' => array(), 'messages' => array( 'sender_name' => 'Other', 'sender_email' => '', 'reply_to' => '', 'message_footer' => '' ), 'recipe' => '' ), SettingsTransfer::current() )[1] );
$wfc_fs_reset();

// --- P5-6 / P5-7: labels and plural forms ---------------------------------------------------------------------
$wfc_fs_wf = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/WorkflowsPage.php' );
check( 'P5-6 "site time zone" no longer names the time zone of Workflow Captain', ! str_contains( $wfc_fs_wf, 'site time zone' ) && ! str_contains( $wfc_fs_page, "'Site time zone'" ) && str_contains( $wfc_fs_wf, "'Schedule (time zone of Workflow Captain)'" ) );
$wfc_fs_plural = true;
foreach ( array( 'SettingsPage.php' => array( '%d setting applied.', '%d setting reset to its default.', '%d setting restored.', '%d setting of the country profile applied.' ), 'EventsPage.php' => array( '%d event queued again.', '%1$d event was rejected' ), 'OverviewPage.php' => array( 'Stops all steps immediately. Affected: %d running run.' ) ) as $wfc_fs_file => $wfc_fs_needles ) {
	$wfc_fs_src = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/' . $wfc_fs_file );
	foreach ( $wfc_fs_needles as $wfc_fs_needle ) {
		if ( ! preg_match( '/_n\( \'' . preg_quote( $wfc_fs_needle, '/' ) . '/', $wfc_fs_src ) ) {
			$wfc_fs_plural = false;
			echo "  no _n(): {$wfc_fs_file} {$wfc_fs_needle}\n";
		}
	}
}
check( 'P5-7 counted texts use _n() (settings, events, overview)', $wfc_fs_plural );
$wfc_fs_po_ok = true;
foreach ( array( 'workflow-captain-de_DE.po', 'workflow-captain-de_DE_formal.po' ) as $wfc_fs_po ) {
	$wfc_fs_text = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'languages/' . $wfc_fs_po );
	foreach ( array( '%d setting restored.', '%d event queued again.', 'Affected: %d running run.' ) as $wfc_fs_needle ) {
		if ( ! preg_match( '/msgid "[^"]*' . preg_quote( $wfc_fs_needle, '/' ) . '[^"]*"\nmsgid_plural "[^"]*"\nmsgstr\[0\] "[^"]+"\nmsgstr\[1\] "[^"]+"/', $wfc_fs_text ) ) {
			$wfc_fs_po_ok = false;
			echo "  plural missing: {$wfc_fs_po} {$wfc_fs_needle}\n";
		}
	}
}
check( 'P5-7 both German catalogs have both plural forms', $wfc_fs_po_ok );
