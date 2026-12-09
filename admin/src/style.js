import { applyFilters } from './extensions';

/**
 * Client mirror of Formline\Style\Style: resolves a form's `style` against its preset and produces
 * the same CSS variables and classes the PHP renderer prints, so the preview matches the site.
 */

export const DEFAULT_PRESET = 'soft-card';

export const BASE_STYLE = {
	preset: DEFAULT_PRESET,
	colors: {
		primary: '#2271B1',
		text: '',
		fieldBg: '#FFFFFF',
		border: '#8C8F94',
		background: '',
		heading: '',
		fieldText: '',
	},
	font: {
		family: 'inherit',
		labelWeight: 600,
		heading: 'inherit',
		headingSize: 'md',
		headingWeight: 600,
		headingCase: 'none',
		controlsCase: 'none',
	},
	radius: 6,
	spacing: 'comfortable',
	fieldStyle: 'outline',
	labelPosition: 'top',
	align: 'left',
	button: { width: 'auto', style: 'solid', align: 'left', shape: 'default' },
	container: { type: 'none', shadow: 'none', padding: 0 },
};

export const HEADING_SIZES = {
	sm: '1.25em',
	md: '1.6em',
	lg: '2.25em',
	xl: '3.25em',
};
const GAPS = { compact: '0.75rem', comfortable: '1.25rem', airy: '1.75rem' };
const SHADOWS = {
	none: 'none',
	sm: '0 1px 3px rgba(0,0,0,.08)',
	md: '0 1px 2px rgba(0,0,0,.05), 0 12px 32px -12px rgba(0,0,0,.18)',
	lg: '0 2px 4px rgba(0,0,0,.06), 0 24px 60px -16px rgba(0,0,0,.28)',
};

const isObject = ( value ) =>
	value && typeof value === 'object' && ! Array.isArray( value );

/**
 * Recursive merge like PHP's array_replace_recursive.
 *
 * @param {...Object} sources Objects, later ones win.
 * @return {Object} Merged copy.
 */
export function deepMerge( ...sources ) {
	const out = {};
	sources.forEach( ( source ) => {
		Object.entries( source || {} ).forEach( ( [ key, value ] ) => {
			out[ key ] =
				isObject( value ) && isObject( out[ key ] )
					? deepMerge( out[ key ], value )
					: value;
		} );
	} );
	return out;
}

/**
 * Effective style: base ← preset ← overrides.
 *
 * @param {Object} style   The form's style object.
 * @param {Array}  presets Presets from the server (`{ id, title, style }`).
 * @return {Object} Resolved style.
 */
export function resolveStyle( style = {}, presets = [] ) {
	const preset =
		presets.find( ( p ) => p.id === style.preset ) ||
		presets.find( ( p ) => p.id === DEFAULT_PRESET );
	const resolved = deepMerge( BASE_STYLE, preset ? preset.style : {}, style );
	resolved.preset = preset ? preset.id : DEFAULT_PRESET;
	return resolved;
}

/**
 * Black or white text on a background (same formula as PHP).
 *
 * @param {string} color Hex color.
 * @return {string} Contrast color.
 */
export function contrast( color ) {
	const match = /^#([0-9a-f]{3}|[0-9a-f]{6})$/i.exec( color || '' );
	if ( ! match ) {
		return '#FFFFFF';
	}
	const hex =
		match[ 1 ].length === 3
			? match[ 1 ].replace( /(.)/g, '$1$1' )
			: match[ 1 ];
	const [ r, g, b ] = [ 0, 2, 4 ].map( ( i ) =>
		parseInt( hex.slice( i, i + 2 ), 16 )
	);
	return ( 0.2126 * r + 0.7152 * g + 0.0722 * b ) / 255 > 0.6
		? '#1C1B19'
		: '#FFFFFF';
}

/**
 * Font stack for a family (mirrors Style::font_stack and its `formline_font_stack` filter).
 *
 * @param {string} family Family name.
 * @return {string} font-family value.
 */
export function fontStack( family ) {
	return applyFilters(
		'formline.fontStack',
		`"${ family }", sans-serif`,
		family
	);
}

/**
 * CSS custom properties as a React style object.
 *
 * @param {Object} s Resolved style.
 * @return {Object} Style object.
 */
export function cssVars( s ) {
	const vars = {
		'--formline-primary': s.colors.primary,
		'--formline-primary-contrast': contrast( s.colors.primary ),
		'--formline-field-bg': s.colors.fieldBg,
		'--formline-border': s.colors.border,
		'--formline-radius': `${ s.radius }px`,
		'--formline-gap': GAPS[ s.spacing ] || GAPS.comfortable,
		'--formline-label-weight': String( s.font.labelWeight ),
		'--formline-shadow': SHADOWS[ s.container.shadow ] || 'none',
		'--formline-container-padding': `${ s.container.padding }px`,
	};
	if ( s.colors.text ) {
		vars[ '--formline-text' ] = s.colors.text;
	}
	if ( s.colors.background ) {
		vars[ '--formline-surface' ] = s.colors.background;
	}
	if ( s.colors.heading ) {
		vars[ '--formline-heading-color' ] = s.colors.heading;
	}
	if ( s.colors.fieldText ) {
		vars[ '--formline-field-text' ] = s.colors.fieldText;
	}
	if ( s.font.family && s.font.family !== 'inherit' ) {
		vars[ '--formline-font' ] = fontStack( s.font.family );
	}
	if ( s.font.heading && s.font.heading !== 'inherit' ) {
		vars[ '--formline-heading-font' ] = fontStack( s.font.heading );
	}
	vars[ '--formline-heading-size' ] =
		HEADING_SIZES[ s.font.headingSize ] || HEADING_SIZES.md;
	vars[ '--formline-heading-weight' ] = String( s.font.headingWeight || 600 );
	return vars;
}

/**
 * Modifier classes.
 *
 * @param {Object} s Resolved style.
 * @return {string} Class names.
 */
export function styleClasses( s ) {
	return [
		`formline-preset-${ s.preset }`,
		`formline-fields-${ s.fieldStyle }`,
		`formline-container-${ s.container.type }`,
		`formline-button-${ s.button.width }`,
		`formline-button-${ s.button.style }`,
		s.labelPosition === 'hidden' && 'formline-labels-hidden',
		s.align === 'center' && 'formline-text-center',
		s.colors.background && 'formline-has-surface',
		s.font.headingCase === 'upper' && 'formline-heading-upper',
		s.font.heading &&
			s.font.heading !== 'inherit' &&
			'formline-heading-font',
		( s.font.headingSize !== 'md' ||
			Number( s.font.headingWeight ) !== 600 ) &&
			'formline-heading-sized',
		s.colors.heading && 'formline-heading-colored',
		s.font.controlsCase === 'upper' && 'formline-controls-upper',
		s.button.shape === 'pill' && 'formline-button-pill',
		s.button.align === 'center' && 'formline-button-align-center',
		s.button.align === 'right' && 'formline-button-align-right',
	]
		.filter( Boolean )
		.join( ' ' );
}

/**
 * Whether the form's style overrides anything beyond choosing a preset.
 *
 * @param {Object} style Style object.
 * @return {boolean} True when there are custom tweaks.
 */
export function hasOverrides( style = {} ) {
	return Object.keys( style ).some( ( key ) => key !== 'preset' );
}
