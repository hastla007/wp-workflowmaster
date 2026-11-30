<?php
/**
 * Recheck of 30.11.2026, minor findings: undo with nothing to restore keeps the backup (P1-1), the privacy eraser
 * removes the fingerprint of an erased address (P1-2), a locked end of the quiet time (P3-1), held runs of a paused
 * workflow (P2-G2), the test mode in effect (P2-G3), the target time of a wait step (P2-G4), docs (P1-4, P6).
 * Required by tests/run.php after final-settings-tests.php (in-memory options).
 *
 * @package WorkflowCaptain
 */

use WorkflowCaptain\Admin\SettingsPage;
use WorkflowCaptain\Admin\WorkflowsPage;
use WorkflowCaptain\Audit;
use WorkflowCaptain\CountryProfiles;
use WorkflowCaptain\Engine\EngineStore;
use WorkflowCaptain\Messages;
use WorkflowCaptain\Notifications;
use WorkflowCaptain\Privacy\Privacy;
use WorkflowCaptain\Settings;
use WorkflowCaptain\SettingsTransfer;
use WorkflowCaptain\TestMode;

echo "\n# Recheck: minor findings (P1-1/2/4, P2-G2..G4, P3-1, P6)\n";

$wfc_rm_saved = array_intersect_key( $GLOBALS['wfc_test_options'], array_flip( array( Settings::OPTION, Messages::OPTION, Notifications::OPTION, SettingsTransfer::BACKUP_OPTION, Audit::OPTION ) ) );
$wfc_rm_reset = static function (): void {
	$GLOBALS['wfc_test_options'][ Settings::OPTION ] = Settings::defaults();
	$GLOBALS['wfc_test_options'][ Messages::OPTION ] = Messages::sanitize( array() );
	unset( $GLOBALS['wfc_test_options'][ SettingsTransfer::BACKUP_OPTION ], $GLOBALS['wfc_test_options'][ Audit::OPTION ], $GLOBALS['wfc_test_filters']['workflow_captain_setting_locked_v1'] );
};
$wfc_rm_lock  = static function ( array $keys ): void {
	$GLOBALS['wfc_test_filters']['workflow_captain_setting_locked_v1'] = array( static fn( $l, $k ) => in_array( $k, $keys, true ) ? true : $l );
};

// --- P1-1: undo with nothing to restore ------------------------------------------------------------------------
$wfc_rm_reset();
SettingsTransfer::apply( array( 'max_site' => 12 ), 'import' );
$GLOBALS['wfc_test_options'][ Settings::OPTION ]['max_site'] = 13; // Changed again since the import.
check( 'P1-1 undo plan: nothing to revert when every field was changed again', array() === SettingsTransfer::undo_plan()['revert'] );
check( 'P1-1 undo with nothing to restore writes nothing and keeps the backup', array() === SettingsTransfer::undo() && 13 === Settings::stored()['max_site'] && null !== SettingsTransfer::backup() );
$wfc_rm_page = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/SettingsPage.php' );
check( 'P1-1 settings page: the undo button only with something to restore; the handler stops like WP-CLI', str_contains( $wfc_rm_page, "if ( null !== \$plan && array() !== \$plan['revert'] ) {" ) && str_contains( $wfc_rm_page, "if ( null !== \$plan && array() === \$plan['revert'] ) {\n\t\t\t// Like WP-CLI: nothing to restore, the backup is kept (recheck P1)." ) );

// --- P1-2: fingerprint of an erased address ------------------------------------------------------------------
$wfc_rm_reset();
$GLOBALS['wfc_test_options'][ Notifications::OPTION ] = array( 'recipients' => '' );
SettingsTransfer::apply( array( 'sender_email' => SettingsTransfer::check( 'sender_email', 'Boss@Example.org' )[1], 'max_site' => 12 ), 'import' );
$wfc_rm_set = SettingsTransfer::backup()['set'];
check( 'P1-2 setup: the backup holds a fingerprint of the written sender address', isset( $wfc_rm_set['sender_email'], $wfc_rm_set['max_site'] ) );
$wfc_rm_erase = Privacy::erase_settings( ' BOSS@example.org' );
$wfc_rm_set   = SettingsTransfer::backup()['set'];
check( 'P1-2 erasure removes the fingerprint of the erased address (any case), other fingerprints stay', true === $wfc_rm_erase['items_removed'] && ! isset( $wfc_rm_set['sender_email'] ) && isset( $wfc_rm_set['max_site'] ) );
check( 'P1-2 undo then leaves the field of the erased address alone', ! isset( SettingsTransfer::undo_plan()['revert']['sender_email'] ) && isset( SettingsTransfer::undo_plan()['revert']['max_site'] ) );
$wfc_rm_before = SettingsTransfer::backup()['set'];
Privacy::erase_settings( 'someone-else@example.org' );
check( 'P1-2 erasing another address leaves the fingerprints alone', SettingsTransfer::backup()['set'] === $wfc_rm_before );

// --- P3-1: a locked end of the quiet time --------------------------------------------------------------------
$wfc_rm_reset();
$GLOBALS['wfc_test_options'][ Settings::OPTION ]['quiet_hours_start'] = 22;
$wfc_rm_lock( array( 'quiet_hours_start' ) );
check( 'P3-1 start locked with a value in effect (22): the end alone can be taken over', array( array( 'quiet_hours_end' => 8 ), array() ) === CountryProfiles::selection( 'DE', array( 'quiet_hours_end' ), SettingsTransfer::current() ) );
$GLOBALS['wfc_test_options'][ Settings::OPTION ]['quiet_hours_start'] = -1;
check( 'P3-1 start locked with the quiet time off (-1): error pair_locked, not pair_incomplete', array( 'quiet_hours_start' => 'pair_locked' ) === CountryProfiles::selection( 'DE', array( 'quiet_hours_end' ), SettingsTransfer::current() )[1] );
list( $wfc_rm_changed, $wfc_rm_errs ) = CountryProfiles::apply( 'DE', array( 'quiet_hours_end' ) );
check( 'P3-1 apply with pair_locked writes nothing', array() === $wfc_rm_changed && 'pair_locked' === ( $wfc_rm_errs['quiet_hours_start'] ?? '' ) && -1 === Settings::stored()['quiet_hours_end'] );
check( 'P3-1 pair_locked has a text (settings page, wizard) and WP-CLI explains it', 'pair_locked' !== SettingsPage::import_error( 'pair_locked' ) && str_contains( SettingsPage::import_error( 'pair_locked' ), 'locked by an add-on' ) && str_contains( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Cli/Command.php' ), "'pair_locked'     => ' (locked by an add-on" ) );
$wfc_rm_lock( array() );
check( 'P3-1 unlocked: one end alone is still pair_incomplete', array( 'quiet_hours_start' => 'pair_incomplete' ) === CountryProfiles::selection( 'DE', array( 'quiet_hours_end' ), SettingsTransfer::current() )[1] );

// --- P2-G2: runs held by a paused workflow -------------------------------------------------------------------
$wfc_rm_paused = array( 'status' => EngineStore::WF_PAUSED );
check( 'P2-G2 a running or waiting run of a paused workflow is held', WorkflowsPage::held_by_pause( array( 'state' => EngineStore::RUN_RUNNING ), $wfc_rm_paused ) && WorkflowsPage::held_by_pause( array( 'state' => EngineStore::RUN_WAITING ), $wfc_rm_paused ) );
check( 'P2-G2 not held: active workflow, finished run, run waiting for a human', ! WorkflowsPage::held_by_pause( array( 'state' => EngineStore::RUN_RUNNING ), array( 'status' => EngineStore::WF_ACTIVE ) ) && ! WorkflowsPage::held_by_pause( array( 'state' => EngineStore::RUN_SUCCEEDED ), $wfc_rm_paused ) && ! WorkflowsPage::held_by_pause( array( 'state' => EngineStore::RUN_ACTION_REQUIRED ), $wfc_rm_paused ) && ! WorkflowsPage::held_by_pause( array( 'state' => EngineStore::RUN_RUNNING ), null ) );
$wfc_rm_wp = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/WorkflowsPage.php' );
check( 'P2-G2 run view and run list say "Held: the workflow is paused"', str_contains( $wfc_rm_wp, "esc_html__( 'Held: the workflow is paused." ) && str_contains( $wfc_rm_wp, "__( '(held: the workflow is paused)', 'workflow-captain' )" ) );

// --- P2-G3: test mode in effect ------------------------------------------------------------------------------
$wfc_rm_reset();
$GLOBALS['wfc_test_filters']['workflow_captain_test_mode'] = array( static fn( $m ) => TestMode::DRY );
check( 'P2-G3 an open live or redirect run shows the stricter site mode (run nothing)', str_contains( WorkflowsPage::test_run_text( array(), true ), 'only logged' ) && str_contains( WorkflowsPage::test_run_text( array( 'test_mode' => 1 ), true ), 'only logged' ) );
check( 'P2-G3 a finished run shows the mode it started in', '' === WorkflowsPage::test_run_text( array(), false ) && str_contains( WorkflowsPage::test_run_text( array( 'test_mode' => 1 ) ), 'test address' ) );
unset( $GLOBALS['wfc_test_filters']['workflow_captain_test_mode'] );
check( 'P2-G3 site mode off: an open test run keeps its start mode', str_contains( WorkflowsPage::test_run_text( array( 'test_mode' => 1 ), true ), 'test address' ) && '' === WorkflowsPage::test_run_text( array(), true ) );
check( 'P2-G3 the run view passes whether the run is open', str_contains( $wfc_rm_wp, "self::test_run_text( \$context, in_array( \$run['state'], EngineStore::RUN_OPEN, true ), \$store->steps_for_run( \$run['id'] ) )" ) );
check( 'Second recheck P2: a finished run shows the mode its steps ran in (redirect raised after the start, or run nothing)', str_contains( WorkflowsPage::test_run_text( array(), false, array( array( 'result' => array( 'sent' => 1, 'test_mode' => 'redirect' ) ) ) ), 'test address' ) && str_contains( WorkflowsPage::test_run_text( array( 'test_mode' => 1 ), false, array( array( 'result' => array( 'skipped' => 'test_mode' ) ) ) ), 'only logged' ) && '' === WorkflowsPage::test_run_text( array(), false, array( array( 'result' => array( 'sent' => 1 ) ) ) ) );

// --- P2-G4: target time of a wait step -----------------------------------------------------------------------
$wfc_rm_tl = WorkflowsPage::timeline( array( array( 'node_id' => 'w', 'state' => EngineStore::STEP_SUCCEEDED, 'created_at' => '2026-11-30 10:00:00', 'due_at' => '2026-11-30 10:00:00', 'updated_at' => '2026-11-30 10:00:01', 'attempts' => 1, 'result' => array( 'until' => '2026-12-01T10:00:00Z' ), 'last_error' => null ) ) );
check( 'P2-G4 the "Waiting until" column of a wait step holds its target time', '2026-12-01 10:00:00' === $wfc_rm_tl[0]['wait_until'] );
$wfc_rm_txt = WorkflowsPage::skip_text( array( 'until' => '2026-12-01T10:00:00Z' ) );
check( 'P2-G4 the result of a wait step names the time as <time> in local time', str_contains( $wfc_rm_txt, 'next step runs at' ) && str_contains( $wfc_rm_txt, '<time datetime="2026-12-01T10:00:00Z"' ) );
check( 'P2-G4 other results with "until" are not taken for a wait step', null === WorkflowsPage::delay_until( array( 'waiting' => 'x', 'until' => '2026-12-01T10:00:00Z' ) ) && null === WorkflowsPage::delay_until( array( 'deferred' => 'quiet_hours', 'until' => '2026-12-01T10:00:00Z' ) ) && null === WorkflowsPage::delay_until( array( 'sent' => 1 ) ) );

// --- P1-4 and P6: code style and docs ------------------------------------------------------------------------
check( 'P1-4 EmergencyPause: one statement per line', ! str_contains( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/EmergencyPause.php' ), ');		if (' ) );
$wfc_rm_opt = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'docs/OPTIONS.md' );
check( 'P1-4 OPTIONS.md: version 0.3.x, the backup row names the fingerprint and WP-CLI set and profiles', str_contains( $wfc_rm_opt, 'Stand: Plugin 0.3.x.' ) && str_contains( $wfc_rm_opt, 'WP-CLI `set`, Länderprofil' ) && str_contains( $wfc_rm_opt, 'dazu `set`: je geschriebenem Feld ein Fingerabdruck' ) );
$wfc_rm_cat = json_decode( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'docs/catalog/actions-v1.json' ), true );
$wfc_rm_na  = null;
foreach ( (array) ( $wfc_rm_cat['actions'] ?? array() ) as $wfc_rm_a ) {
	if ( 'notify.admin' === ( $wfc_rm_a['key'] ?? '' ) ) {
		$wfc_rm_na = $wfc_rm_a;
	}
}
check( 'P6-9 catalog: notify.admin lists the skip reasons recipient_not_allowed and no_recipient', is_array( $wfc_rm_na ) && array() === array_diff( array( 'recipient_not_allowed', 'no_recipient' ), (array) ( $wfc_rm_na['skip_reasons'] ?? array() ) ) );
$wfc_rm_readme = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'readme.txt' );
$wfc_rm_de     = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'docs/readme-de.txt' );
check( 'P6-W1 readme: custom connectors run in the free plugin until Workflow Captain Pro is published', str_contains( $wfc_rm_readme, 'until Workflow Captain Pro is published' ) && str_contains( $wfc_rm_de, 'bis Workflow Captain Pro erscheint' ) );
check( 'P6-G5 German readme 0.2.0 names the register of all settings', str_contains( (string) strstr( (string) strstr( $wfc_rm_de, '= 0.2.0 =' ), '= 0.1.0 =', true ), 'workflow_captain_setting_<key>' ) );

unset( $GLOBALS['wfc_test_options'][ Notifications::OPTION ], $GLOBALS['wfc_test_options'][ SettingsTransfer::BACKUP_OPTION ], $GLOBALS['wfc_test_options'][ Audit::OPTION ], $GLOBALS['wfc_test_filters']['workflow_captain_setting_locked_v1'] );
$GLOBALS['wfc_test_options'] = array_merge( $GLOBALS['wfc_test_options'], $wfc_rm_saved );
