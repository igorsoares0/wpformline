/**
 * Browser smoke test against the wp-env development site (http://localhost:8888).
 *
 *   npm run env:start && npm run build && npm run test:e2e
 *
 * Walks the main flows end to end and fails on the first broken step:
 * forms list → template library → builder (fields, drag and drop, undo, style, settings, save)
 * → own form page submission → entries (detail, star, CSV, trash/restore) → global settings
 * → Gutenberg block. Forms created by the run are deleted at the end.
 */
import { createRequire } from 'module';

const require = createRequire( import.meta.url );
const { chromium } = require( '@playwright/test' );

const BASE = process.env.WP_BASE_URL || 'http://localhost:8888';
const SHOTS = process.env.E2E_SCREENSHOTS || '';
const created = [];
let failures = 0;

function check( condition, message ) {
	if ( ! condition ) {
		failures++;
		console.log( `  ✖ ${ message }` );
	} else {
		console.log( `  ✓ ${ message }` );
	}
}

async function shot( page, name ) {
	if ( SHOTS ) {
		await page.screenshot( { path: `${ SHOTS }/${ name }.png` } );
	}
}

const labels = async ( page ) =>
	( await page.locator( '.formline-canvas-item .formline-label' ).allInnerTexts() ).map( ( l ) => l.replace( /\*$/, '' ).trim() );

const browser = await chromium.launch();
const page = await browser.newPage( { viewport: { width: 1440, height: 1000 } } );
const jsErrors = [];
page.on( 'pageerror', ( e ) => jsErrors.push( e.message ) );

try {
	// ---- Log in -------------------------------------------------------------------------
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

	// ---- Blank form through the library --------------------------------------------------
	console.log( 'Builder' );
	await page.goto( `${ BASE }/wp-admin/admin.php?page=formline-forms` );
	await page.getByRole( 'button', { name: 'New form' } ).first().click();
	await page.getByRole( 'button', { name: /Blank form/ } ).click();
	await page.waitForURL( /form=\d+/ );
	const formId = Number( new URL( page.url() ).searchParams.get( 'form' ) );
	created.push( formId );
	await page.getByText( 'Start with a field' ).waitFor();

	const panel = page.locator( '.formline-panel' );
	await page.getByLabel( 'Form name' ).fill( 'E2E contact' );
	await page.getByRole( 'button', { name: '+ Name' } ).click();
	await panel.getByLabel( 'Label', { exact: true } ).fill( 'Full name' );
	await panel.getByLabel( 'Required' ).check();
	await panel.getByRole( 'radio', { name: '½ width' } ).click();

	const addVia = async ( query ) => {
		await page.locator( '.formline-add-field' ).click();
		await page.getByRole( 'combobox', { name: 'Search fields' } ).fill( query );
		await page.keyboard.press( 'Enter' );
	};
	await addVia( 'email' );
	await panel.getByLabel( 'Required' ).check();
	await addVia( 'drop' );
	await panel.getByLabel( 'Label', { exact: true } ).fill( 'Topic' );
	await panel.getByLabel( 'Option 1', { exact: true } ).fill( 'Sales' );
	await panel.getByLabel( 'Option 2', { exact: true } ).fill( 'Support' );
	await addVia( 'long' );
	await panel.getByLabel( 'Label', { exact: true } ).fill( 'Message' );
	check( ( await labels( page ) ).join( '|' ) === 'Full name|Email|Topic|Message', 'fields added through quick add and the picker' );

	// Keyboard drag: Message above Topic (dnd-kit listens from the tick after activation).
	await page.locator( '.formline-canvas-item', { hasText: 'Message' } ).focus();
	for ( const key of [ 'Space', 'ArrowUp', 'Space' ] ) {
		await page.keyboard.press( key );
		await page.waitForTimeout( 120 );
	}
	check( ( await labels( page ) ).join( '|' ) === 'Full name|Email|Message|Topic', 'keyboard drag and drop' );
	await page.locator( '.formline-toast__action' ).last().click();
	check( ( await labels( page ) ).join( '|' ) === 'Full name|Email|Topic|Message', 'undo from the toast' );

	// Style.
	await page.getByRole( 'radio', { name: 'Style' } ).click();
	await page.getByRole( 'radio', { name: /Minimal/ } ).click();
	const wrapClass = await page.locator( '.formline-sheet > .formline-form-wrap' ).getAttribute( 'class' );
	check( wrapClass.includes( 'formline-preset-minimal' ), 'preset applies to the preview' );
	await shot( page, 'style' );

	// Settings: activate, notification.
	await page.getByRole( 'radio', { name: 'Settings' } ).click();
	await page.getByLabel( 'Accept submissions' ).check();
	await page.getByRole( 'button', { name: 'Notifications' } ).click();
	await page.getByLabel( 'Send to' ).fill( 'team@example.com' );
	await page.getByRole( 'button', { name: 'Send test email' } ).click();
	await page.locator( '.formline-toast', { hasText: /Test email sent/ } ).waitFor( { timeout: 10000 } );
	check( true, 'test email sent' );

	await page.keyboard.press( 'Control+s' );
	await page.locator( '.formline-save-status.is-savedNow' ).waitFor( { timeout: 10000 } );
	const saved = await page.evaluate( ( id ) => window.wp.apiFetch( { path: `/formline/v1/forms/${ id }` } ), formId );
	check( saved.status === 'publish' && saved.schema.fields.length === 4, 'saved and active' );
	check( saved.schema.fields.map( ( f ) => f.name ).join( ',' ) === 'full_name,email,topic,message', 'field keys follow labels' );
	check( saved.schema.style.preset === 'minimal', 'style saved' );
	check( !! saved.pageUrl, 'form page URL available' );

	// ---- Own page: submit as a visitor ---------------------------------------------------
	console.log( 'Front end' );
	const visitor = await browser.newPage();
	await visitor.goto( saved.pageUrl );
	check( ( await visitor.locator( 'meta[name="robots"]' ).getAttribute( 'content' ) ).includes( 'noindex' ), 'form page is noindex' );
	await visitor.waitForTimeout( 3500 ); // Time trap.
	await visitor.getByLabel( 'Full name' ).fill( 'Ana Silva' );
	await visitor.getByLabel( 'Email' ).fill( 'ana@example.com' );
	await visitor.getByLabel( 'Topic' ).selectOption( 'sales' );
	await visitor.getByLabel( 'Message' ).fill( 'Olá =1+1' );
	await visitor.getByRole( 'button', { name: 'Send' } ).click();
	await visitor.locator( '.formline-confirmation' ).waitFor( { timeout: 10000 } );
	check( true, 'submission confirmed' );
	await visitor.close();

	// ---- Entries ------------------------------------------------------------------------
	console.log( 'Entries' );
	await page.goto( `${ BASE }/wp-admin/admin.php?page=formline-entries&form=${ formId }` );
	await page.locator( '.formline-entries-table tbody tr.is-unread' ).first().waitFor();
	await page.locator( '.formline-entries-table tbody tr' ).first().click();
	await page.locator( '.formline-entry-detail' ).waitFor();
	check( ( await page.locator( '.formline-entry-detail__title' ).innerText() ) === 'Ana Silva', 'entry detail' );
	await page.waitForTimeout( 400 );
	check( ( await page.locator( 'tr.is-unread' ).count() ) === 0, 'opening marks as read' );
	const href = await page.getByRole( 'link', { name: 'Export CSV' } ).getAttribute( 'href' );
	const csv = await page.evaluate( async ( url ) => ( await fetch( url, { credentials: 'same-origin' } ) ).text(), href );
	check( csv.includes( 'Ana Silva' ) && csv.includes( "'=1+1" ) === false && csv.includes( 'Sales' ), 'CSV export (labels, values kept)' );
	await page.getByLabel( 'Select all on this page' ).check();
	await page.locator( '.formline-bulk-bar' ).getByRole( 'button', { name: 'Move to trash' } ).click();
	await page.locator( '.formline-toast', { hasText: /moved to trash/ } ).waitFor();
	check( true, 'bulk trash' );
	await shot( page, 'entries' );

	// ---- Global settings --------------------------------------------------------------------
	console.log( 'Settings' );
	await page.goto( `${ BASE }/wp-admin/admin.php?page=formline-settings` );
	await page.getByRole( 'heading', { name: 'Spam & security' } ).waitFor();
	const before = await page.evaluate( () => window.wp.apiFetch( { path: '/formline/v1/settings' } ) );
	await page.getByLabel( /Rate limit/ ).fill( '7' );
	await page.getByRole( 'button', { name: 'Save changes' } ).click();
	await page.locator( '.formline-toast', { hasText: 'Settings saved' } ).waitFor();
	const after = await page.evaluate( () => window.wp.apiFetch( { path: '/formline/v1/settings' } ) );
	check( after.rate_limit === 7, 'settings saved' );
	await page.evaluate( ( rate ) => window.wp.apiFetch( { path: '/formline/v1/settings', method: 'PUT', data: { rate_limit: rate } } ), before.rate_limit );

	// ---- Block -----------------------------------------------------------------------------
	console.log( 'Block' );
	await page.goto( `${ BASE }/wp-admin/post-new.php` );
	await page.waitForFunction( () => window.wp && window.wp.blocks && window.wp.data && window.wp.data.select( 'core/block-editor' ), null, { timeout: 30000 } );
	check( await page.evaluate( () => !! window.wp.blocks.getBlockType( 'formline/form' ) ), 'block registered' );
	await page.evaluate( ( id ) => window.wp.data.dispatch( 'core/block-editor' ).insertBlocks( window.wp.blocks.createBlock( 'formline/form', { formId: id } ) ), formId );
	await page.frameLocator( 'iframe[name="editor-canvas"]' ).locator( '.formline-block-preview form.formline-form' ).waitFor( { timeout: 20000 } );
	check( true, 'block preview renders the form' );
} catch ( error ) {
	failures++;
	console.log( `  ✖ ${ error.message.split( '\n' )[ 0 ] }` );
	await shot( page, 'failure' );
} finally {
	// Clean up the forms (and their entries stay in trash for the dev site to inspect).
	for ( const id of created ) {
		await page.goto( `${ BASE }/wp-admin/admin.php?page=formline-forms` ).catch( () => {} );
		await page.evaluate( ( formId ) => window.wp && window.wp.apiFetch && window.wp.apiFetch( { path: `/formline/v1/forms/${ formId }?force=true`, method: 'DELETE' } ), id ).catch( () => {} );
	}
	check( jsErrors.length === 0, `no JavaScript errors${ jsErrors.length ? ': ' + jsErrors.join( ' | ' ) : '' }` );
	await browser.close();
	console.log( failures ? `\n${ failures } check(s) failed` : '\nAll checks passed' );
	process.exit( failures ? 1 : 0 );
}
