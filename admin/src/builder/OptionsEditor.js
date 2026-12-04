/**
 * Editable, reorderable list of choice options.
 */
import {
	DndContext,
	KeyboardSensor,
	PointerSensor,
	closestCenter,
	useSensor,
	useSensors,
} from '@dnd-kit/core';
import {
	SortableContext,
	sortableKeyboardCoordinates,
	useSortable,
	verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { useEffect, useRef, useState } from '@wordpress/element';
import { Icon, closeSmall, dragHandle } from '@wordpress/icons';

import { arrayMove, optionValue } from '../schema';

function OptionRow( {
	id,
	index,
	option,
	canRemove,
	onChange,
	onRemove,
	onEnter,
	inputRef,
} ) {
	const {
		attributes,
		listeners,
		setNodeRef,
		transform,
		transition,
		isDragging,
	} = useSortable( { id } );

	return (
		<div
			ref={ setNodeRef }
			className={
				'formline-option-row' + ( isDragging ? ' is-dragging' : '' )
			}
			style={ {
				transform: CSS.Transform.toString( transform ),
				transition,
			} }
		>
			<button
				type="button"
				className="formline-option-row__grip"
				aria-label={ `Reorder option ${ index + 1 }` }
				{ ...attributes }
				{ ...listeners }
			>
				<Icon icon={ dragHandle } size={ 16 } />
			</button>
			<input
				ref={ inputRef }
				className="formline-input-text"
				type="text"
				value={ option.label }
				aria-label={ `Option ${ index + 1 }` }
				onChange={ ( e ) => onChange( e.target.value ) }
				onKeyDown={ ( e ) => {
					if ( e.key === 'Enter' ) {
						e.preventDefault();
						onEnter();
					}
				} }
			/>
			<button
				type="button"
				className="formline-icon-button"
				aria-label={ `Remove option ${ index + 1 }` }
				disabled={ ! canRemove }
				onClick={ onRemove }
			>
				<Icon icon={ closeSmall } size={ 20 } />
			</button>
		</div>
	);
}

/**
 * @param {Object}   props
 * @param {Array}    props.options  `[{ label, value }]`.
 * @param {Function} props.onChange ( options ) => void.
 */
export default function OptionsEditor( { options, onChange } ) {
	const [ focusIndex, setFocusIndex ] = useState( null );
	const inputs = useRef( [] );
	// Stable keys: option values follow their labels while typing, so they can't be keys.
	// Keys move with add/remove/reorder; any outside change (undo) just regenerates them.
	const counter = useRef( 0 );
	const keyRef = useRef( [] );
	const newKey = () => `opt-${ ++counter.current }`;
	if ( keyRef.current.length !== options.length ) {
		keyRef.current = options.map( newKey );
	}
	const keys = keyRef.current;

	useEffect( () => {
		if ( focusIndex !== null && inputs.current[ focusIndex ] ) {
			inputs.current[ focusIndex ].focus();
			setFocusIndex( null );
		}
	}, [ focusIndex, options.length ] );

	const sensors = useSensors(
		useSensor( PointerSensor, { activationConstraint: { distance: 4 } } ),
		useSensor( KeyboardSensor, {
			coordinateGetter: sortableKeyboardCoordinates,
		} )
	);

	const add = ( at = options.length ) => {
		const label = `Option ${ options.length + 1 }`;
		const next = [ ...options ];
		next.splice( at, 0, { label, value: optionValue( label, options ) } );
		keyRef.current = [
			...keys.slice( 0, at ),
			newKey(),
			...keys.slice( at ),
		];
		onChange( next );
		setFocusIndex( at );
	};

	return (
		<div className="formline-options">
			<p className="formline-label-text">Options</p>
			<DndContext
				sensors={ sensors }
				collisionDetection={ closestCenter }
				onDragEnd={ ( { active, over } ) => {
					if ( over && active.id !== over.id ) {
						const from = keys.indexOf( active.id );
						const to = keys.indexOf( over.id );
						keyRef.current = arrayMove( keys, from, to );
						onChange( arrayMove( options, from, to ) );
					}
				} }
			>
				<SortableContext
					items={ keys }
					strategy={ verticalListSortingStrategy }
				>
					{ options.map( ( option, index ) => (
						<OptionRow
							key={ keys[ index ] }
							id={ keys[ index ] }
							index={ index }
							option={ option }
							canRemove={ options.length > 1 }
							inputRef={ ( el ) =>
								( inputs.current[ index ] = el )
							}
							onChange={ ( label ) =>
								onChange(
									options.map( ( item, i ) =>
										i === index ? { ...item, label } : item
									)
								)
							}
							onRemove={ () => {
								keyRef.current = keys.filter(
									( _, i ) => i !== index
								);
								onChange(
									options.filter( ( _, i ) => i !== index )
								);
							} }
							onEnter={ () => add( index + 1 ) }
						/>
					) ) }
				</SortableContext>
			</DndContext>
			<button
				type="button"
				className="formline-link-button formline-accent-link"
				onClick={ () => add() }
			>
				+ Add option
			</button>
		</div>
	);
}
