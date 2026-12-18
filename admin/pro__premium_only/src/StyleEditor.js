/**
 * Full style editor (Pro): colors, typography, fields, button, container and multi-step progress.
 */
import { useState } from '@wordpress/element';
import {
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';

import MediaPicker from '../../src/components/MediaPicker';
import Section from '../../src/components/Section';
import { FONTS, isBundled } from './fonts';

const control = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

/**
 * Font picker: bundled fonts, the theme's font, or any family the theme loads.
 *
 * @param {Object}   props
 * @param {string}   props.label    Label.
 * @param {string}   props.value    Family or "inherit".
 * @param {string}   props.inherit  Label for "inherit".
 * @param {Function} props.onChange ( family ) => void.
 */
function FontSelect( { label, value, inherit, onChange } ) {
	const [ custom, setCustom ] = useState(
		value !== 'inherit' && ! isBundled( value )
	);
	const selected = custom ? '__custom' : value;
	return (
		<>
			<SelectControl
				{ ...control }
				label={ label }
				value={ selected }
				onChange={ ( next ) => {
					if ( next === '__custom' ) {
						setCustom( true );
						return;
					}
					setCustom( false );
					onChange( next );
				} }
			>
				<option value="inherit">{ inherit }</option>
				{ [ 'Sans serif', 'Condensed', 'Serif' ].map( ( kind ) => (
					<optgroup key={ kind } label={ kind }>
						{ FONTS.filter( ( f ) => f.kind === kind ).map(
							( f ) => (
								<option key={ f.family } value={ f.family }>
									{ f.family }
								</option>
							)
						) }
					</optgroup>
				) ) }
				<option value="__custom">Another font from my theme…</option>
			</SelectControl>
			{ custom && (
				<TextControl
					{ ...control }
					label="Font name"
					help="It must already be loaded by your theme."
					value={ value === 'inherit' ? '' : value }
					onChange={ ( family ) => onChange( family || 'inherit' ) }
				/>
			) }
		</>
	);
}

function ColorInput( { label, value, onChange, clearable = false } ) {
	return (
		<div className="formline-color-input">
			<input
				type="color"
				aria-label={ `${ label } picker` }
				value={
					/^#[0-9a-f]{6}$/i.test( value || '' ) ? value : '#ffffff'
				}
				onChange={ ( e ) => onChange( e.target.value.toUpperCase() ) }
			/>
			<TextControl
				{ ...control }
				className="formline-mono-input"
				label={ label }
				value={ value || '' }
				onChange={ onChange }
			/>
			{ clearable && value && (
				<button
					type="button"
					className="formline-link-button formline-color-input__clear"
					onClick={ () => onChange( '' ) }
				>
					Clear
				</button>
			) }
		</div>
	);
}

/**
 * @param {Object}   props
 * @param {Object}   props.resolved Resolved style.
 * @param {Function} props.update   ( patch ) => void (deep-merged into style).
 * @param {Object}   props.form     Draft form (for the progress setting).
 * @param {Function} props.dispatch Reducer dispatch.
 */
export default function StyleEditor( { resolved, update, form, dispatch } ) {
	const container = resolved.container || {};
	const hasSteps =
		form && form.schema.fields.some( ( f ) => f.type === 'page_break' );

	return (
		<>
			<Section
				title="More colors"
				summary="Background, text, headings, fields"
			>
				<ColorInput
					clearable
					label="Form background"
					value={ resolved.colors.background }
					onChange={ ( background ) =>
						update( { colors: { background } } )
					}
				/>
				<ColorInput
					clearable
					label="Headings"
					value={ resolved.colors.heading }
					onChange={ ( heading ) =>
						update( { colors: { heading } } )
					}
				/>
				<ColorInput
					label="Text"
					value={ resolved.colors.text }
					onChange={ ( text ) => update( { colors: { text } } ) }
				/>
				<ColorInput
					label="Field background"
					value={ resolved.colors.fieldBg }
					onChange={ ( fieldBg ) =>
						update( { colors: { fieldBg } } )
					}
				/>
				<ColorInput
					clearable
					label="Field text"
					value={ resolved.colors.fieldText }
					onChange={ ( fieldText ) =>
						update( { colors: { fieldText } } )
					}
				/>
				<ColorInput
					label="Border"
					value={ resolved.colors.border }
					onChange={ ( border ) => update( { colors: { border } } ) }
				/>
			</Section>

			<Section
				title="Typography"
				summary={ [
					resolved.font.family === 'inherit'
						? 'Theme font'
						: resolved.font.family,
					resolved.font.heading !== 'inherit' &&
						resolved.font.heading,
				]
					.filter( Boolean )
					.join( ' + ' ) }
			>
				<FontSelect
					label="Text font"
					inherit="Theme font"
					value={ resolved.font.family }
					onChange={ ( family ) => update( { font: { family } } ) }
				/>
				<FontSelect
					label="Heading font"
					inherit="Same as text"
					value={ resolved.font.heading }
					onChange={ ( heading ) => update( { font: { heading } } ) }
				/>
				<ToggleGroupControl
					{ ...control }
					isBlock
					label="Heading size"
					value={ resolved.font.headingSize }
					onChange={ ( headingSize ) =>
						headingSize && update( { font: { headingSize } } )
					}
				>
					<ToggleGroupControlOption value="sm" label="S" />
					<ToggleGroupControlOption value="md" label="M" />
					<ToggleGroupControlOption value="lg" label="L" />
					<ToggleGroupControlOption value="xl" label="XL" />
				</ToggleGroupControl>
				<div className="formline-row-2">
					<SelectControl
						{ ...control }
						label="Heading weight"
						value={ String( resolved.font.headingWeight ) }
						options={ [
							{ label: 'Light', value: '300' },
							{ label: 'Regular', value: '400' },
							{ label: 'Medium', value: '500' },
							{ label: 'Semibold', value: '600' },
							{ label: 'Bold', value: '700' },
						] }
						onChange={ ( w ) =>
							update( { font: { headingWeight: Number( w ) } } )
						}
					/>
					<SelectControl
						{ ...control }
						label="Label weight"
						value={ String( resolved.font.labelWeight ) }
						options={ [ 400, 500, 600, 700 ].map( ( w ) => ( {
							label: String( w ),
							value: String( w ),
						} ) ) }
						onChange={ ( w ) =>
							update( { font: { labelWeight: Number( w ) } } )
						}
					/>
				</div>
				<ToggleControl
					__nextHasNoMarginBottom
					label="Headings in capitals"
					checked={ resolved.font.headingCase === 'upper' }
					onChange={ ( on ) =>
						update( {
							font: { headingCase: on ? 'upper' : 'none' },
						} )
					}
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label="Labels, placeholders and button in small capitals"
					checked={ resolved.font.controlsCase === 'upper' }
					onChange={ ( on ) =>
						update( {
							font: { controlsCase: on ? 'upper' : 'none' },
						} )
					}
				/>
			</Section>

			<Section
				title="Field style"
				summary={ `${ resolved.fieldStyle }, ${ resolved.spacing }` }
			>
				<ToggleGroupControl
					{ ...control }
					isBlock
					label="Fields"
					value={ resolved.fieldStyle }
					onChange={ ( fieldStyle ) =>
						fieldStyle && update( { fieldStyle } )
					}
				>
					<ToggleGroupControlOption value="filled" label="Filled" />
					<ToggleGroupControlOption value="outline" label="Outline" />
					<ToggleGroupControlOption
						value="underline"
						label="Underline"
					/>
				</ToggleGroupControl>
				<ToggleGroupControl
					{ ...control }
					isBlock
					label="Spacing"
					value={ resolved.spacing }
					onChange={ ( spacing ) => spacing && update( { spacing } ) }
				>
					<ToggleGroupControlOption value="compact" label="Compact" />
					<ToggleGroupControlOption
						value="comfortable"
						label="Comfortable"
					/>
					<ToggleGroupControlOption value="airy" label="Airy" />
				</ToggleGroupControl>
				<ToggleGroupControl
					{ ...control }
					isBlock
					label="Labels"
					help={
						resolved.labelPosition === 'hidden'
							? 'Labels show inside the fields as placeholders. Screen readers still read them.'
							: undefined
					}
					value={ resolved.labelPosition }
					onChange={ ( labelPosition ) =>
						labelPosition && update( { labelPosition } )
					}
				>
					<ToggleGroupControlOption value="top" label="Above" />
					<ToggleGroupControlOption value="hidden" label="Inside" />
				</ToggleGroupControl>
				<ToggleGroupControl
					{ ...control }
					isBlock
					label="Alignment"
					value={ resolved.align }
					onChange={ ( align ) => align && update( { align } ) }
				>
					<ToggleGroupControlOption value="left" label="Left" />
					<ToggleGroupControlOption value="center" label="Center" />
				</ToggleGroupControl>
			</Section>

			<Section
				title="Button"
				summary={ `${ resolved.button.width === 'full' ? 'Full width' : 'Fit text' }, ${ resolved.button.style }` }
			>
				<p className="formline-help">
					The button color is the Button and accent color, under
					Colors.
				</p>
				<ToggleGroupControl
					{ ...control }
					isBlock
					label="Width"
					value={ resolved.button.width }
					onChange={ ( width ) =>
						width && update( { button: { width } } )
					}
				>
					<ToggleGroupControlOption value="full" label="Full" />
					<ToggleGroupControlOption value="auto" label="Fit text" />
				</ToggleGroupControl>
				<ToggleGroupControl
					{ ...control }
					isBlock
					label="Style"
					value={ resolved.button.style }
					onChange={ ( style ) =>
						style && update( { button: { style } } )
					}
				>
					<ToggleGroupControlOption value="solid" label="Solid" />
					<ToggleGroupControlOption value="outline" label="Outline" />
				</ToggleGroupControl>
				<ToggleGroupControl
					{ ...control }
					isBlock
					label="Shape"
					value={ resolved.button.shape }
					onChange={ ( shape ) =>
						shape && update( { button: { shape } } )
					}
				>
					<ToggleGroupControlOption value="default" label="Corners" />
					<ToggleGroupControlOption value="pill" label="Pill" />
				</ToggleGroupControl>
				{ resolved.button.width === 'auto' && (
					<ToggleGroupControl
						{ ...control }
						isBlock
						label="Position"
						value={ resolved.button.align }
						onChange={ ( align ) =>
							align && update( { button: { align } } )
						}
					>
						<ToggleGroupControlOption value="left" label="Left" />
						<ToggleGroupControlOption
							value="center"
							label="Center"
						/>
						<ToggleGroupControlOption value="right" label="Right" />
					</ToggleGroupControl>
				) }
			</Section>

			<Section title="Container" summary={ container.type }>
				<SelectControl
					{ ...control }
					label="Layout"
					value={ container.type }
					options={ [
						{ label: 'None', value: 'none' },
						{ label: 'Card', value: 'card' },
						{
							label: 'Split (image beside the form)',
							value: 'split',
						},
						{ label: 'Background image', value: 'background' },
					] }
					onChange={ ( type ) => update( { container: { type } } ) }
				/>
				{ ( container.type === 'card' ||
					container.type === 'split' ||
					container.type === 'background' ) && (
					<>
						<RangeControl
							{ ...control }
							label="Padding"
							min={ 0 }
							max={ 96 }
							value={ container.padding }
							onChange={ ( padding ) =>
								update( {
									container: { padding: padding ?? 0 },
								} )
							}
						/>
						<SelectControl
							{ ...control }
							label="Shadow"
							value={ container.shadow }
							options={ [ 'none', 'sm', 'md', 'lg' ].map(
								( s ) => ( { label: s, value: s } )
							) }
							onChange={ ( shadow ) =>
								update( { container: { shadow } } )
							}
						/>
					</>
				) }
				{ ( container.type === 'split' ||
					container.type === 'background' ) && (
					<>
						<MediaPicker
							label="Image"
							image={ container.image }
							onChange={ ( image ) =>
								update( { container: { image } } )
							}
						/>
						{ container.type === 'split' && (
							<ToggleControl
								__nextHasNoMarginBottom
								label="Margin around the image"
								checked={ !! container.inset }
								onChange={ ( inset ) =>
									update( { container: { inset } } )
								}
							/>
						) }
						{ container.type === 'split' ? (
							<ToggleGroupControl
								{ ...control }
								isBlock
								label="Image side"
								value={ container.side || 'left' }
								onChange={ ( side ) =>
									side && update( { container: { side } } )
								}
							>
								<ToggleGroupControlOption
									value="left"
									label="Left"
								/>
								<ToggleGroupControlOption
									value="right"
									label="Right"
								/>
							</ToggleGroupControl>
						) : (
							<RangeControl
								{ ...control }
								label="Darken the image"
								min={ 0 }
								max={ 0.9 }
								step={ 0.05 }
								value={ container.overlay ?? 0.4 }
								onChange={ ( overlay ) =>
									update( {
										container: { overlay: overlay ?? 0.4 },
									} )
								}
							/>
						) }
						<p className="formline-help">
							On phones, split layouts put the image above the
							form.
						</p>
					</>
				) }
			</Section>

			{ hasSteps && (
				<Section
					title="Multi-step progress"
					summary={ form.schema.settings.progress || 'bar' }
				>
					<ToggleGroupControl
						{ ...control }
						isBlock
						label="Progress"
						value={ form.schema.settings.progress || 'bar' }
						onChange={ ( progress ) =>
							progress &&
							dispatch( {
								type: 'UPDATE_SETTINGS',
								patch: { progress },
							} )
						}
					>
						<ToggleGroupControlOption value="bar" label="Bar" />
						<ToggleGroupControlOption
							value="steps"
							label="Numbers"
						/>
						<ToggleGroupControlOption value="dots" label="Dots" />
						<ToggleGroupControlOption value="none" label="None" />
					</ToggleGroupControl>
				</Section>
			) }
		</>
	);
}
