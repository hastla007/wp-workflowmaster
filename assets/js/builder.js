/**
 * Workflow Captain – visual builder, first version (WF-BUILDER-01, -03, -04, -08, -09).
 *
 * Works on the JSON textarea of the workflow editor: reads the graph, lets the user edit it on a canvas or in a linear
 * list, and writes it back on every change. The server validates on save and publish (src/Engine/Graph.php), so this
 * file only helps editing; it decides nothing.
 *
 * No build step, no dependencies. Data from PHP: window.workflowCaptainBuilder = { actions: [{key,label,fields}], events: [], i18n: {} }
 * and optionally sources (origin of events and actions), timezone and locale (schedule preview), focusNode (jump from
 * a run step to its node), conditions ({maxDepth, maxRules} of Engine\Conditions), violations (node ID => codes the
 * server reported at the last check; their sentences come as i18n "violation:<code>") and selectNode (node to select
 * after "Show in editor" in the notice of the last check; links with data-wfc-select are handled without a reload) and
 * noAction (node ID => {action, text}: text for an action node whose action is not available, contract 0.5.0).
 */
( function () {
	'use strict';

	const NS = 'http://www.w3.org/2000/svg';
	const W = 180;
	const H = 64;
	const WEEKDAYS = [ 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ];
	const ENVELOPE_FIELDS = [ 'type', 'subject.type', 'subject.id', 'subject.id_kind', 'source.product', 'actor_user_id' ];
	const OPERATORS = [ 'eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'in', 'not_in', 'contains', 'exists', 'not_exists' ];
	const DRAG_TYPE = 'application/x-wfc-node';
	// Server codes the builder checks itself (problems()); shown from the last check only when not covered here.
	const COVERED = /^(needs_exactly_one_outgoing_edge|needs_one_then_and_one_else|unreachable|unknown_action|end_has_outgoing_edge|invalid_delay|condition:.*|schedule:.*)$/;

	function el( tag, attrs, children ) {
		const node = document.createElement( tag );
		Object.entries( attrs || {} ).forEach( ( [ k, v ] ) => {
			if ( 'text' === k ) {
				node.textContent = v;
			} else if ( k.startsWith( 'on' ) ) {
				node.addEventListener( k.slice( 2 ), v );
			} else if ( null !== v && undefined !== v && false !== v ) {
				node.setAttribute( k, true === v ? '' : v );
			}
		} );
		( children || [] ).forEach( ( c ) => node.appendChild( c ) );
		return node;
	}

	let uid = 0;

	/** Paragraph with a label tied to its control (for/id), so screen readers name every field. */
	function labelled( text, input ) {
		if ( ! input.id ) {
			uid++;
			input.id = 'wfc-f' + uid;
		}
		return el( 'p', {}, [ el( 'label', { for: input.id, text } ), el( 'br' ), input ] );
	}

	/**
	 * The text without its last word and the separators before it ("Message to site opera" -> "Message to site"). A
	 * shortened text ends at a word boundary, so its words are still words of the accessible name (WCAG 2.5.3). One long
	 * word is cut by characters.
	 */
	function dropWord( text ) {
		const base = text.replace( /…$/, '' ).trimEnd();
		const shorter = base.replace( /[\p{L}\p{N}]+[^\p{L}\p{N}]*$/u, '' ).replace( /[^\p{L}\p{N}]+$/u, '' );
		return '' !== shorter && shorter !== base ? shorter : base.slice( 0, -1 ).trimEnd();
	}

	/** Text of at most $max characters, shortened by whole words with "…". */
	function shorten( text, max ) {
		let out = text;
		while ( out.length > max - 1 && out.length > 1 ) {
			out = dropWord( out );
		}
		return out === text ? text : out + '…';
	}

	function svg( tag, attrs ) {
		const node = document.createElementNS( NS, tag );
		Object.entries( attrs || {} ).forEach( ( [ k, v ] ) => node.setAttribute( k, v ) );
		return node;
	}

	const offsetFormats = {};

	/** Offset of a time zone at an instant in ms (local minus UTC); fixed offsets like "+05:30" work without Intl. */
	function tzOffset( tz, t ) {
		const fixed = /^([+-])(\d{2}):?(\d{2})$/.exec( tz || '' );
		if ( fixed ) {
			return ( '-' === fixed[ 1 ] ? -1 : 1 ) * ( parseInt( fixed[ 2 ], 10 ) * 60 + parseInt( fixed[ 3 ], 10 ) ) * 60000;
		}
		if ( ! offsetFormats[ tz ] ) {
			offsetFormats[ tz ] = new Intl.DateTimeFormat( 'en-US', { timeZone: tz || 'UTC', hourCycle: 'h23', year: 'numeric', month: 'numeric', day: 'numeric', hour: 'numeric', minute: 'numeric', second: 'numeric' } );
		}
		const p = {};
		offsetFormats[ tz ].formatToParts( new Date( t ) ).forEach( ( x ) => {
			p[ x.type ] = x.value;
		} );
		return Date.UTC( +p.year, p.month - 1, +p.day, +p.hour % 24, +p.minute, +p.second ) - Math.floor( t / 1000 ) * 1000;
	}

	/**
	 * UTC instant of a local wall time, resolved like Schedule::local_time() in PHP (konzept 15.3, R-4.15): a time in
	 * the spring-forward gap moves forward by the gap; in the repeated hour the first occurrence counts. Checked against
	 * PHP for every quarter hour around the transitions of several zones.
	 */
	function localToUtc( tz, y, mo, d, h, mi ) {
		const guess = Date.UTC( y, mo - 1, d, h, mi );
		const before = tzOffset( tz, guess - 86400000 );
		const after = tzOffset( tz, guess + 86400000 );
		const valid = [ before, after ].map( ( o ) => guess - o ).filter( ( t ) => tzOffset( tz, t ) === guess - t );
		return valid.length ? Math.min( ...valid ) : guess - Math.min( before, after );
	}

	/** Next due times (ms) strictly after now, like Schedule::upcoming() in PHP (docs/UI-ENTWUERFE.md, section 4). */
	function upcoming( schedule, now, tz, count ) {
		const s = schedule || {};
		const m = /^([01]\d|2[0-3]):([0-5]\d)$/.exec( s.time || '' );
		if ( ! m || ! [ 'daily', 'weekly', 'monthly' ].includes( s.frequency ) || ( 'weekly' === s.frequency && ! ( s.weekday >= 1 && s.weekday <= 7 ) ) || ( 'monthly' === s.frequency && ! ( s.day >= 1 && s.day <= 28 ) ) ) {
			return [];
		}
		const local = new Date( now + tzOffset( tz, now ) );
		const out = [];
		count = count || 3;
		for ( let i = 0; i <= 31 * count + 1 && out.length < count; i++ ) {
			const day = new Date( Date.UTC( local.getUTCFullYear(), local.getUTCMonth(), local.getUTCDate() + i ) );
			if ( 'weekly' === s.frequency && ( ( day.getUTCDay() + 6 ) % 7 ) + 1 !== s.weekday ) {
				continue;
			}
			if ( 'monthly' === s.frequency && day.getUTCDate() !== s.day ) {
				continue;
			}
			const t = localToUtc( tz, day.getUTCFullYear(), day.getUTCMonth() + 1, day.getUTCDate(), parseInt( m[ 1 ], 10 ), parseInt( m[ 2 ], 10 ) );
			if ( t > now ) {
				out.push( t );
			}
		}
		return out;
	}

	/**
	 * Violation codes of a condition, the same rules as Conditions::validate() in PHP: groups need "and"/"or" and at
	 * least one item, at most maxDepth levels (the condition itself is level 1) and maxRules rules.
	 */
	function conditionViolations( rules, maxDepth, maxRules ) {
		const v = [];
		let count = 0;
		const isObject = ( x ) => x && 'object' === typeof x && ! Array.isArray( x );
		const group = ( g, depth ) => {
			if ( ! isObject( g ) || ! [ 'and', 'or' ].includes( g.op ) || ! Array.isArray( g.items ) || ! g.items.length ) {
				v.push( 'condition:invalid_group' );
				return;
			}
			if ( depth > maxDepth ) {
				v.push( 'condition:too_deep' );
				return;
			}
			g.items.forEach( ( item ) => {
				if ( isObject( item ) && null !== item.op && undefined !== item.op ) {
					group( item, depth + 1 );
					return;
				}
				count++;
				if ( ! isObject( item ) || 'string' !== typeof item.field || ! ( ENVELOPE_FIELDS.includes( item.field ) || /^data\.[a-z][a-z0-9_]*$/.test( item.field ) ) ) {
					v.push( 'condition:invalid_field' );
				}
				const op = isObject( item ) ? item.operator : undefined;
				if ( ! OPERATORS.includes( op ) ) {
					v.push( 'condition:invalid_operator' );
					return;
				}
				const value = undefined === item.value ? null : item.value;
				if ( [ 'in', 'not_in' ].includes( op ) && ( ! Array.isArray( value ) || value.length > 50 ) ) {
					v.push( 'condition:list_expected' );
				} else if ( [ 'gt', 'gte', 'lt', 'lte' ].includes( op ) && ! ( 'number' === typeof value && isFinite( value ) ) ) {
					v.push( 'condition:number_expected' );
				} else if ( [ 'eq', 'neq', 'contains' ].includes( op ) && null !== value && 'object' === typeof value ) {
					v.push( 'condition:scalar_expected' );
				}
			} );
		};
		group( rules, 1 );
		if ( count > maxRules ) {
			v.push( 'condition:too_many_rules' );
		}
		return Array.from( new Set( v ) );
	}

	/** Number of rules in a condition, groups included. */
	function countRules( g ) {
		return ( g && Array.isArray( g.items ) ? g.items : [] ).reduce( ( sum, item ) => sum + ( item && null !== item.op && undefined !== item.op ? countRules( item ) : 1 ), 0 );
	}

	class Builder {
		constructor( textarea, config ) {
			this.textarea = textarea;
			this.config = config || { actions: [], events: [], i18n: {} };
			this.t = ( key, fallback ) => ( this.config.i18n && this.config.i18n[ key ] ) || fallback;
			this.selected = null;
			this.zoom = 1;
			this.connectFrom = null;
			this.drag = null;
			this.history = [];
			this.future = [];
			// Codes from the last server check, per node; dropped with the first change, since they may no longer hold.
			this.serverViolations = this.config.violations || {};
			// The live region exists before any message, outside the part that is rebuilt, so screen readers know it
			// when the first message comes (screen reader protocol F7).
			this.live = el( 'div', { class: 'screen-reader-text wfc-live', 'aria-live': 'polite' } );
			textarea.parentNode.insertBefore( this.live, textarea );
			// Unsaved changes: set by every change, by an edit of the JSON field and by a page that shows a flow that is not
			// saved (test run, rejected save); the warning before leaving uses it (WF-AUD-O-03).
			this.dirty = !! this.config.unsaved;
			this.submitting = false;
			this.text = textarea.value;
			this.read();
			this.watchPage();
			this.focusNode = this.config.focusNode || null;
			if ( this.focusNode && this.node( this.focusNode ) ) {
				this.selected = this.focusNode;
			} else if ( this.config.selectNode && this.node( this.config.selectNode ) ) {
				// "Show in editor" in the notice of the last check: select the node, so the inspector shows its problems.
				this.selected = this.config.selectNode;
				this.focusFinding( this.selected );
			}
			this.render();
			this.showFocus();
			this.interceptNotice();
		}

		/**
		 * Listens outside the builder: an edit of the JSON field is read back (WF-AUD-O-07); typing a name marks the page
		 * as changed, sending the form does not warn; leaving with unsaved changes asks first, like the settings page
		 * (settings.js, WF-AUD-O-03).
		 */
		watchPage() {
			const textarea = this.textarea;
			textarea.addEventListener( 'change', () => this.readBack() );
			const form = textarea.form;
			if ( form ) {
				form.addEventListener( 'input', ( ev ) => {
					if ( ev.target && 'name' === ev.target.name ) {
						this.dirty = true;
					}
				} );
				form.addEventListener( 'submit', () => {
					// A move by the arrow keys that is not written yet goes into the field before the form data is read.
					this.flushMove();
					this.submitting = true;
				} );
			}
			const win = textarea.ownerDocument.defaultView;
			win.addEventListener( 'beforeunload', ( ev ) => {
				this.flushMove();
				if ( ! this.dirty || this.submitting ) {
					return undefined;
				}
				const text = this.t( 'unsaved', 'There are unsaved changes. Leave the page anyway?' );
				ev.preventDefault();
				ev.returnValue = text;
				return text;
			} );
		}

		/**
		 * The JSON field was edited by hand: take the text over (one step of the undo history), or show why not. With
		 * invalid JSON the builder shows only the error, so no builder action can overwrite the text (WF-AUD-O-07).
		 */
		readBack() {
			if ( this.textarea.value === this.text ) {
				return;
			}
			this.flushMove();
			this.history.push( this.text );
			if ( this.history.length > 50 ) {
				this.history.shift();
			}
			this.future = [];
			this.text = this.textarea.value;
			this.dirty = true;
			this.serverViolations = {};
			this.connectFrom = null;
			this.connectBranch = null;
			this.read();
			if ( this.selected && ! this.node( this.selected ) ) {
				this.selected = null;
			}
			this.render();
			this.announce( this.error || this.t( 'jsonApplied', 'The flow from the field “Flow (JSON)” was taken over.' ) );
		}

		/** Writes a move by the arrow keys that is still waiting (one commit per series of key presses, WF-AUD-O-13). */
		flushMove() {
			if ( ! this.moveTimer ) {
				return;
			}
			clearTimeout( this.moveTimer );
			this.moveTimer = null;
			const doc = this.textarea.ownerDocument;
			const g = doc.activeElement && doc.activeElement.closest ? doc.activeElement.closest( '.wfc-node' ) : null;
			if ( g && this.root && this.root.contains( g ) ) {
				this.focusTarget = g.getAttribute( 'data-id' );
			}
			this.commit();
		}

		/**
		 * Focus after "Show in editor": the first field the last check marked (aria-invalid), else the node itself
		 * (recheck P5 N1). Takes effect with the next render().
		 */
		focusFinding( id ) {
			this.focusSelector = '.wfc-inspector [aria-invalid="true"]';
			this.focusTarget = id;
		}

		/**
		 * "Show in editor" in the notice of the last check, on the editor of the same workflow: selects the node without
		 * reloading, so the codes of that check stay with the node and its fields (recheck P5 N1). Without this script,
		 * or for a node that is gone, the link loads the page as before.
		 */
		interceptNotice() {
			const doc = this.textarea.ownerDocument;
			const here = new URL( doc.location.href ).searchParams.get( 'edit' );
			doc.addEventListener( 'click', ( ev ) => {
				const a = ev.target && ev.target.closest ? ev.target.closest( 'a[data-wfc-select]' ) : null;
				if ( ! a || ev.defaultPrevented || ev.button || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey ) {
					return;
				}
				const id = a.getAttribute( 'data-wfc-select' );
				if ( here !== new URL( a.href, doc.location.href ).searchParams.get( 'edit' ) || ! this.node( id ) ) {
					return;
				}
				ev.preventDefault();
				this.selected = id;
				this.focusFinding( id );
				this.render();
				const g = this.root.querySelector( '.wfc-node[data-id="' + id + '"]' );
				if ( g && g.scrollIntoView ) {
					g.scrollIntoView( { block: 'center', inline: 'center' } );
				}
			} );
		}

		/** Jump from a run step (focusNode): scroll the node into view and say so (docs/UI-ENTWUERFE.md, section 5). */
		showFocus() {
			if ( ! this.focusNode ) {
				const g = this.selected ? this.root.querySelector( '.wfc-node[data-id="' + this.selected + '"]' ) : null;
				if ( g && g.scrollIntoView ) {
					g.scrollIntoView( { block: 'center', inline: 'center' } );
				}
				return;
			}
			if ( ! this.node( this.focusNode ) ) {
				this.announce( this.t( 'focusMissing', 'The node from the run no longer exists in the draft:' ) + ' ' + this.focusNode, 1000 );
				return;
			}
			const g = this.root.querySelector( '.wfc-node[data-id="' + this.focusNode + '"]' );
			if ( g && g.scrollIntoView ) {
				g.scrollIntoView( { block: 'center', inline: 'center' } );
			}
			this.announce( this.t( 'focusShown', 'Node from the run highlighted:' ) + ' ' + this.label( this.node( this.focusNode ) ), 1000 );
		}

		/** Product of an event type or action key and its label, plugin and contract version (from PHP). */
		origin( n ) {
			const src = this.config.sources || {};
			let product = null;
			if ( 'trigger' === n.type ) {
				product = ( src.events || {} )[ n.event ] || null;
			} else if ( 'action' === n.type ) {
				product = ( src.actions || {} )[ n.action ] || null;
			}
			if ( ! product ) {
				return null;
			}
			const info = ( src.products || {} )[ product ] || {};
			return { product, label: info.label || product, version: info.version || null, contract: info.contract || null };
		}

		/** Small heading of a node: origin and kind, e.g. "WOOCOMMERCE · AUSLÖSER". */
		kicker( n ) {
			return this.kickerText( n ).toLocaleUpperCase();
		}

		kickerText( n ) {
			const kinds = { trigger: this.t( 'trigger', 'Trigger' ), action: this.t( 'action', 'Action' ), condition: this.t( 'condition', 'If/else' ), delay: this.t( 'delay', 'Delay' ), end: this.t( 'end', 'End' ) };
			const o = this.origin( n );
			return ( o ? o.label + ' · ' : '' ) + ( kinds[ n.type ] || n.type );
		}

		/** Title line of a node: the event of a trigger, otherwise its label. */
		titleText( n ) {
			return 'trigger' === n.type ? ( n.event || '?' ) : this.label( n );
		}

		/**
		 * Whether the small heading only repeats the start of the title ("END" above "End", "DELAY" above "Delay: 1 day(s)").
		 * Screen readers skip it then (aria-hidden), and the accessible name starts with the title.
		 */
		kickerRepeats( n ) {
			return this.titleText( n ).toLocaleLowerCase().startsWith( this.kickerText( n ).toLocaleLowerCase() );
		}

		/**
		 * Accessible name of a node. It starts with the texts shown on the node in the same order (heading, title, short
		 * description), so speech input ("click Workflow Captain Action") finds it (WCAG 2.5.3, axe
		 * label-content-name-mismatch), then the mark of the run.
		 */
		ariaLabel( n ) {
			const summary = this.summary( n );
			const head = this.kickerRepeats( n ) ? this.titleText( n ) : this.kickerText( n ) + ': ' + this.titleText( n );
			return head + ( summary ? ', ' + summary : '' ) + ( this.focusNode === n.id ? ', ' + this.t( 'fromRun', 'from the run' ) : '' );
		}

		/** Readable short description of a node instead of its ID (docs/UI-ENTWUERFE.md, section 2). */
		summary( n ) {
			if ( 'trigger' === n.type ) {
				if ( 'workflow.schedule.due' === n.event && n.schedule ) {
					const s = n.schedule;
					const freq = { daily: this.t( 'daily', 'daily' ), weekly: this.t( 'weekly', 'weekly' ), monthly: this.t( 'monthly', 'monthly' ) }[ s.frequency ] || '';
					const when = 'weekly' === s.frequency ? ' ' + this.t( 'weekday' + s.weekday, WEEKDAYS[ ( s.weekday || 1 ) - 1 ] ) : ( 'monthly' === s.frequency ? ' ' + this.t( 'dayShort', 'on day' ) + ' ' + s.day + '.' : '' );
					return freq + when + ' ' + ( s.time || '' );
				}
				const serial = { subject: this.t( 'serialSubject', 'one at a time per object' ), actor: this.t( 'serialActor', 'one at a time per user' ) };
				return serial[ n.serialize ] || '';
			}
			if ( 'action' === n.type ) {
				const c = n.config || {};
				const text = [ 'subject', 'tag', 'text', 'message' ].map( ( k ) => c[ k ] ).find( ( v ) => 'string' === typeof v && '' !== v.trim() );
				return text ? text.replace( /\s+/g, ' ' ).trim() : '';
			}
			if ( 'condition' === n.type ) {
				const items = ( n.rules && Array.isArray( n.rules.items ) ) ? n.rules.items : [];
				const r = items[ 0 ];
				if ( ! r ) {
					return '';
				}
				if ( r.op ) {
					return this.t( 'ruleGroups', 'Rule groups' );
				}
				const op = { eq: '=', neq: '≠', gt: '>', gte: '≥', lt: '<', lte: '≤', in: '∈', not_in: '∉', contains: '∋', exists: this.t( 'opExists', 'exists' ), not_exists: this.t( 'opMissing', 'is missing' ) }[ r.operator ] || r.operator;
				const value = [ 'exists', 'not_exists' ].includes( r.operator ) ? '' : ' ' + ( Array.isArray( r.value ) ? r.value.join( ', ' ) : String( undefined === r.value ? '' : r.value ) );
				return String( r.field || '' ).replace( /^data\./, '' ) + ' ' + op + value + ( items.length > 1 ? ' (+' + ( items.length - 1 ) + ')' : '' );
			}
			return '';
		}

		read() {
			this.error = null;
			try {
				const g = JSON.parse( this.textarea.value || '{}' );
				if ( ! g || 'object' !== typeof g || Array.isArray( g ) ) {
					throw new Error( 'not an object' );
				}
				this.graph = { nodes: Array.isArray( g.nodes ) ? g.nodes : [], edges: Array.isArray( g.edges ) ? g.edges : [] };
			} catch ( e ) {
				this.graph = { nodes: [], edges: [] };
				this.error = this.t( 'invalidJsonField', 'The field “Flow (JSON)” does not contain valid JSON. Correct it there; the builder shows the flow again after that.' );
			}
			this.layoutMissing();
		}

		/** Gives nodes without position a simple top-down layout (WF-BUILDER-08 automatic arrangement). */
		layoutMissing( force ) {
			const depth = {};
			const trigger = this.graph.nodes.find( ( n ) => 'trigger' === n.type );
			if ( trigger ) {
				const queue = [ [ trigger.id, 0 ] ];
				while ( queue.length ) {
					const [ id, d ] = queue.shift();
					if ( undefined !== depth[ id ] ) {
						continue;
					}
					depth[ id ] = d;
					this.graph.edges.filter( ( e ) => e.from === id ).forEach( ( e ) => queue.push( [ e.to, d + 1 ] ) );
				}
			}
			const perRow = {};
			this.graph.nodes.forEach( ( n ) => {
				if ( force || 'number' !== typeof n.x || 'number' !== typeof n.y ) {
					const d = undefined === depth[ n.id ] ? Object.keys( depth ).length + 1 : depth[ n.id ];
					perRow[ d ] = ( perRow[ d ] || 0 ) + 1;
					n.x = 40 + ( perRow[ d ] - 1 ) * ( W + 40 );
					n.y = 30 + d * ( H + 50 );
				}
			} );
		}

		commit() {
			// A waiting move by the arrow keys is part of this change.
			clearTimeout( this.moveTimer );
			this.moveTimer = null;
			this.dirty = true;
			this.serverViolations = {};
			this.history.push( this.textarea.value );
			if ( this.history.length > 50 ) {
				this.history.shift();
			}
			this.future = [];
			this.write();
		}

		write() {
			this.textarea.value = JSON.stringify( this.graph, null, 2 );
			this.text = this.textarea.value;
			this.textarea.dispatchEvent( new Event( 'input' ) );
			// A text field fires "change" while Tab is moving the focus on: rebuild after the move, so the focus lands
			// on the next field instead of the page start (WF-BUILDER-09).
			// Depending on the browser, "change" comes before or after the old field lost the focus (then: body).
			const doc = this.root ? this.root.ownerDocument : null;
			const active = doc ? doc.activeElement : null;
			if ( doc && ( ! active || active === doc.body || ( this.root.contains( active ) && active.matches( 'input:not([type=checkbox]):not([type=radio]), textarea' ) ) ) ) {
				clearTimeout( this.pending );
				this.pending = setTimeout( () => this.render(), 0 );
				return;
			}
			this.render();
		}

		undo() {
			this.flushMove();
			if ( ! this.history.length ) {
				return;
			}
			this.future.push( this.textarea.value );
			this.textarea.value = this.history.pop();
			this.restoreText( this.t( 'undone', 'Undone.' ) );
		}

		redo() {
			this.flushMove();
			if ( ! this.future.length ) {
				return;
			}
			this.history.push( this.textarea.value );
			this.textarea.value = this.future.pop();
			this.restoreText( this.t( 'redone', 'Redone.' ) );
		}

		/** After undo or redo: read the restored text, rebuild and say what happened (Ctrl+Z gives no other feedback). */
		restoreText( message ) {
			this.text = this.textarea.value;
			this.dirty = true;
			this.connectFrom = null;
			this.connectBranch = null;
			this.read();
			if ( this.selected && ! this.node( this.selected ) ) {
				this.selected = null;
			}
			this.render();
			this.announce( message );
		}

		node( id ) {
			return this.graph.nodes.find( ( n ) => n.id === id );
		}

		label( n ) {
			if ( 'trigger' === n.type ) {
				return this.t( 'trigger', 'Trigger' ) + ': ' + ( n.event || '?' );
			}
			if ( 'action' === n.type ) {
				const a = this.config.actions.find( ( x ) => x.key === n.action );
				return a ? a.label : ( n.action || this.t( 'action', 'Action' ) );
			}
			if ( 'condition' === n.type ) {
				return this.t( 'condition', 'If/else' );
			}
			if ( 'delay' === n.type ) {
				const units = { minutes: this.t( 'minutes', 'min' ), hours: this.t( 'hours', 'h' ), days: this.t( 'days', 'day(s)' ), weeks: this.t( 'weeks', 'week(s)' ) };
				return this.t( 'delay', 'Delay' ) + ': ' + ( n.amount || '?' ) + ' ' + ( units[ n.unit ] || n.unit || '' );
			}
			return this.t( 'end', 'End' );
		}

		/** First position from (x, y) to the right that overlaps no node, so a new node never hides another. */
		freeSpot( x, y ) {
			const overlaps = ( px, py ) => this.graph.nodes.some( ( m ) => Math.abs( m.x - px ) < W + 20 && Math.abs( m.y - py ) < H + 20 );
			while ( overlaps( x, y ) ) {
				x += W + 40;
			}
			return [ x, y ];
		}

		newId( type ) {
			let i = 1;
			while ( this.node( type + i ) ) {
				i++;
			}
			return type + i;
		}

		/** Adds a node from the palette; at = [x, y] when it was dropped on the canvas, else below the selected node. */
		add( type, at ) {
			if ( 'trigger' === type && this.graph.nodes.some( ( n ) => 'trigger' === n.type ) ) {
				this.announce( this.t( 'oneTrigger', 'A workflow has exactly one trigger.' ) );
				return;
			}
			const n = { id: this.newId( type ), type };
			if ( 'trigger' === type ) {
				n.event = this.config.events[ 0 ] || '';
			} else if ( 'action' === type ) {
				n.action = ( this.config.actions[ 0 ] || {} ).key || '';
				n.config = {};
			} else if ( 'condition' === type ) {
				n.rules = { op: 'and', items: [ { field: 'data.', operator: 'eq', value: '' } ] };
				n.missing = 'false';
			} else if ( 'delay' === type ) {
				n.unit = 'hours';
				n.amount = 1;
			}
			const last = this.selected ? this.node( this.selected ) : null;
			const spot = at ? this.freeSpot( at[ 0 ], at[ 1 ] ) : this.freeSpot( last ? last.x : 40, last ? last.y + H + 50 : 30 );
			n.x = spot[ 0 ];
			n.y = spot[ 1 ];
			this.graph.nodes.push( n );
			this.selected = n.id;
			this.focusTarget = n.id;
			this.commit();
			this.announce( this.t( 'added', 'Node added:' ) + ' ' + this.label( n ) );
		}

		remove( id ) {
			const gone = this.node( id );
			const before = this.graph.edges.find( ( e ) => e.to === id );
			const trigger = this.graph.nodes.find( ( n ) => 'trigger' === n.type && n.id !== id );
			// The focus goes to the node before the deleted one (or the trigger), never back to the page start.
			this.focusTarget = before ? before.from : ( trigger ? trigger.id : null );
			this.graph.nodes = this.graph.nodes.filter( ( n ) => n.id !== id );
			this.graph.edges = this.graph.edges.filter( ( e ) => e.from !== id && e.to !== id );
			this.selected = null;
			this.commit();
			// Said with the way back, since the node is gone without a trace on the canvas (WF-AUD-O-15).
			this.announce( this.t( 'removed', 'Node deleted: %s. Undo (Ctrl+Z) restores it.' ).replace( '%s', gone ? this.label( gone ) : id ) );
		}

		/** Connects from → to; a condition asks for the branch (Dann/Sonst, WF-BUILDER-03). */
		connect( from, to, branch ) {
			const src = this.node( from );
			if ( ! src || from === to || 'end' === src.type || 'trigger' === ( this.node( to ) || {} ).type ) {
				return;
			}
			if ( 'condition' === src.type ) {
				branch = branch || ( this.graph.edges.some( ( e ) => e.from === from && 'then' === e.branch ) ? 'else' : 'then' );
				this.graph.edges = this.graph.edges.filter( ( e ) => ! ( e.from === from && e.branch === branch ) );
				this.graph.edges.push( { from, to, branch } );
			} else {
				this.graph.edges = this.graph.edges.filter( ( e ) => e.from !== from );
				this.graph.edges.push( { from, to } );
			}
			this.commit();
		}

		/** Limits of conditions from Engine\\Conditions (default: one level of groups, 20 rules). */
		limits() {
			const c = this.config.conditions || {};
			return { depth: c.maxDepth || 2, rules: c.maxRules || 20 };
		}

		/** Nodes reachable from the trigger, for the "not connected" warning (Graph: unreachable). */
		reachable() {
			const seen = new Set();
			const trigger = this.graph.nodes.find( ( n ) => 'trigger' === n.type );
			const stack = trigger ? [ trigger.id ] : [];
			while ( stack.length ) {
				const id = stack.pop();
				if ( ! seen.has( id ) ) {
					seen.add( id );
					this.graph.edges.filter( ( e ) => e.from === id ).forEach( ( e ) => stack.push( e.to ) );
				}
			}
			return seen;
		}

		/**
		 * What keeps a node from being published, as {code, text} (docs/UI-ENTWUERFE.md, section 3): missing provider,
		 * open outputs, invalid rules or settings (the same rules as Graph and Conditions in PHP), and codes from the last
		 * server check the builder does not test itself. The server decides; this only points to the node.
		 */
		problems( n, reach ) {
			const out = [];
			const add = ( code, text ) => out.push( { code, text } );
			const outs = this.graph.edges.filter( ( e ) => e.from === n.id );
			if ( 'trigger' === n.type ) {
				if ( this.config.events.length && ! this.config.events.includes( n.event ) ) {
					add( 'provider', this.t( 'problemProvider', 'Provider not available: no registered adapter delivers this event.' ) );
				}
				if ( 'workflow.schedule.due' === n.event && ! upcoming( n.schedule, Date.now(), this.config.timezone || 'UTC', 1 ).length ) {
					add( 'schedule', this.t( 'nextNone', 'No dates: the schedule is incomplete.' ) );
				}
			} else if ( 'action' === n.type && ! this.config.actions.some( ( x ) => x.key === n.action ) ) {
				// Text of an add-on for this node and action (workflow_captain_action_unavailable_text_v1, contract 0.5.0).
				const own = ( this.config.noAction || {} )[ n.id ];
				add( 'action', own && own.action === ( n.action || '' ) && 'string' === typeof own.text && own.text ? own.text : this.t( 'problemAction', 'Action not available: the provider is missing or not active.' ) );
			} else if ( 'condition' === n.type ) {
				const texts = {
					'condition:invalid_group': this.t( 'problemGroup', 'A group is empty or has no operator.' ),
					'condition:too_deep': this.t( 'problemDeep', 'Groups are nested too deeply: a group must not contain another group.' ),
					'condition:too_many_rules': this.t( 'problemRules', 'Too many rules (at most %d).' ).replace( '%d', this.limits().rules ),
					'condition:invalid_field': this.t( 'problemField', 'A rule has no valid field.' ),
					'condition:invalid_operator': this.t( 'problemOperator', 'A rule has no valid operator.' ),
					'condition:list_expected': this.t( 'problemList', 'For “in list”, enter values separated by commas.' ),
					'condition:number_expected': this.t( 'problemNumber', 'Enter a number for >, ≥, < and ≤.' ),
					'condition:scalar_expected': this.t( 'problemScalar', 'A rule needs a single value.' ),
				};
				const limits = this.limits();
				conditionViolations( n.rules, limits.depth, limits.rules ).forEach( ( code ) => add( code, texts[ code ] || code ) );
				if ( ! outs.some( ( e ) => 'then' === e.branch ) ) {
					add( 'then', this.t( 'thenOpen', 'The Then output is not connected. Connect it or close it with “End”.' ) );
				}
				if ( ! outs.some( ( e ) => 'else' === e.branch ) ) {
					add( 'else', this.t( 'elseOpen', 'The Else output is not connected. Connect it or close it with “End”.' ) );
				}
			} else if ( 'delay' === n.type && ( ! [ 'minutes', 'hours', 'days', 'weeks' ].includes( n.unit ) || ! Number.isInteger( n.amount ) || n.amount < 1 || n.amount > 1000 ) ) {
				add( 'delay', this.t( 'problemDelay', 'Enter a duration from 1 to 1000 and a unit.' ) );
			}
			if ( [ 'trigger', 'action', 'delay' ].includes( n.type ) && 1 !== outs.length ) {
				add( 'out', outs.length ? this.t( 'problemOutMany', 'More than one output.' ) : this.t( 'problemOut', 'The output is not connected. Connect it or close it with “End”.' ) );
			}
			if ( 'end' === n.type && outs.length ) {
				add( 'endOut', this.t( 'problemEnd', 'An end has no output.' ) );
			}
			if ( 'trigger' !== n.type && reach && ! reach.has( n.id ) ) {
				add( 'unreachable', this.t( 'problemUnreachable', 'Not connected to the trigger.' ) );
			}
			( this.serverViolations[ n.id ] || [] ).filter( ( code ) => ! COVERED.test( code ) ).forEach( ( code ) => add( 'server', this.t( 'problemServer', 'Reported at the last check:' ) + ' ' + this.violationText( code ) ) );
			return out;
		}

		/** Sentence for a code of the last server check (WorkflowsPage::violation_text), the code itself in brackets; unknown codes as they are. */
		violationText( code ) {
			const text = this.t( 'violation:' + code, '' );
			return text ? text + ' (' + code + ')' : code;
		}

		/** Codes of the last server check that belong to a setting of the node (e.g. "to:invalid" for "to"). */
		fieldViolations( n, key ) {
			return ( this.serverViolations[ n.id ] || [] ).filter( ( code ) => 0 === code.indexOf( key + ':' ) || ( 'versions' === key && 0 === code.indexOf( 'versions.' ) ) );
		}

		/**
		 * Marks a field with errors of the last server check: aria-invalid and the sentences in a text the field points
		 * to with aria-describedby, after its help text (WCAG 3.3.1).
		 */
		markField( n, key, input, container ) {
			const codes = this.fieldViolations( n, key );
			if ( ! codes.length ) {
				return;
			}
			uid++;
			const errorId = 'wfc-field-error' + uid;
			container.appendChild( el( 'span', { class: 'wfc-field-error', id: errorId, text: ' ' + this.t( 'fieldError', 'Error from the last check:' ) + ' ' + codes.map( ( c ) => this.violationText( c ) ).join( ' ' ) } ) );
			if ( input !== container ) {
				input.setAttribute( 'aria-invalid', 'true' ); // not on a fieldset (role group has no aria-invalid)
			}
			input.setAttribute( 'aria-describedby', ( ( input.getAttribute( 'aria-describedby' ) || '' ) + ' ' + errorId ).trim() );
		}

		/** Spoken and written form of a node's problems, e.g. "Warnung: Der Ausgang ist nicht verbunden." */
		problemText( list ) {
			return list.length ? this.t( 'warning', 'Warning' ) + ': ' + list.map( ( p ) => p.text ).join( ' ' ) : '';
		}

		/**
		 * Says a message in the live region. The region is emptied first and filled a moment later, so the same text
		 * twice in a row ("Connected.") is a change and is said again (screen reader protocol F7); a message right
		 * after the page load waits longer, until screen readers have taken in the page.
		 */
		announce( text, delay ) {
			if ( ! this.live ) {
				return;
			}
			clearTimeout( this.liveTimer );
			this.live.textContent = '';
			this.liveTimer = setTimeout( () => {
				this.live.textContent = text;
			}, undefined === delay ? 100 : delay );
		}

		/** Starts connecting from a node: the node shows it, a bar names it with a cancel button (F5). */
		startConnect( id, branch ) {
			this.connectFrom = id;
			this.connectBranch = branch || null;
			this.focusTarget = id;
			this.render();
			this.announce( this.t( 'connectHint', 'Choose a target. Escape cancels.' ) );
		}

		/** Ends the connect mode without a connection; the focus goes back to the node it started from (F5). */
		cancelConnect() {
			const from = this.connectFrom;
			this.connectFrom = null;
			this.connectBranch = null;
			this.focusTarget = from && this.node( from ) ? from : null;
			this.render();
			this.announce( this.t( 'connectCancelled', 'Connecting cancelled.' ) );
		}

		render() {
			// Rebuilding the DOM drops the focus; remember which control had it (WF-BUILDER-09, WCAG 2.4.3).
			const restore = this.root ? this.focusables().indexOf( this.root.ownerDocument.activeElement ) : -1;
			const linear = this.root ? this.root.querySelector( '.wfc-linear-wrap' ) : null;
			if ( linear ) {
				this.linearOpen = linear.open; // read here: the "toggle" event comes too late for this rebuild
			}
			if ( ! this.root ) {
				this.root = el( 'div', { class: 'wfc-builder' } );
				this.textarea.parentNode.insertBefore( this.root, this.textarea );
				// Escape ends the connect mode wherever the focus is in the builder (screen reader protocol F5).
				this.root.addEventListener( 'keydown', ( ev ) => {
					if ( 'Escape' === ev.key && this.connectFrom ) {
						ev.preventDefault();
						this.cancelConnect();
						return;
					}
					// Ctrl+Z / Ctrl+Y (Cmd on a Mac, Ctrl+Shift+Z too) undo and redo in the builder; in a text field they keep
					// their own meaning (WF-AUD-O-15).
					const key = ev.key ? ev.key.toLowerCase() : '';
					if ( ! ( ev.ctrlKey || ev.metaKey ) || ev.altKey || ! [ 'z', 'y' ].includes( key ) || ( ev.target.closest && ev.target.closest( 'input, textarea, select, [contenteditable]' ) ) ) {
						return;
					}
					ev.preventDefault();
					if ( 'z' === key && ! ev.shiftKey ) {
						this.undo();
					} else {
						this.redo();
					}
				} );
			}
			this.root.innerHTML = '';
			this.markTextarea();
			if ( this.error ) {
				// Invalid JSON in the field: only the error, no canvas and no buttons, so nothing overwrites the text before
				// it is corrected (WF-AUD-O-01, -07).
				this.root.appendChild( el( 'div', { class: 'notice notice-error inline wfc-json-error', id: 'wfc-builder-error' }, [ el( 'p', { text: this.error } ) ] ) );
				return;
			}
			const reach = this.reachable();
			this.issues = {};
			this.graph.nodes.forEach( ( n ) => {
				this.issues[ n.id ] = this.problems( n, reach );
			} );
			this.root.appendChild( this.toolbar() );
			const body = el( 'div', { class: 'wfc-builder-body' } );
			body.appendChild( this.canvas() );
			body.appendChild( this.inspector() );
			this.root.appendChild( body );
			this.root.appendChild( this.list() );
			this.fitNodeTexts();
			this.restoreFocus( restore );
		}

		/**
		 * The JSON field names its error: aria-invalid and the builder's error (and the server's after a rejected save)
		 * in aria-describedby; both go when the text is valid again (WCAG 3.3.1).
		 */
		markTextarea() {
			const t = this.textarea;
			const ids = ( t.getAttribute( 'aria-describedby' ) || '' ).split( /\s+/ ).filter( ( x ) => x && 'wfc-builder-error' !== x && ( this.error || 'wfc-graph-error' !== x ) );
			if ( this.error ) {
				ids.push( 'wfc-builder-error' );
				t.setAttribute( 'aria-invalid', 'true' );
			} else {
				t.removeAttribute( 'aria-invalid' );
				const server = t.ownerDocument.getElementById( 'wfc-graph-error' );
				if ( server ) {
					server.remove();
				}
			}
			if ( ids.length ) {
				t.setAttribute( 'aria-describedby', ids.join( ' ' ) );
			} else {
				t.removeAttribute( 'aria-describedby' );
			}
		}

		/** Path of an edge and the place of its branch label, null when a node is missing. */
		edgeGeometry( e ) {
			const a = this.node( e.from );
			const b = this.node( e.to );
			if ( ! a || ! b ) {
				return null;
			}
			const ax = a.x + ( 'else' === e.branch ? W * 0.75 : ( 'then' === e.branch ? W * 0.25 : W / 2 ) );
			const ay = a.y + H;
			const bx = b.x + W / 2;
			const by = b.y;
			const mid = ( ay + by ) / 2;
			return { d: `M ${ ax } ${ ay } C ${ ax } ${ mid }, ${ bx } ${ mid }, ${ bx } ${ by }`, lx: 'else' === e.branch ? ax + 8 : ax - 8, ly: ay + 14 };
		}

		/** Shows a node at its new place with its edges, without rebuilding (arrow keys and dragging, WF-AUD-O-13). */
		moveNode( n ) {
			if ( ! this.root ) {
				return;
			}
			const g = this.root.querySelector( `.wfc-node[data-id="${ n.id }"]` );
			if ( g ) {
				g.setAttribute( 'transform', `translate(${ n.x },${ n.y })` );
			}
			this.root.querySelectorAll( '.wfc-edge, .wfc-edge-label' ).forEach( ( x ) => {
				const e = { from: x.getAttribute( 'data-from' ), to: x.getAttribute( 'data-to' ), branch: x.getAttribute( 'data-branch' ) || undefined };
				if ( e.from !== n.id && e.to !== n.id ) {
					return;
				}
				const geo = this.edgeGeometry( e );
				if ( ! geo ) {
					return;
				}
				if ( x.classList.contains( 'wfc-edge' ) ) {
					x.setAttribute( 'd', geo.d );
				} else {
					x.setAttribute( 'x', geo.lx );
					x.setAttribute( 'y', geo.ly );
				}
			} );
		}

		/**
		 * Shortens the texts of the nodes that are wider than the node with the real fonts (with "…"; the full text is in
		 * the tooltip and the accessible name). The character limits in canvas() are only a first cut: with the wp-admin
		 * fonts "WORKFLOW CAPTAIN · AUSLÖSER" ran over the right edge (E2E third run). Needs layout, so only when shown.
		 */
		fitNodeTexts() {
			const max = W - 14; // text starts at x 12; a 2 px margin to the right edge
			this.root.querySelectorAll( '.wfc-node-kicker, .wfc-node-title, .wfc-node-sub' ).forEach( ( t ) => {
				if ( 'function' !== typeof t.getComputedTextLength || ! t.getClientRects().length ) {
					return;
				}
				// The small heading is spaced out (letter-spacing): up to a tenth too wide it keeps every word and only loses
				// that extra spacing ("WORKFLOW CAPTAIN · AUSLÖSER", 179 of 166 px). A cut heading followed by the title would
				// break the match of the shown words with the accessible name (WCAG 2.5.3).
				const width = t.getComputedTextLength();
				if ( t.classList.contains( 'wfc-node-kicker' ) && width > max && width <= max * 1.1 ) {
					t.setAttribute( 'textLength', String( max ) );
					t.setAttribute( 'lengthAdjust', 'spacing' );
					return;
				}
				const space = / $/.test( t.textContent ) ? ' ' : '';
				let text = t.textContent.trimEnd();
				while ( text.length > 1 && t.getComputedTextLength() > max ) {
					text = dropWord( text );
					t.textContent = text + '…' + space;
				}
			} );
		}

		focusables() {
			return Array.from( this.root.querySelectorAll( 'button, input, select, textarea, summary, [tabindex="0"]' ) );
		}

		/**
		 * After a rebuild: a node chosen by the last action gets the focus (on the canvas, or the inspector heading when
		 * the canvas is hidden on small screens), otherwise the control at the same position as before.
		 */
		restoreFocus( index ) {
			const target = this.focusTarget;
			const selector = this.focusSelector;
			const edit = this.focusEdit;
			this.focusTarget = null;
			this.focusSelector = null;
			this.focusEdit = false;
			const chosen = selector ? this.root.querySelector( selector ) : null;
			if ( chosen ) {
				chosen.focus();
				return;
			}
			if ( edit && target && target === this.selected ) {
				// Enter on a node: its first field, else (an end node) the inspector heading (screen reader protocol F6).
				const first = this.root.querySelector( '.wfc-inspector input:not([type="hidden"]):not([disabled]), .wfc-inspector select:not([disabled]), .wfc-inspector textarea:not([disabled])' ) || this.root.querySelector( '.wfc-inspector h3' );
				if ( first ) {
					first.focus();
					return;
				}
			}
			if ( target ) {
				const g = this.root.querySelector( `.wfc-node[data-id="${ target }"]` );
				if ( g && g.getClientRects().length ) {
					g.focus();
					return;
				}
				const heading = this.selected === target ? this.root.querySelector( '.wfc-inspector h3' ) : null;
				const item = this.root.querySelector( `.wfc-linear button[data-id="${ target }"]` );
				const fallback = heading || ( item && item.getClientRects().length ? item : this.root.querySelector( '.wfc-linear-wrap summary' ) );
				if ( fallback ) {
					fallback.focus();
				}
				return;
			}
			const same = index >= 0 ? this.focusables()[ index ] : null;
			if ( same ) {
				same.focus();
			}
		}

		toolbar() {
			const bar = el( 'div', { class: 'wfc-toolbar', role: 'toolbar', 'aria-label': this.t( 'palette', 'Building blocks' ) } );
			// A toolbar is announced as one; screen reader users expect the arrow keys (and Home/End) to move between its
			// buttons (WAI-ARIA toolbar pattern). Tab still reaches every button as before.
			bar.addEventListener( 'keydown', ( ev ) => {
				const keys = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1, Home: 'first', End: 'last' };
				const buttons = Array.from( bar.querySelectorAll( 'button:not([disabled])' ) );
				const at = buttons.indexOf( ev.target );
				if ( ! ( ev.key in keys ) || at < 0 ) {
					return;
				}
				ev.preventDefault();
				const k = keys[ ev.key ];
				const next = 'first' === k ? 0 : ( 'last' === k ? buttons.length - 1 : ( at + k + buttons.length ) % buttons.length );
				buttons[ next ].focus();
			} );
			// Click or Enter adds below the selected node; dragging onto the canvas places it there (workflow-builder.svg).
			[ [ 'trigger', this.t( 'trigger', 'Trigger' ) ], [ 'condition', this.t( 'condition', 'If/else' ) ], [ 'action', this.t( 'action', 'Action' ) ], [ 'delay', this.t( 'delay', 'Delay' ) ], [ 'end', this.t( 'end', 'End' ) ] ].forEach( ( [ type, label ] ) => {
				bar.appendChild( el( 'button', {
					type: 'button',
					class: 'button wfc-add',
					'data-type': type,
					draggable: 'true',
					'aria-describedby': 'wfc-palette-hint',
					text: '+ ' + this.t( type, label ),
					onclick: () => this.add( type ),
					ondragstart: ( ev ) => {
						ev.dataTransfer.setData( DRAG_TYPE, type );
						ev.dataTransfer.setData( 'text/plain', type );
						ev.dataTransfer.effectAllowed = 'copy';
					},
				} ) );
			} );
			bar.appendChild( el( 'span', { class: 'wfc-sep' } ) );
			bar.appendChild( el( 'button', { type: 'button', class: 'button', text: this.t( 'undo', 'Undo' ), onclick: () => this.undo(), disabled: ! this.history.length } ) );
			bar.appendChild( el( 'button', { type: 'button', class: 'button', text: this.t( 'redo', 'Redo' ), onclick: () => this.redo(), disabled: ! this.future.length } ) );
			bar.appendChild( el( 'button', { type: 'button', class: 'button', text: this.t( 'arrange', 'Arrange' ), onclick: () => { this.layoutMissing( true ); this.commit(); } } ) );
			bar.appendChild( el( 'span', { class: 'wfc-sep' } ) );
			const zoomTo = ( z ) => {
				this.zoom = Math.min( 2, Math.max( 0.4, Math.round( z * 10 ) / 10 ) );
				this.render();
			};
			bar.appendChild( el( 'button', { type: 'button', class: 'button wfc-zoom-out', 'aria-label': this.t( 'zoomOut', 'Zoom out' ), text: '−', onclick: () => zoomTo( this.zoom - 0.2 ) } ) );
			// The name starts with the visible percentage (WCAG 2.5.3) and says what the button does (a bare "100 %" did not).
			const percent = Math.round( this.zoom * 100 ) + ' %';
			bar.appendChild( el( 'button', { type: 'button', class: 'button wfc-zoom-reset', 'aria-label': percent + ' – ' + this.t( 'zoomReset', 'Reset zoom' ), text: percent, onclick: () => zoomTo( 1 ) } ) );
			bar.appendChild( el( 'button', { type: 'button', class: 'button wfc-zoom-in', 'aria-label': this.t( 'zoomIn', 'Zoom in' ), text: '+', onclick: () => zoomTo( this.zoom + 0.2 ) } ) );
			bar.appendChild( el( 'p', { id: 'wfc-palette-hint', class: 'description wfc-palette-hint', text: this.t( 'paletteHint', 'Click building blocks or drag them onto the flow. Keyboard: Enter inserts the block below the selected node, the arrow keys move it.' ) } ) );
			return bar;
		}

		canvas() {
			const maxX = Math.max( 600, ...this.graph.nodes.map( ( n ) => n.x + W + 40 ) );
			const maxY = Math.max( 300, ...this.graph.nodes.map( ( n ) => n.y + H + 40 ) );
			const s = svg( 'svg', { class: 'wfc-canvas', width: Math.round( maxX * this.zoom ), height: Math.round( maxY * this.zoom ), viewBox: `0 0 ${ maxX } ${ maxY }`, role: 'group', 'aria-label': this.t( 'canvas', 'Flow' ) } );
			const defs = svg( 'defs' );
			const marker = svg( 'marker', { id: 'wfc-arrow', viewBox: '0 0 10 10', refX: '10', refY: '5', markerWidth: '8', markerHeight: '8', orient: 'auto-start-reverse' } );
			marker.appendChild( svg( 'path', { d: 'M 0 0 L 10 5 L 0 10 z', class: 'wfc-arrowhead' } ) );
			defs.appendChild( marker );
			s.appendChild( defs );

			this.graph.edges.forEach( ( e ) => {
				const geo = this.edgeGeometry( e );
				if ( ! geo ) {
					return;
				}
				const ends = { 'data-from': e.from, 'data-to': e.to };
				if ( e.branch ) {
					ends[ 'data-branch' ] = e.branch;
				}
				const path = svg( 'path', Object.assign( { d: geo.d, class: 'wfc-edge wfc-edge-' + ( e.branch || 'plain' ), 'marker-end': 'url(#wfc-arrow)' }, ends ) );
				s.appendChild( path );
				if ( e.branch ) {
					const t = svg( 'text', Object.assign( { x: geo.lx, y: geo.ly, class: 'wfc-edge-label', 'text-anchor': 'else' === e.branch ? 'start' : 'end' }, ends ) );
					t.textContent = 'then' === e.branch ? this.t( 'then', 'Then' ) : this.t( 'else', 'Else' );
					s.appendChild( t );
				}
			} );

			this.graph.nodes.forEach( ( n ) => {
				const issues = this.issues[ n.id ] || [];
				const unavailable = issues.some( ( p ) => 'provider' === p.code || 'action' === p.code );
				const state = ( ( this.config.path || [] ).includes( n.id ) ? ' is-path' : '' ) + ( this.config.errorNode === n.id ? ' is-error' : '' ) + ( unavailable ? ' is-unavailable' : '' ) + ( issues.length ? ' has-problem' : '' ) + ( this.focusNode === n.id ? ' is-focus' : '' );
				// The node a connection starts from is marked on the canvas and in its name (screen reader protocol F5).
				const source = this.connectFrom === n.id;
				const g = svg( 'g', { class: 'wfc-node wfc-node-' + n.type + state + ( this.selected === n.id ? ' is-selected' : '' ) + ( source ? ' is-connect-source' : '' ), transform: `translate(${ n.x },${ n.y })`, tabindex: '0', role: 'button', 'aria-label': this.ariaLabel( n ) + ( source ? ', ' + this.t( 'connectSource', 'start of the connection' ) : '' ) + ( issues.length ? '. ' + this.problemText( issues ) : '' ), 'aria-describedby': 'wfc-node-keys', 'data-id': n.id } );
				const rx = 'end' === n.type || 'trigger' === n.type ? 28 : 6;
				// Focus ring of its own, outside the node: the border of a node already shows its state (selected, from the run,
				// error, provider missing), so a focus shown on the border alone was invisible on those nodes (WCAG 2.4.7).
				g.appendChild( svg( 'rect', { class: 'wfc-node-ring', x: -5, y: -5, width: W + 10, height: H + 10, rx: rx + 5, 'aria-hidden': 'true' } ) );
				g.appendChild( svg( 'rect', { width: W, height: H, rx } ) );
				if ( issues.length ) {
					// Warning sign as a badge on the top right corner, clear of the texts: a shape and "!" (not only a colour);
					// the text is in the name and the tooltip.
					const mark = svg( 'g', { class: 'wfc-node-warn-mark', transform: `translate(${ W - 14 },-9)`, 'aria-hidden': 'true' } );
					mark.appendChild( svg( 'path', { d: 'M 11 1 L 21 19 L 1 19 Z', class: 'wfc-node-warn-sign' } ) );
					const warn = svg( 'text', { x: 11, y: 17, class: 'wfc-node-warn', 'text-anchor': 'middle' } );
					warn.textContent = '!';
					mark.appendChild( warn );
					g.appendChild( mark );
				}
				// The texts shown on a node are, in this order, the start of its accessible name (WCAG 2.5.3, axe
				// label-content-name-mismatch): shortened by whole words only, a heading that repeats the title is left out, and
				// each text but the last ends with a space (not drawn) so the words of two lines do not run together.
				const summary = this.summary( n );
				const repeats = this.kickerRepeats( n );
				// Character limits are a coarse first cut only; fitNodeTexts() shortens by the width measured with the real fonts
				// (the earlier limit of 22 cut "Message to site operator", which fits: 156 of 166 px with the wp-admin fonts).
				const lines = ( repeats ? [] : [ [ 'wfc-node-kicker', this.kicker( n ), 36 ] ] ).concat( [ [ 'wfc-node-title', this.titleText( n ), 32 ] ], summary ? [ [ 'wfc-node-sub', summary, 36 ] ] : [] );
				const ys = repeats ? ( summary ? [ 28, 46 ] : [ 37 ] ) : [ 17, 36, 54 ];
				lines.forEach( ( [ cls, text, max ], i ) => {
					const t = svg( 'text', { x: 12, y: ys[ i ], class: cls } );
					t.textContent = shorten( text, max ) + ( i < lines.length - 1 ? ' ' : '' );
					g.appendChild( t );
				} );
				const o = this.origin( n );
				const tip = svg( 'title' );
				tip.textContent = [ this.kicker( n ), this.label( n ), summary, o && o.contract ? this.t( 'contract', 'Contract' ) + ' ' + o.contract : '', 'ID: ' + n.id ].concat( issues.map( ( p ) => '⚠ ' + p.text ) ).filter( ( x ) => x ).join( '\n' );
				g.appendChild( tip );
				g.addEventListener( 'mousedown', ( ev ) => this.startDrag( ev, n ) );
				g.addEventListener( 'click', () => this.clickNode( n.id ) );
				g.addEventListener( 'keydown', ( ev ) => this.keyNode( ev, n ) );
				s.appendChild( g );
			} );
			s.addEventListener( 'mousemove', ( ev ) => this.moveDrag( ev ) );
			s.addEventListener( 'mouseup', () => this.endDrag() );
			s.addEventListener( 'mouseleave', () => this.endDrag() );
			const wrap = el( 'div', { class: 'wfc-canvas-wrap' } );
			// Keys of a node, read after its name (the visible hint in the empty inspector is gone once a node is selected).
			// Screen readers in browse mode (NVDA) or with Quick Nav (VoiceOver) take the arrow keys and C themselves, so
			// the hint says how to pass them on (screen reader protocol F8).
			wrap.appendChild( el( 'p', { id: 'wfc-node-keys', class: 'screen-reader-text', text: this.t( 'nodeKeys', 'Enter: edit. Arrow keys: move (with Shift by 50 px). C, then Enter on another node: connect; Escape cancels. Delete: remove.' ) + ' ' + this.t( 'readerKeys', 'Screen readers: these keys work in focus mode (NVDA: NVDA+Space). VoiceOver: turn Quick Nav off (Left Arrow and Right Arrow together).' ) } ) );
			const from = this.connectFrom ? this.node( this.connectFrom ) : null;
			if ( from ) {
				// Visible state of the connect mode, with a way out for the mouse (F5).
				wrap.appendChild( el( 'p', { class: 'wfc-connect-state' }, [
					el( 'span', { text: this.t( 'connectFrom', 'Connecting from “%s”: choose the target node.' ).replace( '%s', this.label( from ) ) + ' ' } ),
					el( 'button', { type: 'button', class: 'button button-small wfc-connect-cancel', text: this.t( 'connectCancel', 'Cancel connecting' ), onclick: () => this.cancelConnect() } ),
				] ) );
			}
			wrap.appendChild( s );
			// Drop target for palette buttons; the point under the pointer becomes the centre of the new node.
			const fromPalette = ( ev ) => ev.dataTransfer && Array.from( ev.dataTransfer.types || [] ).includes( DRAG_TYPE );
			wrap.addEventListener( 'dragover', ( ev ) => {
				if ( fromPalette( ev ) ) {
					ev.preventDefault();
					ev.dataTransfer.dropEffect = 'copy';
					wrap.classList.add( 'is-drop-target' );
				}
			} );
			wrap.addEventListener( 'dragleave', () => wrap.classList.remove( 'is-drop-target' ) );
			wrap.addEventListener( 'drop', ( ev ) => {
				wrap.classList.remove( 'is-drop-target' );
				const type = fromPalette( ev ) ? ev.dataTransfer.getData( DRAG_TYPE ) : '';
				if ( ! [ 'trigger', 'condition', 'action', 'delay', 'end' ].includes( type ) ) {
					return;
				}
				ev.preventDefault();
				const box = s.getBoundingClientRect();
				const snap = ( v ) => Math.max( 0, Math.round( v / 10 ) * 10 );
				this.add( type, [ snap( ( ev.clientX - box.left ) / this.zoom - W / 2 ), snap( ( ev.clientY - box.top ) / this.zoom - H / 2 ) ] );
			} );
			return wrap;
		}

		/**
		 * Selects a node, or ends the connect mode on it: another node becomes the target, the node it started from
		 * cancels (screen reader protocol F5). From the keyboard (edit) the focus moves to the first field of the
		 * inspector, as the key hint says "Enter: edit" (F6).
		 */
		clickNode( id, edit ) {
			if ( this.connectFrom && this.connectFrom === id ) {
				this.cancelConnect();
				return;
			}
			if ( this.connectFrom ) {
				const from = this.connectFrom;
				const branch = this.connectBranch;
				this.connectFrom = null;
				this.connectBranch = null;
				// The bar of the connect mode goes away: keep the focus on the target, not on the control at its old index.
				this.focusTarget = id;
				this.connect( from, id, branch );
				if ( ! this.graph.edges.some( ( e ) => e.from === from && e.to === id ) ) {
					// Nothing connected (e.g. to the trigger): leave the connect mode visibly all the same.
					this.render();
				}
				this.announce( this.t( 'connected', 'Connected.' ) );
				return;
			}
			this.selected = id;
			this.focusTarget = id;
			this.focusEdit = !! edit;
			this.render();
		}

		/** Keyboard: arrows move (Shift = 50 px), Delete removes, C starts a connection, Enter selects (WF-BUILDER-01, -09). */
		keyNode( ev, n ) {
			const step = ev.shiftKey ? 50 : 10;
			const moves = { ArrowLeft: [ -step, 0 ], ArrowRight: [ step, 0 ], ArrowUp: [ 0, -step ], ArrowDown: [ 0, step ] };
			if ( moves[ ev.key ] && ! ev.ctrlKey && ! ev.metaKey && ! ev.altKey ) {
				// The node moves at once without a rebuild; the change is written once the keys rest, so a series of
				// presses is one step of the undo history; the new position is said (WF-AUD-O-13).
				ev.preventDefault();
				n.x = Math.max( 0, n.x + moves[ ev.key ][ 0 ] );
				n.y = Math.max( 0, n.y + moves[ ev.key ][ 1 ] );
				this.dirty = true;
				this.moveNode( n );
				clearTimeout( this.moveTimer );
				this.moveTimer = setTimeout( () => this.flushMove(), 700 );
				this.announce( this.t( 'moved', 'Position: x %1$d, y %2$d.' ).replace( '%1$d', n.x ).replace( '%2$d', n.y ) );
			} else if ( 'Delete' === ev.key || 'Backspace' === ev.key ) {
				ev.preventDefault();
				this.remove( n.id );
			} else if ( 'Enter' === ev.key || ' ' === ev.key ) {
				ev.preventDefault();
				this.clickNode( n.id, true );
			} else if ( 'c' === ev.key.toLowerCase() && ! ev.ctrlKey && ! ev.metaKey && ! ev.altKey ) {
				ev.preventDefault();
				this.startConnect( n.id );
			}
		}

		startDrag( ev, n ) {
			this.drag = { id: n.id, dx: ev.clientX / this.zoom - n.x, dy: ev.clientY / this.zoom - n.y, moved: false };
		}

		moveDrag( ev ) {
			if ( ! this.drag ) {
				return;
			}
			const n = this.node( this.drag.id );
			n.x = Math.max( 0, Math.round( ( ev.clientX / this.zoom - this.drag.dx ) / 10 ) * 10 );
			n.y = Math.max( 0, Math.round( ( ev.clientY / this.zoom - this.drag.dy ) / 10 ) * 10 );
			this.drag.moved = true;
			this.moveNode( n );
		}

		endDrag() {
			if ( this.drag && this.drag.moved ) {
				this.drag = null;
				this.commit();
				return;
			}
			this.drag = null;
		}

		/**
		 * Language versions of a message (SET-WC-18): config[f.key] = { locale: { subject, message } }, at most 10. Each
		 * version is a group with its own labelled fields; a new one starts as a copy of the main text with a free
		 * locale. Labels come from PHP (f.labels).
		 */
		versionsForm( n, f ) {
			const L = Object.assign( { locale: 'Language', subject: 'Subject', message: 'Message', add: 'Add language version', remove: 'Remove language version', version: 'Language version', invalid: 'Use a locale such as de_DE or de that no other version uses.' }, f.labels || {} );
			const raw = n.config[ f.key ] && 'object' === typeof n.config[ f.key ] && ! Array.isArray( n.config[ f.key ] ) ? n.config[ f.key ] : {};
			const list = Object.keys( raw ).map( ( locale ) => ( { locale, subject: ( raw[ locale ] || {} ).subject || '', message: ( raw[ locale ] || {} ).message || '' } ) );
			const save = () => {
				if ( ! list.length ) {
					delete n.config[ f.key ];
				} else {
					n.config[ f.key ] = {};
					list.forEach( ( v ) => {
						n.config[ f.key ][ v.locale ] = { subject: v.subject, message: v.message };
					} );
				}
				this.commit();
			};
			const box = el( 'fieldset', { class: 'wfc-versions' }, [ el( 'legend', { text: f.label } ) ] );
			if ( f.help ) {
				uid++;
				const helpId = 'wfc-versions-help' + uid;
				box.appendChild( el( 'p', { class: 'description', id: helpId, text: f.help } ) );
				box.setAttribute( 'aria-describedby', helpId );
			}
			list.forEach( ( v, i ) => {
				const group = el( 'fieldset', { class: 'wfc-version', 'data-locale': v.locale }, [ el( 'legend', { text: L.version + ' ' + ( i + 1 ) + ': ' + v.locale } ) ] );
				const locale = el( 'input', { type: 'text', class: 'small-text wfc-version-locale', value: v.locale, autocomplete: 'off', spellcheck: 'false', onchange: ( ev ) => {
					const next = ev.target.value.trim();
					if ( ! /^[a-z]{2,3}(_[A-Z]{2})?$/.test( next ) || list.some( ( o, j ) => j !== i && o.locale === next ) ) {
						ev.target.setAttribute( 'aria-invalid', 'true' );
						this.announce( L.invalid );
						return;
					}
					v.locale = next;
					save();
				} } );
				const subject = el( 'input', { type: 'text', class: 'regular-text wfc-version-subject', value: v.subject, onchange: ( ev ) => { v.subject = ev.target.value; save(); } } );
				const message = el( 'textarea', { rows: 4, class: 'large-text wfc-version-message', onchange: ( ev ) => { v.message = ev.target.value; save(); } } );
				message.value = v.message;
				group.appendChild( labelled( L.locale, locale ) );
				group.appendChild( labelled( L.subject, subject ) );
				group.appendChild( labelled( L.message, message ) );
				group.appendChild( el( 'button', { type: 'button', class: 'button-link wfc-version-remove', text: L.remove + ' ' + v.locale, onclick: () => { list.splice( i, 1 ); this.focusSelector = '.wfc-version-add'; save(); } } ) );
				box.appendChild( group );
			} );
			const free = [ 'en_US', 'de_DE', 'fr_FR', 'es_ES', 'it_IT', 'nl_NL', 'pl_PL', 'pt_PT', 'sv_SE', 'da_DK', 'cs_CZ', 'fi_FI' ].find( ( x ) => ! list.some( ( v ) => v.locale === x ) );
			box.appendChild( el( 'p', {}, [ el( 'button', { type: 'button', class: 'button wfc-version-add', text: '+ ' + L.add, disabled: list.length >= 10 || ! free, onclick: () => {
				list.push( { locale: free, subject: n.config.subject || '', message: n.config.message || '' } );
				this.focusSelector = `.wfc-version[data-locale="${ free }"] .wfc-version-locale`;
				save();
			} } ) ] ) );
			return box;
		}

		/** Data fields the trigger's event type allows (catalog), for conditions and placeholders. */
		dataFields() {
			const types = this.dataTypes();
			return Object.keys( types );
		}

		/** Field => data type of the trigger's event (catalog); accepts a plain list as well. */
		dataTypes() {
			const trigger = this.graph.nodes.find( ( n ) => 'trigger' === n.type );
			const raw = ( this.config.fields && trigger && this.config.fields[ trigger.event ] ) || {};
			if ( Array.isArray( raw ) ) {
				return Object.fromEntries( raw.map( ( f ) => [ f, '' ] ) );
			}
			return raw;
		}

		/** Placeholder picker next to a text field (WF-BUILDER-04): inserts {{…}} at the cursor. */
		tokenPicker( input, onChange ) {
			const tokens = [ 'type', 'occurred_at', 'subject.type', 'subject.id', 'source.product' ].concat( this.dataFields().map( ( f ) => 'data.' + f ) );
			return el( 'select', {
				class: 'wfc-token',
				'aria-label': this.t( 'insertToken', 'Insert placeholder …' ),
				onchange: ( ev ) => {
					if ( ! ev.target.value ) {
						return;
					}
					const token = '{{' + ev.target.value + '}}';
					const at = 'number' === typeof input.selectionStart ? input.selectionStart : input.value.length;
					input.value = input.value.slice( 0, at ) + token + input.value.slice( at );
					ev.target.value = '';
					onChange( input.value );
				},
			}, [ el( 'option', { value: '', text: this.t( 'insertToken', 'Insert placeholder …' ) } ) ].concat( tokens.map( ( tk ) => el( 'option', { value: tk, text: '{{' + tk + '}}' } ) ) ) );
		}

		/**
		 * Field of a rule as a list (docs/UI-ENTWUERFE.md, section 3): envelope fields and the catalog fields of the
		 * trigger event with their data type. "Anderes Feld …" switches to a text field for a path outside the catalog.
		 */
		fieldPicker( key, r, fields, envelopeFields, types, save ) {
			const current = r.field || '';
			if ( this.customFields[ key ] ) {
				return el( 'input', { type: 'text', class: 'wfc-rule-field', value: current, 'aria-label': this.t( 'fieldCustom', 'Field (custom path, e.g. data.field)' ), onchange: ( ev ) => { r.field = ev.target.value.trim(); delete this.customFields[ key ]; save(); } } );
			}
			const option = ( f ) => el( 'option', { value: f, text: f.startsWith( 'data.' ) && types[ f.slice( 5 ) ] ? f.slice( 5 ) + ' · ' + types[ f.slice( 5 ) ] : f, selected: f === current } );
			const options = [];
			if ( ! current ) {
				options.push( el( 'option', { value: '', text: '—', selected: true } ) );
			} else if ( ! fields.includes( current ) ) {
				options.push( el( 'option', { value: current, text: current + ' ' + this.t( 'notInCatalog', '(not in catalog)' ), selected: true } ) );
			}
			options.push( el( 'optgroup', { label: this.t( 'fieldsEnvelope', 'Event' ) }, envelopeFields.map( option ) ) );
			const data = fields.filter( ( f ) => f.startsWith( 'data.' ) );
			if ( data.length ) {
				options.push( el( 'optgroup', { label: this.t( 'fieldsData', 'Event data' ) }, data.map( option ) ) );
			}
			options.push( el( 'option', { value: '__custom', text: this.t( 'fieldOther', 'Other field …' ) } ) );
			return el( 'select', {
				class: 'wfc-rule-field',
				'aria-label': this.t( 'field', 'Field' ),
				onchange: ( ev ) => {
					if ( '__custom' === ev.target.value ) {
						this.customFields[ key ] = true;
						this.render();
						const input = this.root.querySelector( `.wfc-rule[data-key="${ key }"] .wfc-rule-field` );
						if ( input ) {
							input.focus();
						}
						return;
					}
					r.field = ev.target.value;
					save();
				},
			}, options );
		}

		/** Value of a field path in the sample event of the test run (#wfc-sample), as an example; undefined if none. */
		sampleValue( path ) {
			const box = document.getElementById( 'wfc-sample' );
			if ( ! box || ! path ) {
				return undefined;
			}
			try {
				return String( path ).split( '.' ).reduce( ( o, k ) => ( o && 'object' === typeof o ? o[ k ] : undefined ), JSON.parse( box.value || '{}' ) );
			} catch ( e ) {
				return undefined;
			}
		}

		/**
		 * Condition as a form (WF-BUILDER-04): rules and, with "+ Gruppe", groups of rules with their own AND/OR
		 * (docs/UI-ENTWUERFE.md, section 3). Groups go as deep as Engine\\Conditions allows (MAX_DEPTH 2: one level below
		 * the condition, so "+ Gruppe" is offered at the top only); "+ Regel" stops at MAX_RULES. Anything deeper (from
		 * the JSON field or an import) falls back to JSON, with the warning "condition:too_deep" on the node.
		 */
		conditionForm( n ) {
			const limits = this.limits();
			const rules = n.rules || { op: 'and', items: [] };
			const fits = ( g, depth ) => g && 'object' === typeof g && Array.isArray( g.items ) && g.items.every( ( it ) => ! ( it && null !== it.op && undefined !== it.op ) || ( depth < limits.depth && fits( it, depth + 1 ) ) );
			if ( ! fits( rules, 1 ) ) {
				return null;
			}
			const box = el( 'div', { class: 'wfc-rules' } );
			const envelopeFields = ENVELOPE_FIELDS;
			const fields = envelopeFields.concat( this.dataFields().map( ( f ) => 'data.' + f ) );
			const types = this.dataTypes();
			const save = () => {
				n.rules = rules;
				this.commit();
			};
			const full = countRules( rules ) >= limits.rules;
			const newRule = () => ( { field: fields[ 0 ] || 'type', operator: 'eq', value: '' } );
			const keyOf = ( path ) => n.id + ':' + path;
			this.customFields = this.customFields || {};
			const combine = ( group, label, cls ) => labelled( label, el( 'select', { class: cls, onchange: ( ev ) => { group.op = ev.target.value; save(); } }, [ [ 'and', this.t( 'combineAnd', 'all rules (AND)' ) ], [ 'or', this.t( 'combineOr', 'any rule (OR)' ) ] ].map( ( [ v, l ] ) => el( 'option', { value: v, text: l, selected: group.op === v } ) ) ) );
			box.appendChild( combine( rules, this.t( 'combine', 'Combination' ), 'wfc-op' ) );
			const ops = [ [ 'eq', '=' ], [ 'neq', '≠' ], [ 'gt', '>' ], [ 'gte', '≥' ], [ 'lt', '<' ], [ 'lte', '≤' ], [ 'in', this.t( 'opIn', 'in list' ) ], [ 'not_in', this.t( 'opNotIn', 'not in list' ) ], [ 'contains', this.t( 'opContains', 'contains' ) ], [ 'exists', this.t( 'opExists', 'exists' ) ], [ 'not_exists', this.t( 'opMissing', 'is missing' ) ] ];
			const parse = ( op, raw ) => {
				if ( [ 'in', 'not_in' ].includes( op ) ) {
					return raw.split( ',' ).map( ( x ) => x.trim() ).filter( ( x ) => x !== '' ).map( ( x ) => ( /^-?\d+(\.\d+)?$/.test( x ) ? Number( x ) : x ) );
				}
				if ( [ 'gt', 'gte', 'lt', 'lte' ].includes( op ) ) {
					return Number( raw );
				}
				if ( 'true' === raw || 'false' === raw ) {
					return 'true' === raw;
				}
				return /^-?\d+(\.\d+)?$/.test( raw ) ? Number( raw ) : raw;
			};
			const show = ( v ) => ( Array.isArray( v ) ? v.join( ', ' ) : ( undefined === v || null === v ? '' : String( v ) ) );
			// One rule; removing the last rule of a group removes the group (an empty group is invalid).
			const ruleRow = ( r, path, group, i, parent, gi ) => {
				const row = el( 'div', { class: 'wfc-rule', 'data-key': keyOf( path ) } );
				row.appendChild( this.fieldPicker( keyOf( path ), r, fields, envelopeFields, types, save ) );
				const dtype = ( r.field || '' ).startsWith( 'data.' ) ? types[ r.field.slice( 5 ) ] : '';
				if ( dtype ) {
					row.appendChild( el( 'span', { class: 'wfc-rule-type', text: dtype } ) );
				}
				const example = this.sampleValue( r.field );
				if ( undefined !== example ) {
					row.appendChild( el( 'span', { class: 'wfc-rule-example description', text: this.t( 'example', 'Example:' ) + ' ' + ( 'object' === typeof example ? JSON.stringify( example ) : String( example ) ) } ) );
				}
				row.appendChild( el( 'select', { class: 'wfc-rule-op', 'aria-label': this.t( 'operator', 'Operator' ), onchange: ( ev ) => { r.operator = ev.target.value; r.value = parse( r.operator, show( r.value ) ); save(); } }, ops.map( ( [ v, l ] ) => el( 'option', { value: v, text: l, selected: r.operator === v } ) ) ) );
				if ( ! [ 'exists', 'not_exists' ].includes( r.operator ) ) {
					row.appendChild( el( 'input', { type: 'text', class: 'wfc-rule-value', value: show( r.value ), 'aria-label': this.t( 'value', 'Value' ), onchange: ( ev ) => { r.value = parse( r.operator, ev.target.value ); save(); } } ) );
				}
				row.appendChild( el( 'button', {
					type: 'button',
					class: 'button-link wfc-rule-remove',
					text: '×',
					'aria-label': this.t( 'removeRule', 'Remove rule' ),
					onclick: () => {
						group.items.splice( i, 1 );
						if ( parent && ! group.items.length ) {
							parent.items.splice( gi, 1 );
							this.focusSelector = '.wfc-group-add';
						}
						save();
					},
				} ) );
				return row;
			};
			let groupNo = 0;
			rules.items.forEach( ( item, i ) => {
				if ( ! ( item && null !== item.op && undefined !== item.op ) ) {
					box.appendChild( ruleRow( item, String( i ), rules, i, null, null ) );
					return;
				}
				groupNo++;
				const set = el( 'fieldset', { class: 'wfc-rule-group', 'data-key': keyOf( String( i ) ) }, [ el( 'legend', { text: this.t( 'group', 'Group' ) + ' ' + groupNo } ) ] );
				set.appendChild( combine( item, this.t( 'combineGroup', 'Combination within the group' ), 'wfc-group-op' ) );
				item.items.forEach( ( r, j ) => set.appendChild( ruleRow( r, i + '.' + j, item, j, rules, i ) ) );
				set.appendChild( el( 'p', {}, [
					el( 'button', { type: 'button', class: 'button wfc-group-rule-add', text: '+ ' + this.t( 'addRuleGroup', 'Rule in group' ) + ' ' + groupNo, disabled: full, onclick: () => { item.items.push( newRule() ); this.focusSelector = `.wfc-rule[data-key="${ keyOf( i + '.' + ( item.items.length - 1 ) ) }"] .wfc-rule-field`; save(); } } ),
					el( 'button', { type: 'button', class: 'button-link wfc-group-remove', text: this.t( 'removeGroup', 'Remove group' ) + ' ' + groupNo, onclick: () => { rules.items.splice( i, 1 ); this.focusSelector = '.wfc-group-add'; save(); } } ),
				] ) );
				box.appendChild( set );
			} );
			const buttons = el( 'p', { class: 'wfc-rule-buttons' } );
			buttons.appendChild( el( 'button', { type: 'button', class: 'button wfc-rule-add', text: '+ ' + this.t( 'addRule', 'Rule' ), disabled: full, onclick: () => { rules.items.push( newRule() ); this.focusSelector = `.wfc-rule[data-key="${ keyOf( rules.items.length - 1 ) }"] .wfc-rule-field`; save(); } } ) );
			if ( limits.depth > 1 ) {
				buttons.appendChild( document.createTextNode( ' ' ) );
				buttons.appendChild( el( 'button', { type: 'button', class: 'button wfc-group-add', text: '+ ' + this.t( 'addGroup', 'Group' ), disabled: full, 'aria-describedby': 'wfc-group-hint', onclick: () => { rules.items.push( { op: 'or', items: [ newRule() ] } ); this.focusSelector = `.wfc-rule[data-key="${ keyOf( ( rules.items.length - 1 ) + '.0' ) }"] .wfc-rule-field`; save(); } } ) );
			}
			box.appendChild( buttons );
			const hint = full ? this.t( 'rulesFull', 'At most %d rules per condition, including groups.' ).replace( '%d', limits.rules ) : this.t( 'groupHint', 'A group combines rules with its own operator, e.g. “A and (B or C)”. A group cannot contain another group.' );
			box.appendChild( el( 'p', { id: 'wfc-group-hint', class: 'description', text: hint } ) );
			return box;
		}

		/** Mails the core plugin already sends for the trigger event (R-9.4), so operators avoid duplicates. */
		coreMailHint( action ) {
			const trigger = this.graph.nodes.find( ( x ) => 'trigger' === x.type );
			const mails = ( trigger && this.config.coreMails && this.config.coreMails[ trigger.event ] ) || [];
			// Possible duplicate: the same circle of recipients already gets a core mail (operator vs. customers).
			const toOperator = ( m ) => 'operator' === m.to;
			const duplicate = mails.some( ( m ) => ( 'notify.admin' === action ) === toOperator( m ) );
			const box = el( 'div', { class: 'wfc-core-mails notice inline ' + ( duplicate ? 'notice-warning wfc-core-mails-duplicate' : 'notice-info' ) } );
			if ( ! trigger || ! trigger.event ) {
				return box;
			}
			if ( ! mails.length ) {
				box.appendChild( el( 'p', { text: this.t( 'coreMailsNone', 'The core plugin sends no email of its own for this event.' ) } ) );
				return box;
			}
			box.appendChild( el( 'p', { text: this.t( 'coreMailsIntro', 'For this event the core plugin already sends:' ) } ) );
			box.appendChild( el( 'ul', {}, mails.map( ( m ) => el( 'li', { text: ( m.to_label || m.to ) + ': ' + m.mail + ' (' + m.off + ( m.note ? '; ' + m.note : '' ) + ')' } ) ) ) );
			if ( duplicate ) {
				box.appendChild( el( 'p', { role: 'status', text: this.t( 'coreMailsDuplicate', 'Possibly a duplicate: these recipients already get an email from the core plugin for the same occasion.' ) } ) );
			}
			box.appendChild( el( 'p', { text: this.t( 'coreMailsAdvice', 'Do not send the same information a second time. Workflow Captain does not turn off any email of the core plugins.' ) } ) );
			return box;
		}

		/** Recurring schedule of a trigger "workflow.schedule.due" (WF-CORE-04), in the time zone of the site. */
		scheduleForm( n ) {
			n.schedule = n.schedule || { frequency: 'daily', time: '08:00' };
			const s = n.schedule;
			const box = el( 'fieldset', { class: 'wfc-schedule' }, [ el( 'legend', { text: this.t( 'schedule', 'Schedule (site time zone)' ) + ( this.config.timezone ? ': ' + this.config.timezone : '' ) } ) ] );
			const update = ( key, value ) => {
				s[ key ] = value;
				if ( 'weekly' !== s.frequency ) {
					delete s.weekday;
				} else if ( ! s.weekday ) {
					s.weekday = 1;
				}
				if ( 'monthly' !== s.frequency ) {
					delete s.day;
				} else if ( ! s.day ) {
					s.day = 1;
				}
				this.commit();
				const next = upcoming( s, Date.now(), this.config.timezone || 'UTC', 1 );
				if ( next.length ) {
					this.announce( this.t( 'nextDue', 'Next date:' ) + ' ' + this.formatTime( next[ 0 ] ) );
				}
			};
			const label = labelled;
			box.appendChild( label( this.t( 'frequency', 'Repeat' ), el( 'select', { class: 'wfc-schedule-frequency', onchange: ( ev ) => update( 'frequency', ev.target.value ) }, [ [ 'daily', this.t( 'daily', 'daily' ) ], [ 'weekly', this.t( 'weekly', 'weekly' ) ], [ 'monthly', this.t( 'monthly', 'monthly' ) ] ].map( ( [ v, l ] ) => el( 'option', { value: v, text: l, selected: s.frequency === v } ) ) ) ) );
			box.appendChild( label( this.t( 'time', 'Time' ), el( 'input', { type: 'time', class: 'wfc-schedule-time', value: s.time || '08:00', onchange: ( ev ) => update( 'time', ev.target.value ) } ) ) );
			if ( 'weekly' === s.frequency ) {
				box.appendChild( label( this.t( 'weekday', 'Weekday' ), el( 'select', { class: 'wfc-schedule-weekday', onchange: ( ev ) => update( 'weekday', parseInt( ev.target.value, 10 ) ) }, WEEKDAYS.map( ( d, i ) => el( 'option', { value: i + 1, text: this.t( 'weekday' + ( i + 1 ), d ), selected: s.weekday === i + 1 } ) ) ) ) );
			}
			if ( 'monthly' === s.frequency ) {
				box.appendChild( label( this.t( 'day', 'Day of the month (1 to 28)' ), el( 'input', { type: 'number', min: 1, max: 28, class: 'wfc-schedule-day', value: s.day || 1, onchange: ( ev ) => update( 'day', Math.min( 28, Math.max( 1, parseInt( ev.target.value, 10 ) || 1 ) ) ) } ) ) );
			}
			box.appendChild( this.schedulePreview( s ) );
			box.appendChild( el( 'p', { class: 'description', text: this.t( 'scheduleHint', 'A missed date is made up for at most once. In the daylight saving gap the time moves later.' ) } ) );
			return box;
		}

		/** Wall time of an instant in the site time zone, e.g. "Mo., 23.11.2026, 07:30". */
		formatTime( t ) {
			const tz = this.config.timezone || 'UTC';
			const opts = { weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' };
			const locale = this.config.locale || document.documentElement.lang || undefined;
			try {
				return new Intl.DateTimeFormat( locale, Object.assign( { timeZone: tz }, opts ) ).format( new Date( t ) );
			} catch ( e ) {
				// Fixed offsets ("+05:30") that Intl does not know: shift and format as UTC.
				return new Intl.DateTimeFormat( locale, Object.assign( { timeZone: 'UTC' }, opts ) ).format( new Date( t + tzOffset( tz, t ) ) );
			}
		}

		/** Next three due times of the schedule (WF-CORE-04), with the same daylight saving rules as the engine. */
		schedulePreview( s ) {
			const times = upcoming( s, Date.now(), this.config.timezone || 'UTC', 3 );
			const box = el( 'div', { class: 'wfc-schedule-preview' } );
			box.appendChild( el( 'p', { id: 'wfc-next-label', text: this.t( 'nextDues', 'Next dates (site time zone):' ) } ) );
			if ( ! times.length ) {
				box.appendChild( el( 'p', { class: 'description', text: this.t( 'nextNone', 'No dates: the schedule is incomplete.' ) } ) );
				return box;
			}
			box.appendChild( el( 'ul', { class: 'wfc-next', 'aria-labelledby': 'wfc-next-label' }, times.map( ( t ) => el( 'li', {}, [ el( 'time', { datetime: new Date( t ).toISOString().replace( '.000Z', 'Z' ), text: this.formatTime( t ) } ) ] ) ) ) );
			box.appendChild( this.lastFired() );
			return box;
		}

		/** "Zuletzt ausgelöst" of the published schedule (docs/UI-ENTWUERFE.md, section 4), from the worker's record. */
		lastFired() {
			const last = this.config.lastFired;
			if ( ! last || ! last.at ) {
				return el( 'p', { class: 'description wfc-last-fired', text: this.t( 'lastFiredNever', 'Last triggered: never.' ) } );
			}
			return el( 'p', { class: 'wfc-last-fired' }, [
				document.createTextNode( this.t( 'lastFired', 'Last triggered:' ) + ' ' ),
				el( 'time', { datetime: new Date( last.at ).toISOString().replace( '.000Z', 'Z' ), text: this.formatTime( last.at ) } ),
				document.createTextNode( ' (' ),
				el( 'a', { href: last.runs, text: this.t( 'runsOfWorkflow', 'Runs of this workflow' ) } ),
				document.createTextNode( ')' ),
			] );
		}

		/**
		 * Optional serialisation of runs (WF-CORE-05, konzept 15.3): one run per object or user at a time. Without it the
		 * editor says nothing that suggests an order; with it the hint names the only order there is.
		 */
		serializeForm( n ) {
			const options = [ [ '', this.t( 'serialNone', 'no (runs may run at the same time)' ) ], [ 'subject', this.t( 'serialSubject', 'one at a time per object' ) ], [ 'actor', this.t( 'serialActor', 'one at a time per user' ) ] ];
			const select = el( 'select', {
				class: 'wfc-serialize',
				onchange: ( ev ) => {
					if ( ev.target.value ) {
						n.serialize = ev.target.value;
					} else {
						delete n.serialize;
					}
					this.commit();
				},
			}, options.map( ( [ v, l ] ) => el( 'option', { value: v, text: l, selected: ( n.serialize || '' ) === v } ) ) );
			const box = labelled( this.t( 'serialize', 'Runs one after another' ), select );
			if ( n.serialize ) {
				box.appendChild( el( 'span', { class: 'description wfc-serialize-hint', text: ' ' + this.t( 'serializeHint', 'For the same key a new run waits until the older one has finished. Across different objects or users there is no order.' ) } ) );
			}
			return box;
		}

		/** Configuration of the selected node (WF-BUILDER-04). */
		inspector() {
			const box = el( 'div', { class: 'wfc-inspector' } );
			const n = this.selected ? this.node( this.selected ) : null;
			if ( ! n ) {
				box.appendChild( el( 'p', { class: 'description', text: this.t( 'selectHint', 'Select a node to edit it. Keyboard: arrows move, C connects, Del deletes.' ) } ) );
				return box;
			}
			box.appendChild( el( 'h3', { text: this.label( n ), tabindex: '-1' } ) );
			const o = this.origin( n );
			const facts = [ this.t( 'nodeId', 'ID' ) + ': ' + n.id ];
			if ( o ) {
				facts.unshift( this.t( 'origin', 'Origin' ) + ': ' + o.label + ( o.version ? ' ' + o.version : '' ) + ( o.contract ? ', ' + this.t( 'contract', 'Contract' ) + ' ' + o.contract : '' ) );
			}
			box.appendChild( el( 'p', { class: 'description wfc-origin', text: facts.join( ' · ' ) } ) );
			// Problems of the node; the open branches of a condition are shown at their buttons further down.
			const issues = ( this.issues[ n.id ] || [] ).filter( ( p ) => ! [ 'then', 'else' ].includes( p.code ) );
			if ( issues.length ) {
				box.appendChild( el( 'div', { class: 'notice notice-warning inline wfc-problems' }, [ el( 'ul', {}, issues.map( ( p ) => el( 'li', { text: p.text } ) ) ) ] ) );
			}
			if ( this.focusNode === n.id ) {
				box.appendChild( el( 'p', { class: 'notice notice-info inline wfc-focus-note', text: this.t( 'focusNote', 'This node is the step from the run. The run used the published version; the draft may differ.' ) } ) );
			}
			const field = labelled;
			const set = ( key, value, target ) => {
				( target || n )[ key ] = value;
				this.commit();
			};
			if ( 'trigger' === n.type ) {
				const list = el( 'datalist', { id: 'wfc-events' }, this.config.events.map( ( e ) => el( 'option', { value: e } ) ) );
				box.appendChild( list );
				box.appendChild( field( this.t( 'event', 'Event' ), el( 'input', { type: 'text', class: 'regular-text', list: 'wfc-events', value: n.event || '', onchange: ( ev ) => set( 'event', ev.target.value.trim() ) } ) ) );
				if ( 'woocommerce.order.paid' === n.event ) {
					// Final review P2-7: bank transfer and cash on delivery never fire "order paid".
					box.appendChild( el( 'p', { class: 'description wfc-event-hint', text: this.t( 'hintOrderPaid', '“Order paid” fires only when a payment provider reports the payment. Bank transfer, check and cash on delivery never fire it; use woocommerce.order.status_changed with data.to_status = processing for them.' ) } ) );
				}
				if ( 'workflow.schedule.due' === n.event ) {
					box.appendChild( this.scheduleForm( n ) );
				} else {
					box.appendChild( this.serializeForm( n ) );
				}
			} else if ( 'action' === n.type ) {
				const select = el( 'select', { onchange: ( ev ) => { n.action = ev.target.value; n.config = {}; this.commit(); } }, this.config.actions.map( ( a ) => el( 'option', { value: a.key, text: a.label, selected: a.key === n.action } ) ) );
				box.appendChild( field( this.t( 'action', 'Action' ), select ) );
				n.config = n.config || {};
				const def = this.config.actions.find( ( a ) => a.key === n.action );
				( def ? def.fields : [] ).forEach( ( f ) => {
					if ( 'versions' === f.type ) {
						const versions = this.versionsForm( n, f );
						this.markField( n, f.key, versions, versions );
						box.appendChild( versions );
						return;
					}
					// An emptied field is removed from the configuration, so the server applies its default.
					const put = ( value ) => {
						if ( '' === value ) {
							delete n.config[ f.key ];
							this.commit();
							return;
						}
						set( f.key, 'number' === f.type ? Number( value ) : value, n.config );
					};
					const current = undefined === n.config[ f.key ] ? '' : String( n.config[ f.key ] );
					let input;
					if ( 'textarea' === f.type ) {
						input = el( 'textarea', { rows: 4, class: 'large-text', onchange: ( ev ) => set( f.key, ev.target.value, n.config ) } );
					} else if ( 'select' === f.type ) {
						// With a default the field shows the value in effect (e.g. "Transaction"), never an empty "—" (round 2, P5).
						const shown = '' === current && f.default ? f.default : current;
						// A stored value that is not an option (e.g. an edited import) stays visible as such and selected, so the
						// error shows and choosing a valid option fires "change" (recheck P5 N3).
						const known = '' === shown || ( f.options || [] ).some( ( o ) => o.value === shown );
						const first = ( known ? [] : [ el( 'option', { value: shown, text: this.t( 'invalidOption', '— (invalid: %s)' ).replace( '%s', shown ), selected: true } ) ] ).concat( f.default ? [] : [ el( 'option', { value: '', text: '—' } ) ] );
						input = el( 'select', { 'aria-invalid': known ? null : 'true', onchange: ( ev ) => put( ev.target.value ) }, first.concat( ( f.options || [] ).map( ( o ) => el( 'option', { value: o.value, text: o.label, selected: o.value === shown } ) ) ) );
					} else if ( 'number' === f.type ) {
						input = el( 'input', { type: 'number', min: '0', step: '1', class: 'small-text', value: current, onchange: ( ev ) => put( ev.target.value.trim() ) } );
					} else {
						input = el( 'input', { type: 'text', class: 'regular-text', value: n.config[ f.key ] || '', onchange: ( ev ) => set( f.key, ev.target.value, n.config ) } );
					}
					if ( 'textarea' === f.type ) {
						input.value = n.config[ f.key ] || '';
					}
					const p = field( f.label, input );
					if ( f.help ) {
						uid++;
						const helpId = 'wfc-field-help' + uid;
						p.appendChild( el( 'span', { class: 'description', id: helpId, text: ' ' + f.help } ) );
						input.setAttribute( 'aria-describedby', helpId );
					}
					this.markField( n, f.key, input, p );
					if ( [ 'subject', 'message', 'text' ].includes( f.key ) ) {
						p.appendChild( el( 'br' ) );
						p.appendChild( this.tokenPicker( input, ( value ) => set( f.key, value, n.config ) ) );
					}
					box.appendChild( p );
				} );
				if ( n.action && 0 === n.action.indexOf( 'notify.' ) ) {
					box.appendChild( this.coreMailHint( n.action ) );
				}
			} else if ( 'condition' === n.type ) {
				const form = this.conditionForm( n );
				if ( form ) {
					box.appendChild( form );
				} else {
					const rules = el( 'textarea', { rows: 8, class: 'large-text code', onchange: ( ev ) => { try { n.rules = JSON.parse( ev.target.value ); this.commit(); } catch ( e ) { this.announce( this.t( 'invalidJson', 'Invalid JSON.' ) ); } } } );
					rules.value = JSON.stringify( n.rules || {}, null, 2 );
					box.appendChild( field( this.t( 'rules', 'Rules (JSON, with groups)' ), rules ) );
				}
				box.appendChild( field( this.t( 'missing', 'If a field is missing' ), el( 'select', { onchange: ( ev ) => set( 'missing', ev.target.value ) }, [ [ 'false', this.t( 'missingFalse', 'counts as not met' ) ], [ 'stop', this.t( 'missingStop', 'end the run' ) ], [ 'error', this.t( 'missingError', 'error' ) ] ].map( ( [ v, l ] ) => el( 'option', { value: v, text: l, selected: ( n.missing || 'false' ) === v } ) ) ) ) );
				box.appendChild( el( 'p', {}, [
					el( 'button', { type: 'button', class: 'button', text: this.t( 'connectThen', 'Connect “then” …' ), onclick: () => this.startConnect( n.id, 'then' ) } ),
					el( 'button', { type: 'button', class: 'button', text: this.t( 'connectElse', 'Connect “else” …' ), onclick: () => this.startConnect( n.id, 'else' ) } ),
				] ) );
				( this.issues[ n.id ] || [] ).filter( ( p ) => [ 'then', 'else' ].includes( p.code ) ).forEach( ( p ) => {
					box.appendChild( el( 'p', { class: 'notice notice-warning inline wfc-branch-open', text: p.text } ) );
				} );
			} else if ( 'delay' === n.type ) {
				box.appendChild( field( this.t( 'amount', 'Duration' ), el( 'input', { type: 'number', min: 1, max: 1000, value: n.amount || 1, onchange: ( ev ) => set( 'amount', parseInt( ev.target.value, 10 ) || 1 ) } ) ) );
				box.appendChild( field( this.t( 'unit', 'Unit' ), el( 'select', { onchange: ( ev ) => set( 'unit', ev.target.value ) }, [ [ 'minutes', this.t( 'unitMinutes', 'Minutes' ) ], [ 'hours', this.t( 'unitHours', 'Hours' ) ], [ 'days', this.t( 'unitDays', 'Days (calendar days)' ) ], [ 'weeks', this.t( 'unitWeeks', 'Weeks' ) ] ].map( ( [ v, l ] ) => el( 'option', { value: v, text: l, selected: n.unit === v } ) ) ) ) );
			}
			if ( 'end' !== n.type && 'condition' !== n.type ) {
				box.appendChild( el( 'button', { type: 'button', class: 'button', text: this.t( 'connect', 'Connect to …' ), onclick: () => this.startConnect( n.id ) } ) );
			}
			box.appendChild( el( 'button', { type: 'button', class: 'button button-link-delete', text: this.t( 'delete', 'Delete' ), onclick: () => this.remove( n.id ) } ) );
			return box;
		}

		/** Warning after a step of the linear view (not focusable, so the list keeps its Tab order). */
		warnSpan( n, skip ) {
			const issues = ( this.issues[ n.id ] || [] ).filter( ( p ) => ! ( skip || [] ).includes( p.code ) );
			return issues.length ? [ el( 'span', { class: 'wfc-linear-warn', text: ' ⚠ ' + this.problemText( issues ) } ) ] : [];
		}

		/** Linear step view for small screens and screen readers (WF-BUILDER-09). */
		list() {
			const ol = el( 'ol', { class: 'wfc-linear', 'aria-label': this.t( 'linear', 'Steps in order' ) } );
			const seen = new Set();
			const walk = ( id, prefix ) => {
				if ( ! id || seen.has( id ) ) {
					return;
				}
				seen.add( id );
				const n = this.node( id );
				if ( ! n ) {
					return;
				}
				const focus = this.focusNode === id;
				ol.appendChild( el( 'li', { class: focus ? 'is-focus' : null, 'aria-current': focus ? 'step' : null }, [ el( 'button', { type: 'button', class: 'button-link', 'data-id': id, text: prefix + this.label( n ) + ( focus ? ' (' + this.t( 'fromRun', 'from the run' ) + ')' : '' ), onclick: () => this.clickNode( id ) } ) ].concat( this.warnSpan( n ) ) ) );
				this.graph.edges.filter( ( e ) => e.from === id ).forEach( ( e ) => walk( e.to, e.branch ? ( 'then' === e.branch ? this.t( 'then', 'Then' ) : this.t( 'else', 'Else' ) ) + ': ' : '' ) );
			};
			const trigger = this.graph.nodes.find( ( n ) => 'trigger' === n.type );
			walk( trigger && trigger.id, '' );
			this.graph.nodes.filter( ( n ) => ! seen.has( n.id ) ).forEach( ( n ) => ol.appendChild( el( 'li', { class: 'wfc-unconnected' }, [ el( 'button', { type: 'button', class: 'button-link', text: this.t( 'unconnected', 'Not connected' ) + ': ' + this.label( n ), onclick: () => this.clickNode( n.id ) } ) ].concat( this.warnSpan( n, [ 'unreachable' ] ) ) ) ) );
			// Stays open across rebuilds, so choosing a step on a small screen does not close the list.
			const narrow = window.matchMedia && window.matchMedia( '(max-width: 782px)' ).matches;
			return el( 'details', { class: 'wfc-linear-wrap', open: !! this.linearOpen || !! ( this.focusNode && this.node( this.focusNode ) && narrow ) }, [ el( 'summary', { text: this.t( 'linear', 'Steps in order' ) } ), ol ] );
		}
	}

	Builder.upcoming = upcoming;
	Builder.conditionViolations = conditionViolations;
	Builder.shorten = shorten;
	window.WorkflowCaptainBuilder = Builder;
	/*
	 * After "Check and publish" (or save, import) the page reloads with a notice: move the focus there, as settings.js
	 * does on the settings page, so screen readers say the result (screen reader protocol F1). After the load, since
	 * WordPress moves the notices below the heading then; not when the builder already placed the focus ("Show in
	 * editor" opened anew focuses the field with the finding).
	 */
	const focusNotice = () => {
		const active = document.activeElement;
		const notice = document.querySelector( '[data-wfc-focus]' );
		if ( notice && ( ! active || active === document.body ) ) {
			notice.focus();
		}
	};
	if ( 'complete' === document.readyState ) {
		setTimeout( focusNotice, 0 );
	} else {
		window.addEventListener( 'load', () => setTimeout( focusNotice, 0 ) );
	}
	document.addEventListener( 'DOMContentLoaded', () => {
		const textarea = document.getElementById( 'wfc-graph' );
		if ( textarea ) {
			window.workflowCaptainBuilderInstance = new Builder( textarea, window.workflowCaptainBuilder );
		}
	} );
}() );
