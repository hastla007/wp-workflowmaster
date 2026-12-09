<?php
/**
 * Support Captain as a provider (docs/SPEC-suite-events.md 4.6.5, spec 1.1.0; included by tests/run.php): the prefix
 * `support` belongs to the product `support-captain`, the consumer takes an adapter of it, stores every catalog type
 * as a valid envelope with exactly the catalog fields, and refuses personal fields.
 *
 * @package WorkflowCaptain
 */

use WorkflowCaptain\Adapter\AdapterRegistry;
use WorkflowCaptain\AdapterKit\AdapterConformance;
use WorkflowCaptain\Consumer\Consumer;
use WorkflowCaptain\Envelope\IdempotencyKey;
use WorkflowCaptain\Envelope\Validator;
use WorkflowCaptain\Store\EventStore;

echo "\n# Support Captain (spec 4.6.5)\n";

check( 'S-SC prefix support belongs to support-captain', 'support-captain' === Validator::product_for_prefix( 'support' ) );
check( 'S-SC support-captain is a product, not a connector key', in_array( 'support-captain', Validator::PRODUCTS, true ) && ! Validator::is_connector( 'support-captain' ) );

$sc_catalog = AdapterConformance::catalog()['products']['support-captain'] ?? array();
$sc_types   = array_column( $sc_catalog['events'] ?? array(), 'type' );
check( 'S-SC catalog: six ticket events of support-captain', array( 'support.ticket.created', 'support.ticket.replied', 'support.ticket.status_changed', 'support.ticket.closed', 'support.ticket.reopened', 'support.ticket.deleted' ) === $sc_types );
check( 'S-SC catalog: contract constant and minimum contract', 'SUPPORT_CAPTAIN_CONTRACT_VERSION' === ( $sc_catalog['contract_constant'] ?? '' ) && '1.0.0' === ( $sc_catalog['min_contract'] ?? '' ) );
$sc_hooks_ok = true;
foreach ( $sc_catalog['events'] ?? array() as $sc_event ) {
	$sc_hooks_ok = $sc_hooks_ok && 1 === preg_match( '/^support_captain_event_ticket_[a-z_]+_v1$/', $sc_event['hook'] ) && 'ticket' === $sc_event['subject_type'] && 'record' === $sc_event['id_kind'];
	foreach ( $sc_event['data_fields'] as $sc_field ) {
		// R-5.1: no subject line, text, name, address, key or link, whatever the field is called.
		$sc_hooks_ok = $sc_hooks_ok && 0 === preg_match( '/subject|body|text|title|name|mail|key|url|link|file|ip$/', $sc_field ) && 0 === preg_match( Validator::FORBIDDEN_DATA_NAME, $sc_field );
	}
}
check( 'S-SC catalog: hooks of the core, subject ticket (record), no personal field names', $sc_hooks_ok );

$sc_adapter        = new TestAdapter( 'support-captain', '1.0.0' );
$sc_adapter->types = $sc_types;
$sc_site           = site();
$sc_site->registry = new AdapterRegistry();
check( 'S-SC the registry takes an adapter of support-captain', $sc_site->registry->add( $sc_adapter ) && null !== $sc_site->registry->get( 'support-captain' ) );
$sc_site->consumer = new Consumer( $sc_site->store, $sc_site->registry, $sc_site->dispatcher, $sc_site->clock, 1, static function ( array $codes ) use ( $sc_site ): void {
	$sc_site->rejected[] = $codes;
} );

$sc_ticket = array( 'status' => 'in_progress', 'status_base' => 'in_progress', 'priority' => 'high', 'department' => 'billing', 'has_account' => true, 'customer_user_id' => 17, 'assignee_user_id' => 3 );
$sc_status = array( 'previous_status' => 'open', 'previous_status_base' => 'open' ) + $sc_ticket;
$sc_events = array(
	'support.ticket.created'        => array( array( 'status' => 'open', 'status_base' => 'open', 'source' => 'form_captain', 'form_id' => 9 ) + $sc_ticket, 'once' ),
	'support.ticket.replied'        => array( array( 'message_id' => 88, 'author_type' => 'agent', 'is_internal' => false, 'attachment_count' => 2 ) + $sc_ticket, 'message:88' ),
	'support.ticket.status_changed' => array( $sc_status, IdempotencyKey::status_change( 'open', 'in_progress', '2026-12-09T10:20:05Z' ) ),
	'support.ticket.closed'         => array( array( 'status' => 'closed', 'status_base' => 'closed' ) + $sc_status, IdempotencyKey::status_change( 'open', 'closed', '2026-12-09T10:20:05Z' ) ),
	'support.ticket.reopened'       => array( array( 'status' => 'open', 'status_base' => 'open', 'previous_status' => 'closed', 'previous_status_base' => 'closed' ) + $sc_ticket, IdempotencyKey::status_change( 'closed', 'open', '2026-12-09T10:20:05Z' ) ),
	'support.ticket.deleted'        => array( array(), 'once' ),
);
$sc_all_ok = true;
foreach ( $sc_events as $sc_type => list( $sc_data, $sc_disc ) ) {
	$sc_event = array(
		'type'          => $sc_type,
		'subject'       => array( 'type' => 'ticket', 'id' => '42', 'id_kind' => 'record' ),
		'data'          => $sc_data,
		'actor_user_id' => 3,
		'discriminator' => $sc_disc,
	);
	$sc_kit   = AdapterConformance::check_event( $sc_adapter, $sc_event );
	$sc_res   = $sc_site->consumer->capture( $sc_adapter, $sc_event );
	$sc_rows  = $sc_site->store->find( array(), 100, 0 );
	$sc_env   = array();
	foreach ( $sc_rows as $sc_row ) {
		if ( $sc_type === ( $sc_row['envelope']['type'] ?? '' ) ) {
			$sc_env = $sc_row['envelope'];
		}
	}
	$sc_entry = AdapterConformance::catalog_entry( $sc_type );
	$sc_ok    = array() === $sc_kit && Consumer::CAPTURED === $sc_res && Validator::is_valid( $sc_env ) && 'support-captain' === $sc_env['source']['product'] && '1.0.0' === $sc_env['source']['contract_version']
		&& array() === array_diff( array_keys( $sc_env['data'] ), $sc_entry['data_fields'] ) && count( $sc_data ) === count( $sc_env['data'] )
		&& IdempotencyKey::make( 1, 1, $sc_type, 'ticket', '42', $sc_disc ) === $sc_env['idempotency_key'];
	check( "S-SC {$sc_type}: kit clean, captured, valid envelope with exactly the catalog fields and the documented key", $sc_ok );
	$sc_all_ok = $sc_all_ok && $sc_ok;
}

$sc_reply = array(
	'type'          => 'support.ticket.replied',
	'subject'       => array( 'type' => 'ticket', 'id' => '42', 'id_kind' => 'record' ),
	'data'          => array( 'message_id' => 88, 'author_type' => 'agent' ),
	'discriminator' => 'message:88',
);
check( 'S-SC A-7 the same reply twice is stored once (R-7.10)', EventStore::DUPLICATE === $sc_site->consumer->capture( $sc_adapter, $sc_reply ) );
$sc_next                  = $sc_reply;
$sc_next['data']          = array( 'message_id' => 89, 'author_type' => 'customer' );
$sc_next['discriminator'] = 'message:89';
check( 'S-SC A-7 another reply on the same ticket is a new event', Consumer::CAPTURED === $sc_site->consumer->capture( $sc_adapter, $sc_next ) );

foreach ( array( 'customer_email' => 'kunde@example.com', 'customer_name' => 'Erika Muster', 'message' => 'Hallo', 'access_key' => 'abc' ) as $sc_field => $sc_value ) {
	$sc_bad                       = $sc_reply;
	$sc_bad['data'][ $sc_field ]  = $sc_value;
	$sc_bad['data']['message_id'] = 90;
	$sc_bad['discriminator']      = 'message:90-' . $sc_field;
	check( "S-SC A-3 the adapter kit refuses {$sc_field} in a support event (not in the catalog)", array() !== AdapterConformance::check_event( $sc_adapter, $sc_bad ) );
	if ( 'access_key' !== $sc_field ) {
		check( "S-SC R-5.5 the consumer refuses {$sc_field} by its name", Consumer::REJECTED === $sc_site->consumer->capture( $sc_adapter, $sc_bad ) );
	}
}
