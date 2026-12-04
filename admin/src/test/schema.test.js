import { describe, expect, it } from 'vitest';
import {
	createField,
	duplicateField,
	mapServerErrors,
	nameFromLabel,
	optionValue,
	patchField,
	uniqueName,
} from '../schema';

const seq = () => {
	let n = 0;
	return () => ++n / 1000;
};

const TEXT = { type: 'text', title: 'Text', hasValue: true };
const SELECT = { type: 'select', title: 'Dropdown', hasValue: true };
const DIVIDER = { type: 'divider', title: 'Divider', hasValue: false };

describe( 'nameFromLabel', () => {
	it( 'slugifies labels like the server does', () => {
		expect( nameFromLabel( 'Full name' ) ).toBe( 'full_name' );
		expect( nameFromLabel( 'E-mail Address!' ) ).toBe( 'e_mail_address' );
		expect( nameFromLabel( 'Seu orçamento' ) ).toBe( 'seu_orcamento' );
		expect( nameFromLabel( '2nd choice' ) ).toBe( 'field_2nd_choice' );
		expect( nameFromLabel( '' ) ).toBe( 'field' );
	} );
} );

describe( 'uniqueName', () => {
	it( 'appends a counter', () => {
		expect( uniqueName( 'email', new Set() ) ).toBe( 'email' );
		expect( uniqueName( 'email', new Set( [ 'email', 'email_2' ] ) ) ).toBe(
			'email_3'
		);
	} );
} );

describe( 'createField', () => {
	it( 'builds value fields with unique ids and names', () => {
		const random = seq();
		const first = createField( TEXT, [], random );
		const second = createField( TEXT, [ first ], random );

		expect( first.id ).toMatch( /^f_[a-z0-9]{6}$/ );
		expect( second.id ).not.toBe( first.id );
		expect( first.name ).toBe( 'text' );
		expect( second.name ).toBe( 'text_2' );
		expect( first.required ).toBe( false );
	} );

	it( 'gives choice fields two options and layout fields no name', () => {
		expect( createField( SELECT, [] ).options ).toHaveLength( 2 );
		expect( createField( DIVIDER, [] ).name ).toBeUndefined();
	} );
} );

describe( 'duplicateField', () => {
	it( 'copies with a new id and a unique name', () => {
		const field = createField( TEXT, [] );
		const copy = duplicateField( field, [ field ] );
		expect( copy.id ).not.toBe( field.id );
		expect( copy.name ).toBe( 'text_2' );
		expect( copy.label ).toBe( field.label );
	} );
} );

describe( 'patchField', () => {
	it( 'keeps a new field name in step with its label', () => {
		const field = createField( TEXT, [] );
		const next = patchField(
			field,
			{ label: 'Company name' },
			[ field ],
			true
		);
		expect( next.name ).toBe( 'company_name' );
	} );

	it( 'never renames saved fields (smart tags depend on the name)', () => {
		const field = createField( TEXT, [] );
		expect(
			patchField( field, { label: 'Company' }, [ field ], false ).name
		).toBe( 'text' );
	} );

	it( 'stops following the label once the name was customised', () => {
		const field = { ...createField( TEXT, [] ), name: 'custom_key' };
		expect(
			patchField( field, { label: 'Other' }, [ field ], true ).name
		).toBe( 'custom_key' );
	} );

	it( 'renames automatic option values with their label', () => {
		const field = createField( SELECT, [] );
		const options = [
			{ ...field.options[ 0 ], label: 'Sales' },
			field.options[ 1 ],
		];
		expect(
			patchField( field, { options }, [ field ], false ).options[ 0 ]
				.value
		).toBe( 'sales' );
	} );

	it( 'keeps option values when options are only reordered', () => {
		const field = createField( SELECT, [] );
		const options = [ field.options[ 1 ], field.options[ 0 ] ];
		const next = patchField( field, { options }, [ field ], false );
		expect( next.options.map( ( o ) => o.value ) ).toEqual( [
			'option_2',
			'option_1',
		] );
	} );
} );

describe( 'optionValue', () => {
	it( 'is unique within the list', () => {
		expect( optionValue( 'Yes', [ { value: 'yes' } ] ) ).toBe( 'yes_2' );
	} );
} );

describe( 'mapServerErrors', () => {
	it( 'attaches field errors to ids and keeps the rest general', () => {
		const fields = [ { id: 'f_a' }, { id: 'f_b' } ];
		const { byField, general } = mapServerErrors(
			[
				{ path: 'fields.1.name', message: 'Duplicate field name "x".' },
				{ path: 'confirmation.redirectUrl', message: 'Bad URL.' },
			],
			fields
		);
		expect( byField ).toEqual( { f_b: [ 'Duplicate field name "x".' ] } );
		expect( general ).toEqual( [ 'confirmation.redirectUrl: Bad URL.' ] );
	} );
} );
