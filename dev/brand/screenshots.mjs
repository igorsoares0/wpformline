/**
 * Takes the wordpress.org screenshots (.wordpress-org/screenshot-N.png) on the wp-env development site,
 * in the free plan, with demo data that is created first and removed at the end.
 *
 *   npm run env:start && npm run build && node dev/brand/screenshots.mjs
 *
 * Captions live in readme.txt (== Screenshots ==), in the same order.
 */
import { createRequire } from 'module';
import { execSync } from 'child_process';
import { dirname, resolve } from 'path';
import { fileURLToPath } from 'url';

const require = createRequire( import.meta.url );
const { chromium } = require( '@playwright/test' );

const root = resolve( dirname( fileURLToPath( import.meta.url ) ), '../..' );
const BASE = process.env.WP_BASE_URL || 'http://localhost:8888';
const shotPath = ( n ) => resolve( root, '.wordpress-org', `screenshot-${ n }.png` );
const wp = ( command ) =>
	execSync( `npx wp-env run cli --env-cwd=wp-content/plugins/formline wp ${ command }`, {
		cwd: root,
		stdio: [ 'ignore', 'pipe', 'ignore' ],
	} ).toString();

const raw = JSON.parse( wp( 'eval-file dev/brand/seed.php' ).match( /\{"form".*\}/ )[ 0 ] );
const seeded = { form: Number( raw.form ), page: Number( raw.page ) }; // Numbers only: they go into shell commands.
const devPro = wp( 'config get FORMLINE_DEV_PRO' ).trim().split( '\n' ).pop();
wp( 'config set FORMLINE_DEV_PRO false --raw' ); // Screenshots show the free plugin.

const browser = await chromium.launch();
const viewport = { width: 1440, height: 900 };

// Only Formline in the frame: other plugins' menus, notices and banners on the dev site are
// hidden with CSS for the capture (nothing is deactivated).
const CLEAN = `
	#toplevel_page_wpforms-overview, #toplevel_page_freemius, #toplevel_page_unlimitedelements,
	#wp-admin-bar-wpforms-menu, #wp-admin-bar-updates, #wp-admin-bar-comments { display: none !important; }
	#wpbody-content .notice, #wpbody-content .fs-notice, #wpbody-content div.updated,
	#wpbody-content div.error, #wpbody-content .update-nag { display: none !important; }
`;
async function clean( page ) {
	await page.addStyleTag( { content: CLEAN } );
	// Block editor notices (other plugins' banners) live in the notices store.
	await page.evaluate( () => {
		const data = window.wp && window.wp.data;
		if ( data && data.select( 'core/notices' ) ) {
			data.select( 'core/notices' )
				.getNotices()
				.forEach( ( n ) => data.dispatch( 'core/notices' ).removeNotice( n.id ) );
		}
	} );
	await page.waitForTimeout( 200 );
}

async function login( page ) {
	await page.goto( `${ BASE }/wp-login.php` );
	await page.waitForLoadState( 'load' );
	await page.waitForTimeout( 300 );
	await page.locator( '#user_login' ).fill( 'admin' );
	await page.locator( '#user_pass' ).fill( 'password' );
	await page.click( '#wp-submit' );
	await page.waitForURL( /wp-admin/, { timeout: 60000 } );
}

try {
	const admin = await browser.newPage( { viewport } );
	await login( admin );
	const builder = `${ BASE }/wp-admin/admin.php?page=formline-forms&form=${ seeded.form }`;

	// 1. Builder with a field selected.
	await admin.goto( builder );
	await admin.locator( '.formline-sheet .formline-field', { hasText: 'Email' } ).first().click();
	await admin.waitForTimeout( 500 );
	await clean( admin );
	await admin.screenshot( { path: shotPath( 1 ) } );

	// 2. The form on a page, as visitors see it.
	const visitor = await browser.newPage( { viewport } );
	await visitor.goto( `${ BASE }/?page_id=${ seeded.page }` );
	await visitor.waitForLoadState( 'networkidle' );
	await visitor.locator( '.formline-form-wrap' ).scrollIntoViewIfNeeded();
	await visitor.locator( 'input[name="formline[f_name01]"]' ).fill( 'Ana Souza' );
	await visitor.locator( 'input[name="formline[f_mail01]"]' ).click();
	await visitor.evaluate( () => window.scrollBy( 0, -120 ) );
	await visitor.waitForTimeout( 300 );
	await visitor.screenshot( { path: shotPath( 2 ) } );
	await visitor.close();

	// 3. Template library.
	await admin.goto( `${ BASE }/wp-admin/admin.php?page=formline-forms` );
	await admin.getByRole( 'button', { name: 'New form' } ).first().click();
	await admin.waitForTimeout( 1500 );
	await clean( admin );
	await admin.screenshot( { path: shotPath( 3 ) } );

	// 4. Style presets.
	await admin.goto( builder );
	await admin.getByRole( 'radio', { name: 'Style' } ).click();
	await admin.waitForTimeout( 600 );
	await clean( admin );
	await admin.screenshot( { path: shotPath( 4 ) } );

	// 5. Entries with one open.
	await admin.goto( `${ BASE }/wp-admin/admin.php?page=formline-entries&form=${ seeded.form }` );
	await admin.locator( '.formline-entries-table tbody tr' ).first().click();
	await admin.waitForTimeout( 800 );
	await clean( admin );
	await admin.screenshot( { path: shotPath( 5 ) } );

	// 6. Email notifications.
	await admin.goto( builder );
	await admin.getByRole( 'radio', { name: 'Settings' } ).click();
	await admin.getByRole( 'button', { name: 'Notifications' } ).click();
	await admin.waitForTimeout( 600 );
	await clean( admin );
	await admin.screenshot( { path: shotPath( 6 ) } );

	// 7. The block in the editor.
	await admin.goto( `${ BASE }/wp-admin/post.php?post=${ seeded.page }&action=edit` );
	await admin.waitForFunction( () => window.wp && window.wp.data && window.wp.data.select( 'core/block-editor' ) );
	await admin.evaluate( () => {
		window.wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false );
		const blocks = window.wp.data.select( 'core/block-editor' ).getBlocks();
		const form = blocks.find( ( b ) => b.name === 'formline/form' );
		if ( form ) {
			window.wp.data.dispatch( 'core/block-editor' ).selectBlock( form.clientId );
		}
		const editPost = window.wp.data.dispatch( 'core/edit-post' );
		if ( editPost && editPost.openGeneralSidebar ) {
			editPost.openGeneralSidebar( 'edit-post/block' );
		}
	} );
	await admin.waitForTimeout( 2500 );
	await clean( admin );
	await admin.screenshot( { path: shotPath( 7 ) } );
} finally {
	await browser.close();
	wp( `config set FORMLINE_DEV_PRO ${ devPro === '1' || devPro === 'true' ? 'true' : 'false' } --raw` );
	wp( `eval-file dev/brand/seed.php cleanup ${ seeded.form } ${ seeded.page }` );
}
console.log( 'Screenshots saved in .wordpress-org/.' );
