/**
 * Browser test for conversational mode (Pro) against the wp-env development site.
 *
 *   npm run env:start && npm run build && npm run test:e2e:conversational
 *
 * Imports tests/e2e/fixtures/conversational.json, puts it on a page and walks through it with the
 * keyboard: welcome screen, recall, letter keys, a jump that skips a required question, and the
 * ending picked by the jump. Then checks the builder shows the conversational controls.
 */
import { createRequire } from 'module';
import { execSync } from 'child_process';

const require = createRequire( import.meta.url );
const { chromium } = require( '@playwright/test' );

const BASE = process.env.WP_BASE_URL || 'http://localhost:8888';
const SHOTS = process.env.E2E_SCREENSHOTS || '';
let failures = 0;

function check( condition, message ) {
	failures += condition ? 0 : 1;
	console.log( `  ${ condition ? '✓' : '✖' } ${ message }` );
}

function wp( command ) {
	return execSync( `npx wp-env run cli --env-cwd=wp-content/plugins/formline wp ${ command }`, { stdio: [ 'ignore', 'pipe', 'ignore' ] } )
		.toString()
		.trim()
		.split( '\n' )
		.pop();
}

async function shot( page, name ) {
	if ( SHOTS ) {
		await page.waitForTimeout( 450 ); // Let the screen transition finish.
		await page.screenshot( { path: `${ SHOTS }/conv-${ name }.png` } );
	}
}

const output = wp( 'formline form import tests/e2e/fixtures/conversational.json --title="E2E Conversational" --status=publish --porcelain' );
const formId = Number( ( output.match( /\d+/ ) || [] )[ 0 ] );
const pageId = Number( wp( `post create --post_type=page --post_status=publish --post_title="E2E Conversational" --post_content='[formline id="${ formId }"]' --porcelain` ) );
const url = `${ BASE }/?page_id=${ pageId }`;

const browser = await chromium.launch();
const jsErrors = [];

async function visit( viewport ) {
	const context = await browser.newContext( { viewport } );
	const page = await context.newPage();
	page.on( 'pageerror', ( e ) => jsErrors.push( e.message ) );
	await page.goto( url );
	await page.waitForSelector( '.formline-conv .formline-conv__screen.is-active' );
	await page.waitForTimeout( 3100 ); // Time trap.
	return { context, page };
}

const active = ( page ) => page.locator( '.formline-conv__screen.is-active' );

try {
	console.log( `Visitor, jump to an ending (form ${ formId })` );
	let { context, page } = await visit( { width: 1280, height: 800 } );
	check( await active( page ).getByText( 'Let’s get your project started' ).isVisible(), 'Welcome screen first' );
	await shot( page, 'welcome' );
	await active( page ).getByRole( 'button', { name: 'Start' } ).click();

	await active( page ).locator( 'input' ).fill( 'Ana' );
	await page.keyboard.press( 'Enter' );
	check( await active( page ).getByText( 'Work email, Ana?' ).isVisible(), 'Recall puts the name in the next title' );
	check( ( await page.locator( '.formline-conv__live' ).textContent() ) === 'Question 2 of 5', 'Screen readers hear “Question 2 of 5”' );

	await page.keyboard.press( 'Enter' );
	check( await active( page ).locator( '.formline-error:not(:empty)' ).count() > 0, 'Enter on an empty required question shows the error' );
	await active( page ).locator( 'input' ).fill( 'ana@example.com' );
	await page.keyboard.press( 'Enter' );

	check( await active( page ).locator( '.formline-conv__key' ).first().textContent() === 'A', 'Choices get letter keys' );
	await shot( page, 'choices' );
	await active( page ).locator( 'legend, .formline-label' ).first().focus();
	await page.keyboard.press( 'D' ); // $50k+ → founders ending; the radio moves on by itself.
	await page.waitForSelector( '.formline-ending__title', { timeout: 8000 } );
	check( ( await page.locator( '.formline-ending__title' ).textContent() ) === 'Our founders will call you', 'Jump goes straight to the chosen ending' );
	await shot( page, 'ending' );
	await context.close();

	console.log( 'Visitor, jump over a question, back and default ending (mobile)' );
	( { context, page } = await visit( { width: 390, height: 780 } ) );
	await active( page ).getByRole( 'button', { name: 'Start' } ).click();
	await active( page ).locator( 'input' ).fill( 'Bo' );
	await page.keyboard.press( 'Enter' );
	await active( page ).locator( 'input' ).fill( 'bo@example.com' );
	await page.keyboard.press( 'Enter' );
	await active( page ).locator( '.formline-choice', { hasText: '$25k – $50k' } ).click();
	await page.waitForTimeout( 600 );
	check( await active( page ).getByText( 'When would you like to start?' ).isVisible(), 'No rule matched: next question' );
	await page.locator( '.formline-conv__nav-btn--up' ).click();
	await active( page ).locator( '.formline-choice', { hasText: 'Under $10k' } ).click();
	await page.waitForTimeout( 600 );
	check( await active( page ).getByText( 'Tell us about the project' ).isVisible(), 'Changed answer jumps over the required “start” question' );
	await active( page ).locator( 'textarea' ).fill( 'A small site' );
	await shot( page, 'mobile' );
	await active( page ).getByRole( 'button', { name: /OK/ } ).click();
	await page.waitForSelector( '.formline-ending__title', { timeout: 8000 } );
	check( ( await page.locator( '.formline-ending__title' ).textContent() ) === 'Thanks, Bo!', 'Default ending with recall' );
	await context.close();

	const stored = wp( `db query "SELECT COUNT(*) FROM wp_formline_entry_values v JOIN wp_formline_entries e ON e.id = v.entry_id WHERE e.form_id = ${ formId } AND v.field_id = 'f_start'" --skip-column-names` );
	check( stored === '0', `Questions off the path are never stored (got ${ stored })` );

	console.log( 'No JS: classic form' );
	const nojs = await browser.newContext( { javaScriptEnabled: false } );
	const plain = await nojs.newPage();
	await plain.goto( url );
	check( await plain.getByLabel( /What’s your name/ ).isVisible(), 'All questions on one page' );
	await nojs.close();

	console.log( 'Builder' );
	context = await browser.newContext( { viewport: { width: 1440, height: 1000 } } );
	page = await context.newPage();
	page.on( 'pageerror', ( e ) => jsErrors.push( e.message ) );
	await page.goto( `${ BASE }/wp-login.php` );
	await page.waitForLoadState( 'load' );
	await page.waitForTimeout( 300 );
	await page.locator( '#user_login' ).fill( 'admin' );
	await page.locator( '#user_pass' ).fill( 'password' );
	await page.click( '#wp-submit' );
	await page.waitForURL( /wp-admin/ );
	await page.goto( `${ BASE }/wp-admin/admin.php?page=formline-forms&form=${ formId }` );
	await page.locator( '.formline-canvas' ).getByText( 'Roughly what budget' ).click();
	const panel = page.locator( '.formline-panel' );
	// The section opens by itself when the question has jump rules.
	if ( ! ( await panel.locator( '.formline-jump' ).count() ) ) {
		await panel.getByRole( 'button', { name: /After this question/ } ).click();
	}
	check( ( await panel.locator( '.formline-jump' ).count() ) === 2, 'Field panel lists the two jump rules' );
	check( await panel.getByRole( 'button', { name: /^Media/ } ).isVisible(), 'Field panel has a Media section' );
	await shot( page, 'builder-panel' );
	await page.getByRole( 'radio', { name: 'Settings' } ).click();
	await page.getByRole( 'button', { name: 'Conversational' } ).click();
	check( ( await page.getByRole( 'radio', { name: /Conversational/ } ).getAttribute( 'aria-checked' ) ) === 'true', 'Settings show conversational mode on' );
	check( ( await page.getByLabel( 'Title' ).count() ) >= 3, 'Welcome and ending titles are editable' );
	await shot( page, 'builder-settings' );
	await context.close();

	check( ! jsErrors.length, `No JS errors${ jsErrors.length ? ': ' + jsErrors.join( ' | ' ) : '' }` );
} catch ( e ) {
	failures++;
	console.error( e );
} finally {
	await browser.close();
	wp( `post delete ${ pageId } ${ formId } --force` );
}

console.log( failures ? `\n${ failures } check(s) failed` : '\nAll checks passed' );
process.exit( failures ? 1 : 0 );
