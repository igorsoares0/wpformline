/**
 * Pro field controls (properties panel) and previews (canvas) for:
 * file, page_break, rating, nps, choice cards/toggle and icons inside inputs.
 */
import {
	SelectControl,
	TextControl,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';

import { ICON_OPTIONS, IconSvg } from './icons';

const control = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };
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
 * @return {Element|null} Controls.
 */
export function fieldControls( field, update ) {
	const parts = [];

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
