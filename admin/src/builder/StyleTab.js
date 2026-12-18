/**
 * Style panel (free subset): preset, primary color, corner radius. Font follows the theme.
 * The full editor (field style, spacing, button, container) belongs to paid plans.
 */
import { Button, ColorPalette, RangeControl } from '@wordpress/components';
import { useState } from '@wordpress/element';

import Section from '../components/Section';
import { config } from '../config';
import { applyFilters } from '../extensions';
import { cssVars, hasOverrides, resolveStyle, styleClasses } from '../style';

const SWATCHES = [
	{ name: 'Forest', color: '#2F5D50' },
	{ name: 'Ink', color: '#1C1B19' },
	{ name: 'Indigo', color: '#3B4CCA' },
	{ name: 'Blue', color: '#2271B1' },
	{ name: 'Persimmon', color: '#E0542C' },
	{ name: 'Plum', color: '#7A3E9D' },
];

/**
 * Real mini-render of a preset (field + button), using the same variables as the site.
 *
 * @param {Object} props
 * @param {Object} props.resolved Resolved style.
 */
function PresetThumb( { resolved } ) {
	return (
		<span className="formline-preset-thumb" aria-hidden="true">
			<span
				className={ `formline-form-wrap ${ styleClasses( resolved ) }` }
				style={ cssVars( resolved ) }
			>
				<span className="formline-preset-thumb__label" />
				<span className="formline-input formline-preset-thumb__field" />
				<span className="formline-submit formline-preset-thumb__button" />
			</span>
		</span>
	);
}

/**
 * @param {Object}   props
 * @param {Object}   props.style    The form's style object.
 * @param {Array}    props.presets  Presets from the server.
 * @param {Function} props.dispatch Reducer dispatch.
 */
export default function StyleTab( { style = {}, presets, dispatch } ) {
	const [ pending, setPending ] = useState( null ); // Preset waiting for "keep my changes?".
	const resolved = resolveStyle( style, presets );
	const update = ( patch ) =>
		dispatch( { type: 'UPDATE_STYLE', style: patch } );

	const choosePreset = ( id ) => {
		if ( id === resolved.preset ) {
			return;
		}
		if ( hasOverrides( style ) ) {
			setPending( id );
			return;
		}
		dispatch( {
			type: 'UPDATE_STYLE',
			style: { preset: id },
			replace: true,
		} );
	};

	return (
		<div className="formline-panel__inner">
			<div className="formline-panel__basic">
				<div>
					<p className="formline-label-text">Preset</p>
					<div
						className="formline-presets"
						role="radiogroup"
						aria-label="Preset"
					>
						{ presets.map( ( preset ) => (
							<button
								key={ preset.id }
								type="button"
								role="radio"
								aria-checked={ resolved.preset === preset.id }
								className={
									'formline-preset' +
									( resolved.preset === preset.id
										? ' is-selected'
										: '' )
								}
								onClick={ () => choosePreset( preset.id ) }
							>
								<PresetThumb
									resolved={
										preset.resolved ||
										resolveStyle(
											{ preset: preset.id },
											presets
										)
									}
								/>
								<span className="formline-preset__name">
									{ preset.title }
									{ preset.pro && (
										<span className="formline-pro">
											{ ' ' }
											Pro
										</span>
									) }
								</span>
							</button>
						) ) }
					</div>
				</div>

				{ ! config.isPro &&
					( presets.find( ( p ) => p.id === resolved.preset ) || {} )
						.pro && (
						<p className="formline-warn-box">
							You’re previewing a Pro preset. Pick a free preset
							to update the form, or upgrade to publish with it.
						</p>
					) }

				{ pending && (
					<div className="formline-warn-box" role="alert">
						<p>
							You’ve adjusted colors or corners. Keep them with
							the new preset?
						</p>
						<div className="formline-warn-box__actions">
							<Button
								variant="primary"
								size="compact"
								onClick={ () => {
									update( { preset: pending } );
									setPending( null );
								} }
							>
								Keep my changes
							</Button>
							<Button
								variant="secondary"
								size="compact"
								onClick={ () => {
									dispatch( {
										type: 'UPDATE_STYLE',
										style: { preset: pending },
										replace: true,
									} );
									setPending( null );
								} }
							>
								Use preset as is
							</Button>
						</div>
					</div>
				) }
			</div>

			<Section
				title="Colors"
				summary={ resolved.colors.primary }
				initialOpen
			>
				<div>
					<p className="formline-label-text">
						Button and accent color{ ' ' }
						<span className="formline-mono formline-muted">
							{ resolved.colors.primary }
						</span>
					</p>
					<ColorPalette
						colors={ SWATCHES }
						value={ resolved.colors.primary }
						onChange={ ( color ) =>
							color &&
							update( {
								colors: { primary: color.toUpperCase() },
							} )
						}
						clearable={ false }
						enableAlpha={ false }
					/>
					<p className="formline-help">
						Buttons, focus rings and selected options. Text on
						buttons switches between black and white for contrast.
					</p>
				</div>
			</Section>

			<Section
				title="Fields"
				summary={ `${ resolved.radius }px corners` }
				initialOpen
			>
				<RangeControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label="Corner radius"
					min={ 0 }
					max={ 20 }
					value={ resolved.radius }
					onChange={ ( radius ) => update( { radius: radius ?? 0 } ) }
				/>
			</Section>

			{ ! config.isPro && (
				<Section title="Typography" summary="Inherit from theme">
					<p className="formline-help">
						The form uses your theme’s fonts, so it matches the rest
						of the site.
					</p>
				</Section>
			) }

			{ applyFilters(
				'formline.style.sections',
				<Section
					title="Fonts, backgrounds, fields, button and layout"
					pro
					proText="Bundled fonts for text and headings, background and heading colors, labels inside the fields, centered layouts, pill buttons, filled or underline fields, and split or background-image layouts."
				>
					<p className="formline-help">
						Eight bundled fonts, background and heading colors,
						labels inside the fields, centered layouts, pill
						buttons, field styles and split or background-image
						layouts. Included in every paid plan, from Starter.
					</p>
				</Section>,
				{ style, resolved, update, dispatch, presets }
			) }
		</div>
	);
}
