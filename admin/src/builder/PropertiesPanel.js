/**
 * Right-hand panel: properties of the selected field. Basic settings first, the rest in
 * collapsible sections (Default value → Validation → Conditional logic → Advanced).
 */
import {
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
	Tooltip,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';
import { Icon, copy, trash } from '@wordpress/icons';

import { WIDTHS, WIDTH_LABELS, isChoice } from '../schema';
import Glyph from '../components/Glyph';
import Section from '../components/Section';
import OptionsEditor from './OptionsEditor';
import { applyFilters } from '../extensions';
import MediaPicker from '../components/MediaPicker';

const PLACEHOLDER_TYPES = [
	'text',
	'textarea',
	'email',
	'number',
	'phone',
	'select',
];

const control = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

const numOrNull = ( value ) =>
	value === '' || value === null || Number.isNaN( Number( value ) )
		? null
		: Number( value );
const numValue = ( value ) =>
	value === null || value === undefined ? '' : String( value );

/**
 * Mini proportion icon for a width option.
 *
 * @param {Object} props
 * @param {string} props.width Width.
 */
function WidthIcon( { width } ) {
	const [ a, b ] = width.split( '/' ).map( Number );
	const filled = Math.round( ( a / b ) * 12 );
	return (
		<span className="formline-width-icon" aria-hidden="true">
			<span style={ { flex: filled } } />
			{ filled < 12 && (
				<span className="is-rest" style={ { flex: 12 - filled } } />
			) }
		</span>
	);
}

function ValidationSection( { field, update } ) {
	switch ( field.type ) {
		case 'text':
		case 'textarea':
			return (
				<Section
					title="Validation"
					summary={
						field.minLength || field.maxLength || field.pattern
							? 'Custom'
							: 'None'
					}
				>
					<div className="formline-row-2">
						<TextControl
							{ ...control }
							type="number"
							min={ 0 }
							label="Min length"
							value={ numValue( field.minLength ) }
							onChange={ ( v ) =>
								update( { minLength: numOrNull( v ) } )
							}
						/>
						<TextControl
							{ ...control }
							type="number"
							min={ 0 }
							label="Max length"
							value={ numValue( field.maxLength ) }
							onChange={ ( v ) =>
								update( { maxLength: numOrNull( v ) } )
							}
						/>
					</div>
					{ field.type === 'text' && (
						<TextControl
							{ ...control }
							className="formline-mono-input"
							label="Pattern"
							help="A regular expression the whole answer must match, e.g. [A-Z]{2}[0-9]{4}."
							value={ field.pattern || '' }
							onChange={ ( pattern ) => update( { pattern } ) }
						/>
					) }
				</Section>
			);
		case 'number':
			return (
				<Section
					title="Validation"
					summary={
						[ field.min, field.max, field.step ].some(
							( v ) => v !== null && v !== undefined
						)
							? 'Custom'
							: 'None'
					}
				>
					<div className="formline-row-3">
						<TextControl
							{ ...control }
							type="number"
							label="Min"
							value={ numValue( field.min ) }
							onChange={ ( v ) =>
								update( { min: numOrNull( v ) } )
							}
						/>
						<TextControl
							{ ...control }
							type="number"
							label="Max"
							value={ numValue( field.max ) }
							onChange={ ( v ) =>
								update( { max: numOrNull( v ) } )
							}
						/>
						<TextControl
							{ ...control }
							type="number"
							min={ 0 }
							label="Step"
							value={ numValue( field.step ) }
							onChange={ ( v ) =>
								update( { step: numOrNull( v ) } )
							}
						/>
					</div>
				</Section>
			);
		case 'date':
			return (
				<Section
					title="Validation"
					summary={ field.min || field.max ? 'Custom' : 'None' }
				>
					<div className="formline-row-2">
						<TextControl
							{ ...control }
							type="date"
							label="Earliest"
							value={ field.min || '' }
							onChange={ ( v ) => update( { min: v || null } ) }
						/>
						<TextControl
							{ ...control }
							type="date"
							label="Latest"
							value={ field.max || '' }
							onChange={ ( v ) => update( { max: v || null } ) }
						/>
					</div>
				</Section>
			);
		case 'email':
			return (
				<Section title="Validation" summary="Email format">
					<p className="formline-help">
						Checks the address is valid, in the browser and again on
						your server.
					</p>
				</Section>
			);
		case 'phone':
			return (
				<Section title="Validation" summary="Phone format">
					<p className="formline-help">
						Accepts digits, spaces and + ( ) -, with at least three
						digits.
					</p>
				</Section>
			);
		default:
			if ( isChoice( field.type ) ) {
				return (
					<Section title="Validation" summary="Options only">
						<p className="formline-help">
							Answers must match one of your options. Anything
							else is rejected on the server.
						</p>
					</Section>
				);
			}
			return null;
	}
}

function DefaultValueSection( { field, update } ) {
	if ( field.type === 'checkbox' ) {
		return null;
	}
	if ( isChoice( field.type ) ) {
		const options = field.options || [];
		return (
			<Section
				title="Default value"
				summary={
					(
						options.find(
							( o ) => o.value === field.defaultValue
						) || {}
					).label || 'None'
				}
			>
				<SelectControl
					{ ...control }
					label="Selected option"
					value={ field.defaultValue || '' }
					options={ [
						{ label: 'None', value: '' },
						...options.map( ( o ) => ( {
							label: o.label,
							value: o.value,
						} ) ),
					] }
					onChange={ ( defaultValue ) => update( { defaultValue } ) }
				/>
			</Section>
		);
	}
	return (
		<Section
			title="Default value"
			summary={ field.defaultValue ? field.defaultValue : 'None' }
		>
			<TextControl
				{ ...control }
				label="Pre-filled answer"
				type={ field.type === 'date' ? 'date' : 'text' }
				value={ field.defaultValue || '' }
				onChange={ ( defaultValue ) => update( { defaultValue } ) }
			/>
		</Section>
	);
}

/**
 * @param {Object}   props
 * @param {Object}   props.field       Selected field.
 * @param {Object}   props.meta        Type metadata.
 * @param {string[]} props.errors      Server errors for this field.
 * @param {Function} props.update      ( patch ) => void.
 * @param {Function} props.onDuplicate () => void.
 * @param {Function} props.onDelete    () => void.
 * @param {Object}   props.schema      Draft schema (rules look at other fields).
 */
export default function PropertiesPanel( {
	field,
	meta,
	errors,
	update,
	onDuplicate,
	onDelete,
	schema,
} ) {
	const hasValue = meta ? meta.hasValue : !! field.name;
	const isHidden = field.type === 'hidden';
	const title = meta ? meta.title : field.type;

	return (
		<div className="formline-panel__inner">
			<div className="formline-panel__header">
				<Glyph>{ meta ? meta.glyph : '?' }</Glyph>
				<div className="formline-panel__heading">
					<p className="formline-t-heading">{ title } field</p>
					<p className="formline-mono formline-muted">{ field.id }</p>
				</div>
				<Tooltip text="Duplicate">
					<button
						type="button"
						className="formline-icon-button"
						aria-label="Duplicate field"
						onClick={ onDuplicate }
					>
						<Icon icon={ copy } size={ 20 } />
					</button>
				</Tooltip>
				<Tooltip text="Delete">
					<button
						type="button"
						className="formline-icon-button"
						aria-label="Delete field"
						onClick={ onDelete }
					>
						<Icon icon={ trash } size={ 20 } />
					</button>
				</Tooltip>
			</div>

			{ errors && errors.length > 0 && (
				<div className="formline-field-errors" role="alert">
					{ errors.map( ( message ) => (
						<p key={ message }>{ message }</p>
					) ) }
				</div>
			) }

			<div className="formline-panel__basic">
				{ field.type === 'heading' && (
					<>
						<TextControl
							{ ...control }
							label="Title"
							value={ field.title || '' }
							onChange={ ( value ) => update( { title: value } ) }
						/>
						<TextareaControl
							__nextHasNoMarginBottom
							label="Subtitle"
							rows={ 3 }
							value={ field.subtitle || '' }
							onChange={ ( subtitle ) => update( { subtitle } ) }
						/>
						<div className="formline-row-2">
							<SelectControl
								{ ...control }
								label="Size"
								value={ field.level || 'h2' }
								options={ [
									{ label: 'Large (H2)', value: 'h2' },
									{ label: 'Medium (H3)', value: 'h3' },
								] }
								onChange={ ( level ) => update( { level } ) }
							/>
							<SelectControl
								{ ...control }
								label="Align"
								value={ field.align || 'left' }
								options={ [
									{ label: 'Left', value: 'left' },
									{ label: 'Center', value: 'center' },
								] }
								onChange={ ( align ) => update( { align } ) }
							/>
						</div>
						<MediaPicker
							label="Logo or image (optional)"
							image={ field.image }
							onChange={ ( image ) => update( { image } ) }
						/>
					</>
				) }

				{ field.type === 'image' && (
					<>
						<MediaPicker
							label="Image"
							image={ field.image }
							onChange={ ( image ) => update( { image } ) }
						/>
						{ field.image && (
							<TextControl
								{ ...control }
								label="Alt text"
								help="Describe the image for people who can’t see it. Leave empty if it’s decorative."
								value={ field.image.alt || '' }
								onChange={ ( alt ) =>
									update( { image: { ...field.image, alt } } )
								}
							/>
						) }
						<TextControl
							{ ...control }
							label="Caption"
							value={ field.caption || '' }
							onChange={ ( caption ) => update( { caption } ) }
						/>
						<div className="formline-row-2">
							<SelectControl
								{ ...control }
								label="Align"
								value={ field.align || 'center' }
								options={ [
									{ label: 'Left', value: 'left' },
									{ label: 'Center', value: 'center' },
									{ label: 'Right', value: 'right' },
								] }
								onChange={ ( align ) => update( { align } ) }
							/>
							<TextControl
								{ ...control }
								type="number"
								min={ 10 }
								max={ 100 }
								label="Image width (%)"
								value={ String( field.imageWidth || 100 ) }
								onChange={ ( v ) =>
									update( {
										imageWidth: Math.max(
											10,
											Math.min( 100, Number( v ) || 100 )
										),
									} )
								}
							/>
						</div>
						<SelectControl
							{ ...control }
							label="Shape"
							help={
								field.shape === 'circle'
									? 'Cropped to a circle, nice for a portrait. Try a width of 25–30%.'
									: undefined
							}
							value={ field.shape || 'default' }
							options={ [
								{ label: 'Rounded corners', value: 'default' },
								{ label: 'Square corners', value: 'square' },
								{ label: 'Circle', value: 'circle' },
							] }
							onChange={ ( shape ) => update( { shape } ) }
						/>
					</>
				) }

				{ field.type === 'html' && (
					<TextareaControl
						__nextHasNoMarginBottom
						className="formline-mono-input"
						label="Content"
						help="HTML is allowed. Scripts and unsafe tags are removed when you save."
						rows={ 6 }
						value={ field.content || '' }
						onChange={ ( content ) => update( { content } ) }
					/>
				) }

				{ hasValue && (
					<TextControl
						{ ...control }
						label="Label"
						help={
							isHidden
								? 'Shown in entries and emails, never to visitors.'
								: undefined
						}
						value={ field.label || '' }
						onChange={ ( label ) => update( { label } ) }
					/>
				) }

				{ hasValue && ! isHidden && (
					<TextControl
						{ ...control }
						label={
							<>
								Description{ ' ' }
								<span className="formline-muted">
									· optional
								</span>
							</>
						}
						placeholder="Help text shown under the label"
						value={ field.description || '' }
						onChange={ ( description ) =>
							update( { description } )
						}
					/>
				) }

				{ PLACEHOLDER_TYPES.includes( field.type ) && (
					<TextControl
						{ ...control }
						label="Placeholder"
						value={ field.placeholder || '' }
						onChange={ ( placeholder ) =>
							update( { placeholder } )
						}
					/>
				) }

				{ isHidden && (
					<TextControl
						{ ...control }
						className="formline-mono-input"
						label="Value"
						help="Smart tags work here: {page_url}, {site_name}, {date}."
						value={ field.defaultValue || '' }
						onChange={ ( defaultValue ) =>
							update( { defaultValue } )
						}
					/>
				) }

				{ isChoice( field.type ) && (
					<OptionsEditor
						options={ field.options || [] }
						onChange={ ( options ) => update( { options } ) }
					/>
				) }

				{ applyFilters( 'formline.fieldPanel.basic', null, field, {
					update,
					schema,
				} ) }

				{ hasValue && ! isHidden && (
					<ToggleControl
						__nextHasNoMarginBottom
						label="Required"
						checked={ !! field.required }
						onChange={ ( required ) => update( { required } ) }
					/>
				) }

				{ ! isHidden && (
					<ToggleGroupControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						isBlock
						label="Width"
						value={ field.width || '1/1' }
						onChange={ ( width ) => width && update( { width } ) }
					>
						{ WIDTHS.map( ( width ) => (
							<ToggleGroupControlOption
								key={ width }
								value={ width }
								aria-label={
									width === '1/1'
										? 'Full width'
										: `${ WIDTH_LABELS[ width ] } width`
								}
								label={ <WidthIcon width={ width } /> }
								showTooltip
							/>
						) ) }
					</ToggleGroupControl>
				) }
			</div>

			{ hasValue && ! isHidden && (
				<DefaultValueSection field={ field } update={ update } />
			) }
			{ hasValue && (
				<ValidationSection field={ field } update={ update } />
			) }
			{ hasValue &&
				! isHidden &&
				applyFilters(
					'formline.fieldPanel.conditions',
					<Section
						title="Conditional logic"
						pro
						proText="Show or hide this field based on earlier answers, for example ask for a company name only when someone picks “Business”."
					>
						<p className="formline-help">
							Show or hide this field based on earlier answers.
							Included in every paid plan, from Starter.
						</p>
					</Section>,
					field,
					{ update, schema }
				) }
			<Section title="Advanced">
				{ hasValue && (
					<TextControl
						{ ...control }
						className="formline-mono-input"
						label="Field key"
						help={ `Use {field:${ field.name || 'key' }} in emails and messages. Changing it breaks tags that use the old key.` }
						value={ field.name || '' }
						onChange={ ( name ) =>
							update( {
								name: name
									.toLowerCase()
									.replace( /[^a-z0-9_]/g, '_' ),
							} )
						}
					/>
				) }
				<TextControl
					{ ...control }
					className="formline-mono-input"
					label="CSS class"
					value={ field.cssClass || '' }
					onChange={ ( cssClass ) => update( { cssClass } ) }
				/>
			</Section>
		</div>
	);
}
