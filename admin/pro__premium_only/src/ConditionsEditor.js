/**
 * Rule editor for conditional logic (fields and notifications).
 * Shape: { action: show|hide, match: all|any, rules: [ { field, op, value } ] }.
 */
import { Button, SelectControl, TextControl } from '@wordpress/components';
import { Icon, closeSmall } from '@wordpress/icons';

const control = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

const OPERATORS = [
	{ label: 'is', value: 'is' },
	{ label: 'is not', value: 'is_not' },
	{ label: 'contains', value: 'contains' },
	{ label: 'is greater than', value: 'gt' },
	{ label: 'is less than', value: 'lt' },
	{ label: 'is empty', value: 'empty' },
	{ label: 'is not empty', value: 'not_empty' },
];

const VALUE_FREE_OPS = [ 'empty', 'not_empty' ];

const LAYOUT_TYPES = [
	'heading',
	'image',
	'html',
	'divider',
	'page_break',
	'file',
];

/**
 * Fields a rule can look at: value fields, optionally only those before `beforeId`.
 *
 * @param {Array}  fields   All fields.
 * @param {string} beforeId Limit to fields before this one (rules only look back).
 * @return {Array} Fields.
 */
export function ruleSources( fields, beforeId = null ) {
	const end = beforeId
		? fields.findIndex( ( f ) => f.id === beforeId )
		: fields.length;
	return fields
		.slice( 0, end < 0 ? fields.length : end )
		.filter( ( f ) => f.name && ! LAYOUT_TYPES.includes( f.type ) );
}

/**
 * @param {Object}   props
 * @param {Object}   props.value    Conditions, or undefined.
 * @param {Array}    props.sources  Fields rules can use.
 * @param {Function} props.onChange ( conditions|undefined ) => void.
 * @param {string}   props.subject  "this field" / "this notification" (for the action wording).
 * @param {boolean}  props.noAction Hide the show/hide choice (jump rules only need "when").
 */
export default function ConditionsEditor( {
	value,
	sources,
	onChange,
	subject = 'this field',
	noAction = false,
} ) {
	const conditions = value && value.rules ? value : null;

	if ( ! sources.length ) {
		return (
			<p className="formline-help">
				Add a question before { subject } to build a rule on its answer.
			</p>
		);
	}

	if ( ! conditions ) {
		return (
			<Button
				variant="secondary"
				onClick={ () =>
					onChange( {
						action: 'show',
						match: 'all',
						rules: [
							{ field: sources[ 0 ].id, op: 'is', value: '' },
						],
					} )
				}
			>
				Add a rule
			</Button>
		);
	}

	const set = ( patch ) => onChange( { ...conditions, ...patch } );
	const setRule = ( index, patch ) =>
		set( {
			rules: conditions.rules.map( ( rule, i ) =>
				i === index ? { ...rule, ...patch } : rule
			),
		} );

	return (
		<div className="formline-conditions">
			<div
				className={
					'formline-conditions__head' +
					( noAction ? ' is-single' : '' )
				}
			>
				{ ! noAction && (
					<SelectControl
						{ ...control }
						label="Action"
						hideLabelFromVision
						value={ conditions.action }
						options={ [
							{ label: `Show ${ subject } when`, value: 'show' },
							{ label: `Hide ${ subject } when`, value: 'hide' },
						] }
						onChange={ ( action ) => set( { action } ) }
					/>
				) }
				<SelectControl
					{ ...control }
					label="Match"
					hideLabelFromVision
					value={ conditions.match }
					options={ [
						{ label: 'all rules match', value: 'all' },
						{ label: 'any rule matches', value: 'any' },
					] }
					onChange={ ( match ) => set( { match } ) }
				/>
			</div>

			{ conditions.rules.map( ( rule, index ) => {
				const source =
					sources.find( ( f ) => f.id === rule.field ) ||
					sources[ 0 ];
				const hasOptions =
					Array.isArray( source.options ) &&
					source.options.length > 0;
				return (
					<div className="formline-rule" key={ index }>
						<SelectControl
							{ ...control }
							label="Field"
							hideLabelFromVision
							value={ source.id }
							options={ sources.map( ( f ) => ( {
								label: f.label || f.name,
								value: f.id,
							} ) ) }
							onChange={ ( field ) =>
								setRule( index, { field, value: '' } )
							}
						/>
						<SelectControl
							{ ...control }
							label="Operator"
							hideLabelFromVision
							value={ rule.op }
							options={ OPERATORS }
							onChange={ ( op ) => setRule( index, { op } ) }
						/>
						{ ! VALUE_FREE_OPS.includes( rule.op ) &&
							( hasOptions &&
							( rule.op === 'is' || rule.op === 'is_not' ) ? (
								<SelectControl
									{ ...control }
									label="Value"
									hideLabelFromVision
									value={ rule.value }
									options={ [
										{ label: 'Choose…', value: '' },
										...source.options.map( ( o ) => ( {
											label: o.label,
											value: o.value,
										} ) ),
									] }
									onChange={ ( v ) =>
										setRule( index, { value: v } )
									}
								/>
							) : (
								<TextControl
									{ ...control }
									label="Value"
									hideLabelFromVision
									placeholder="Value"
									value={ rule.value }
									onChange={ ( v ) =>
										setRule( index, { value: v } )
									}
								/>
							) ) }
						<button
							type="button"
							className="formline-icon-button"
							aria-label={ `Remove rule ${ index + 1 }` }
							onClick={ () => {
								const rules = conditions.rules.filter(
									( _, i ) => i !== index
								);
								onChange(
									rules.length
										? { ...conditions, rules }
										: undefined
								);
							} }
						>
							<Icon icon={ closeSmall } size={ 20 } />
						</button>
					</div>
				);
			} ) }

			<button
				type="button"
				className="formline-link-button formline-accent-link"
				onClick={ () =>
					set( {
						rules: [
							...conditions.rules,
							{ field: sources[ 0 ].id, op: 'is', value: '' },
						],
					} )
				}
			>
				+ Add rule
			</button>
		</div>
	);
}

/**
 * One-line summary for collapsed sections.
 *
 * @param {Object} conditions Conditions.
 * @return {string} Summary.
 */
export function summarize( conditions ) {
	if ( ! conditions || ! conditions.rules || ! conditions.rules.length ) {
		return 'Always';
	}
	const n = conditions.rules.length;
	return `${ conditions.action === 'hide' ? 'Hidden' : 'Shown' } if ${ n } rule${ n > 1 ? 's' : '' }`;
}
