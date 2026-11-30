/**
 * Automated accessibility audit (WF-BUILDER-09, WF-SET-15, SET-WC-26, SET-WC-37; not shipped). Runs axe-core (WCAG 2.0,
 * 2.1 and 2.2 A/AA) on every Workflow Captain admin page, every settings tab, the run list and run details, the editor
 * (new, existing workflows, one added from a recipe template), every setup step and the public unsubscribe pages, at
 * each width and language; in English it also walks every page with Tab and reports controls of the plugin that Tab
 * does not reach or that show no focus (no outline, shadow, border, colour or SVG stroke change).
 *
 *     AXE=/path/to/axe-core/axe.min.js E2E_URL=http://127.0.0.1:8104 E2E_WORKFLOWS=1,2 E2E_RUNS=1,2 \
 *     UNSUB="$(wp eval 'echo \WorkflowCaptain\Unsubscribe::url( 1 );')" node bin/e2e/a11y-audit.js
 *
 * Languages come from the cookie wfc_a11y_locale: copy bin/e2e/mu-plugins/e2e-locale-cookie.php into the mu-plugins of
 * the test site (test site only). Writes every result as JSON to E2E_RESULTS (default
 * a11y-audit.json) and prints one line per page: violations in plugin markup first, then those of WordPress core.
 * Options: LANGS=en_US,de_DE WIDTHS=1280,390 KB=0 (no keyboard walk) ONLY=builder,settings (name prefixes).
 */
'use strict';
const { chromium } = require( 'playwright' );
const fs = require( 'fs' );

const BASE = process.env.E2E_URL || 'http://127.0.0.1:8080';
const AXE = fs.readFileSync( process.env.AXE, 'utf8' );
const OUT = process.env.E2E_RESULTS || 'a11y-audit.json';
const WORKFLOWS = ( process.env.E2E_WORKFLOWS || '' ).split( ',' ).filter( ( x ) => x );
const RUNS = ( process.env.E2E_RUNS || '' ).split( ',' ).filter( ( x ) => x );
const ONLY = process.env.ONLY ? process.env.ONLY.split( ',' ) : null;
const LANGS = ( process.env.LANGS || 'en_US,de_DE' ).split( ',' );
const WIDTHS = ( process.env.WIDTHS || '1280,390' ).split( ',' ).map( Number );
const KB = '0' !== process.env.KB;
const UNSUB = process.env.UNSUB;
const A = '/wp-admin/admin.php?page=';

const results = [];

async function axe( page ) {
	await page.addScriptTag( { content: AXE } );
	return page.evaluate( async () => {
		const r = await window.axe.run( document, { runOnly: { type: 'tag', values: [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ] }, resultTypes: [ 'violations', 'incomplete' ] } );
		const own = ( n ) => {
			const el = document.querySelector( n.target[ 0 ] );
			if ( ! el ) {
				return 'unknown';
			}
			if ( document.body.id === 'error-page' || el.closest( '.wp-die-message' ) ) {
				return 'plugin';
			}
			if ( el.closest( '#wpbody-content .wrap' ) && ! el.closest( '.notice:not(.wfc-notice)' ) ) {
				return 'plugin';
			}
			if ( el.closest( '.wfc-notice' ) || /wfc|workflow/i.test( el.outerHTML.slice( 0, 300 ) ) ) {
				return 'plugin?';
			}
			return 'core';
		};
		const map = ( list ) => list.map( ( v ) => ( {
			id: v.id,
			impact: v.impact,
			nodes: v.nodes.map( ( n ) => ( { where: own( n ), target: n.target.join( ' ' ), html: n.html.slice( 0, 200 ), msg: ( n.failureSummary || '' ).replace( /\s+/g, ' ' ).slice( 0, 300 ) } ) ),
		} ) );
		return { violations: map( r.violations ), incomplete: map( r.incomplete.filter( ( v ) => 'color-contrast' !== v.id ) ) };
	} );
}

async function keyboard( page ) {
	// Mark all visible interactive controls in the plugin area, then Tab from the start of #wpbody-content.
	const area = await page.evaluate( () => {
		const root = document.querySelector( '#wpbody-content .wrap' ) || document.querySelector( '.wp-die-message' ) || document.body;
		const sel = 'a[href],button,input:not([type=hidden]),select,textarea,summary,[tabindex],[contenteditable=""],[contenteditable=true]';
		const all = Array.from( root.querySelectorAll( sel ) ).filter( ( el ) => {
			if ( el.disabled || el.closest( '[inert]' ) ) {
				return false;
			}
			const r = el.getBoundingClientRect();
			const s = getComputedStyle( el );
			if ( ( r.width === 0 && r.height === 0 ) || s.visibility === 'hidden' || s.display === 'none' ) {
				return false;
			}
			if ( el.closest( 'details:not([open])' ) && el.tagName !== 'SUMMARY' && ! el.closest( 'summary' ) ) {
				return false;
			}
			return true;
		} );
		all.forEach( ( el, i ) => el.setAttribute( 'data-kbid', String( i ) ) );
		const start = document.querySelector( '#wpbody-content' ) || document.body;
		start.setAttribute( 'tabindex', '-1' );
		start.focus();
		return all.map( ( el ) => ( { i: el.getAttribute( 'data-kbid' ), tag: el.tagName.toLowerCase(), tabindex: el.getAttribute( 'tabindex' ), desc: ( el.id ? '#' + el.id : '' ) + '.' + ( typeof el.className === 'string' ? el.className.split( ' ' ).slice( 0, 2 ).join( '.' ) : '' ) + ' ' + ( el.getAttribute( 'aria-label' ) || el.textContent || el.value || el.name || '' ).trim().slice( 0, 50 ) } ) );
	} );
	const reached = new Set();
	const noFocus = [];
	let prev = null;
	let same = 0;
	for ( let i = 0; i < 400; i++ ) {
		await page.keyboard.press( 'Tab' );
		const st = await page.evaluate( () => {
			const el = document.activeElement;
			if ( ! el || el === document.body ) {
				return { out: true };
			}
			const kb = el.getAttribute( 'data-kbid' );
			const props = [ 'outlineStyle', 'outlineWidth', 'outlineColor', 'boxShadow', 'borderColor', 'backgroundColor', 'color', 'textDecorationLine', 'stroke', 'strokeWidth' ];
			const s = getComputedStyle( el );
			const focusS = props.map( ( p ) => s[ p ] ).join( '|' );
			// Child elements may carry the indicator (SVG nodes: rect stroke).
			const child = el.querySelector( 'rect' );
			const childF = child ? getComputedStyle( child ).stroke + getComputedStyle( child ).strokeWidth : '';
			const visibleOutline = s.outlineStyle !== 'none' && parseFloat( s.outlineWidth ) > 0;
			const visibleShadow = s.boxShadow && s.boxShadow !== 'none';
			el.setAttribute( 'data-kbcheck', '1' );
			return { kb, focusS, childF, visibleOutline, visibleShadow, inWp: !! el.closest( '#wpbody-content' ) || 'error-page' === document.body.id, desc: el.tagName.toLowerCase() + ( el.id ? '#' + el.id : '' ) + ' ' + ( el.getAttribute( 'aria-label' ) || el.textContent || el.value || '' ).trim().slice( 0, 40 ) };
		} );
		if ( st.out || ! st.inWp ) {
			break;
		}
		if ( prev === st.desc + st.kb ) {
			same++;
			if ( same > 5 ) {
				break;
			}
			continue;
		}
		same = 0;
		prev = st.desc + st.kb;
		if ( st.kb !== null ) {
			reached.add( st.kb );
		}
		if ( ! st.visibleOutline && ! st.visibleShadow ) {
			// Compare with the unfocused style.
			const blurS = await page.evaluate( () => {
				const el = document.querySelector( '[data-kbcheck]' );
				const props = [ 'outlineStyle', 'outlineWidth', 'outlineColor', 'boxShadow', 'borderColor', 'backgroundColor', 'color', 'textDecorationLine', 'stroke', 'strokeWidth' ];
				el.blur();
				const s = getComputedStyle( el );
				const child = el.querySelector( 'rect' );
				const r = { s: props.map( ( p ) => s[ p ] ).join( '|' ), c: child ? getComputedStyle( child ).stroke + getComputedStyle( child ).strokeWidth : '' };
				el.focus();
				return r;
			} );
			if ( blurS.s === st.focusS && blurS.c === st.childF ) {
				noFocus.push( st.desc );
			}
		}
		await page.evaluate( () => document.querySelectorAll( '[data-kbcheck]' ).forEach( ( e ) => e.removeAttribute( 'data-kbcheck' ) ) );
	}
	const radioNames = await page.evaluate( ( ids ) => Array.from( new Set( ids.map( ( i ) => document.querySelector( '[data-kbid="' + i + '"]' ) ).filter( ( e ) => e && 'radio' === e.type ).map( ( e ) => e.name ) ) ), Array.from( reached ) );
	const radioName = await page.evaluate( () => Array.from( document.querySelectorAll( 'input[type=radio][data-kbid]' ) ).map( ( e ) => [ e.getAttribute( 'data-kbid' ), e.name ] ) );
	const rn = new Map( radioName );
	const unreached = area.filter( ( x ) => ! reached.has( x.i ) && ! ( rn.has( x.i ) && radioNames.includes( rn.get( x.i ) ) ) );
	return { total: area.length, reached: reached.size, unreached: unreached.map( ( x ) => x.tag + ( x.tabindex !== null ? '[tabindex=' + x.tabindex + ']' : '' ) + ' ' + x.desc ), noFocus };
}

async function audit( page, name, url, meta, opts = {} ) {
	if ( ONLY && ! ONLY.some( ( o ) => name.startsWith( o ) ) ) {
		return;
	}
	if ( url ) {
		const resp = await page.goto( url );
		meta.status = resp ? resp.status() : 0;
	}
	await page.waitForTimeout( 150 );
	const a = await axe( page );
	const row = { name, ...meta, url: page.url(), lang: await page.evaluate( () => document.documentElement.lang ), title: await page.title(), ...a };
	if ( KB && 'en_US' === meta.locale && ! opts.nokb ) {
		row.kb = await keyboard( page );
	}
	const overflow = await page.evaluate( () => {
		const w = document.querySelector( '#wpbody-content .wrap' ) || document.body;
		return Math.max( 0, w.scrollWidth - w.clientWidth, document.documentElement.scrollWidth - document.documentElement.clientWidth );
	} );
	row.overflow = overflow;
	results.push( row );
	const own = a.violations.filter( ( v ) => v.nodes.some( ( n ) => n.where !== 'core' ) );
	console.log( `${ meta.locale } ${ meta.width } ${ name }: ${ own.map( ( v ) => v.id + '(' + v.nodes.filter( ( n ) => n.where !== 'core' ).length + ')' ).join( ',' ) || 'ok' } | core: ${ a.violations.filter( ( v ) => v.nodes.every( ( n ) => n.where === 'core' ) ).map( ( v ) => v.id ).join( ',' ) }${ row.kb ? ` | kb ${ row.kb.reached }/${ row.kb.total } nofocus ${ row.kb.noFocus.length }` : '' } | overflow ${ overflow }` );
}

( async () => {
	const browser = await chromium.launch();
	for ( const locale of LANGS ) {
		for ( const width of WIDTHS ) {
			const context = await browser.newContext( { viewport: { width, height: 900 }, deviceScaleFactor: 1 } );
			await context.addCookies( [ { name: 'wfc_a11y_locale', value: locale, url: BASE } ] );
			const page = await context.newPage();
			const meta = { locale, width };
			// Public unsubscribe pages, logged out.
			if ( UNSUB ) {
				await audit( page, 'unsubscribe-signed', UNSUB, { ...meta } );
				await audit( page, 'unsubscribe-test', BASE + '/wp-admin/admin-post.php?action=workflow_captain_unsubscribe&test=1', { ...meta } );
				await audit( page, 'unsubscribe-invalid', BASE + '/wp-admin/admin-post.php?action=workflow_captain_unsubscribe&u=1&t=bad', { ...meta } );
			}
			await page.goto( BASE + '/wp-login.php' );
			await page.fill( '#user_login', process.env.E2E_USER || 'admin' );
			await page.fill( '#user_pass', process.env.E2E_PASS || 'admin-e2e-pass' );
			await Promise.all( [ page.waitForNavigation(), page.click( '#wp-submit' ) ] );
			const pages = {
				overview: 'workflow-captain',
				workflows: 'workflow-captain-workflows',
				'builder-new': 'workflow-captain-workflows&edit=new',
				runs: 'workflow-captain-runs',
				events: 'workflow-captain-events',
				schedules: 'workflow-captain-schedules',
				providers: 'workflow-captain-providers',
				templates: 'workflow-captain-templates',
				help: 'workflow-captain-help',
				connectors: 'workflow-captain-connectors',
				setup: 'workflow-captain-setup',
			};
			WORKFLOWS.forEach( ( id ) => {
				pages[ 'builder-' + id ] = 'workflow-captain-workflows&edit=' + id;
			} );
			RUNS.forEach( ( id ) => {
				pages[ 'run-' + id ] = 'workflow-captain-runs&run=' + id;
			} );
			for ( const tab of [ 'general', 'execution', 'messages', 'notify', 'privacy', 'roles', 'status' ] ) {
				pages[ 'settings-' + tab ] = 'workflow-captain-settings&tab=' + tab;
			}
			for ( const [ name, slug ] of Object.entries( pages ) ) {
				await audit( page, name, BASE + A + slug, { ...meta } );
			}
			// Setup wizard steps.
			if ( ! ONLY || ONLY.some( ( o ) => 'setup'.startsWith( o ) || o.startsWith( 'setup' ) ) ) {
				await page.goto( BASE + A + 'workflow-captain-setup' );
				for ( const step of [ 'setup-step2', 'setup-step3', 'setup-summary' ] ) {
					const next = page.locator( '#wfc-setup-next' );
					if ( ! await next.count() ) {
						break;
					}
					await Promise.all( [ page.waitForNavigation(), next.click() ] );
					await audit( page, step, null, { ...meta } );
				}
			}
			// Editor from a recipe template.
			if ( ! ONLY || ONLY.includes( 'builder-recipe' ) ) {
				await page.goto( BASE + A + 'workflow-captain-templates' );
				await Promise.all( [ page.waitForNavigation(), page.locator( 'button', { hasText: /Add as draft|Als Entwurf/ } ).first().click() ] );
				await audit( page, 'builder-recipe', null, { ...meta } );
			}
			await context.close();
		}
	}
	await browser.close();
	fs.writeFileSync( OUT, JSON.stringify( results, null, 1 ) );
} )().catch( ( e ) => {
	console.error( e );
	fs.writeFileSync( OUT, JSON.stringify( results, null, 1 ) );
	process.exit( 2 );
} );
