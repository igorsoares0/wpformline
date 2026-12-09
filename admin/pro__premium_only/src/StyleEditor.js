/**
 * Full style editor (Pro): colors, typography, fields, button, container and multi-step progress.
 */
import {
	RangeControl,
	SelectControl,
	TextControl,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';

import MediaPicker from '../../src/components/MediaPicker';
import Section from '../../src/components/Section';

const control = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

function ColorInput( { label, value, onChange } ) {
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
			<Section title="More colors" summary="Text, fields, border">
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
					label="Border"
					value={ resolved.colors.border }
					onChange={ ( border ) => update( { colors: { border } } ) }
				/>
			</Section>

			<Section
				title="Typography"
				summary={
					resolved.font.family === 'inherit'
						? 'Theme font'
						: resolved.font.family
				}
			>
				<TextControl
					{ ...control }
					label="Font family"
					help="“inherit” uses your theme’s font. Other names must already be loaded by your theme."
					value={ resolved.font.family }
					onChange={ ( family ) =>
						update( { font: { family: family || 'inherit' } } )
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
			</Section>

			<Section
				title="Button"
				summary={ `${ resolved.button.width === 'full' ? 'Full width' : 'Fit text' }, ${ resolved.button.style }` }
			>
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
							The canvas shows the form only; use Preview to see
							the layout with its image. On phones, split layouts
							put the image above the form.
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
