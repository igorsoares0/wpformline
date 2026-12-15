/**
 * The form sheet: live preview, selection and drag-and-drop reordering (@dnd-kit).
 *
 * Nothing moves while dragging: the field leaves a same-size placeholder, an accent line
 * marks where it will land, and a tilted copy follows the pointer (HANDOFF §5).
 */
import {
	DndContext,
	DragOverlay,
	KeyboardSensor,
	MouseSensor,
	TouchSensor,
	closestCenter,
	useSensor,
	useSensors,
} from '@dnd-kit/core';
import {
	SortableContext,
	sortableKeyboardCoordinates,
	useSortable,
} from '@dnd-kit/sortable';
import {
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOptionIcon as ToggleGroupControlOptionIcon,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import {
	Icon,
	desktop,
	mobile as mobileIcon,
	plus,
	tablet,
} from '@wordpress/icons';

import { config, typeMeta } from '../config';
import { fieldDisplayName } from '../schema';
import FieldPreview, { PreviewStyle } from '../components/FieldPreview';
import FieldToolbar from './FieldToolbar';
import { cssVars, styleClasses } from '../style';
import { applyFilters } from '../extensions';

const DEVICES = {
	desktop: { label: 'Desktop', width: 720, wide: 1080 },
	tablet: { label: 'Tablet', width: 560, wide: 768 },
	mobile: { label: 'Mobile', width: 380, wide: 380 },
};

/**
 * Split and background-image layouts are meant to be wide (landing pages, the form's own page),
 * so the canvas gives them room and drops the sheet around them.
 *
 * @param {Object} style Resolved style.
 * @return {boolean} Whether the form uses a wide layout.
 */
const isWideLayout = ( style ) =>
	!! style &&
	!! style.container &&
	[ 'split', 'background' ].includes( style.container.type ) &&
	!! ( style.container.image && style.container.image.url );

function SortableField( {
	field,
	index,
	count,
	selected,
	errors,
	dropSide,
	justDropped,
	device,
	dispatch,
	onInsert,
	onDelete,
} ) {
	const { attributes, listeners, setNodeRef, isDragging } = useSortable( {
		id: field.id,
	} );
	const meta = typeMeta( field.type );
	const isMobile = device === 'mobile';

	const classes = [
		'formline-canvas-item',
		isMobile
			? 'formline-w-1-1'
			: 'formline-w-' + ( field.width || '1/1' ).replace( '/', '-' ),
		selected && 'is-selected',
		isDragging && 'is-placeholder',
		errors && 'has-error',
		dropSide && `is-drop-${ dropSide }`,
		justDropped && 'is-just-dropped',
	].filter( Boolean );

	const select = () => dispatch( { type: 'SELECT', id: field.id } );

	return (
		<div
			ref={ setNodeRef }
			className={ classes.join( ' ' ) }
			// Also set by dnd-kit's attributes; repeated so the role is explicit.
			role="button"
			tabIndex={ 0 }
			{ ...attributes }
			{ ...listeners }
			aria-label={ `${ fieldDisplayName( field, meta ) }, ${ meta ? meta.title : field.type } field. Press Enter to edit, Space to move.` }
			aria-current={ selected ? 'true' : undefined }
			onClick={ select }
			onKeyDown={ ( event ) => {
				if ( listeners && listeners.onKeyDown ) {
					listeners.onKeyDown( event );
				}
				if (
					event.key === 'Enter' &&
					event.target === event.currentTarget
				) {
					event.preventDefault();
					select();
				}
			} }
		>
			{ selected && ! isDragging && (
				<FieldToolbar
					field={ field }
					meta={ meta }
					dragHandle={ listeners }
					isFirst={ index === 0 }
					isLast={ index === count - 1 }
					onWidth={ ( width ) =>
						dispatch( {
							type: 'UPDATE_FIELD',
							id: field.id,
							patch: { width },
						} )
					}
					onMove={ ( delta ) =>
						dispatch( {
							type: 'MOVE_FIELD',
							from: index,
							to: index + delta,
						} )
					}
					onDuplicate={ () =>
						dispatch( { type: 'DUPLICATE_FIELD', id: field.id } )
					}
					onInsert={ onInsert }
					onDelete={ () => onDelete( field ) }
				/>
			) }
			<FieldPreview field={ field } mobile={ isMobile } />
		</div>
	);
}

function EmptyState( { onQuickAdd, onBrowse } ) {
	return (
		<div className="formline-canvas-empty">
			<p className="formline-canvas-empty__title">Start with a field</p>
			<p className="formline-canvas-empty__text">
				Most forms begin with these. You can change everything later.
			</p>
			<div className="formline-canvas-empty__actions">
				<button
					type="button"
					className="formline-chip-button"
					onClick={ () => onQuickAdd( 'text', 'Name' ) }
				>
					+ Name
				</button>
				<button
					type="button"
					className="formline-chip-button"
					onClick={ () => onQuickAdd( 'email', 'Email' ) }
				>
					+ Email
				</button>
				<button
					type="button"
					className="formline-chip-button"
					onClick={ () => onQuickAdd( 'textarea', 'Message' ) }
				>
					+ Message
				</button>
			</div>
			<button
				type="button"
				className="formline-link-button"
				onClick={ onBrowse }
			>
				Browse all fields <kbd>/</kbd>
			</button>
		</div>
	);
}

/**
 * Lets extensions (Pro) draw the form's layout around it, e.g. the split image, so the canvas
 * matches the site.
 *
 * @param {Object}  props
 * @param {Object}  props.style    Resolved style.
 * @param {Element} props.children The form.
 * @return {Element} Layout.
 */
const SITE_TYPE_VARS = {
	font: '--formline-site-font',
	size: '--formline-site-size',
	weight: '--formline-site-weight',
	lineHeight: '--formline-site-line-height',
	letterSpacing: '--formline-site-letter-spacing',
	headingFont: '--formline-site-heading-font',
	headingWeight: '--formline-site-heading-weight',
	headingLineHeight: '--formline-site-heading-line-height',
	h2: '--formline-site-h2',
	h3: '--formline-site-h3',
};

// The site's typography (theme global styles) as CSS variables for the sheet.
export const siteTypeVars = Object.fromEntries(
	Object.entries( config.siteType || {} )
		.filter( ( [ key ] ) => SITE_TYPE_VARS[ key ] )
		.map( ( [ key, value ] ) => [ SITE_TYPE_VARS[ key ], value ] )
);

function CanvasLayout( { style, children } ) {
	return applyFilters( 'formline.canvas.layout', children, { style } );
}

/**
 * @param {Object}   props
 * @param {Object}   props.schema      Draft schema.
 * @param {string}   props.selectedId  Selected field id.
 * @param {Object}   props.fieldErrors Server errors by field id.
 * @param {Function} props.dispatch    Reducer dispatch.
 * @param {Function} props.openPicker  Opens the field picker.
 * @param {Function} props.onDelete    ( field ) => void (deletes with an Undo toast).
 * @param {Function} props.onMoved     ( field, otherField, position ) => void, after a drag.
 * @param {Object}   props.style       Resolved style (preset + overrides).
 * @param {string}   props.presetTitle Name of the preset, for the context line.
 */
export default function Canvas( {
	schema,
	style,
	presetTitle,
	selectedId,
	fieldErrors,
	dispatch,
	openPicker,
	onDelete,
	onMoved,
} ) {
	const wide = isWideLayout( style );
	// Forms that bring their own panel (card, background color, split) don't need the sheet too.
	const bare =
		wide ||
		( !! style &&
			( ( style.container && style.container.type === 'card' ) ||
				!! ( style.colors && style.colors.background ) ) );

	const [ device, setDevice ] = useState( 'desktop' );
	const sheetWidth = DEVICES[ device ][ wide ? 'wide' : 'width' ];
	const [ activeId, setActiveId ] = useState( null );
	const [ overId, setOverId ] = useState( null );
	const [ justDropped, setJustDropped ] = useState( null );

	const fields = schema.fields;
	const ids = fields.map( ( field ) => field.id );
	const indexOf = ( id ) => ids.indexOf( id );

	const sensors = useSensors(
		useSensor( MouseSensor, { activationConstraint: { distance: 4 } } ),
		useSensor( TouchSensor, {
			activationConstraint: { delay: 250, tolerance: 5 },
		} ),
		useSensor( KeyboardSensor, {
			coordinateGetter: sortableKeyboardCoordinates,
			keyboardCodes: {
				start: [ 'Space' ],
				cancel: [ 'Escape' ],
				end: [ 'Space', 'Enter' ],
			},
		} )
	);

	const nameOf = ( id ) => {
		const field = fields[ indexOf( id ) ];
		return field
			? `“${ fieldDisplayName( field, typeMeta( field.type ) ) }”`
			: 'field';
	};

	const announcements = {
		onDragStart: ( { active } ) =>
			`Picked up ${ nameOf( active.id ) }. Position ${ indexOf( active.id ) + 1 } of ${ ids.length }.`,
		onDragOver: ( { active, over } ) =>
			over
				? `${ nameOf( active.id ) } will move to position ${ indexOf( over.id ) + 1 } of ${ ids.length }.`
				: undefined,
		onDragEnd: ( { active, over } ) =>
			over
				? `${ nameOf( active.id ) } dropped at position ${ indexOf( over.id ) + 1 } of ${ ids.length }.`
				: undefined,
		onDragCancel: ( { active } ) =>
			`Cancelled. ${ nameOf( active.id ) } is back at position ${ indexOf( active.id ) + 1 }.`,
	};

	const finish = ( event ) => {
		const { active, over } = event;
		setActiveId( null );
		setOverId( null );
		if ( ! over || active.id === over.id ) {
			return;
		}
		const from = indexOf( active.id );
		const to = indexOf( over.id );
		const moved = fields[ from ];
		dispatch( { type: 'MOVE_FIELD', from, to } );
		setJustDropped( moved.id );
		setTimeout( () => setJustDropped( null ), 700 );
		onMoved( moved, fields[ to ], from < to ? 'below' : 'above' );
	};

	const dropSide = ( id ) => {
		if ( ! activeId || id !== overId || id === activeId ) {
			return null;
		}
		return indexOf( activeId ) < indexOf( overId ) ? 'after' : 'before';
	};

	const activeField = activeId ? fields[ indexOf( activeId ) ] : null;

	return (
		// Clicking empty canvas deselects; keyboard users press Esc (handled in Builder).
		// eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
		<div
			className="formline-canvas"
			onClick={ ( e ) =>
				e.target === e.currentTarget &&
				dispatch( { type: 'SELECT', id: null } )
			}
		>
			<div
				className="formline-canvas__bar"
				style={ { maxWidth: sheetWidth } }
			>
				<span className="formline-mono formline-muted">
					{ style && style.font && style.font.family !== 'inherit'
						? style.font.family
						: 'Inherits theme fonts' }
					{ style &&
					style.font &&
					style.font.heading &&
					style.font.heading !== 'inherit'
						? ` + ${ style.font.heading }`
						: '' }{ ' ' }
					· { presetTitle || 'Default' } preset
				</span>
				<div className="formline-device">
					<ToggleGroupControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize={ false }
						hideLabelFromVision
						label="Preview width"
						value={ device }
						onChange={ ( value ) =>
							setDevice( value || 'desktop' )
						}
						isBlock={ false }
					>
						<ToggleGroupControlOptionIcon
							value="desktop"
							icon={ desktop }
							label="Desktop"
						/>
						<ToggleGroupControlOptionIcon
							value="tablet"
							icon={ tablet }
							label="Tablet"
						/>
						<ToggleGroupControlOptionIcon
							value="mobile"
							icon={ mobileIcon }
							label="Mobile"
						/>
					</ToggleGroupControl>
					<span className="formline-mono formline-muted">
						{ DEVICES[ device ].label }
					</span>
				</div>
			</div>

			{ /* Same as above: background click deselects, Esc does it from the keyboard. */ }
			{ /* eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions */ }
			<div
				className={ `formline-sheet formline-device-${ device }${ bare ? ' is-bare' : '' }` }
				style={ { maxWidth: sheetWidth, ...siteTypeVars } }
				onClick={ ( e ) =>
					e.target === e.currentTarget &&
					dispatch( { type: 'SELECT', id: null } )
				}
			>
				<div className="formline-site-type">
					<CanvasLayout style={ style }>
						<div
							className={ `formline-form-wrap ${ style ? styleClasses( style ) : '' }` }
							style={ style ? cssVars( style ) : undefined }
						>
							<PreviewStyle.Provider
								value={ {
									labelsHidden:
										!! style &&
										style.labelPosition === 'hidden',
								} }
							>
								{ fields.length === 0 ? (
									<EmptyState
										onQuickAdd={ ( type, label ) =>
											dispatch( {
												type: 'ADD_FIELD',
												meta: typeMeta( type ),
												patch: { label },
											} )
										}
										onBrowse={ () => openPicker( null ) }
									/>
								) : (
									<DndContext
										sensors={ sensors }
										collisionDetection={ closestCenter }
										accessibility={ { announcements } }
										onDragStart={ ( { active } ) => {
											setActiveId( active.id );
											dispatch( {
												type: 'SELECT',
												id: active.id,
											} );
										} }
										onDragOver={ ( { over } ) =>
											setOverId( over ? over.id : null )
										}
										onDragEnd={ finish }
										onDragCancel={ () => {
											setActiveId( null );
											setOverId( null );
										} }
									>
										<SortableContext
											items={ ids }
											strategy={ () => null }
										>
											<div className="formline-fields">
												{ fields.map(
													( field, index ) => (
														<SortableField
															key={ field.id }
															field={ field }
															index={ index }
															count={
																fields.length
															}
															selected={
																field.id ===
																selectedId
															}
															errors={
																fieldErrors[
																	field.id
																]
															}
															dropSide={ dropSide(
																field.id
															) }
															justDropped={
																justDropped ===
																field.id
															}
															device={ device }
															dispatch={
																dispatch
															}
															onInsert={ () =>
																openPicker(
																	field.id
																)
															}
															onDelete={
																onDelete
															}
														/>
													)
												) }
											</div>
										</SortableContext>
										<DragOverlay
											dropAnimation={ {
												duration: 150,
												easing: 'cubic-bezier(0.2, 0, 0, 1)',
											} }
										>
											{ activeField ? (
												<div
													className={ `formline-drag-overlay formline-form-wrap ${ style ? styleClasses( style ) : '' }` }
													style={
														style
															? cssVars( style )
															: undefined
													}
												>
													<FieldPreview
														field={ {
															...activeField,
															width: '1/1',
														} }
													/>
												</div>
											) : null }
										</DragOverlay>
									</DndContext>
								) }

								{ fields.length > 0 && (
									<button
										type="button"
										className="formline-add-field"
										onClick={ () =>
											openPicker( selectedId )
										}
									>
										<Icon icon={ plus } size={ 18 } /> Add
										field <kbd>/</kbd>
									</button>
								) }

								<div className="formline-actions">
									<span
										className="formline-submit"
										aria-hidden="true"
									>
										{ schema.settings.submitLabel ||
											'Send' }
									</span>
								</div>
							</PreviewStyle.Provider>
						</div>
					</CanvasLayout>
				</div>
			</div>
		</div>
	);
}
