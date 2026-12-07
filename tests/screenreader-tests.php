<?php
/**
 * Findings from the code of the screen reader protocol (docs/SCREENREADER-TEST.md, section 7, F1–F10): focus after
 * the reload, notes tied to their fields, table names, the connect mode and live region of the editor, aria-invalid
 * on a group, the error summary of the setup. Included by tests/run.php, uses its check(); the editor behavior is
 * tested in the browser by tests/builder.test.js.
 *
 * @package WorkflowCaptain
 */

use WorkflowCaptain\Admin\SettingsPage;
use WorkflowCaptain\Admin\SetupWizard;
use WorkflowCaptain\Admin\WorkflowsPage;

echo "\n# Screen reader protocol F1-F10\n";

if ( ! function_exists( '_x' ) ) {
	function _x( $text, $context, $domain = 'default' ) {
		return $text;
	}
}

$wfc_sr_root     = dirname( __DIR__ );
$wfc_sr_settings = (string) file_get_contents( $wfc_sr_root . '/src/Admin/SettingsPage.php' );
$wfc_sr_wizard   = (string) file_get_contents( $wfc_sr_root . '/src/Admin/SetupWizard.php' );
$wfc_sr_wf       = (string) file_get_contents( $wfc_sr_root . '/src/Admin/WorkflowsPage.php' );
$wfc_sr_builder  = (string) file_get_contents( $wfc_sr_root . '/assets/js/builder.js' );

// F1: the notices after "Check and publish" are focusable, marked for the focus script and the findings are named.
$wfc_sr_notice = WorkflowsPage::violation_notice( array( 'graph:cycle' ), null, 3, 'publish' );
check( 'F1 the notice of a failed check is a named region, focusable and marked for the focus', str_starts_with( $wfc_sr_notice, '<div id="wfc-check-notice" class="notice notice-warning" role="region" aria-labelledby="wfc-check-notice-title" tabindex="-1" data-wfc-focus><p id="wfc-check-notice-title">The workflow cannot be published like this:</p>' ) );
check( 'F1 the notice after publishing is focusable and marked for the focus; unknown actions say "Saved."', '<div id="wfc-check-notice" class="notice notice-success" tabindex="-1" data-wfc-focus><p>Published. New runs use this version; running ones keep theirs.</p></div>' === WorkflowsPage::result_notice( 'publish' ) && str_contains( WorkflowsPage::result_notice( 'save' ), '<p>Saved.</p>' ) );
check( 'F1 the workflows page prints both notices through these functions', str_contains( $wfc_sr_wf, "echo self::result_notice( (string) ( \$notice['do'] ?? '' ) );" ) && str_contains( $wfc_sr_wf, 'echo self::violation_notice(' ) );
check( 'F1 builder.js focuses the notice after the load, unless it already placed the focus itself', str_contains( $wfc_sr_builder, "document.querySelector( '[data-wfc-focus]' )" ) && str_contains( $wfc_sr_builder, "if ( notice && ( ! active || active === document.body ) ) {" ) && str_contains( $wfc_sr_builder, "window.addEventListener( 'load', () => setTimeout( focusNotice, 0 ) );" ) );
check( 'F1 the list (failed import) loads settings.js for the focus when a notice is waiting', str_contains( $wfc_sr_wf, "if ( is_array( get_transient( 'workflow_captain_notice_' . get_current_user_id() ) ) ) {\n\t\t\t\twp_enqueue_script( 'workflow-captain-settings', plugins_url( 'assets/js/settings.js'" ) );

// F2: the filter note has an ID that the field points to.
$wfc_sr_note = SettingsPage::override_note( 'batch', 'wfc-batch', false, true, 40 );
check( 'F2 the filter note has the ID "<field ID>-filtered"', str_starts_with( $wfc_sr_note, '<p id="wfc-batch-filtered" class="description">' ) && str_contains( $wfc_sr_note, 'workflow_captain_setting_batch' ) );
check( 'F2 the locked note keeps its ID and markup (add-ons rely on it)', str_starts_with( SettingsPage::override_note( 'batch', 'wfc-batch', true, true, 40 ), '<p id="wfc-batch-locked" class="description wfc-locked-note">This value is locked' ) );
check( 'F2 aria-describedby lists the IDs in order without empty ones', 'a-error a-help a-filtered' === SettingsPage::described( 'a-error', 'a-help', 'a-filtered' ) && 'a-help' === SettingsPage::described( '', 'a-help', '' ) && '' === SettingsPage::described( '', '' ) );
check( 'F2 the fields of the tabs, the sender fields, recipients and notice kinds point to the filter note', str_contains( $wfc_sr_settings, "\$filtered ? \$id . '-filtered' : ''" ) && str_contains( $wfc_sr_settings, "! \$is_locked && \$active[ \$key ] !== \$c[ \$key ] ? \$id . '-filtered' : ''" ) && str_contains( $wfc_sr_settings, "\$r_filtered ? 'wfc-recipients-filtered' : ''" ) && str_contains( $wfc_sr_settings, '<p id="wfc-recipients-filtered" class="description">' ) && str_contains( $wfc_sr_settings, "' aria-describedby=\"wfc-kinds-filtered\"'" ) );
check( 'F2 a locked field keeps the fieldset of the add-on contract', 2 === substr_count( $wfc_sr_settings, "'<fieldset disabled class=\"wfc-locked\" aria-describedby=\"' . esc_attr( \$id . '-locked' ) . '\">'" ) && str_contains( $wfc_sr_settings, "' disabled class=\"wfc-locked\" aria-describedby=\"wfc-kinds-locked\"'" ) );

// F3: the proposal of a country profile gets the focus after "Show proposal".
check( 'F3 settings: the proposal is marked for the focus of settings.js', str_contains( $wfc_sr_settings, '<div id="wfc-profile-proposal" class="notice notice-info inline" tabindex="-1" data-wfc-focus role="region" aria-labelledby="wfc-profile-title">' ) );
check( 'F3 setup: the proposal is focusable and focused after "Show proposal" (a step 1 shown from step 1 without errors)', str_contains( $wfc_sr_wizard, '<div id="wfc-setup-proposal" class="notice notice-info inline" tabindex="-1" role="region"' ) && str_contains( $wfc_sr_wizard, "echo \$preview ? self::focus_script( 'wfc-setup-proposal' ) : '';" ) && str_contains( $wfc_sr_wizard, "\$preview = 'profile' === \$nav['step'] && 'profile' === ( \$request['wfc_from'] ?? '' ) && array() === \$nav['errors'];" ) );
check( 'F3 the focus script focuses the element with the ID, if it is there', '<script>(function(){var e=document.getElementById("wfc-setup-proposal");if(e){e.focus();}})();</script>' === SetupWizard::focus_script( 'wfc-setup-proposal' ) );

// F4: the table of roles has a name.
check( 'F4 the table "Roles & capabilities" has a caption', str_contains( $wfc_sr_settings, '<table class="widefat striped" tabindex="0" style="max-width:900px"><caption class="screen-reader-text">\' . esc_html__( \'Capabilities per role\', \'workflow-captain\' ) . \'</caption>' ) );

// F5–F8: texts of the editor for the connect mode, the live region and the key help.
$wfc_sr_i18n = new ReflectionMethod( WorkflowsPage::class, 'builder_i18n' );
$wfc_sr_t = $wfc_sr_i18n->invoke( null, array() );
check( 'F5 the editor has texts for the connect mode (start, bar, cancel, cancelled) and Escape in the hints', str_contains( $wfc_sr_t['connectFrom'] ?? '', '%s' ) && '' !== ( $wfc_sr_t['connectSource'] ?? '' ) && '' !== ( $wfc_sr_t['connectCancel'] ?? '' ) && '' !== ( $wfc_sr_t['connectCancelled'] ?? '' ) && str_contains( $wfc_sr_t['connectHint'] ?? '', 'Escape' ) && str_contains( $wfc_sr_t['nodeKeys'] ?? '', 'Escape cancels' ) );
check( 'F8 the key help names the focus mode of NVDA and Quick Nav of VoiceOver', str_contains( $wfc_sr_t['readerKeys'] ?? '', 'NVDA+Space' ) && str_contains( $wfc_sr_t['readerKeys'] ?? '', 'Quick Nav' ) );
check( 'F5/F6/F7 builder.js: Escape and the same node cancel, Enter edits, the live region comes first and repeats', str_contains( $wfc_sr_builder, "if ( 'Escape' === ev.key && this.connectFrom ) {" ) && str_contains( $wfc_sr_builder, 'if ( this.connectFrom && this.connectFrom === id ) {' ) && str_contains( $wfc_sr_builder, 'this.clickNode( n.id, true );' ) && strpos( $wfc_sr_builder, "this.live = el( 'div'" ) < strpos( $wfc_sr_builder, 'this.render();' ) && str_contains( $wfc_sr_builder, "this.live.textContent = '';" ) );
check( 'F8 the nodes stay buttons (no application role on the canvas)', str_contains( $wfc_sr_builder, "tabindex: '0', role: 'button'" ) && ! str_contains( $wfc_sr_builder, "'application'" ) );

// F9: aria-invalid of the weekdays is on the first checkbox, not on the group.
$wfc_sr_days = SettingsPage::days_field( 'wfc-send_days', 'opt[send_days]', 'Days', 'wfc-send_days-error wfc-send_days-help', true, 127, 17 );
check( 'F9 the group keeps aria-describedby and has no aria-invalid', str_starts_with( $wfc_sr_days, '<fieldset id="wfc-send_days" aria-describedby="wfc-send_days-error wfc-send_days-help"><legend class="screen-reader-text">Days</legend>' ) );
check( 'F9 the first checkbox carries aria-invalid, only it', 1 === substr_count( $wfc_sr_days, 'aria-invalid="true"' ) && str_contains( $wfc_sr_days, 'value="1" data-default="1" checked aria-invalid="true">' ) );
check( 'F9 checked days follow the mask, without an error nothing is invalid', 2 === substr_count( $wfc_sr_days, ' checked' ) && str_contains( $wfc_sr_days, 'value="5" data-default="1" checked>' ) && ! str_contains( SettingsPage::days_field( 'x', 'n', 'L', '', false, 127, 127 ), 'aria-invalid' ) && ! str_contains( SettingsPage::days_field( 'x', 'n', 'L', '', false, 127, 127 ), 'aria-describedby' ) );

// F10: the error summary of the setup is only focused (no role alert), its links focus their field.
$wfc_sr_sum = SetupWizard::error_summary( array( array( 'wfc-setup-from_email', 'x' ) ) );
check( 'F10 the error summary has no role alert and is focused once', ! str_contains( $wfc_sr_sum, 'role=' ) && 2 === substr_count( $wfc_sr_sum, '.focus();' ) && str_contains( $wfc_sr_sum, SetupWizard::focus_script( 'wfc-setup-errors' ) ) );
check( 'F10 a link of the summary focuses its field (not just the jump to an anchor)', str_contains( $wfc_sr_sum, 'document.getElementById("wfc-setup-errors").addEventListener("click"' ) && str_contains( $wfc_sr_sum, 'e.preventDefault();f.focus();' ) && str_contains( $wfc_sr_sum, 'if(!f||f.disabled){return;}' ) );
