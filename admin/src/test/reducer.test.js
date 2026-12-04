import { describe, expect, it } from 'vitest';
import { initialState, isDirty, reducer } from '../builder/reducer';

const TEXT = { type: 'text', title: 'Text', hasValue: true };
const EMAIL = { type: 'email', title: 'Email', hasValue: true };

function loaded() {
	return reducer( initialState, {
		type: 'LOAD',
		form: {
			id: 7,
			title: 'Contact',
			status: 'draft',
			schema: { fields: [] },
		},
	} );
}

function run( state, ...actions ) {
	return actions.reduce( reducer, state );
}

describe( 'builder reducer', () => {
	it( 'adds fields below the selection and selects them', () => {
		const state = run(
			loaded(),
			{ type: 'ADD_FIELD', meta: TEXT },
			{ type: 'ADD_FIELD', meta: EMAIL }
		);
		const [ first, second ] = state.form.schema.fields;
		expect( second.type ).toBe( 'email' );
		expect( state.selectedId ).toBe( second.id );

		const third = run(
			state,
			{ type: 'SELECT', id: first.id },
			{ type: 'ADD_FIELD', meta: TEXT }
		);
		expect( third.form.schema.fields.map( ( f ) => f.type ) ).toEqual( [
			'text',
			'text',
			'email',
		] );
	} );

	it( 'tracks unsaved changes', () => {
		const state = loaded();
		expect( isDirty( state ) ).toBe( false );
		const changed = reducer( state, { type: 'SET_TITLE', title: 'New' } );
		expect( isDirty( changed ) ).toBe( true );
		expect(
			isDirty(
				reducer( changed, { type: 'SET_TITLE', title: 'Contact' } )
			)
		).toBe( false );
	} );

	it( 'groups typing into one undo step', () => {
		let state = run( loaded(), { type: 'ADD_FIELD', meta: TEXT } );
		const id = state.selectedId;
		state = run(
			state,
			{ type: 'UPDATE_FIELD', id, patch: { label: 'N' } },
			{ type: 'UPDATE_FIELD', id, patch: { label: 'Na' } },
			{ type: 'UPDATE_FIELD', id, patch: { label: 'Name' } }
		);
		expect( state.form.schema.fields[ 0 ].label ).toBe( 'Name' );

		state = reducer( state, { type: 'UNDO' } );
		expect( state.form.schema.fields[ 0 ].label ).toBe( 'Text' );

		state = reducer( state, { type: 'UNDO' } );
		expect( state.form.schema.fields ).toHaveLength( 0 );

		state = reducer( state, { type: 'REDO' } );
		expect( state.form.schema.fields ).toHaveLength( 1 );
	} );

	it( 'moves, duplicates and removes', () => {
		let state = run(
			loaded(),
			{ type: 'ADD_FIELD', meta: TEXT },
			{ type: 'ADD_FIELD', meta: EMAIL }
		);
		state = reducer( state, { type: 'MOVE_FIELD', from: 1, to: 0 } );
		expect( state.form.schema.fields.map( ( f ) => f.type ) ).toEqual( [
			'email',
			'text',
		] );

		const emailId = state.form.schema.fields[ 0 ].id;
		state = reducer( state, { type: 'DUPLICATE_FIELD', id: emailId } );
		expect( state.form.schema.fields.map( ( f ) => f.name ) ).toEqual( [
			'email',
			'email_2',
			'text',
		] );

		state = reducer( state, { type: 'REMOVE_FIELD', id: emailId } );
		expect( state.form.schema.fields ).toHaveLength( 2 );
		expect( state.selectedId ).toBe( state.form.schema.fields[ 0 ].id );
	} );

	it( 'ignores out-of-range moves', () => {
		const state = run( loaded(), { type: 'ADD_FIELD', meta: TEXT } );
		expect( reducer( state, { type: 'MOVE_FIELD', from: 0, to: 5 } ) ).toBe(
			state
		);
	} );

	it( 'adopts the server copy after saving only if nothing changed meanwhile', () => {
		let state = run( loaded(), {
			type: 'SET_TITLE',
			title: 'Saved title',
		} );
		const sent = {
			title: state.form.title,
			status: state.form.status,
			schema: state.form.schema,
		};

		const serverForm = {
			id: 7,
			title: 'Saved title',
			status: 'draft',
			schema: state.form.schema,
		};
		const clean = reducer( state, {
			type: 'SAVED',
			form: serverForm,
			sent,
		} );
		expect( isDirty( clean ) ).toBe( false );

		state = reducer( state, {
			type: 'SET_TITLE',
			title: 'Typed during save',
		} );
		const stillDirty = reducer( state, {
			type: 'SAVED',
			form: serverForm,
			sent,
		} );
		expect( stillDirty.form.title ).toBe( 'Typed during save' );
		expect( isDirty( stillDirty ) ).toBe( true );
	} );
} );

describe( 'phase 3 actions', () => {
	it( 'merges nested settings and style, replaces style on preset switch', () => {
		let state = loaded();
		state = reducer( state, {
			type: 'UPDATE_SETTINGS',
			patch: { formPage: { noindex: false } },
		} );
		expect( state.form.schema.settings.formPage ).toEqual( {
			enabled: true,
			noindex: false,
		} );

		state = reducer( state, {
			type: 'UPDATE_STYLE',
			style: { colors: { primary: '#FF0000' } },
		} );
		state = reducer( state, {
			type: 'UPDATE_STYLE',
			style: { radius: 3 },
		} );
		expect( state.form.schema.style ).toEqual( {
			preset: 'soft-card',
			colors: { primary: '#FF0000' },
			radius: 3,
		} );

		state = reducer( state, {
			type: 'UPDATE_STYLE',
			style: { preset: 'minimal' },
			replace: true,
		} );
		expect( state.form.schema.style ).toEqual( { preset: 'minimal' } );
	} );

	it( 'edits the notification, creating the default one when missing', () => {
		let state = reducer( initialState, {
			type: 'LOAD',
			form: {
				id: 1,
				title: 'x',
				status: 'draft',
				schema: { fields: [], notifications: [] },
			},
		} );
		state = reducer( state, {
			type: 'UPDATE_NOTIFICATION',
			patch: { subject: 'Hi' },
		} );
		expect( state.form.schema.notifications[ 0 ] ).toMatchObject( {
			to: '{admin_email}',
			subject: 'Hi',
		} );
	} );
} );
