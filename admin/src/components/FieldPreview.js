/**
 * Renders a field with the same markup and classes as Formline\Fields\* in PHP, so the canvas
 * preview uses the site's form.css. Controls are inert: clicks select the field instead.
 */
import { createContext, useContext } from '@wordpress/element';

import { safePreviewHtml } from '../utils';
import { WIDTHS } from '../schema';
import { applyFilters } from '../extensions';

/**
 * Style facts the preview needs beyond CSS: with hidden labels, labels become placeholders.
 */
export const PreviewStyle = createContext( { labelsHidden: false } );

const widthClass = ( width ) =>
	'formline-w-' +
	( WIDTHS.includes( width ) ? width : '1/1' ).replace( '/', '-' );

function Required( { field } ) {
	return field.required ? (
		<span className="formline-required" aria-hidden="true">
			*
		</span>
	) : null;
}

function Control( { field } ) {
	const common = {
		className: 'formline-input',
		tabIndex: -1,
		readOnly: true,
		'aria-hidden': true,
	};
	const { labelsHidden } = useContext( PreviewStyle );
	const placeholder =
		field.placeholder || ( labelsHidden ? field.label || '' : '' );

	switch ( field.type ) {
		case 'textarea':
			return (
				<textarea
					{ ...common }
					rows={ 4 }
					placeholder={ placeholder }
					value={ field.defaultValue || '' }
				/>
			);
		case 'select':
			return (
				<select { ...common } disabled value="">
					<option value="">{ placeholder || 'Select…' }</option>
				</select>
			);
		case 'radio':
		case 'checkbox':
			return (
				<div className="formline-choices" aria-hidden="true">
					{ ( field.options || [] ).map( ( option, index ) => (
						<span className="formline-choice" key={ index }>
							<input
								type={ field.type }
								className="formline-choice-input"
								tabIndex={ -1 }
								readOnly
								checked={ false }
								onChange={ () => {} }
							/>{ ' ' }
							<span>{ option.label || ' ' }</span>
						</span>
					) ) }
				</div>
			);
		case 'date':
			return (
				<input
					{ ...common }
					type="text"
					placeholder="yyyy-mm-dd"
					value={ field.defaultValue || '' }
				/>
			);
		case 'number':
		case 'phone':
		case 'email':
		case 'text':
		default:
			return (
				<input
					{ ...common }
					type="text"
					placeholder={ placeholder }
					value={ field.defaultValue || '' }
				/>
			);
	}
}

/**
 * @param {Object}  props
 * @param {Object}  props.field  Field definition.
 * @param {boolean} props.mobile Force full width (mobile preview).
 */
export default function FieldPreview( { field, mobile = false } ) {
	// Extensions (Pro) preview their own field types and variations.
	const custom = applyFilters( 'formline.fieldPreview', null, field, {
		mobile,
	} );
	if ( custom ) {
		return custom;
	}
	const classes = [
		'formline-field',
		`formline-field--${ field.type }`,
		mobile ? 'formline-w-1-1' : widthClass( field.width ),
	];

	if ( field.type === 'divider' ) {
		return (
			<div className={ classes.join( ' ' ) }>
				<hr className="formline-divider" />
			</div>
		);
	}
	if ( field.type === 'html' ) {
		return (
			<div className={ classes.join( ' ' ) }>
				<div
					className="formline-html"
					// Sanitized above; the server runs wp_kses_post on save.
					dangerouslySetInnerHTML={ {
						__html: safePreviewHtml( field.content ),
					} }
				/>
			</div>
		);
	}
	if ( field.type === 'heading' ) {
		const Tag = field.level === 'h3' ? 'h3' : 'h2';
		return (
			<div className={ classes.join( ' ' ) }>
				<div
					className={ `formline-heading formline-align-${ field.align || 'left' }` }
				>
					{ field.image && field.image.url && (
						<img
							className="formline-heading__image"
							src={ field.image.url }
							alt=""
						/>
					) }
					{ field.title && (
						<Tag className="formline-heading__title">
							{ field.title }
						</Tag>
					) }
					{ field.subtitle && (
						<p className="formline-heading__subtitle">
							{ field.subtitle }
						</p>
					) }
					{ ! field.title && ! field.subtitle && ! field.image && (
						<p className="formline-placeholder-block">Heading</p>
					) }
				</div>
			</div>
		);
	}
	if ( field.type === 'image' ) {
		return (
			<div className={ classes.join( ' ' ) }>
				{ field.image && field.image.url ? (
					<figure
						className={ `formline-image formline-image--${ field.shape || 'default' } formline-align-${ field.align || 'center' }` }
						style={ {
							'--formline-image-width': `${ field.imageWidth || 100 }%`,
						} }
					>
						<img
							className="formline-image__img"
							src={ field.image.url }
							alt={ field.image.alt || '' }
						/>
						{ field.caption && (
							<figcaption className="formline-image__caption">
								{ field.caption }
							</figcaption>
						) }
					</figure>
				) : (
					<p className="formline-placeholder-block">
						Image · choose one in the panel
					</p>
				) }
			</div>
		);
	}
	if ( field.type === 'hidden' ) {
		return (
			<div
				className={
					classes.join( ' ' ) + ' formline-field--hidden-preview'
				}
			>
				<span className="formline-hidden-chip">
					<span className="formline-mono">{ '{ }' }</span> Hidden ·{ ' ' }
					{ field.name }
					{ field.defaultValue ? (
						<>
							{ ' ' }
							={ ' ' }
							<span className="formline-mono">
								{ field.defaultValue }
							</span>
						</>
					) : null }
				</span>
			</div>
		);
	}

	const isGroup = field.type === 'radio' || field.type === 'checkbox';

	return (
		<div className={ classes.join( ' ' ) }>
			{ field.label && (
				<span
					className={
						'formline-label' +
						( isGroup ? ' formline-label--legend' : '' )
					}
				>
					{ field.label }
					<Required field={ field } />
				</span>
			) }
			<Control field={ field } />
			{ field.description && (
				<p className="formline-description">{ field.description }</p>
			) }
		</div>
	);
}
