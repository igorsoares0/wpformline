/**
 * Field picker: search + grouped two-column list + preview. Types come from the server's
 * field registry (window.formlineAdmin.fieldTypes), never from a copy kept in the front end.
 */
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { Icon, search as searchIcon } from '@wordpress/icons';

import { config } from '../config';
import { createField } from '../schema';
import Glyph from '../components/Glyph';
import FieldPreview from '../components/FieldPreview';

const GROUPS = [
	{ key: 'basic', label: 'Basic' },
	{ key: 'choice', label: 'Choice' },
	{ key: 'layout', label: 'Layout' },
	{ key: 'more', label: 'More fields' },
];

/**
 * @param {Object}   props
 * @param {Function} props.onClose     Close without inserting.
 * @param {Function} props.onInsert    ( meta ) => void.
 * @param {string}   props.anchorLabel Label of the field the new one goes below ('' = end).
 */
export default function FieldPicker( { onClose, onInsert, anchorLabel } ) {
	const [ query, setQuery ] = useState( '' );
	const [ active, setActive ] = useState( 0 );
	const inputRef = useRef( null );

	const results = useMemo( () => {
		const q = query.trim().toLowerCase();
		return config.fieldTypes.filter(
			( meta ) =>
				! q ||
				meta.title.toLowerCase().includes( q ) ||
				meta.type.includes( q ) ||
				( meta.description || '' ).toLowerCase().includes( q )
		);
	}, [ query ] );

	// Flat order follows the groups so arrow keys match what is on screen.
	const ordered = useMemo(
		() =>
			GROUPS.flatMap( ( group ) =>
				results.filter(
					( meta ) => ( meta.group || 'more' ) === group.key
				)
			).concat(
				results.filter(
					( meta ) =>
						! GROUPS.some( ( group ) => group.key === meta.group )
				)
			),
		[ results ]
	);

	useEffect( () => setActive( 0 ), [ query ] );
	useEffect( () => inputRef.current && inputRef.current.focus(), [] );

	const current = ordered[ Math.min( active, ordered.length - 1 ) ];

	const onKeyDown = ( event ) => {
		const moves = {
			ArrowRight: 1,
			ArrowLeft: -1,
			ArrowDown: 2,
			ArrowUp: -2,
		};
		if ( event.key in moves && ordered.length ) {
			event.preventDefault();
			setActive( ( index ) =>
				Math.max(
					0,
					Math.min( ordered.length - 1, index + moves[ event.key ] )
				)
			);
		} else if ( event.key === 'Enter' && current ) {
			event.preventDefault();
			onInsert( current );
		} else if ( event.key === 'Escape' ) {
			event.preventDefault();
			event.stopPropagation();
			onClose();
		}
	};

	const optionId = ( meta ) => `formline-picker-${ meta.type }`;

	return (
		// Clicking the scrim closes; the search input handles Esc for keyboard users.
		// eslint-disable-next-line jsx-a11y/no-static-element-interactions
		<div
			className="formline-picker-scrim"
			onMouseDown={ ( e ) => e.target === e.currentTarget && onClose() }
		>
			<div
				className="formline-picker"
				role="dialog"
				aria-modal="true"
				aria-label="Add a field"
			>
				<div className="formline-picker__search">
					<Icon icon={ searchIcon } size={ 20 } />
					<input
						ref={ inputRef }
						type="text"
						value={ query }
						onChange={ ( e ) => setQuery( e.target.value ) }
						onKeyDown={ onKeyDown }
						placeholder="Search fields — try “email” or “date”"
						aria-label="Search fields"
						role="combobox"
						aria-expanded="true"
						aria-controls="formline-picker-list"
						aria-activedescendant={
							current ? optionId( current ) : undefined
						}
					/>
					<kbd>esc</kbd>
				</div>
				<div className="formline-picker__body">
					<div
						className="formline-picker__list"
						id="formline-picker-list"
						role="listbox"
						aria-label="Field types"
					>
						{ ordered.length === 0 && (
							<p className="formline-picker__empty">
								No field called “{ query }”.
							</p>
						) }
						{ GROUPS.map( ( group ) => {
							const items = ordered.filter(
								( meta ) =>
									( meta.group || 'more' ) === group.key
							);
							if ( ! items.length ) {
								return null;
							}
							return (
								<div
									key={ group.key }
									className="formline-picker__group"
									role="group"
									aria-label={ group.label }
								>
									<p className="formline-caps">
										{ group.label }
									</p>
									<div className="formline-picker__grid">
										{ items.map( ( meta ) => {
											const isActive =
												current &&
												current.type === meta.type;
											return (
												// Combobox pattern: focus stays in the search input and
												// aria-activedescendant points here, so options are not tabbable.
												// eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/interactive-supports-focus
												<div
													key={ meta.type }
													id={ optionId( meta ) }
													role="option"
													aria-selected={ isActive }
													className={
														'formline-picker__item' +
														( isActive
															? ' is-active'
															: '' )
													}
													onMouseEnter={ () =>
														setActive(
															ordered.indexOf(
																meta
															)
														)
													}
													onMouseDown={ ( e ) =>
														e.preventDefault()
													}
													onClick={ () =>
														onInsert( meta )
													}
												>
													<Glyph dark={ isActive }>
														{ meta.glyph }
													</Glyph>
													<span>{ meta.title }</span>
												</div>
											);
										} ) }
									</div>
								</div>
							);
						} ) }
					</div>
					<div
						className="formline-picker__preview"
						aria-live="polite"
					>
						{ current && (
							<>
								<p className="formline-picker__preview-title">
									{ current.title }
								</p>
								<p className="formline-picker__preview-text">
									{ current.description }
								</p>
								<div className="formline-picker__sample formline-form-wrap">
									<FieldPreview
										field={ {
											...createField( current, [] ),
											width: '1/1',
										} }
									/>
								</div>
								<p className="formline-picker__hint">
									Press <kbd>↵</kbd>{ ' ' }
									{ anchorLabel
										? `to insert below “${ anchorLabel }”`
										: 'to add it at the end' }
								</p>
							</>
						) }
					</div>
				</div>
			</div>
		</div>
	);
}
