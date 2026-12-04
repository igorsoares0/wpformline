/**
 * Small DOM/format helpers.
 */

/**
 * Strips scripts, event handlers and javascript: URLs from HTML before previewing it.
 * The server runs wp_kses_post on save; this only protects the live preview of unsaved edits.
 *
 * @param {string} html HTML.
 * @return {string} Safer HTML.
 */
export function safePreviewHtml( html ) {
	const doc = new window.DOMParser().parseFromString(
		`<div>${ html || '' }</div>`,
		'text/html'
	);
	doc.querySelectorAll(
		'script, style, iframe, object, embed, link, meta, form'
	).forEach( ( el ) => el.remove() );
	doc.querySelectorAll( '*' ).forEach( ( el ) => {
		Array.from( el.attributes ).forEach( ( attr ) => {
			const name = attr.name.toLowerCase();
			if (
				name.startsWith( 'on' ) ||
				/^\s*(javascript|data):/i.test( attr.value )
			) {
				el.removeAttribute( attr.name );
			}
		} );
	} );
	return doc.body.firstChild.innerHTML;
}

/**
 * "3 min ago", "Yesterday", "Mar 4".
 *
 * @param {string} iso ISO date.
 * @param {Date}   now Reference time.
 * @return {string} Relative date.
 */
export function relativeDate( iso, now = new Date() ) {
	const date = new Date( iso );
	if ( Number.isNaN( date.getTime() ) ) {
		return '';
	}
	const seconds = Math.round( ( now - date ) / 1000 );
	if ( seconds < 60 ) {
		return 'Just now';
	}
	if ( seconds < 3600 ) {
		return `${ Math.floor( seconds / 60 ) } min ago`;
	}
	if ( seconds < 86400 ) {
		return `${ Math.floor( seconds / 3600 ) } h ago`;
	}
	if ( seconds < 172800 ) {
		return 'Yesterday';
	}
	return date.toLocaleDateString( undefined, {
		month: 'short',
		day: 'numeric',
	} );
}

/**
 * Copies text to the clipboard.
 *
 * @param {string} text Text.
 * @return {Promise<boolean>} Whether it worked.
 */
export async function copyText( text ) {
	try {
		await window.navigator.clipboard.writeText( text );
		return true;
	} catch {
		return false;
	}
}

/**
 * Downloads a JSON file.
 *
 * @param {string} filename File name.
 * @param {Object} data     Data.
 */
export function downloadJson( filename, data ) {
	const blob = new window.Blob( [ JSON.stringify( data, null, '\t' ) ], {
		type: 'application/json',
	} );
	const url = window.URL.createObjectURL( blob );
	const link = document.createElement( 'a' );
	link.href = url;
	link.download = filename;
	document.body.appendChild( link );
	link.click();
	link.remove();
	window.URL.revokeObjectURL( url );
}

/**
 * Whether a keyboard event comes from a text-editing element.
 *
 * @param {Event} event Event.
 * @return {boolean} True when typing.
 */
export function isTyping( event ) {
	const el = event.target;
	if ( ! el || ! el.tagName ) {
		return false;
	}
	const tag = el.tagName.toLowerCase();
	return (
		tag === 'input' ||
		tag === 'textarea' ||
		tag === 'select' ||
		el.isContentEditable
	);
}
