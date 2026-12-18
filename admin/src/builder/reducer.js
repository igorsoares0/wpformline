/**
 * Builder state: the draft form, the last saved copy, selection and undo history.
 */
import { deepMerge } from '../style';
import {
	arrayMove,
	createField,
	defaultNotification,
	duplicateField,
	emptySchema,
	patchField,
} from '../schema';

export const HISTORY_LIMIT = 100;

export const initialState = {
	form: null, // { id, title, status, schema }
	saved: null, // Same shape: last version the server accepted.
	selectedId: null,
	past: [],
	future: [],
	coalesceKey: null,
};

/**
 * The part of the state that undo/redo restores and that "dirty" compares.
 *
 * @param {Object} form Form.
 * @return {Object} Snapshot.
 */
function snapshot( form ) {
	return { title: form.title, status: form.status, schema: form.schema };
}

/**
 * Whether the draft differs from the saved form.
 *
 * @param {Object} state State.
 * @return {boolean} True with unsaved changes.
 */
export function isDirty( state ) {
	if ( ! state.form || ! state.saved ) {
		return false;
	}
	return (
		JSON.stringify( snapshot( state.form ) ) !==
		JSON.stringify( snapshot( state.saved ) )
	);
}

/**
 * Applies a change to the draft and records history.
 * Consecutive changes with the same `coalesceKey` (typing in one input) share one undo step.
 *
 * @param {Object}      state       State.
 * @param {Function}    change      ( form ) => new form.
 * @param {string|null} coalesceKey Key for merging with the previous change.
 * @param {Object}      extra       Extra state to merge (e.g. selection).
 * @return {Object} New state.
 */
function commit( state, change, coalesceKey = null, extra = {} ) {
	const form = change( state.form );
	if ( form === state.form ) {
		return { ...state, ...extra };
	}
	const merge = coalesceKey !== null && coalesceKey === state.coalesceKey;
	return {
		...state,
		...extra,
		form,
		past: merge
			? state.past
			: [ ...state.past, snapshot( state.form ) ].slice( -HISTORY_LIMIT ),
		future: [],
		coalesceKey,
	};
}

/**
 * Replaces the fields of a form.
 *
 * @param {Object}   form   Form.
 * @param {Function} update ( fields ) => new fields.
 * @return {Object} Form.
 */
function withFields( form, update ) {
	return {
		...form,
		schema: { ...form.schema, fields: update( form.schema.fields ) },
	};
}

/**
 * Normalizes a form from the REST API.
 *
 * @param {Object} form API form.
 * @return {Object} Form.
 */
function normalize( form ) {
	const base = emptySchema();
	const schema = form.schema || {};
	return {
		id: form.id,
		title: form.title || '',
		status: form.status || 'draft',
		schema: {
			...base,
			...schema,
			settings: deepMerge( base.settings, schema.settings || {} ),
			confirmation: {
				...base.confirmation,
				...( schema.confirmation || {} ),
			},
			style: schema.style || base.style,
			notifications: Array.isArray( schema.notifications )
				? schema.notifications
				: [],
			fields: Array.isArray( schema.fields ) ? schema.fields : [],
		},
	};
}

/**
 * Reducer.
 *
 * @param {Object} state  State.
 * @param {Object} action Action.
 * @return {Object} New state.
 */
export function reducer( state, action ) {
	switch ( action.type ) {
		case 'LOAD': {
			const form = normalize( action.form );
			return { ...initialState, form, saved: form };
		}

		case 'SAVED': {
			// The server may normalize the schema (generated ids, defaults). Adopt its copy only
			// if nothing changed while the request was in flight; otherwise keep the user's edits.
			const server = normalize( action.form );
			const untouched =
				JSON.stringify( snapshot( state.form ) ) ===
				JSON.stringify( action.sent );
			if ( ! untouched ) {
				return { ...state, saved: server };
			}
			const stillThere = server.schema.fields.some(
				( f ) => f.id === state.selectedId
			);
			return {
				...state,
				form: server,
				saved: server,
				selectedId: stillThere ? state.selectedId : null,
				coalesceKey: null,
			};
		}

		case 'SET_TITLE':
			return commit(
				state,
				( form ) => ( { ...form, title: action.title } ),
				'title'
			);

		case 'SET_STATUS':
			return commit( state, ( form ) => ( {
				...form,
				status: action.status,
			} ) );

		case 'UPDATE_SETTINGS':
			return commit(
				state,
				( form ) => ( {
					...form,
					// Nested objects (formPage) merge instead of being replaced.
					schema: {
						...form.schema,
						settings: deepMerge(
							form.schema.settings,
							action.patch
						),
					},
				} ),
				'settings:' + Object.keys( action.patch ).join( ',' )
			);

		case 'UPDATE_CONFIRMATION':
			return commit(
				state,
				( form ) => ( {
					...form,
					schema: {
						...form.schema,
						confirmation: {
							...form.schema.confirmation,
							...action.patch,
						},
					},
				} ),
				'confirmation:' + Object.keys( action.patch ).join( ',' )
			);

		case 'UPDATE_STYLE':
			return commit(
				state,
				( form ) => ( {
					...form,
					schema: {
						...form.schema,
						style: action.replace
							? action.style
							: deepMerge(
									form.schema.style || {},
									action.style
								),
					},
				} ),
				action.replace
					? null
					: 'style:' + JSON.stringify( Object.keys( action.style ) )
			);

		// Top-level schema keys owned by extensions (e.g. integrations).
		case 'UPDATE_SCHEMA':
			return commit(
				state,
				( form ) => ( {
					...form,
					schema: { ...form.schema, ...action.patch },
				} ),
				'schema:' + Object.keys( action.patch ).join( ',' )
			);

		case 'SET_NOTIFICATIONS':
			return commit( state, ( form ) => ( {
				...form,
				schema: { ...form.schema, notifications: action.notifications },
			} ) );

		case 'UPDATE_NOTIFICATION':
			return commit(
				state,
				( form ) => {
					const list =
						form.schema.notifications &&
						form.schema.notifications.length
							? form.schema.notifications
							: [ defaultNotification() ];
					const target = action.index || 0;
					// A notification that doesn't exist yet starts from `action.fallback`.
					const base = [ ...list ];
					while ( base.length <= target ) {
						base.push( {
							...( action.fallback || defaultNotification() ),
							id: `n${ base.length + 1 }`,
						} );
					}
					return {
						...form,
						schema: {
							...form.schema,
							notifications: base.map( ( item, index ) =>
								index === target
									? { ...item, ...action.patch }
									: item
							),
						},
					};
				},
				'notification:' + Object.keys( action.patch ).join( ',' )
			);

		case 'ADD_FIELD': {
			const fields = state.form.schema.fields;
			let field = createField( action.meta, fields, action.random );
			if ( action.patch ) {
				// Quick-add shortcuts ("+ Email") pass a label; the name follows it.
				field = patchField( field, action.patch, fields, true );
			}
			let index = action.index;
			if ( index === undefined || index === null ) {
				const selected = fields.findIndex(
					( f ) => f.id === state.selectedId
				);
				index = selected >= 0 ? selected + 1 : fields.length;
			}
			return commit(
				state,
				( form ) =>
					withFields( form, ( list ) => [
						...list.slice( 0, index ),
						field,
						...list.slice( index ),
					] ),
				null,
				{ selectedId: field.id }
			);
		}

		case 'UPDATE_FIELD': {
			const savedIds = new Set(
				state.saved.schema.fields.map( ( f ) => f.id )
			);
			return commit(
				state,
				( form ) =>
					withFields( form, ( list ) =>
						list.map( ( field ) =>
							field.id === action.id
								? patchField(
										field,
										action.patch,
										list,
										! savedIds.has( field.id )
									)
								: field
						)
					),
				// Typing into one input of one field is a single undo step.
				`field:${ action.id }:${ Object.keys( action.patch ).sort().join( ',' ) }`
			);
		}

		case 'REMOVE_FIELD': {
			const fields = state.form.schema.fields;
			const index = fields.findIndex( ( f ) => f.id === action.id );
			if ( index < 0 ) {
				return state;
			}
			const neighbour =
				fields[ index + 1 ] || fields[ index - 1 ] || null;
			return commit(
				state,
				( form ) =>
					withFields( form, ( list ) =>
						list.filter( ( f ) => f.id !== action.id )
					),
				null,
				{
					selectedId:
						state.selectedId === action.id
							? neighbour && neighbour.id
							: state.selectedId,
				}
			);
		}

		case 'DUPLICATE_FIELD': {
			const fields = state.form.schema.fields;
			const index = fields.findIndex( ( f ) => f.id === action.id );
			if ( index < 0 ) {
				return state;
			}
			const copy = duplicateField(
				fields[ index ],
				fields,
				action.random
			);
			return commit(
				state,
				( form ) =>
					withFields( form, ( list ) => [
						...list.slice( 0, index + 1 ),
						copy,
						...list.slice( index + 1 ),
					] ),
				null,
				{ selectedId: copy.id }
			);
		}

		case 'MOVE_FIELD': {
			const { from, to } = action;
			const count = state.form.schema.fields.length;
			if (
				from === to ||
				from < 0 ||
				to < 0 ||
				from >= count ||
				to >= count
			) {
				return state;
			}
			return commit(
				state,
				( form ) =>
					withFields( form, ( list ) => arrayMove( list, from, to ) ),
				null,
				{ selectedId: state.form.schema.fields[ from ].id }
			);
		}

		case 'SELECT':
			return { ...state, selectedId: action.id, coalesceKey: null };

		case 'UNDO': {
			if ( ! state.past.length ) {
				return state;
			}
			const previous = state.past[ state.past.length - 1 ];
			return {
				...state,
				form: { ...state.form, ...previous },
				past: state.past.slice( 0, -1 ),
				future: [ snapshot( state.form ), ...state.future ],
				coalesceKey: null,
				selectedId: keepSelection( previous, state.selectedId ),
			};
		}

		case 'REDO': {
			if ( ! state.future.length ) {
				return state;
			}
			const next = state.future[ 0 ];
			return {
				...state,
				form: { ...state.form, ...next },
				past: [ ...state.past, snapshot( state.form ) ],
				future: state.future.slice( 1 ),
				coalesceKey: null,
				selectedId: keepSelection( next, state.selectedId ),
			};
		}

		default:
			return state;
	}
}

/**
 * Keeps the selection if the field still exists in the restored snapshot.
 *
 * @param {Object}      snap       Snapshot.
 * @param {string|null} selectedId Current selection.
 * @return {string|null} Selection.
 */
function keepSelection( snap, selectedId ) {
	return snap.schema.fields.some( ( f ) => f.id === selectedId )
		? selectedId
		: null;
}
