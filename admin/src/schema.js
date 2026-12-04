/**
 * Pure helpers for editing a form schema in the builder.
 * The server (Formline\Schema\Sanitizer) stays the authority; these only keep the
 * client-side draft well-formed and pleasant to edit.
 */

export const WIDTHS = [ '1/1', '1/2', '1/3', '2/3' ];

export const WIDTH_LABELS = {
	'1/1': 'Full',
	'1/2': '½',
	'1/3': '⅓',
	'2/3': '⅔',
};

export const CHOICE_TYPES = [ 'select', 'radio', 'checkbox' ];

/**
 * Whether a field type has a list of options.
 *
 * @param {string} type Field type.
 * @return {boolean} True for select/radio/checkbox.
 */
export function isChoice( type ) {
	return CHOICE_TYPES.includes( type );
}

/**
 * A new, empty schema (matches the server defaults).
 *
 * @return {Object} Schema.
 */
export function emptySchema() {
	return {
		version: 1,
		settings: {
			submitLabel: 'Send',
			layout: 'stacked',
			cssClass: '',
			formPage: { enabled: true, noindex: true },
			challenge: 'none',
			rateLimit: null,
			spamAction: null,
			retentionDays: null,
		},
		fields: [],
		notifications: [ defaultNotification() ],
		style: { preset: 'soft-card' },
		confirmation: {
			type: 'message',
			message: 'Thanks! Your submission has been received.',
			redirectUrl: '',
		},
	};
}

/**
 * The free plugin's single notification, with sensible defaults.
 *
 * @return {Object} Notification.
 */
export function defaultNotification() {
	return {
		id: 'n1',
		enabled: true,
		to: '{admin_email}',
		replyTo: '',
		subject: '',
		body: '{all_fields}',
	};
}

/**
 * Generates an immutable field id (`f_` + 6 chars) not present in `fields`.
 *
 * @param {Array}    fields Existing fields.
 * @param {Function} random Random source (injectable for tests).
 * @return {string} Field id.
 */
export function newFieldId( fields, random = Math.random ) {
	const taken = new Set( fields.map( ( field ) => field.id ) );
	let id;
	do {
		id = 'f_' + random().toString( 36 ).slice( 2, 8 ).padEnd( 6, '0' );
	} while ( taken.has( id ) );
	return id;
}

/**
 * Turns a label into a field name: "Full name" → `full_name`. Mirrors the PHP rule.
 *
 * @param {string} label Label.
 * @return {string} Field name.
 */
export function nameFromLabel( label ) {
	let name = String( label || '' )
		.normalize( 'NFD' )
		.replace( /[̀-ͯ]/g, '' )
		.toLowerCase()
		.replace( /[^a-z0-9]+/g, '_' )
		.replace( /^_+|_+$/g, '' )
		.slice( 0, 48 )
		.replace( /_+$/, '' );
	if ( ! /^[a-z]/.test( name ) ) {
		name = ( 'field_' + name ).replace( /_+$/, '' );
	}
	return name;
}

/**
 * Appends `_2`, `_3`… until `base` is not in `taken`.
 *
 * @param {string}      base  Base name.
 * @param {Set<string>} taken Names in use.
 * @return {string} Unique name.
 */
export function uniqueName( base, taken ) {
	if ( ! taken.has( base ) ) {
		return base;
	}
	let i = 2;
	while ( taken.has( `${ base }_${ i }` ) ) {
		i++;
	}
	return `${ base }_${ i }`;
}

/**
 * Names used by fields other than `exceptId`.
 *
 * @param {Array}  fields   Fields.
 * @param {string} exceptId Field to ignore.
 * @return {Set<string>} Names.
 */
export function takenNames( fields, exceptId = null ) {
	return new Set(
		fields
			.filter( ( field ) => field.id !== exceptId && field.name )
			.map( ( field ) => field.name )
	);
}

/**
 * Value for an option derived from its label, unique within the option list.
 *
 * @param {string} label  Option label.
 * @param {Array}  others Other options.
 * @return {string} Option value.
 */
export function optionValue( label, others = [] ) {
	const base =
		String( label || '' )
			.normalize( 'NFD' )
			.replace( /[̀-ͯ]/g, '' )
			.toLowerCase()
			.replace( /[^a-z0-9]+/g, '_' )
			.replace( /^_+|_+$/g, '' ) || 'option';
	return uniqueName(
		base,
		new Set( others.map( ( option ) => option.value ) )
	);
}

/**
 * Builds a new field of `type` with sensible defaults.
 *
 * @param {Object}   meta   Type metadata from the server (`type`, `title`, `hasValue`).
 * @param {Array}    fields Existing fields (for unique id/name).
 * @param {Function} random Random source.
 * @return {Object} Field.
 */
export function createField( meta, fields, random = Math.random ) {
	const field = {
		id: newFieldId( fields, random ),
		type: meta.type,
		label: meta.hasValue && meta.type !== 'hidden' ? meta.title : '',
		width: '1/1',
	};

	if ( meta.hasValue ) {
		field.name = uniqueName(
			nameFromLabel( meta.type === 'hidden' ? 'hidden' : meta.title ),
			takenNames( fields )
		);
		field.required = false;
		field.placeholder = '';
		field.description = '';
		field.defaultValue = '';
	}

	if ( isChoice( meta.type ) ) {
		field.options = [
			{ label: 'Option 1', value: 'option_1' },
			{ label: 'Option 2', value: 'option_2' },
		];
	}
	if ( meta.type === 'html' ) {
		field.content = '<p>Add your text here.</p>';
	}
	if ( meta.type === 'heading' ) {
		Object.assign( field, {
			title: 'Tell us about your project',
			subtitle: '',
			level: 'h2',
			align: 'left',
			image: null,
		} );
	}
	if ( meta.type === 'image' ) {
		Object.assign( field, {
			image: null,
			align: 'center',
			imageWidth: 100,
			caption: '',
		} );
	}

	return field;
}

/**
 * Copies a field with a new id and a unique name.
 *
 * @param {Object}   field  Field to copy.
 * @param {Array}    fields All fields.
 * @param {Function} random Random source.
 * @return {Object} New field.
 */
export function duplicateField( field, fields, random = Math.random ) {
	const copy = JSON.parse( JSON.stringify( field ) );
	copy.id = newFieldId( fields, random );
	if ( copy.name ) {
		copy.name = uniqueName( copy.name, takenNames( fields ) );
	}
	return copy;
}

/**
 * Moves an item in an array (returns a new array).
 *
 * @param {Array}  list Items.
 * @param {number} from Index to move.
 * @param {number} to   Destination index.
 * @return {Array} New array.
 */
export function arrayMove( list, from, to ) {
	const next = list.slice();
	const [ item ] = next.splice( from, 1 );
	next.splice( to, 0, item );
	return next;
}

/**
 * Applies a patch to a field, keeping derived keys in step:
 * - a new (never saved) field's `name` follows its label until the user edits the name;
 * - an option's `value` follows its label while it still matches the old label.
 *
 * @param {Object}  field  Field.
 * @param {Object}  patch  Changes.
 * @param {Array}   fields All fields.
 * @param {boolean} isNew  Whether the field is not in the saved schema yet.
 * @return {Object} Updated field.
 */
export function patchField( field, patch, fields, isNew ) {
	const next = { ...field, ...patch };

	if (
		isNew &&
		'label' in patch &&
		! ( 'name' in patch ) &&
		field.name !== undefined &&
		nameFollowsLabel( field )
	) {
		next.name = uniqueName(
			nameFromLabel( patch.label || field.type ),
			takenNames( fields, field.id )
		);
	}

	if ( 'options' in patch && Array.isArray( field.options ) ) {
		next.options = patch.options.map( ( option, index ) => {
			// Reordering moves whole objects, so `value` differs from the old one at this index and nothing is renamed.
			const before = field.options[ index ];
			if (
				before &&
				option.label !== before.label &&
				option.value === before.value &&
				before.value === optionValue( before.label, [] )
			) {
				const others = patch.options.filter( ( _, i ) => i !== index );
				return {
					...option,
					value: optionValue( option.label, others ),
				};
			}
			return option;
		} );
	}

	return next;
}

/**
 * Whether a field's name is still the automatic one for its label.
 *
 * @param {Object} field Field.
 * @return {boolean} True when the name was not customised.
 */
function nameFollowsLabel( field ) {
	const auto = nameFromLabel( field.label || field.type );
	return (
		field.name === auto ||
		new RegExp( `^${ auto }_\\d+$` ).test( field.name )
	);
}

/**
 * Maps server validation errors (`fields.3.name`) to field ids.
 *
 * @param {Array} errors Server errors (`{ path, message }`).
 * @param {Array} fields Fields as sent.
 * @return {Object} `{ byField: { [id]: [messages] }, general: [messages] }`.
 */
export function mapServerErrors( errors, fields ) {
	const byField = {};
	const general = [];
	( errors || [] ).forEach( ( { path = '', message } ) => {
		const match = /^fields\.(\d+)/.exec( path );
		const field = match ? fields[ Number( match[ 1 ] ) ] : null;
		if ( field ) {
			( byField[ field.id ] = byField[ field.id ] || [] ).push( message );
		} else {
			general.push( path ? `${ path }: ${ message }` : message );
		}
	} );
	return { byField, general };
}

/**
 * Short human label for a field (used in toasts and announcements).
 *
 * @param {Object} field Field.
 * @param {Object} meta  Type metadata.
 * @return {string} Label.
 */
export function fieldDisplayName( field, meta ) {
	if ( field.label ) {
		return field.label;
	}
	return meta ? meta.title : field.type;
}
