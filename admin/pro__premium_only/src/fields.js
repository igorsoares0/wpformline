/**
 * Pro field controls (properties panel) and previews (canvas) for:
 * file, page_break, rating, nps, choice cards/toggle and icons inside inputs.
 */
import {
	SelectControl,
	TextControl,
	TextareaControl,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';

import { ICON_OPTIONS, IconSvg } from './icons';
import { evaluateFormula, formulaError } from './formula';

const control = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };
const NUMERIC_TYPES = [
	'number',
	'rating',
	'nps',
	'calculation',
	'select',
	'radio',
	'checkbox',
];
const CURRENCIES = [
	'USD',
	'EUR',
	'GBP',
	'BRL',
	'CAD',
	'AUD',
	'MXN',
	'JPY',
	'INR',
	'CHF',
];
const ICON_TYPES = [ 'text', 'email', 'phone', 'number', 'date' ];
const EMOJI = [ '😞', '🙁', '😐', '🙂', '😍' ];

const widthClass = ( width ) =>
	'formline-w-' + ( width || '1/1' ).replace( '/', '-' );

function Label( { field } ) {
	return field.label ? (
		<span className="formline-label">
			{ field.label }
			{ field.required && (
				<span className="formline-required" aria-hidden="true">
					*
				</span>
			) }
		</span>
	) : null;
}

/**
 * Extra panel controls by type.
 *
 * @param {Object}   field  Field.
 * @param {Function} update ( patch ) => void.
 * @param {Object}   schema Draft schema (other fields, for formulas).
 * @return {Element|null} Controls.
 */
export function fieldControls( field, update, schema ) {
	const parts = [];
	const fields = schema ? schema.fields : [];
	const hasCalculations = fields.some( ( f ) => f.type === 'calculation' );

	if ( field.type === 'radio' || field.type === 'checkbox' ) {
		parts.push(
			<ToggleGroupControl
				key="display"
				{ ...control }
				isBlock
				label="Display"
				value={ field.display || 'list' }
				onChange={ ( display ) => display && update( { display } ) }
			>
				<ToggleGroupControlOption value="list" label="List" />
				<ToggleGroupControlOption value="cards" label="Cards" />
				{ field.type === 'checkbox' && (
					<ToggleGroupControlOption value="toggle" label="Toggle" />
				) }
			</ToggleGroupControl>
		);
		if ( field.display === 'cards' ) {
			parts.push(
				<div key="icons" className="formline-option-icons">
					<p className="formline-label-text">Option icons</p>
					{ ( field.options || [] ).map( ( option, index ) => (
						<SelectControl
							key={ index }
							{ ...control }
							label={ option.label || `Option ${ index + 1 }` }
							value={ option.icon || '' }
							options={ ICON_OPTIONS }
							onChange={ ( icon ) =>
								update( {
									options: field.options.map( ( o, i ) =>
										i === index
											? { ...o, icon: icon || undefined }
											: o
									),
								} )
							}
						/>
					) ) }
				</div>
			);
		}
	}

	// Numbers that choice options add to calculations.
	if (
		hasCalculations &&
		[ 'select', 'radio', 'checkbox' ].includes( field.type )
	) {
		parts.push(
			<div key="amounts" className="formline-option-icons">
				<p className="formline-label-text">Values for calculations</p>
				{ ( field.options || [] ).map( ( option, index ) => (
					<TextControl
						key={ index }
						{ ...control }
						type="number"
						label={ option.label || `Option ${ index + 1 }` }
						value={
							option.amount === undefined
								? ''
								: String( option.amount )
						}
						onChange={ ( v ) =>
							update( {
								options: field.options.map( ( o, i ) =>
									i === index
										? {
												...o,
												amount:
													v === ''
														? undefined
														: Number( v ),
											}
										: o
								),
							} )
						}
					/>
				) ) }
			</div>
		);
	}

	if ( field.type === 'calculation' ) {
		const sources = fields.filter(
			( f ) =>
				f.id !== field.id && f.name && NUMERIC_TYPES.includes( f.type )
		);
		const error = field.formula
			? formulaError(
					field.formula,
					fields
						.filter( ( f ) => f.id !== field.id && f.name )
						.map( ( f ) => f.name )
				)
			: null;
		parts.push(
			<div key="formula">
				<TextareaControl
					__nextHasNoMarginBottom
					className="formline-mono-input"
					label="Formula"
					help="Use + - * / %, parentheses and min, max, round, ceil, floor, abs. Choices count with their values for calculations."
					rows={ 3 }
					value={ field.formula || '' }
					onChange={ ( formula ) => update( { formula } ) }
				/>
				{ error && (
					<p className="formline-field-errors" role="alert">
						{ error }
					</p>
				) }
				{ sources.length > 0 && (
					<div className="formline-tag-chips">
						<span className="formline-help">Insert:</span>
						{ sources.map( ( f ) => (
							<button
								key={ f.id }
								type="button"
								className="formline-tag-chip"
								onClick={ () =>
									update( {
										formula: `${ field.formula || '' }{${ f.name }}`,
									} )
								}
							>
								{ f.label || f.name }
							</button>
						) ) }
					</div>
				) }
			</div>,
			<ToggleGroupControl
				key="format"
				{ ...control }
				isBlock
				label="Show as"
				value={ field.format || 'number' }
				onChange={ ( format ) => format && update( { format } ) }
			>
				<ToggleGroupControlOption value="number" label="Number" />
				<ToggleGroupControlOption value="currency" label="Money" />
			</ToggleGroupControl>,
			<div key="numbers" className="formline-row-2">
				{ field.format === 'currency' && (
					<SelectControl
						{ ...control }
						label="Currency"
						value={ field.currency || 'USD' }
						options={ CURRENCIES.map( ( c ) => ( {
							label: c,
							value: c,
						} ) ) }
						onChange={ ( currency ) => update( { currency } ) }
					/>
				) }
				<TextControl
					{ ...control }
					type="number"
					min={ 0 }
					max={ 4 }
					label="Decimals"
					value={ String( field.decimals ?? 2 ) }
					onChange={ ( v ) =>
						update( {
							decimals: Math.max(
								0,
								Math.min( 4, Number( v ) || 0 )
							),
						} )
					}
				/>
			</div>,
			<ToggleGroupControl
				key="display"
				{ ...control }
				isBlock
				label="Visitors"
				value={ field.display || 'visible' }
				onChange={ ( display ) => display && update( { display } ) }
			>
				<ToggleGroupControlOption
					value="visible"
					label="See the total"
				/>
				<ToggleGroupControlOption value="hidden" label="Don’t see it" />
			</ToggleGroupControl>
		);
	}

	if ( field.type === 'payment' ) {
		const sources = fields.filter(
			( f ) => f.name && [ 'calculation', 'number' ].includes( f.type )
		);
		parts.push(
			<ToggleGroupControl
				key="amountType"
				{ ...control }
				isBlock
				label="Amount"
				value={ field.amountType || 'fixed' }
				onChange={ ( amountType ) =>
					amountType && update( { amountType } )
				}
			>
				<ToggleGroupControlOption value="fixed" label="Fixed" />
				<ToggleGroupControlOption value="field" label="From a field" />
			</ToggleGroupControl>,
			field.amountType === 'field' ? (
				<SelectControl
					key="amountField"
					{ ...control }
					label="Charge the value of"
					help={
						sources.length
							? 'Usually a Calculation field. It’s recomputed on the server, never taken from the browser.'
							: 'Add a Calculation or Number field first.'
					}
					value={ field.amountField || '' }
					options={ [
						{ label: 'Choose a field…', value: '' },
						...sources.map( ( f ) => ( {
							label: f.label || f.name,
							value: f.name,
						} ) ),
					] }
					onChange={ ( amountField ) => update( { amountField } ) }
				/>
			) : (
				<TextControl
					key="amount"
					{ ...control }
					type="number"
					min={ 0 }
					step="0.01"
					label="Price"
					value={ String( field.amount ?? 0 ) }
					onChange={ ( v ) =>
						update( { amount: Math.max( 0, Number( v ) || 0 ) } )
					}
				/>
			),
			<SelectControl
				key="currency"
				{ ...control }
				label="Currency"
				value={ field.currency || 'USD' }
				options={ CURRENCIES.map( ( c ) => ( {
					label: c,
					value: c,
				} ) ) }
				onChange={ ( currency ) => update( { currency } ) }
			/>,
			<TextControl
				key="description"
				{ ...control }
				label="What people pay for"
				help="Shown on the Stripe page. Answers work, e.g. Workshop for {field:full_name}."
				placeholder="The form’s name"
				value={ field.description || '' }
				onChange={ ( description ) => update( { description } ) }
			/>,
			<p key="note" className="formline-help">
				After sending the form, people pay on Stripe. Notifications and
				integrations wait until the payment succeeds. Keys go in
				Settings › Integrations & payments.
			</p>
		);
	}

	if ( ICON_TYPES.includes( field.type ) ) {
		parts.push(
			<SelectControl
				key="icon"
				{ ...control }
				label="Icon inside the input"
				value={ field.icon || '' }
				options={ ICON_OPTIONS }
				onChange={ ( icon ) => update( { icon: icon || undefined } ) }
			/>
		);
	}

	if ( field.type === 'file' ) {
		parts.push(
			<TextControl
				key="types"
				{ ...control }
				className="formline-mono-input"
				label="Allowed file types"
				help="Extensions separated by commas. Executables and scripts are always refused."
				value={ (
					field.allowedTypes || [
						'pdf',
						'jpg',
						'jpeg',
						'png',
						'docx',
					]
				).join( ', ' ) }
				onChange={ ( v ) =>
					update( {
						allowedTypes: v.split( /[\s,]+/ ).filter( Boolean ),
					} )
				}
			/>,
			<div key="limits" className="formline-row-2">
				<TextControl
					{ ...control }
					type="number"
					min={ 1 }
					label="Max size (MB)"
					value={ String( field.maxSizeMb || 5 ) }
					onChange={ ( v ) =>
						update( { maxSizeMb: Math.max( 1, Number( v ) || 1 ) } )
					}
				/>
				<TextControl
					{ ...control }
					type="number"
					min={ 1 }
					max={ 10 }
					label="Max files"
					value={ String( field.maxFiles || 1 ) }
					onChange={ ( v ) =>
						update( {
							maxFiles: Math.max(
								1,
								Math.min( 10, Number( v ) || 1 )
							),
						} )
					}
				/>
			</div>
		);
	}

	if ( field.type === 'rating' ) {
		parts.push(
			<ToggleGroupControl
				key="style"
				{ ...control }
				isBlock
				label="Style"
				value={ field.ratingStyle || 'stars' }
				onChange={ ( ratingStyle ) =>
					ratingStyle && update( { ratingStyle } )
				}
			>
				<ToggleGroupControlOption value="stars" label="Stars" />
				<ToggleGroupControlOption value="emoji" label="Emoji" />
			</ToggleGroupControl>
		);
		if ( field.ratingStyle !== 'emoji' ) {
			parts.push(
				<TextControl
					key="max"
					{ ...control }
					type="number"
					min={ 3 }
					max={ 10 }
					label="Number of stars"
					value={ String( field.max || 5 ) }
					onChange={ ( v ) =>
						update( {
							max: Math.max(
								3,
								Math.min( 10, Number( v ) || 5 )
							),
						} )
					}
				/>
			);
		}
	}

	if ( field.type === 'nps' ) {
		parts.push(
			<div key="labels" className="formline-row-2">
				<TextControl
					{ ...control }
					label="Label for 0"
					value={ field.lowLabel ?? 'Not likely' }
					onChange={ ( lowLabel ) => update( { lowLabel } ) }
				/>
				<TextControl
					{ ...control }
					label="Label for 10"
					value={ field.highLabel ?? 'Very likely' }
					onChange={ ( highLabel ) => update( { highLabel } ) }
				/>
			</div>
		);
	}

	if ( field.type === 'page_break' ) {
		parts.push(
			<TextControl
				key="title"
				{ ...control }
				label="Title of the next step"
				placeholder="Optional"
				value={ field.stepTitle || '' }
				onChange={ ( stepTitle ) => update( { stepTitle } ) }
			/>,
			<div key="labels" className="formline-row-2">
				<TextControl
					{ ...control }
					label="Next button"
					placeholder="Next"
					value={ field.nextLabel || '' }
					onChange={ ( nextLabel ) => update( { nextLabel } ) }
				/>
				<TextControl
					{ ...control }
					label="Back button"
					placeholder="Back"
					value={ field.prevLabel || '' }
					onChange={ ( prevLabel ) => update( { prevLabel } ) }
				/>
			</div>
		);
	}

	return parts.length ? <>{ parts }</> : null;
}

/**
 * Canvas preview for Pro types and displays; null lets the core preview handle the field.
 *
 * @param {Object}  field  Field.
 * @param {boolean} mobile Mobile preview.
 * @return {Element|null} Preview.
 */
export function fieldPreview( field, mobile ) {
	const cls = `formline-field formline-field--${ field.type } ${ mobile ? 'formline-w-1-1' : widthClass( field.width ) }`;

	switch ( field.type ) {
		case 'page_break':
			return (
				<div
					className={ `${ cls } formline-w-1-1 formline-break-preview` }
				>
					<span>
						Page break
						{ field.stepTitle ? ` · ${ field.stepTitle }` : '' }
					</span>
				</div>
			);
		case 'file':
			return (
				<div className={ cls }>
					<Label field={ field } />
					<div className="formline-input formline-file-preview">
						Choose file{ ( field.maxFiles || 1 ) > 1 ? 's' : '' } ·
						up to { field.maxSizeMb || 5 } MB
					</div>
				</div>
			);
		case 'rating': {
			const max = field.ratingStyle === 'emoji' ? 5 : field.max || 5;
			return (
				<div className={ cls }>
					<Label field={ field } />
					<span
						className={ `formline-rating formline-rating--${ field.ratingStyle || 'stars' }` }
					>
						<span className="formline-rating__options formline-rating__options--preview">
							{ Array.from( { length: max }, ( _, i ) => (
								<span
									key={ i }
									className="formline-rating__symbol"
								>
									{ field.ratingStyle === 'emoji'
										? EMOJI[ i ]
										: '★' }
								</span>
							) ) }
						</span>
					</span>
				</div>
			);
		}
		case 'calculation': {
			let sample = 0;
			try {
				sample = evaluateFormula( field.formula || '', {} );
			} catch {
				sample = 0;
			}
			return (
				<div className={ cls }>
					<Label field={ field } />
					<output className="formline-calc">
						{ field.format === 'currency'
							? `${ field.currency || 'USD' } `
							: '' }
						{ Number( sample ).toFixed( field.decimals ?? 2 ) }
					</output>
					<code className="formline-calc-formula">
						= { field.formula || '…' }
						{ field.display === 'hidden'
							? ' · hidden from visitors'
							: '' }
					</code>
				</div>
			);
		}
		case 'payment':
			return (
				<div className={ cls }>
					<Label field={ field } />
					<div className="formline-payment">
						<span className="formline-payment__amount">
							{ field.amountType === 'field'
								? `= {${ field.amountField || '…' }}`
								: `${ field.currency || 'USD' } ${ Number( field.amount || 0 ).toFixed( 2 ) }` }
						</span>
						<span className="formline-payment__note">
							Paid on Stripe after sending
						</span>
					</div>
				</div>
			);
		case 'nps':
			return (
				<div className={ cls }>
					<Label field={ field } />
					<span className="formline-nps__options">
						{ Array.from( { length: 11 }, ( _, i ) => (
							<span key={ i } className="formline-nps__option">
								<span>{ i }</span>
							</span>
						) ) }
					</span>
					<span className="formline-nps__labels">
						<span>{ field.lowLabel ?? 'Not likely' }</span>
						<span>{ field.highLabel ?? 'Very likely' }</span>
					</span>
				</div>
			);
	}

	if (
		( field.type === 'radio' || field.type === 'checkbox' ) &&
		field.display &&
		field.display !== 'list'
	) {
		return (
			<div className={ cls }>
				<Label field={ field } />
				<div
					className={ `formline-choices formline-choices--${ field.display }` }
				>
					{ ( field.options || [] ).map( ( option, index ) => (
						<span className="formline-choice" key={ index }>
							<input
								type={ field.type }
								className="formline-choice-input"
								tabIndex={ -1 }
								readOnly
								checked={ false }
								onChange={ () => {} }
							/>
							{ field.display === 'cards' && (
								<IconSvg
									name={ option.icon }
									className="formline-choice__icon"
								/>
							) }
							<span>{ option.label }</span>
						</span>
					) ) }
				</div>
			</div>
		);
	}

	if ( ICON_TYPES.includes( field.type ) && field.icon ) {
		return (
			<div className={ cls }>
				<Label field={ field } />
				<span className="formline-input-icon">
					<IconSvg
						name={ field.icon }
						className="formline-input-icon__svg"
					/>
					<input
						className="formline-input"
						tabIndex={ -1 }
						readOnly
						aria-hidden="true"
						placeholder={ field.placeholder || '' }
						value=""
					/>
				</span>
			</div>
		);
	}
	return null;
}
