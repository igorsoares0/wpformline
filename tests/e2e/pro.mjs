/**
 * Browser smoke test for Formline Pro against the wp-env development site
 * (FORMLINE_DEV_PRO is on there, see .wp-env.json).
 *
 *   npm run env:start && npm run build && npm run test:e2e:pro
 *
 * Builds a form with conditional logic, a page break, a rating, a file upload, cards and a second,
 * conditional notification; submits it on the site; checks the entry and the file download.
 */
import { createRequire } from 'module';
import { mkdtempSync, writeFileSync } from 'fs';
import { tmpdir } from 'os';
import { join } from 'path';

const require = createRequire( import.meta.url );
const { chromium } = require( '@playwright/test' );

const BASE = process.env.WP_BASE_URL || 'http://localhost:8888';
const SHOTS = process.env.E2E_SCREENSHOTS || '';
let failures = 0;
let formId = 0;

function check( condition, message ) {
	failures += condition ? 0 : 1;
	console.log( `  ${ condition ? '✓' : '✖' } ${ message }` );
}

async function shot( page, name ) {
	if ( SHOTS ) {
		await page.screenshot( { path: `${ SHOTS }/pro-${ name }.png`, fullPage: true } );
	}
}

const browser = await chromium.launch();
const page = await browser.newPage( { viewport: { width: 1440, height: 1000 } } );
const jsErrors = [];
page.on( 'pageerror', ( e ) => jsErrors.push( e.message ) );

try {
	// The login screen moves focus right after loading; fill once it has settled, then check.
	await page.goto( `${ BASE }/wp-login.php` );
	await page.waitForLoadState( 'load' );
	await page.waitForTimeout( 300 );
	await page.locator( '#user_login' ).fill( process.env.WP_USER || 'admin' );
	await page.locator( '#user_pass' ).fill( process.env.WP_PASSWORD || 'password' );
	if ( ( await page.locator( '#user_login' ).inputValue() ) !== ( process.env.WP_USER || 'admin' ) ) {
		await page.locator( '#user_login' ).fill( process.env.WP_USER || 'admin' );
	}
	await page.click( '#wp-submit' );
	await page.waitForURL( /wp-admin/ );

	console.log( 'Builder (Pro)' );
	await page.goto( `${ BASE }/wp-admin/admin.php?page=formline-forms` );
	await page.getByRole( 'button', { name: 'New form' } ).first().click();
	await page.getByRole( 'button', { name: /Blank form/ } ).click();
	await page.waitForURL( /form=\d+/ );
	formId = Number( new URL( page.url() ).searchParams.get( 'form' ) );
	await page.getByLabel( 'Form name' ).fill( 'E2E Pro' );

	const panel = page.locator( '.formline-panel' );
	const add = async ( query ) => {
		if ( await page.locator( '.formline-add-field' ).count() ) {
			await page.locator( '.formline-add-field' ).click();
		} else {
			await page.getByRole( 'button', { name: /Browse all fields/ } ).click();
		}
		await page.getByRole( 'combobox', { name: 'Search fields' } ).fill( query );
		await page.keyboard.press( 'Enter' );
	};

	await page.getByRole( 'button', { name: '+ Name' } ).click();
	await panel.getByLabel( 'Required' ).check();

	await add( 'dropdown' );
	await panel.getByLabel( 'Label', { exact: true } ).fill( 'Topic' );
	await panel.getByLabel( 'Option 1', { exact: true } ).fill( 'Sales' );
	await panel.getByLabel( 'Option 2', { exact: true } ).fill( 'Support' );

	await add( 'long' );
	await panel.getByLabel( 'Label', { exact: true } ).fill( 'Describe the problem' );
	await panel.getByLabel( 'Required' ).check();
	await panel.getByRole( 'button', { name: 'Conditional logic' } ).click();
	await panel.getByRole( 'button', { name: 'Add a rule' } ).click();
	await panel.locator( '.formline-rule select' ).nth( 0 ).selectOption( { label: 'Topic' } );
	await panel.locator( '.formline-rule select' ).nth( 2 ).selectOption( { label: 'Support' } );
	check( true, 'conditional rule added' );

	await add( 'page break' );
	await panel.getByLabel( 'Title of the next step' ).fill( 'Feedback' );

	await add( 'rating' );
	await panel.getByLabel( 'Label', { exact: true } ).fill( 'How was it' );

	await add( 'file' );
	await panel.getByLabel( 'Label', { exact: true } ).fill( 'Attachment' );
	await panel.getByLabel( 'Allowed file types' ).fill( 'txt, pdf' );

	await add( 'radio' );
	await panel.getByLabel( 'Label', { exact: true } ).fill( 'Plan' );
	await panel.getByRole( 'radio', { name: 'Cards' } ).click();
	check( await page.locator( '.formline-canvas .formline-choices--cards' ).count() === 1, 'cards preview in the canvas' );
	await shot( page, 'builder' );

	// Style: Pro preset and full editor.
	await page.getByRole( 'radio', { name: 'Style' } ).click();
	await page.getByRole( 'radio', { name: /Bold/ } ).click();
	await page.getByRole( 'button', { name: 'Field style' } ).click();
	await page.getByRole( 'radio', { name: 'Underline' } ).click();
	check( ( await page.locator( '.formline-sheet > .formline-form-wrap' ).getAttribute( 'class' ) ).includes( 'formline-fields-underline' ), 'full style editor applies' );

	// Settings: activate, second notification with a condition.
	await page.getByRole( 'radio', { name: 'Settings' } ).click();
	await page.getByLabel( 'Accept submissions' ).check();
	await page.getByRole( 'button', { name: 'Notifications' } ).click();
	await page.getByRole( 'button', { name: '+ Add notification' } ).click();
	const second = page.locator( '.formline-settings-card' ).nth( 1 );
	await second.getByLabel( 'Name' ).fill( 'Support team' );
	await second.getByLabel( 'Send to' ).fill( 'support@example.com' );
	await second.getByRole( 'button', { name: /Send only when/ } ).click();
	await second.getByRole( 'button', { name: 'Add a rule' } ).click();
	await second.locator( '.formline-rule select' ).nth( 0 ).selectOption( { label: 'Topic' } );
	await second.locator( '.formline-rule select' ).nth( 2 ).selectOption( { label: 'Support' } );

	await page.keyboard.press( 'Control+s' );
	await page.locator( '.formline-save-status.is-savedNow' ).waitFor( { timeout: 10000 } );
	const saved = await page.evaluate( ( id ) => window.wp.apiFetch( { path: `/formline/v1/forms/${ id }` } ), formId );
	const msg = saved.schema.fields.find( ( f ) => f.type === 'textarea' );
	check( msg.conditions && msg.conditions.rules[ 0 ].value === 'support', 'field condition saved' );
	check( saved.schema.notifications.length === 2 && saved.schema.notifications[ 1 ].conditions, 'conditional notification saved' );
	check( saved.schema.style.preset === 'bold' && saved.schema.style.fieldStyle === 'underline', 'Pro style saved' );
	await shot( page, 'settings' );

	// ---- Front end -------------------------------------------------------------------------
	console.log( 'Front end (Pro)' );
	const visitor = await browser.newPage();
	visitor.on( 'pageerror', ( e ) => jsErrors.push( 'front: ' + e.message ) );
	await visitor.goto( saved.pageUrl );
	const problem = visitor.locator( '[data-formline-field]', { hasText: 'Describe the problem' } );
	check( await problem.isHidden(), 'conditional field hidden at first' );
	check( ( await visitor.locator( '.formline-progress__text' ).innerText() ).includes( 'Step 1 of 2' ), 'progress shows step 1 of 2' );
	check( await visitor.locator( '[data-formline-field]', { hasText: 'How was it' } ).isHidden(), 'step 2 fields hidden on step 1' );

	await visitor.getByLabel( 'Name' ).fill( 'Bea' );
	await visitor.getByLabel( 'Topic' ).selectOption( 'support' );
	check( await problem.isVisible(), 'conditional field appears for Support' );

	await visitor.waitForTimeout( 3200 ); // Time trap.
	await visitor.getByRole( 'button', { name: 'Next' } ).click();
	check( ( await visitor.locator( '.formline-error:not([hidden])' ).count() ) === 1, 'required conditional field blocks Next' );
	await visitor.getByLabel( 'Describe the problem' ).fill( 'It broke' );
	await visitor.getByRole( 'button', { name: 'Next' } ).click();
	check( ( await visitor.locator( '.formline-progress__text' ).innerText() ).includes( 'Step 2 of 2 · Feedback' ), 'moved to step 2' );

	await visitor.locator( '.formline-rating__option:has(input[value="4"])' ).click();
	const dir = mkdtempSync( join( tmpdir(), 'formline-e2e-' ) );
	const file = join( dir, 'notes.txt' );
	writeFileSync( file, 'Hello from the e2e test' );
	await visitor.locator( 'input[type="file"]' ).setInputFiles( file );
	await visitor.locator( '.formline-choice', { hasText: 'Option 1' } ).click();
	await shot( visitor, 'front-step2' );
	await visitor.getByRole( 'button', { name: 'Send' } ).click();
	await visitor.locator( '.formline-confirmation' ).waitFor( { timeout: 15000 } );
	check( true, 'submitted with a file' );
	await visitor.close();

	// ---- Entry -----------------------------------------------------------------------------
	console.log( 'Entry (Pro)' );
	const list = await page.evaluate( ( id ) => window.wp.apiFetch( { path: `/formline/v1/entries?form_id=${ id }` } ), formId );
	const entry = list.items[ 0 ];
	const fileField = saved.schema.fields.find( ( f ) => f.type === 'file' );
	const ratingField = saved.schema.fields.find( ( f ) => f.type === 'rating' );
	check( entry.values[ msg.id ] === 'It broke', 'conditional answer stored' );
	check( entry.values[ ratingField.id ] === '4', 'rating stored' );
	check( entry.values[ fileField.id ][ 0 ].name === 'notes.txt', 'file stored' );

	await page.goto( `${ BASE }/wp-admin/admin.php?page=formline-entries&form=${ formId }` );
	await page.locator( '.formline-entries-table tbody tr.is-unread' ).first().waitFor();
	await page.locator( '.formline-entries-table tbody tr.is-unread' ).first().click();
	const link = page.locator( '.formline-file-list a' );
	await link.waitFor();
	const href = await link.getAttribute( 'href' );
	const body = await page.evaluate( async ( url ) => ( await fetch( url, { credentials: 'same-origin' } ) ).text(), href );
	check( body === 'Hello from the e2e test', 'file downloads from the entry' );
	await shot( page, 'entry' );
} catch ( error ) {
	failures++;
	console.log( `  ✖ ${ error.message.split( '\n' )[ 0 ] }` );
	await shot( page, 'failure' );
} finally {
	if ( formId ) {
		await page.goto( `${ BASE }/wp-admin/admin.php?page=formline-forms` ).catch( () => {} );
		await page.evaluate( ( id ) => window.wp.apiFetch( { path: `/formline/v1/forms/${ id }?force=true`, method: 'DELETE' } ), formId ).catch( () => {} );
	}
	check( jsErrors.length === 0, `no JavaScript errors${ jsErrors.length ? ': ' + jsErrors.join( ' | ' ) : '' }` );
	await browser.close();
	console.log( failures ? `\n${ failures } check(s) failed` : '\nAll checks passed' );
	process.exit( failures ? 1 : 0 );
}
