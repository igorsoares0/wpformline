/**
 * "What are you building?": blank form or a template. Thumbnails are real renders of each
 * template in its preset, using the same components as the builder preview.
 */
import { Button, SearchControl, Spinner } from '@wordpress/components';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { Icon, closeSmall, plus } from '@wordpress/icons';

import { describeError, getPresets, getTemplates } from '../api';
import { config } from '../config';
import { UpgradeModal } from '../components/Pro';
import { emptySchema } from '../schema';
import FieldPreview, { PreviewStyle } from '../components/FieldPreview';
import { cssVars, resolveStyle, styleClasses } from '../style';

/**
 * A conversational template shows its welcome screen (or first question), like the site does.
 *
 * @param {Object} props
 * @param {Object} props.template Template.
 * @param {Object} props.style    Resolved style.
 */
function ConversationalThumb( { template, style } ) {
	const schema = template.schema;
	const welcome =
		schema.welcome && schema.welcome.enabled ? schema.welcome : null;
	const first = ( schema.fields || [] ).find( ( f ) => f.label ) || {};
	return (
		<div className="formline-template__thumb" aria-hidden="true">
			<div
				className={ `formline-template__conv formline-form-wrap ${ styleClasses( style ) }` }
				style={ cssVars( style ) }
			>
				<span className="formline-template__conv-bar" />
				<p className="formline-template__conv-title">
					{ welcome ? welcome.title : first.label }
				</p>
				{ welcome && welcome.text && (
					<p className="formline-template__conv-text">
						{ welcome.text }
					</p>
				) }
				<span className="formline-submit">
					{ welcome ? welcome.button : 'OK' }
				</span>
			</div>
		</div>
	);
}

function Thumb( { template, presets } ) {
	const style = resolveStyle( template.schema.style || {}, presets );
	if (
		template.schema.settings &&
		template.schema.settings.mode === 'conversational'
	) {
		return <ConversationalThumb template={ template } style={ style } />;
	}
	const fields = ( template.schema.fields || [] ).slice( 0, 5 );
	const container = style.container || {};
	const splitImage =
		container.type === 'split' && container.image && container.image.url;
	const form = (
		<PreviewStyle.Provider
			value={ { labelsHidden: style.labelPosition === 'hidden' } }
		>
			<div
				className={ `formline-template__render formline-form-wrap ${ styleClasses( style ) }` }
				style={ cssVars( style ) }
			>
				<div className="formline-fields">
					{ fields.map( ( field ) => (
						<FieldPreview key={ field.id } field={ field } />
					) ) }
				</div>
				<div className="formline-actions">
					<span className="formline-submit">
						{ ( template.schema.settings &&
							template.schema.settings.submitLabel ) ||
							'Send' }
					</span>
				</div>
			</div>
		</PreviewStyle.Provider>
	);
	return (
		<div className="formline-template__thumb" aria-hidden="true">
			{ splitImage ? (
				<div
					className={ `formline-template__split${ container.side === 'right' ? ' is-right' : '' }` }
					style={ {
						background: style.colors.background || undefined,
					} }
				>
					<img src={ container.image.url } alt="" />
					{ form }
				</div>
			) : (
				form
			) }
		</div>
	);
}

/**
 * An empty form already in conversational mode, with a welcome screen and one ending.
 *
 * @return {Object} Schema.
 */
function blankConversational() {
	const schema = emptySchema();
	return {
		...schema,
		settings: { ...schema.settings, mode: 'conversational' },
		welcome: {
			enabled: true,
			title: 'Hi there!',
			text: 'This takes about a minute.',
			button: 'Start',
		},
		endings: [
			{
				id: 'ending_default',
				title: 'Thanks!',
				text: 'We’ll be in touch soon.',
				redirectUrl: '',
			},
		],
	};
}

/**
 * @param {Object}   props
 * @param {Function} props.onClose  Close the library.
 * @param {Function} props.onCreate ( { title, schema } | null ) => Promise; null = blank form.
 */
export default function TemplateLibrary( { onClose, onCreate } ) {
	const [ data, setData ] = useState( null );
	const [ presets, setPresets ] = useState( [] );
	const [ error, setError ] = useState( null );
	const [ category, setCategory ] = useState( 'all' );
	const [ search, setSearch ] = useState( '' );
	const [ busy, setBusy ] = useState( null );
	// Free plan: Pro templates open the upgrade dialog instead of creating a broken form.
	const [ upsell, setUpsell ] = useState( null );
	const locked = ( template ) => !! template.pro && ! config.isPro;

	useEffect( () => {
		Promise.all( [ getTemplates(), getPresets() ] )
			.then( ( [ templates, presetList ] ) => {
				setData( templates );
				setPresets( presetList );
			} )
			.catch( ( e ) =>
				setError( describeError( e, 'GET', '/formline/v1/templates' ) )
			);
	}, [] );

	useEffect( () => {
		const onKey = ( event ) => event.key === 'Escape' && onClose();
		window.addEventListener( 'keydown', onKey );
		return () => window.removeEventListener( 'keydown', onKey );
	}, [ onClose ] );

	const templates = useMemo( () => ( data ? data.templates : [] ), [ data ] );
	const matches = templates.filter( ( t ) => {
		const q = search.trim().toLowerCase();
		return (
			( category === 'all' || t.category === category ) &&
			( ! q ||
				`${ t.title } ${ t.description }`.toLowerCase().includes( q ) )
		);
	} );
	// Free plan: the templates people can use come first, Pro ones after.
	const visible = config.isPro
		? matches
		: [
				...matches.filter( ( t ) => ! t.pro ),
				...matches.filter( ( t ) => t.pro ),
			];

	const create = async ( template ) => {
		setBusy( template ? template.id : 'blank' );
		try {
			await onCreate( template );
		} finally {
			setBusy( null );
		}
	};

	const valueCount = ( t ) =>
		( t.schema.fields || [] ).filter(
			( f ) =>
				! [ 'heading', 'image', 'html', 'divider' ].includes( f.type )
		).length;
	const presetName = ( t ) =>
		(
			presets.find( ( p ) => p.id === ( t.schema.style || {} ).preset ) ||
			{}
		).title || '';

	return (
		<div
			className="formline-library"
			role="dialog"
			aria-modal="true"
			aria-labelledby="formline-library-title"
		>
			<header className="formline-library__header">
				<h1 id="formline-library-title" className="formline-display">
					What are you building?
				</h1>
				<div className="formline-library__tools">
					<SearchControl
						__nextHasNoMarginBottom
						label="Search templates"
						value={ search }
						onChange={ setSearch }
					/>
					<button
						type="button"
						className="formline-icon-button"
						aria-label="Close"
						onClick={ onClose }
					>
						<Icon icon={ closeSmall } size={ 24 } />
					</button>
				</div>
			</header>

			{ error && <p className="formline-warn-box">{ error.message }</p> }
			{ ! data && ! error && <Spinner /> }

			{ data && (
				<div className="formline-library__body">
					<nav
						className="formline-library__nav"
						aria-label="Categories"
					>
						<button
							type="button"
							className={
								'formline-settings__nav-item' +
								( category === 'all' ? ' is-active' : '' )
							}
							onClick={ () => setCategory( 'all' ) }
						>
							All{ ' ' }
							<span className="formline-mono formline-muted">
								{ templates.length }
							</span>
						</button>
						{ Object.entries( data.categories ).map(
							( [ key, label ] ) => {
								const count = templates.filter(
									( t ) => t.category === key
								).length;
								return (
									<button
										key={ key }
										type="button"
										className={
											'formline-settings__nav-item' +
											( category === key
												? ' is-active'
												: '' )
										}
										onClick={ () => setCategory( key ) }
									>
										{ label }{ ' ' }
										<span className="formline-mono formline-muted">
											{ count }
										</span>
									</button>
								);
							}
						) }
					</nav>

					<div className="formline-library__grid">
						<button
							type="button"
							className="formline-template formline-template--blank"
							onClick={ () => create( null ) }
							disabled={ !! busy }
						>
							<span className="formline-template__thumb formline-template__thumb--blank">
								<Icon icon={ plus } size={ 32 } />
							</span>
							<span className="formline-t-heading">
								Blank form
							</span>
							<span className="formline-secondary">
								Start from scratch
							</span>
						</button>
						<button
							type="button"
							className={
								'formline-template formline-template--blank' +
								( config.isPro
									? ''
									: ' formline-template--locked' )
							}
							onClick={ () =>
								config.isPro
									? create( {
											id: 'blank-conversational',
											title: 'Untitled form',
											schema: blankConversational(),
										} )
									: setUpsell( {
											title: 'Conversational mode',
										} )
							}
							disabled={ !! busy }
						>
							<span className="formline-template__thumb formline-template__thumb--blank">
								<span className="formline-mono">1 → 2 → 3</span>
							</span>
							<span className="formline-t-heading">
								Blank conversational{ ' ' }
								<span className="formline-pro">Pro</span>
							</span>
							<span className="formline-secondary">
								One question per screen
							</span>
						</button>
						{ visible.map( ( template ) => (
							<div
								key={ template.id }
								className="formline-template"
							>
								<Thumb
									template={ template }
									presets={ presets }
								/>
								<span className="formline-t-heading">
									{ template.title }{ ' ' }
									{ template.pro && (
										<span className="formline-pro">
											Pro
										</span>
									) }
								</span>
								<span className="formline-secondary">
									{ valueCount( template ) }{ ' ' }
									{ valueCount( template ) === 1
										? 'field'
										: 'fields' }
									{ presetName( template )
										? ` · ${ presetName( template ) }`
										: '' }
								</span>
								<Button
									variant="primary"
									className="formline-template__use"
									isBusy={ busy === template.id }
									disabled={ !! busy }
									onClick={ () =>
										locked( template )
											? setUpsell( template )
											: create( template )
									}
								>
									{ locked( template )
										? 'See in Pro'
										: 'Use template' }
								</Button>
							</div>
						) ) }
						{ visible.length === 0 && (
							<p className="formline-secondary">
								No template matches “{ search }”.
							</p>
						) }
					</div>
				</div>
			) }
			{ upsell && (
				<UpgradeModal
					feature={ upsell.title }
					text="This template uses Pro features: conversational mode, bundled fonts, background colors, images beside or behind the form, and jump logic."
					onClose={ () => setUpsell( null ) }
				/>
			) }
		</div>
	);
}
