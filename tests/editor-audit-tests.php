<?php
/**
 * Editor findings of the review of 01.12.2026 (TODO.md, WF-AUD-O-01, -02, -03, -07, -13, -15): a save rejected as not
 * JSON keeps the draft and brings the text back, the editor shows the flow of a test run, and the texts of the builder.
 * Included by tests/run.php, uses its check(); the behavior in the browser is tested by tests/builder.test.js.
 *
 * @package WorkflowCaptain
 */

use WorkflowCaptain\Admin\WorkflowsPage;

echo "\n# Editor findings 01.12.2026 (WF-AUD-O)\n";

if ( ! function_exists( 'esc_textarea' ) ) {
	function esc_textarea( $t ) {
		return htmlspecialchars( (string) $t, ENT_QUOTES );
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $flags = 0 ) {
		return json_encode( $data, $flags );
	}
}

$wfc_au_src     = (string) file_get_contents( dirname( __DIR__ ) . '/src/Admin/WorkflowsPage.php' );
$wfc_au_builder = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/builder.js' );
$wfc_au_draft   = array(
	'nodes' => array(
		array( 'id' => 't', 'type' => 'trigger', 'event' => 'pass.order.paid' ),
		array( 'id' => 'e', 'type' => 'end' ),
	),
	'edges' => array( array( 'from' => 't', 'to' => 'e' ) ),
);
$wfc_au_wf      = array( 'id' => 7, 'name' => 'Einlass', 'draft' => $wfc_au_draft );
$wfc_au_new     = array( 'nodes' => array(), 'edges' => array() );
$wfc_au_tested  = $wfc_au_draft;
$wfc_au_tested['nodes'][] = array( 'id' => 'tag', 'type' => 'action', 'action' => 'workflow.tag.set' );

// O-01: the handler keeps the draft and brings the text back.
$wfc_au_handler = substr( $wfc_au_src, (int) strpos( $wfc_au_src, 'public function handle_workflow(): void {' ), 6000 );
$wfc_au_json    = (int) strpos( $wfc_au_handler, "if ( ! is_array( \$graph ) ) {" );
check( 'O-01 invalid JSON is not saved: the handler leaves before save() with the text, the name and the workflow in a transient', $wfc_au_json > 0 && strpos( $wfc_au_handler, "'workflow_captain_rejected_' . get_current_user_id()", $wfc_au_json ) < strpos( $wfc_au_handler, 'exit;', $wfc_au_json ) && strpos( $wfc_au_handler, 'exit;', $wfc_au_json ) < strpos( $wfc_au_handler, '$workflows->save(', $wfc_au_json ) && str_contains( $wfc_au_handler, "'raw'      => \$raw," ) && str_contains( $wfc_au_handler, "'rejected' => 1," ) && ! str_contains( $wfc_au_handler, "\$graph  = array(\n\t\t\t\t\t'nodes' => array()," ) );
check( 'O-01 the notice of the rejected save carries graph:not_json for the same action', str_contains( $wfc_au_handler, "'errors' => array( 'graph:not_json' )," ) );
$wfc_au_state = WorkflowsPage::editor_state( $wfc_au_wf, false, array( 'workflow' => 7, 'name' => 'Neu', 'raw' => '{"nodes": [' ), $wfc_au_new );
check( 'O-01 after a rejected save the editor shows the text as sent and its name, marked as not saved', '{"nodes": [' === $wfc_au_state['text'] && 'Neu' === $wfc_au_state['name'] && 'rejected' === $wfc_au_state['source'] && true === $wfc_au_state['unsaved'] && $wfc_au_draft === $wfc_au_state['graph'] );
check( 'O-01 a rejected text of another workflow is not shown', 'draft' === WorkflowsPage::editor_state( $wfc_au_wf, false, array( 'workflow' => 8, 'name' => 'x', 'raw' => '[' ), $wfc_au_new )['source'] );
$wfc_au_new_state = WorkflowsPage::editor_state( null, false, array( 'workflow' => 0, 'name' => 'Neu', 'raw' => 'kaputt' ), $wfc_au_new );
check( 'O-01 a new workflow is not created by an invalid save; its text comes back on "new"', 'kaputt' === $wfc_au_new_state['text'] && 'Neu' === $wfc_au_new_state['name'] );
$wfc_au_fields = WorkflowsPage::editor_fields( $wfc_au_state );
check( 'O-01 the field is marked and tied to the error, the text escaped', str_contains( $wfc_au_fields, '<span id="wfc-graph-error" class="wfc-field-error">The flow is not valid JSON.</span>' ) && str_contains( $wfc_au_fields, ' aria-invalid="true" aria-describedby="wfc-graph-error">{&quot;nodes&quot;: [</textarea>' ) && str_contains( $wfc_au_fields, 'value="Neu"' ) );
$wfc_au_notice = WorkflowsPage::violation_notice( array( 'graph:not_json' ), null, 7, 'save' );
check( 'O-01 the notice says nothing was saved (save and publish), the import keeps its own heading', str_contains( $wfc_au_notice, 'Not saved: the flow is not valid JSON.' ) && ! str_contains( $wfc_au_notice, 'Saved as draft' ) && str_contains( WorkflowsPage::violation_notice( array( 'graph:not_json' ), null, 7, 'publish' ), 'Not saved:' ) && str_contains( WorkflowsPage::violation_notice( array( 'graph:not_json' ), null, 0, 'import' ), 'could not be imported' ) && str_contains( WorkflowsPage::violation_notice( array( 'graph:cycle' ), null, 7, 'save' ), 'Saved as draft' ) );

// O-02: after a test run the editor shows the tested flow and name.
check( 'O-02 the test run keeps the workflow, the name and (for invalid JSON) the text', str_contains( $wfc_au_handler, "'workflow' => \$id," ) && str_contains( $wfc_au_handler, "'name'     => isset( \$_POST['name'] )" ) && str_contains( $wfc_au_handler, "'raw'      => is_array( \$graph ) ? null : \$raw," ) );
$wfc_au_dry = array( 'result' => array( 'path' => array(), 'error_node' => null ), 'graph' => $wfc_au_tested, 'sample' => array(), 'workflow' => 7, 'name' => 'Getestet' );
$wfc_au_s   = WorkflowsPage::editor_state( $wfc_au_wf, $wfc_au_dry, false, $wfc_au_new );
check( 'O-02 after a test run the editor shows the tested flow and name, not the draft, as not saved', $wfc_au_tested === $wfc_au_s['graph'] && str_contains( $wfc_au_s['text'], '"id": "tag"' ) && 'Getestet' === $wfc_au_s['name'] && 'dryrun' === $wfc_au_s['source'] && $wfc_au_s['unsaved'] );
check( 'O-02 the note "not saved yet" is shown above the fields', str_contains( WorkflowsPage::editor_fields( $wfc_au_s ), '<div class="notice notice-info inline wfc-unsaved-note"><p>The editor shows the flow of the test run. It is not saved yet' ) && ! str_contains( WorkflowsPage::editor_fields( $wfc_au_s ), 'aria-invalid' ) );
$wfc_au_same = WorkflowsPage::editor_state( $wfc_au_wf, array( 'graph' => $wfc_au_draft, 'workflow' => 7, 'name' => 'Einlass' ) + $wfc_au_dry, false, $wfc_au_new );
check( 'O-02 a test run of the saved flow is not "unsaved" and shows no note', ! $wfc_au_same['unsaved'] && ! str_contains( WorkflowsPage::editor_fields( $wfc_au_same ), 'wfc-unsaved-note' ) );
check( 'O-02 a test run of another workflow is ignored; one from before this change (without workflow) is used', 'draft' === WorkflowsPage::editor_state( $wfc_au_wf, array( 'workflow' => 9 ) + $wfc_au_dry, false, $wfc_au_new )['source'] && 'dryrun' === WorkflowsPage::editor_state( $wfc_au_wf, array( 'result' => $wfc_au_dry['result'], 'graph' => $wfc_au_tested, 'sample' => array() ), false, $wfc_au_new )['source'] );
$wfc_au_raw = WorkflowsPage::editor_state( $wfc_au_wf, array( 'graph' => null, 'raw' => '{x' ) + $wfc_au_dry, false, $wfc_au_new );
check( 'O-02 a test run of invalid JSON brings its text back', '{x' === $wfc_au_raw['text'] && $wfc_au_draft === $wfc_au_raw['graph'] && $wfc_au_raw['unsaved'] );
check( 'O-02 path, error node, unavailable actions and the head use the shown flow; the builder learns it is not saved', str_contains( $wfc_au_src, "\$dry    = 'dryrun' === \$state['source'] ? \$state['dry'] : false;" ) && str_contains( $wfc_au_src, "array( 'draft' => \$state['graph'] ) + \$wf" ) && str_contains( $wfc_au_src, "\$this->render_editor_head( \$wf, \$state['graph'] );" ) && str_contains( $wfc_au_src, "'unsaved'    => \$state['unsaved']," ) );
$wfc_au_draft_state = WorkflowsPage::editor_state( $wfc_au_wf, false, false, $wfc_au_new );
check( 'O-02 without a test run or rejected save the draft is shown as before', 'draft' === $wfc_au_draft_state['source'] && ! $wfc_au_draft_state['unsaved'] && 'Einlass' === $wfc_au_draft_state['name'] && $wfc_au_draft === json_decode( $wfc_au_draft_state['text'], true ) );

// O-03, O-07, O-13, O-15: texts of the builder, the same as the fallbacks in builder.js.
$wfc_au_t = ( new ReflectionMethod( WorkflowsPage::class, 'builder_i18n' ) )->invoke( null, array() );
$wfc_au_same_text = true;
foreach ( array( 'unsaved', 'invalidJsonField', 'jsonApplied', 'moved', 'removed', 'undone', 'redone' ) as $wfc_au_key ) {
	$wfc_au_same_text = $wfc_au_same_text && isset( $wfc_au_t[ $wfc_au_key ] ) && str_contains( $wfc_au_builder, "this.t( '" . $wfc_au_key . "', '" . $wfc_au_t[ $wfc_au_key ] . "' )" );
}
check( 'O-03/O-07/O-13/O-15 the new texts of the builder are translatable and the same as the fallbacks in builder.js', $wfc_au_same_text );
check( 'O-03 the warning before leaving reuses the text of the settings page', str_contains( $wfc_au_src, "'unsaved'            => __( 'There are unsaved changes. Leave the page anyway?', 'workflow-captain' )," ) );
check( 'O-13 the moved position names both coordinates', str_contains( $wfc_au_t['moved'], '%1$d' ) && str_contains( $wfc_au_t['moved'], '%2$d' ) );
check( 'O-15 the message after deleting names the node and the way back', str_contains( $wfc_au_t['removed'], '%s' ) && str_contains( $wfc_au_t['removed'], 'Ctrl+Z' ) );
