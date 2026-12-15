/**
 * Conversational mode in the builder (Pro): mode, welcome and endings (Settings), and per-question
 * media and jump rules (field panel).
 */
import {
	Button,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';

import MediaPicker from '../../src/components/MediaPicker';
import Section from '../../src/components/Section';
import ConditionsEditor, { ruleSources } from './ConditionsEditor';

const control = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

const LAYOUTS = [
	{ value: 'above', label: 'Above' },
	{ value: 'split-left', label: 'Left' },
	{ value: 'split-right', label: 'Right' },
	{ value: 'background', label: 'Behind' },
];

export const isConversational = ( schema ) =>
	!! schema && schema.settings && schema.settings.mode === 'conversational';

/**
 * Settings › Conversational.
 *
 * @param {Object}   props
 * @param {Object}   props.form     Draft form.
 * @param {Function} props.dispatch Reducer dispatch.
 */
export function ConversationalSettings( { form, dispatch } ) {
	const schema = form.schema;
	const on = isConversational( schema );
	const welcome = schema.welcome || {
		enabled: false,
		title: '',
		text: '',
		button: 'Start',
	};
	const endings =
		schema.endings && schema.endings.length ? schema.endings : [];
	const setWelcome = ( patch ) =>
		dispatch( {
			type: 'UPDATE_SCHEMA',
			patch: { welcome: { ...welcome, ...patch } },
		} );
	const setEndings = ( list ) =>
		dispatch( { type: 'UPDATE_SCHEMA', patch: { endings: list } } );
	const nextId = () => {
		let n = endings.length + 1;
		while ( endings.some( ( e ) => e.id === `ending_${ n }` ) ) {
			n++;
		}
		return `ending_${ n }`;
	};

	return (
		<>
			<h2 className="formline-title">Conversational</h2>
			<div
				className="formline-choice-cards formline-choice-cards--two"
				role="radiogroup"
				aria-label="Mode"
			>
				{ [
					{
						key: 'classic',
						title: 'Classic',
						text: 'All questions on one page.',
					},
					{
						key: 'conversational',
						title: 'Conversational',
						text: 'One question per screen, full screen, keyboard friendly.',
					},
				].map( ( mode ) => (
					<button
						key={ mode.key }
						type="button"
						role="radio"
						aria-checked={
							( on ? 'conversational' : 'classic' ) === mode.key
						}
						className={
							'formline-choice-card' +
							( ( on ? 'conversational' : 'classic' ) === mode.key
								? ' is-selected'
								: '' )
						}
						onClick={ () => {
							dispatch( {
								type: 'UPDATE_SETTINGS',
								patch: { mode: mode.key },
							} );
							if (
								mode.key === 'conversational' &&
								! endings.length
							) {
								setEndings( [
									{
										id: 'ending_default',
										title: 'Thanks!',
										text: '',
										redirectUrl: '',
									},
								] );
							}
						} }
					>
						<span className="formline-t-heading">
							{ mode.title }
						</span>
						<span className="formline-help">{ mode.text }</span>
					</button>
				) ) }
			</div>

			{ on && (
				<>
					<div className="formline-settings-card">
						<ToggleControl
							__nextHasNoMarginBottom
							label="Welcome screen"
							checked={ !! welcome.enabled }
							onChange={ ( enabled ) =>
								setWelcome( { enabled } )
							}
						/>
						{ welcome.enabled && (
							<>
								<TextControl
									{ ...control }
									label="Title"
									value={ welcome.title }
									onChange={ ( title ) =>
										setWelcome( { title } )
									}
								/>
								<TextareaControl
									__nextHasNoMarginBottom
									label="Text"
									rows={ 2 }
									value={ welcome.text }
									onChange={ ( text ) =>
										setWelcome( { text } )
									}
								/>
								<TextControl
									{ ...control }
									label="Button"
									value={ welcome.button }
									onChange={ ( button ) =>
										setWelcome( { button } )
									}
								/>
							</>
						) }
					</div>

					<h3 className="formline-subtitle">Endings</h3>
					<p className="formline-help formline-gap-bottom">
						The first ending is shown by default. Jump rules on a
						question can send people to another one.
					</p>
					{ endings.map( ( ending, index ) => (
						<div
							key={ ending.id }
							className="formline-settings-card"
						>
							<div className="formline-setting-row">
								<p className="formline-t-heading">
									{ index === 0
										? 'Default ending'
										: `Ending ${ index + 1 }` }
								</p>
								{ endings.length > 1 && (
									<Button
										variant="tertiary"
										size="compact"
										isDestructive
										onClick={ () =>
											setEndings(
												endings.filter(
													( _, i ) => i !== index
												)
											)
										}
									>
										Remove
									</Button>
								) }
							</div>
							<TextControl
								{ ...control }
								label="Title"
								help="Answers work, e.g. Thanks, {field:full_name}!"
								value={ ending.title }
								onChange={ ( title ) =>
									setEndings(
										endings.map( ( e, i ) =>
											i === index ? { ...e, title } : e
										)
									)
								}
							/>
							<TextareaControl
								__nextHasNoMarginBottom
								label="Text"
								rows={ 2 }
								value={ ending.text }
								onChange={ ( text ) =>
									setEndings(
										endings.map( ( e, i ) =>
											i === index ? { ...e, text } : e
										)
									)
								}
							/>
							<TextControl
								{ ...control }
								className="formline-mono-input"
								type="url"
								label="Then go to (optional)"
								placeholder="https://"
								value={ ending.redirectUrl || '' }
								onChange={ ( redirectUrl ) =>
									setEndings(
										endings.map( ( e, i ) =>
											i === index
												? { ...e, redirectUrl }
												: e
										)
									)
								}
							/>
						</div>
					) ) }
					<Button
						variant="secondary"
						onClick={ () =>
							setEndings( [
								...endings,
								{
									id: nextId(),
									title: '',
									text: '',
									redirectUrl: '',
								},
							] )
						}
					>
						+ Add ending
					</Button>
				</>
			) }
		</>
	);
}

/**
 * Field panel sections shown in conversational mode.
 *
 * @param {Object}   props
 * @param {Object}   props.field  Field.
 * @param {Object}   props.schema Draft schema.
 * @param {Function} props.update ( patch ) => void.
 * @return {Element} Sections.
 */
export function ConversationalFieldSections( { field, schema, update } ) {
	const media = field.media || null;
	const fields = schema.fields;
	const index = fields.findIndex( ( f ) => f.id === field.id );
	const later = fields
		.slice( index + 1 )
		.filter( ( f ) => ! [ 'hidden', 'page_break' ].includes( f.type ) );
	const endings = schema.endings || [];
	const targets = [
		...later.map( ( f, i ) => ( {
			label: `${ index + i + 2 } · ${ f.label || f.title || f.type }`,
			value: f.id,
		} ) ),
		...endings.map( ( e, i ) => ( {
			label: `Ending · ${ e.title || ( i === 0 ? 'Default' : `Ending ${ i + 1 }` ) }`,
			value: e.id,
		} ) ),
	];
	const logic = field.logic || [];
	const setLogic = ( next ) =>
		update( { logic: next.length ? next : undefined } );
	const sources = ruleSources( fields, null ).filter(
		( f ) => fields.findIndex( ( x ) => x.id === f.id ) <= index
	);

	return (
		<>
			<Section
				title="Media"
				summary={
					media ? `${ media.type }, ${ media.layout }` : 'None'
				}
			>
				<ToggleGroupControl
					{ ...control }
					isBlock
					label="Layout"
					value={ media ? media.layout : 'none' }
					onChange={ ( layout ) => {
						if ( ! layout || layout === 'none' ) {
							update( { media: undefined } );
						} else {
							update( {
								media: {
									type: 'image',
									...( media || {} ),
									layout,
								},
							} );
						}
					} }
				>
					<ToggleGroupControlOption value="none" label="None" />
					{ LAYOUTS.map( ( l ) => (
						<ToggleGroupControlOption
							key={ l.value }
							value={ l.value }
							label={ l.label }
						/>
					) ) }
				</ToggleGroupControl>
				{ media && (
					<>
						<ToggleGroupControl
							{ ...control }
							isBlock
							label="Type"
							value={ media.type }
							onChange={ ( type ) =>
								type && update( { media: { ...media, type } } )
							}
						>
							<ToggleGroupControlOption
								value="image"
								label="Image"
							/>
							<ToggleGroupControlOption
								value="video"
								label="YouTube / Vimeo"
							/>
						</ToggleGroupControl>
						{ media.type === 'video' ? (
							<TextControl
								{ ...control }
								type="url"
								label="Video link"
								placeholder="https://www.youtube.com/watch?v=…"
								value={ media.url || '' }
								onChange={ ( url ) =>
									update( { media: { ...media, url } } )
								}
							/>
						) : (
							<MediaPicker
								label="Image"
								image={ media.image }
								onChange={ ( image ) =>
									update( { media: { ...media, image } } )
								}
							/>
						) }
						<p className="formline-help">
							On phones, Left and Right show the media above the
							question.
						</p>
					</>
				) }
			</Section>

			<Section
				title="After this question"
				summary={
					logic.length
						? `${ logic.length } jump rule${ logic.length > 1 ? 's' : '' }`
						: 'Next question'
				}
				initialOpen={ logic.length > 0 }
			>
				{ logic.map( ( rule, i ) => (
					<div key={ i } className="formline-jump">
						<ConditionsEditor
							noAction
							value={ { action: 'show', ...rule.if } }
							sources={ sources }
							onChange={ ( conditions ) => {
								if ( ! conditions ) {
									setLogic(
										logic.filter( ( _, j ) => j !== i )
									);
									return;
								}
								const { action, ...rest } = conditions;
								setLogic(
									logic.map( ( r, j ) =>
										j === i ? { ...r, if: rest } : r
									)
								);
							} }
						/>
						<SelectControl
							{ ...control }
							label="go to"
							value={ rule.goTo }
							options={ [
								{ label: 'Choose…', value: '' },
								...targets,
							] }
							onChange={ ( goTo ) =>
								setLogic(
									logic.map( ( r, j ) =>
										j === i ? { ...r, goTo } : r
									)
								)
							}
						/>
					</div>
				) ) }
				<p className="formline-help">
					Otherwise, go to the next question. Rules are checked top to
					bottom, and jumps only move forward, so nobody gets stuck in
					a loop.
				</p>
				<button
					type="button"
					className="formline-link-button formline-accent-link"
					onClick={ () =>
						setLogic( [
							...logic,
							{
								if: {
									match: 'all',
									rules: [
										{
											field: field.id,
											op: 'is',
											value: '',
										},
									],
								},
								goTo: targets[ 0 ] ? targets[ 0 ].value : '',
							},
						] )
					}
					disabled={ ! targets.length }
				>
					+ Add jump rule
				</button>
			</Section>
		</>
	);
}

/**
 * Right-hand panel for the welcome screen or an ending, when one is selected in the screens column.
 *
 * @param {Object}   props
 * @param {string}   props.selectedId Selected screen id ("welcome" or an ending id).
 * @param {Object}   props.schema     Draft schema.
 * @param {Function} props.dispatch   Reducer dispatch.
 * @return {Element|null} Panel, or null when the selection isn't a screen.
 */
export function ScreenPanel( { selectedId, schema, dispatch } ) {
	const endings = schema.endings || [];
	if ( selectedId === 'welcome' ) {
		const welcome = schema.welcome || {
			enabled: false,
			title: '',
			text: '',
			button: 'Start',
		};
		const set = ( patch ) =>
			dispatch( {
				type: 'UPDATE_SCHEMA',
				patch: { welcome: { ...welcome, ...patch } },
			} );
		return (
			<div className="formline-panel__inner">
				<div className="formline-panel__header">
					<div className="formline-panel__heading">
						<p className="formline-t-heading">Welcome screen</p>
						<p className="formline-mono formline-muted">
							before the first question
						</p>
					</div>
				</div>
				<div className="formline-panel__basic">
					<ToggleControl
						__nextHasNoMarginBottom
						label="Show a welcome screen"
						help="The first thing visitors see, before the questions."
						checked={ !! welcome.enabled }
						onChange={ ( enabled ) => set( { enabled } ) }
					/>
					{ welcome.enabled && (
						<>
							<TextControl
								{ ...control }
								label="Title"
								value={ welcome.title }
								onChange={ ( title ) => set( { title } ) }
							/>
							<TextareaControl
								__nextHasNoMarginBottom
								label="Text"
								rows={ 3 }
								value={ welcome.text }
								onChange={ ( text ) => set( { text } ) }
							/>
							<TextControl
								{ ...control }
								label="Button"
								value={ welcome.button }
								onChange={ ( button ) => set( { button } ) }
							/>
						</>
					) }
				</div>
			</div>
		);
	}

	const index = endings.findIndex( ( e ) => e.id === selectedId );
	if ( index === -1 ) {
		return null;
	}
	const ending = endings[ index ];
	const setEnding = ( patch ) =>
		dispatch( {
			type: 'UPDATE_SCHEMA',
			patch: {
				endings: endings.map( ( e, i ) =>
					i === index ? { ...e, ...patch } : e
				),
			},
		} );
	const jumps = ( schema.fields || [] ).reduce(
		( count, field ) =>
			count +
			( field.logic || [] ).filter( ( rule ) => rule.goTo === ending.id )
				.length,
		0
	);
	let reached = 'Shown when no jump rule sends people elsewhere.';
	if ( index > 0 ) {
		reached = jumps
			? `Reached by ${ jumps } jump rule${ jumps > 1 ? 's' : '' }.`
			: 'No jump rule leads here yet. Add one in “After this question” on a question.';
	}
	return (
		<div className="formline-panel__inner">
			<div className="formline-panel__header">
				<div className="formline-panel__heading">
					<p className="formline-t-heading">
						{ index === 0
							? 'Default ending'
							: `Ending ${ index + 1 }` }
					</p>
					<p className="formline-mono formline-muted">
						{ ending.id }
					</p>
				</div>
				{ endings.length > 1 && (
					<Button
						variant="tertiary"
						size="compact"
						isDestructive
						onClick={ () => {
							dispatch( {
								type: 'UPDATE_SCHEMA',
								patch: {
									endings: endings.filter(
										( e, i ) => i !== index
									),
								},
							} );
							dispatch( { type: 'SELECT', id: null } );
						} }
					>
						Remove
					</Button>
				) }
			</div>
			<div className="formline-panel__basic">
				<p className="formline-help">{ reached }</p>
				<TextControl
					{ ...control }
					label="Title"
					help="Answers work, e.g. Thanks, {field:full_name}!"
					value={ ending.title }
					onChange={ ( title ) => setEnding( { title } ) }
				/>
				<TextareaControl
					__nextHasNoMarginBottom
					label="Text"
					rows={ 3 }
					value={ ending.text }
					onChange={ ( text ) => setEnding( { text } ) }
				/>
				<TextControl
					{ ...control }
					className="formline-mono-input"
					type="url"
					label="Then go to (optional)"
					placeholder="https://"
					value={ ending.redirectUrl || '' }
					onChange={ ( redirectUrl ) => setEnding( { redirectUrl } ) }
				/>
			</div>
		</div>
	);
}
