/**
 * Renders the brand assets from their sources:
 * - .wordpress-org/icon.svg  → icon-128x128.png, icon-256x256.png (wordpress.org),
 *                              freemius/assets/img/formline.png (Freemius screens)
 * - dev/brand/banner.html    → banner-1544x500.png, banner-772x250.png (wordpress.org)
 *
 *   node dev/brand/render.mjs
 */
import { createRequire } from 'module';
import { copyFileSync } from 'fs';
import { dirname, resolve } from 'path';
import { fileURLToPath, pathToFileURL } from 'url';

const require = createRequire( import.meta.url );
const { chromium } = require( '@playwright/test' );

const root = resolve( dirname( fileURLToPath( import.meta.url ) ), '../..' );
const out = ( name ) => resolve( root, '.wordpress-org', name );
const browser = await chromium.launch();

// Icons: transparent outside the rounded square.
for ( const size of [ 128, 256 ] ) {
	// The SVG has a viewBox and no size, so it fills the viewport.
	const page = await browser.newPage( { viewport: { width: size, height: size } } );
	await page.goto( pathToFileURL( out( 'icon.svg' ) ).href );
	await page.screenshot( { path: out( `icon-${ size }x${ size }.png` ), omitBackground: true } );
	await page.close();
}
copyFileSync( out( 'icon-256x256.png' ), resolve( root, 'vendor/freemius/assets/img/formline.png' ) );

// Banners: the same layout at full and half resolution.
for ( const [ scale, name ] of [ [ 1, 'banner-1544x500.png' ], [ 0.5, 'banner-772x250.png' ] ] ) {
	const context = await browser.newContext( { viewport: { width: 1544, height: 500 }, deviceScaleFactor: scale } );
	const page = await context.newPage();
	await page.goto( pathToFileURL( resolve( root, 'dev/brand/banner.html' ) ).href );
	await page.evaluate( () => document.fonts.ready );
	await page.screenshot( { path: out( name ) } );
	await context.close();
}

await browser.close();
console.log( 'Brand assets rendered.' );
