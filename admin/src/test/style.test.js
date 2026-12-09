import { describe, expect, it } from 'vitest';
import {
	contrast,
	cssVars,
	hasOverrides,
	resolveStyle,
	styleClasses,
} from '../style';

const PRESETS = [
	{
		id: 'soft-card',
		style: {
			radius: 10,
			fieldStyle: 'filled',
			container: { type: 'card', shadow: 'md', padding: 40 },
		},
	},
	{ id: 'minimal', style: { radius: 4, colors: { primary: '#1C1B19' } } },
];

describe( 'resolveStyle', () => {
	it( 'merges base, preset and overrides like the PHP side', () => {
		const s = resolveStyle(
			{ preset: 'minimal', colors: { fieldBg: '#EEEEEE' } },
			PRESETS
		);
		expect( s.radius ).toBe( 4 );
		expect( s.colors.primary ).toBe( '#1C1B19' );
		expect( s.colors.fieldBg ).toBe( '#EEEEEE' );
		expect( s.colors.border ).toBe( '#8C8F94' );
	} );

	it( 'falls back to the default preset', () => {
		expect( resolveStyle( { preset: 'gone' }, PRESETS ).preset ).toBe(
			'soft-card'
		);
	} );

	it( 'produces the same variables and classes as PHP', () => {
		const s = resolveStyle( { preset: 'soft-card', radius: 12 }, PRESETS );
		expect( cssVars( s )[ '--formline-radius' ] ).toBe( '12px' );
		expect( styleClasses( s ) ).toContain( 'formline-container-card' );
		expect( styleClasses( s ) ).toContain( 'formline-fields-filled' );
	} );

	it( 'mirrors the style pack variables and classes', () => {
		const s = resolveStyle(
			{
				preset: 'soft-card',
				colors: { background: '#000000', fieldText: '#111111' },
				font: {
					heading: 'Oswald',
					headingSize: 'xl',
					headingCase: 'upper',
				},
				labelPosition: 'hidden',
				align: 'center',
				button: { shape: 'pill', align: 'center' },
			},
			PRESETS
		);
		const vars = cssVars( s );
		expect( vars[ '--formline-surface' ] ).toBe( '#000000' );
		expect( vars[ '--formline-field-text' ] ).toBe( '#111111' );
		expect( vars[ '--formline-heading-font' ] ).toBe(
			'"Oswald", sans-serif'
		);
		expect( vars[ '--formline-heading-size' ] ).toBe( '3.25em' );
		const classes = styleClasses( s ).split( ' ' );
		[
			'formline-has-surface',
			'formline-labels-hidden',
			'formline-text-center',
			'formline-heading-upper',
			'formline-button-pill',
			'formline-button-align-center',
		].forEach( ( c ) => expect( classes ).toContain( c ) );
		expect( classes ).not.toContain( 'false' );
	} );
} );

describe( 'helpers', () => {
	it( 'picks readable text colours', () => {
		expect( contrast( '#2F5D50' ) ).toBe( '#FFFFFF' );
		expect( contrast( '#FFEE88' ) ).toBe( '#1C1B19' );
	} );

	it( 'detects overrides', () => {
		expect( hasOverrides( { preset: 'minimal' } ) ).toBe( false );
		expect( hasOverrides( { preset: 'minimal', radius: 3 } ) ).toBe( true );
	} );
} );
