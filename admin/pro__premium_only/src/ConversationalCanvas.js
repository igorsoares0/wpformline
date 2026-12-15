/**
 * Builder canvas for conversational forms: a column of screens (welcome, questions, endings) and a
 * stage that shows the selected screen the way visitors see it, with the site's stylesheets
 * (form.css + conversational CSS). "List" switches back to the classic canvas for drag and drop.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import {
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';

import FieldPreview from '../../src/components/FieldPreview';
import { typeMeta } from '../../src/config';
import { cssVars, styleClasses } from '../../src/style';
import { siteTypeVars } from '../../src/builder/Canvas';

const SKIP = [ 'hidden', 'page_break' ];

// The stage is drawn at a real screen size and scaled to fit, so proportions match the site.
const SCREENS = {
	desktop: { width: 1280, height: 800 },
	mobile: { width: 390, height: 780 },
};

/**
 * The theme's type as a phone gets it: fluid sizes (`clamp(min, …, max)`) depend on the window,
 * which here is the admin's, so phones use the minimum.
 *
 * @param {Object}  vars   Site typography variables.
 * @param {boolean} mobile Phone preview.
 * @return {Object} Variables.
 */
function deviceType( vars, mobile ) {
	if ( ! mobile ) {
		return vars;
	}
	return Object.fromEntries(
		Object.entries( vars ).map( ( [ key, value ] ) => {
			const match = /^clamp\(\s*([^,]+),/.exec( String( value ) );
			return [ key, match ? match[ 1 ].trim() : value ];
		} )
	);
}

/**
 * Scale that fits a box of `width` into the element's current width (never above 1).
 *
 * @param {number} width Natural width.
 * @return {Array} [ ref, scale ].
 */
function useFitScale( width ) {
	const ref = useRef( null );
	const [ scale, setScale ] = useState( 1 );
	useEffect( () => {
		const node = ref.current;
		if ( ! node ) {
			return undefined;
		}
		const measure = () =>
			setScale( Math.min( 1, node.clientWidth / width ) || 1 );
		measure();
		const observer = new window.ResizeObserver( measure );
		observer.observe( node );
		return () => observer.disconnect();
	}, [ width ] );
	return [ ref, scale ];
}
const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

export const isConversationalSchema = ( schema ) =>
	!! schema &&
	!! schema.settings &&
	schema.settings.mode === 'conversational';

const isQuestion = ( field ) => {
	const meta = typeMeta( field.type );
	return meta ? !! meta.hasValue : false;
};

/**
 * Screens in visitor order: welcome (if on), every visible field, then the endings.
 *
 * @param {Object} schema Draft schema.
 * @return {Array} Screens `{ id, kind, field?, ending?, number? }`.
 */
export function screensOf( schema ) {
	const screens = [];
	if ( schema.welcome && schema.welcome.enabled ) {
		screens.push( { id: 'welcome', kind: 'welcome' } );
	}
	let number = 0;
	( schema.fields || [] )
		.filter(
			( f ) =>
				! SKIP.includes( f.type ) &&
				! ( f.type === 'calculation' && f.display === 'hidden' )
		)
		.forEach( ( field ) => {
			const question = isQuestion( field );
			if ( question ) {
				number++;
			}
			screens.push( {
				id: field.id,
				kind: 'field',
				field,
				number: question ? number : 0,
			} );
		} );
	( schema.endings || [] ).forEach( ( ending, index ) =>
		screens.push( { id: ending.id, kind: 'ending', ending, index } )
	);
	return screens;
}

const endingName = ( ending, index ) =>
	ending.title ||
	( index === 0 ? 'Default ending' : `Ending ${ index + 1 }` );

function Media( { media } ) {
	if ( ! media ) {
		return null;
	}
	if ( media.type === 'video' ) {
		return (
			<div className="formline-conv__media">
				<div className="formline-convc__video">
					<span aria-hidden="true">▶</span>
					{ media.url || 'YouTube / Vimeo video' }
				</div>
			</div>
		);
	}
	if ( ! media.image || ! media.image.url ) {
		return null;
	}
	return (
		<div className="formline-conv__media">
			<img
				className="formline-conv__img"
				src={ media.image.url }
				alt=""
			/>
		</div>
	);
}

function Screen( { screen, schema } ) {
	if ( screen.kind === 'welcome' ) {
		const w = schema.welcome || {};
		return (
			<section className="formline-conv__screen formline-conv__screen--welcome is-active">
				<div className="formline-conv__body">
					<h2 className="formline-conv__title">
						{ w.title || 'Welcome title' }
					</h2>
					{ w.text && (
						<p className="formline-conv__text">{ w.text }</p>
					) }
					<span className="formline-submit formline-conv__ok">
						{ w.button || 'Start' }
					</span>
				</div>
			</section>
		);
	}
	if ( screen.kind === 'ending' ) {
		const e = screen.ending;
		return (
			<section className="formline-conv__screen is-active formline-convc__ending">
				<div className="formline-conv__body">
					<div className="formline-ending">
						<h2 className="formline-ending__title">
							{ endingName( e, screen.index ) }
						</h2>
						{ e.text && (
							<p className="formline-ending__text">{ e.text }</p>
						) }
						{ e.redirectUrl && (
							<p className="formline-convc__redirect">
								Then goes to { e.redirectUrl }
							</p>
						) }
					</div>
				</div>
			</section>
		);
	}

	const field = screen.field;
	const media = field.media || null;
	const layout =
		media && ( media.type !== 'video' || media.url ) ? media.layout : null;
	const choice = [ 'radio', 'checkbox' ].includes( field.type );
	return (
		<section
			className={
				'formline-conv__screen is-active' +
				( layout ? ` formline-conv__screen--${ layout }` : '' )
			}
		>
			<Media media={ media } />
			<div
				className="formline-conv__body"
				style={
					screen.number
						? {
								'--formline-convc-number': `"${ screen.number } → "`,
							}
						: undefined
				}
			>
				<div
					className={
						'formline-convc__field' +
						( screen.number ? ' has-number' : '' ) +
						( choice ? ' is-choice' : '' )
					}
				>
					<FieldPreview field={ field } />
				</div>
				{ screen.number ? (
					<div className="formline-conv__actions">
						<span className="formline-submit formline-conv__ok">
							OK ✓
						</span>
						{ field.type !== 'textarea' && (
							<span className="formline-conv__hint">
								press Enter ↵
							</span>
						) }
					</div>
				) : (
					<span className="formline-submit formline-conv__ok">
						Continue
					</span>
				) }
			</div>
		</section>
	);
}

/**
 * @param {Object}   props
 * @param {Element}  props.classic    The classic canvas (shown in List view).
 * @param {Object}   props.schema     Draft schema.
 * @param {Object}   props.style      Resolved style.
 * @param {string}   props.selectedId Selected screen id.
 * @param {Function} props.dispatch   Reducer dispatch.
 * @param {Function} props.openPicker Opens the field picker.
 */
export default function ConversationalCanvas( {
	classic,
	schema,
	style,
	selectedId,
	dispatch,
	openPicker,
} ) {
	const [ view, setView ] = useState( 'screens' );
	const [ device, setDevice ] = useState( 'desktop' );
	const size = SCREENS[ device ];
	const [ fitRef, scale ] = useFitScale( size.width );
	const screens = screensOf( schema );
	const index = Math.max(
		0,
		screens.findIndex( ( s ) => s.id === selectedId )
	);
	const current = screens[ index ];
	const questions = screens.filter( ( s ) => s.number );
	const select = ( id ) => dispatch( { type: 'SELECT', id } );

	const toolbar = (
		<div className="formline-convc__views">
			<ToggleGroupControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				hideLabelFromVision
				label="Canvas view"
				value={ view }
				onChange={ ( v ) => v && setView( v ) }
			>
				<ToggleGroupControlOption value="screens" label="Screens" />
				<ToggleGroupControlOption value="list" label="List" />
			</ToggleGroupControl>
		</div>
	);

	if ( view === 'list' ) {
		return (
			<div className="formline-convc formline-convc--list">
				<div className="formline-convc__listbar">
					<span className="formline-mono formline-muted">
						All screens as a list · drag to reorder
					</span>
					{ toolbar }
				</div>
				{ classic }
			</div>
		);
	}

	let hint = '';
	if ( current && current.number ) {
		const field = current.field;
		hint = `Question ${ current.number } of ${ questions.length }`;
		if ( [ 'radio', 'checkbox' ].includes( field.type ) ) {
			const count = ( field.options || [] ).length;
			hint += count
				? ` · keys A–${ LETTERS[ Math.min( count, 26 ) - 1 ] }`
				: '';
		} else if ( [ 'rating', 'nps' ].includes( field.type ) ) {
			hint += ' · number keys';
		}
	} else if ( current && current.kind === 'welcome' ) {
		hint = 'Welcome screen';
	} else if ( current && current.kind === 'ending' ) {
		hint = 'Ending';
	}

	// Progress as visitors see it: questions answered before this screen.
	let done = 0;
	if ( current && current.number ) {
		done = current.number - 1;
	} else if ( current && current.kind === 'ending' ) {
		done = questions.length;
	}
	const progress = questions.length
		? Math.round( ( done / questions.length ) * 100 )
		: 0;

	let questionCount = 0;
	const jumpTargets = {};
	( schema.fields || [] ).forEach( ( f ) =>
		( f.logic || [] ).forEach( ( rule ) => {
			jumpTargets[ rule.goTo ] = ( jumpTargets[ rule.goTo ] || 0 ) + 1;
		} )
	);

	return (
		<div className="formline-convc">
			<nav className="formline-convc__list" aria-label="Screens">
				<p className="formline-convc__group">Welcome</p>
				<button
					type="button"
					className={
						'formline-convc__item' +
						( selectedId === 'welcome' ? ' is-selected' : '' ) +
						( schema.welcome && schema.welcome.enabled
							? ''
							: ' is-off' )
					}
					onClick={ () => select( 'welcome' ) }
				>
					<span className="formline-convc__badge">›</span>
					<span className="formline-convc__label">
						{ schema.welcome && schema.welcome.enabled
							? schema.welcome.title || 'Welcome'
							: 'Welcome screen (off)' }
					</span>
				</button>

				<p className="formline-convc__group">
					Questions · { questions.length }
				</p>
				{ screens
					.filter( ( s ) => s.kind === 'field' )
					.map( ( s ) => {
						if ( s.number ) {
							questionCount++;
						}
						const meta = typeMeta( s.field.type );
						return (
							<button
								type="button"
								key={ s.id }
								className={
									'formline-convc__item' +
									( s.id === current.id
										? ' is-selected'
										: '' )
								}
								onClick={ () => select( s.id ) }
							>
								<span className="formline-convc__badge">
									{ s.number ||
										( meta && meta.glyph ) ||
										'·' }
								</span>
								<span className="formline-convc__label">
									{ s.field.label ||
										s.field.title ||
										( meta ? meta.title : s.field.type ) }
								</span>
								{ s.field.logic && s.field.logic.length > 0 && (
									<span
										className="formline-convc__jump"
										title={ `${ s.field.logic.length } jump rule${ s.field.logic.length > 1 ? 's' : '' }` }
									>
										↳
									</span>
								) }
							</button>
						);
					} ) }
				<button
					type="button"
					className="formline-link-button formline-accent-link formline-convc__add"
					onClick={ () => openPicker( null ) }
				>
					+ Add question
				</button>

				<p className="formline-convc__group">Endings</p>
				{ ( schema.endings || [] ).map( ( ending, i ) => (
					<button
						type="button"
						key={ ending.id }
						className={
							'formline-convc__item' +
							( ending.id === current.id ? ' is-selected' : '' )
						}
						onClick={ () => select( ending.id ) }
					>
						<span className="formline-convc__badge">✓</span>
						<span className="formline-convc__label">
							{ endingName( ending, i ) }
						</span>
						{ jumpTargets[ ending.id ] && (
							<span
								className="formline-convc__jump"
								title="Reached by a jump rule"
							>
								↲
							</span>
						) }
					</button>
				) ) }
				<button
					type="button"
					className="formline-link-button formline-accent-link formline-convc__add"
					onClick={ () => {
						const endings = schema.endings || [];
						let n = endings.length + 1;
						while (
							endings.some( ( e ) => e.id === `ending_${ n }` )
						) {
							n++;
						}
						const id = `ending_${ n }`;
						dispatch( {
							type: 'UPDATE_SCHEMA',
							patch: {
								endings: [
									...endings,
									{
										id,
										title: '',
										text: '',
										redirectUrl: '',
									},
								],
							},
						} );
						select( id );
					} }
				>
					+ Add ending
				</button>
			</nav>

			<div className="formline-convc__main">
				<div className="formline-convc__bar">
					<span className="formline-mono formline-muted">
						{ hint }
					</span>
					<span className="formline-convc__bar-end">
						<span className="formline-mono formline-muted formline-convc__keys">
							Enter ↵ continue · Shift+Tab back
						</span>
						<ToggleGroupControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							hideLabelFromVision
							label="Preview size"
							value={ device }
							onChange={ ( d ) => d && setDevice( d ) }
						>
							<ToggleGroupControlOption
								value="desktop"
								label="Desktop"
							/>
							<ToggleGroupControlOption
								value="mobile"
								label="Phone"
							/>
						</ToggleGroupControl>
						{ toolbar }
					</span>
				</div>

				{ current ? (
					<div ref={ fitRef } className="formline-convc__fit">
						<div
							className="formline-convc__viewport"
							style={ {
								width: size.width * scale,
								height: size.height * scale,
							} }
						>
							<div
								className={ `formline-sheet is-bare formline-convc__frame is-${ device }` }
								style={ {
									...deviceType(
										siteTypeVars,
										device === 'mobile'
									),
									width: size.width,
									transform: `scale(${ scale })`,
								} }
							>
								<div className="formline-site-type">
									<div
										className={ `formline-form-wrap formline-conv formline-convc__stage ${ styleClasses( style ) }` }
										style={ {
											...cssVars( style ),
											// On the stage itself: the form's CSS sets its own default.
											'--formline-conv-height': `${ size.height }px`,
										} }
									>
										<div className="formline-conv__bar">
											<span
												style={ {
													width: `${ progress }%`,
												} }
											/>
										</div>
										<div className="formline-conv__stage">
											<Screen
												screen={ current }
												schema={ schema }
											/>
										</div>
										<div className="formline-conv__nav">
											<button
												type="button"
												className="formline-conv__nav-btn formline-conv__nav-btn--up"
												aria-label="Previous screen"
												disabled={ index === 0 }
												onClick={ () =>
													select(
														screens[ index - 1 ].id
													)
												}
											>
												<svg
													viewBox="0 0 24 24"
													width="18"
													height="18"
													aria-hidden="true"
												>
													<path
														d="M6 15l6-6 6 6"
														fill="none"
														stroke="currentColor"
														strokeWidth="2"
													/>
												</svg>
											</button>
											<button
												type="button"
												className="formline-conv__nav-btn formline-conv__nav-btn--down"
												aria-label="Next screen"
												disabled={
													index >= screens.length - 1
												}
												onClick={ () =>
													select(
														screens[ index + 1 ].id
													)
												}
											>
												<svg
													viewBox="0 0 24 24"
													width="18"
													height="18"
													aria-hidden="true"
												>
													<path
														d="M6 9l6 6 6-6"
														fill="none"
														stroke="currentColor"
														strokeWidth="2"
													/>
												</svg>
											</button>
										</div>
									</div>
								</div>
							</div>
						</div>
						{ questionCount === 0 && (
							<p className="formline-help formline-convc__empty">
								Add your first question with “+ Add question” or
								press <kbd>/</kbd>.
							</p>
						) }
					</div>
				) : (
					<p className="formline-help">
						Turn on the welcome screen or add a question to start.
					</p>
				) }
			</div>
		</div>
	);
}
