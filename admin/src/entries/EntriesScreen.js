/**
 * Entries screen: pick a form, filter by status, search any answer, bulk actions,
 * a detail panel and CSV export.
 */
import {
	Button,
	CheckboxControl,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	Modal,
	SearchControl,
	Tooltip,
} from '@wordpress/components';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import {
	Icon,
	chevronDown,
	download,
	starEmpty,
	starFilled,
	trash as trashIcon,
} from '@wordpress/icons';

import {
	bulkEntries,
	deleteEntry,
	describeError,
	getForm,
	listEntries,
	listForms,
	updateEntry,
} from '../api';
import { builderUrl, config, shortcode } from '../config';
import { relativeDate } from '../utils';
import ErrorBox from '../components/ErrorBox';
import { applyFilters } from '../extensions';
import PluginNav from '../components/PluginNav';
import Toasts from '../components/Toasts';

const PER_PAGE = 25;
let toastSeq = 0;

const VIEWS = [
	{ key: 'all', label: 'All' },
	{ key: 'unread', label: 'Unread' },
	{ key: 'starred', label: 'Starred' },
	{ key: 'spam', label: 'Spam' },
	{ key: 'trash', label: 'Trash' },
];

const LAYOUT_TYPES = [ 'heading', 'image', 'html', 'divider' ];

/**
 * Display text for a stored value, using option labels for choice fields.
 *
 * @param {Object} field Field definition.
 * @param {*}      value Stored value.
 * @return {string} Text.
 */
export function formatValue( field, value ) {
	if ( value === undefined || value === null ) {
		return '';
	}
	const list = ( Array.isArray( value ) ? value : [ value ] ).map( ( item ) =>
		// Structured values (e.g. uploaded files) show their name.
		item && typeof item === 'object' ? item.name || '' : item
	);
	if ( field && Array.isArray( field.options ) ) {
		return list
			.map( ( item ) => {
				const option = field.options.find(
					( o ) => String( o.value ) === String( item )
				);
				return option ? option.label : String( item );
			} )
			.join( ', ' );
	}
	return list.map( String ).join( ', ' );
}

/**
 * "Chrome on macOS" from a user agent (good enough for a glance; the raw string is in the tooltip).
 *
 * @param {string} ua User agent.
 * @return {string} Summary.
 */
function browserName( ua ) {
	if ( ! ua ) {
		return '';
	}
	const browser =
		( /Edg\//.test( ua ) && 'Edge' ) ||
		( /Firefox\//.test( ua ) && 'Firefox' ) ||
		( /Chrome\//.test( ua ) && 'Chrome' ) ||
		( /Safari\//.test( ua ) && 'Safari' ) ||
		'Browser';
	const os =
		( /iPhone|iPad/.test( ua ) && 'iOS' ) ||
		( /Android/.test( ua ) && 'Android' ) ||
		( /Mac OS X/.test( ua ) && 'macOS' ) ||
		( /Windows/.test( ua ) && 'Windows' ) ||
		( /Linux/.test( ua ) && 'Linux' ) ||
		'';
	return os ? `${ browser } on ${ os }` : browser;
}

function pathOf( url ) {
	try {
		const u = new window.URL( url );
		return u.pathname + u.search;
	} catch {
		return url || '';
	}
}

function EntryDetail( { entry, fields, onStar, onStatus, onDelete } ) {
	const valueFields = fields.filter(
		( f ) => ! LAYOUT_TYPES.includes( f.type )
	);
	const titleField = valueFields.find( ( f ) => f.type === 'text' );
	const emailField = valueFields.find( ( f ) => f.type === 'email' );
	const title = titleField
		? formatValue( titleField, entry.values[ titleField.id ] )
		: '';
	const email = emailField ? entry.values[ emailField.id ] : '';
	const received = new Date( entry.createdAt );
	const inTrash = entry.status === 'trash';

	return (
		<aside
			className="formline-entry-detail formline-surface"
			aria-label={ `Entry ${ entry.id }` }
		>
			<div className="formline-entry-detail__head">
				<p className="formline-mono formline-muted">
					Entry #{ entry.id }
				</p>
				<div className="formline-entry-detail__actions">
					<Tooltip text={ entry.starred ? 'Unstar' : 'Star' }>
						<button
							type="button"
							className="formline-icon-button"
							aria-label={ entry.starred ? 'Unstar' : 'Star' }
							aria-pressed={ entry.starred }
							onClick={ onStar }
						>
							<Icon
								icon={ entry.starred ? starFilled : starEmpty }
								size={ 20 }
							/>
						</button>
					</Tooltip>
					{ entry.status === 'read' && (
						<Button
							variant="tertiary"
							size="compact"
							onClick={ () => onStatus( 'new' ) }
						>
							Mark unread
						</Button>
					) }
					<Button
						variant="tertiary"
						size="compact"
						onClick={ () => window.print() }
					>
						Print
					</Button>
					<Tooltip
						text={
							inTrash ? 'Delete permanently' : 'Move to trash'
						}
					>
						<button
							type="button"
							className="formline-icon-button"
							aria-label={
								inTrash ? 'Delete permanently' : 'Move to trash'
							}
							onClick={
								inTrash ? onDelete : () => onStatus( 'trash' )
							}
						>
							<Icon icon={ trashIcon } size={ 20 } />
						</button>
					</Tooltip>
				</div>
			</div>
			<h2 className="formline-entry-detail__title">
				{ title || `Entry #${ entry.id }` }
			</h2>
			<p className="formline-secondary">
				{ email && (
					<a
						href={ `mailto:${ email }` }
						className="formline-entry-detail__email"
					>
						{ email }
					</a>
				) }{ ' ' }
				{ received.toLocaleString( undefined, {
					dateStyle: 'medium',
					timeStyle: 'short',
				} ) }
			</p>

			<dl className="formline-entry-detail__answers">
				{ valueFields.map( ( field ) => {
					const text = formatValue( field, entry.values[ field.id ] );
					// Extensions can render richer answers (e.g. download links for files).
					const custom = applyFilters(
						'formline.entries.answer',
						null,
						field,
						entry.values[ field.id ],
						entry
					);
					return (
						<div
							key={ field.id }
							className="formline-entry-detail__answer"
						>
							<dt>{ field.label || field.name }</dt>
							<dd>
								{ custom || text || (
									<span className="formline-muted">—</span>
								) }
							</dd>
						</div>
					);
				} ) }
			</dl>

			<div className="formline-entry-detail__meta formline-secondary">
				<p>
					{ entry.sourceUrl && (
						<>
							From{ ' ' }
							<code className="formline-mono">
								{ pathOf( entry.sourceUrl ) }
							</code>
						</>
					) }
					{ entry.userAgent && (
						<span title={ entry.userAgent }>
							{ ' ' }
							· { browserName( entry.userAgent ) }
						</span>
					) }
				</p>
				{ entry.notificationStatus === 'sent' && (
					<p>Notification sent</p>
				) }
				{ entry.notificationStatus === 'failed' && (
					<p className="formline-warn">
						Notification failed. Check that your site can send email
						(Settings › Email).
					</p>
				) }
			</div>

			{ applyFilters( 'formline.entries.detail', null, entry, fields ) }

			<div className="formline-entry-detail__notes">
				<span>Private notes for your team</span>
				<span className="formline-pro">Pro</span>
			</div>
		</aside>
	);
}

/**
 * @param {Object} props
 * @param {number} props.initialFormId Form from the URL (0 = most recent).
 * @param {string} props.initialView   View from the URL.
 */
export default function EntriesScreen( { initialFormId, initialView } ) {
	const [ forms, setForms ] = useState( null );
	const [ formId, setFormId ] = useState( initialFormId );
	const [ schema, setSchema ] = useState( null );
	const [ view, setView ] = useState(
		VIEWS.some( ( v ) => v.key === initialView ) ? initialView : 'all'
	);
	const [ search, setSearch ] = useState( '' );
	const [ query, setQuery ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ selected, setSelected ] = useState( [] );
	const [ openId, setOpenId ] = useState( null );
	const [ confirm, setConfirm ] = useState( null ); // { ids, label }
	const [ toasts, setToasts ] = useState( [] );

	const notify = ( message ) =>
		setToasts( ( list ) => [
			...list.slice( -2 ),
			{ id: ++toastSeq, message },
		] );
	const dismiss = useCallback(
		( id ) => setToasts( ( list ) => list.filter( ( t ) => t.id !== id ) ),
		[]
	);

	// Forms for the selector; default to the first (most recently edited).
	useEffect( () => {
		listForms()
			.then( ( list ) => {
				setForms( list );
				if ( ! initialFormId && list.length ) {
					setFormId( list[ 0 ].id );
				}
			} )
			.catch( ( e ) =>
				setError( describeError( e, 'GET', '/formline/v1/forms' ) )
			);
	}, [ initialFormId ] );

	useEffect( () => {
		if ( ! formId ) {
			return;
		}
		setSchema( null );
		getForm( formId )
			.then( ( form ) => setSchema( form.schema ) )
			.catch( ( e ) =>
				setError(
					describeError( e, 'GET', `/formline/v1/forms/${ formId }` )
				)
			);
	}, [ formId ] );

	// Debounce the search box.
	useEffect( () => {
		const timer = setTimeout( () => {
			setQuery( search );
			setPage( 1 );
		}, 300 );
		return () => clearTimeout( timer );
	}, [ search ] );

	const load = useCallback( () => {
		if ( ! formId ) {
			return;
		}
		setError( null );
		listEntries( { formId, view, search: query, page, perPage: PER_PAGE } )
			.then( ( result ) => {
				setData( result );
				setSelected( ( ids ) =>
					ids.filter( ( id ) =>
						result.items.some( ( item ) => item.id === id )
					)
				);
			} )
			.catch( ( e ) =>
				setError( describeError( e, 'GET', '/formline/v1/entries' ) )
			);
	}, [ formId, view, query, page ] );

	useEffect( load, [ load ] );

	// Keep the URL shareable.
	useEffect( () => {
		if ( ! formId ) {
			return;
		}
		const url = new window.URL( window.location.href );
		url.searchParams.set( 'form', String( formId ) );
		url.searchParams.set( 'view', view );
		window.history.replaceState( null, '', url );
	}, [ formId, view ] );

	const fields = useMemo( () => ( schema ? schema.fields : [] ), [ schema ] );
	const columns = useMemo(
		() =>
			fields
				.filter(
					( f ) =>
						! LAYOUT_TYPES.includes( f.type ) && f.type !== 'hidden'
				)
				.slice( 0, 4 ),
		[ fields ]
	);
	const form = forms && forms.find( ( f ) => f.id === formId );
	const items = data ? data.items : [];
	const open = items.find( ( item ) => item.id === openId ) || null;

	const replaceItem = ( entry ) =>
		setData(
			( current ) =>
				current && {
					...current,
					items: current.items.map( ( item ) =>
						item.id === entry.id ? entry : item
					),
				}
		);

	const openEntry = async ( entry ) => {
		setOpenId( entry.id );
		if ( entry.status === 'new' ) {
			// Opening an entry marks it as read.
			replaceItem( { ...entry, status: 'read' } );
			try {
				await updateEntry( entry.id, { status: 'read' } );
				setData(
					( current ) =>
						current && {
							...current,
							counts: {
								...current.counts,
								unread: Math.max(
									0,
									current.counts.unread - 1
								),
							},
						}
				);
			} catch {
				replaceItem( entry );
			}
		}
	};

	const patch = async ( entry, changes, message ) => {
		try {
			const updated = await updateEntry( entry.id, changes );
			if ( changes.status && changes.status !== entry.status ) {
				load();
				if (
					openId === entry.id &&
					( changes.status === 'trash' || changes.status === 'spam' )
				) {
					setOpenId( null );
				}
			} else {
				replaceItem( updated );
				load();
			}
			if ( message ) {
				notify( message );
			}
		} catch ( e ) {
			notify(
				describeError(
					e,
					'PATCH',
					`/formline/v1/entries/${ entry.id }`
				).message
			);
		}
	};

	const runBulk = async ( action, ids = selected ) => {
		try {
			const result = await bulkEntries( ids, action );
			const labels = {
				read: 'marked as read',
				unread: 'marked as unread',
				spam: 'moved to spam',
				not_spam: 'restored from spam',
				trash: 'moved to trash',
				restore: 'restored',
				delete: 'deleted permanently',
			};
			notify(
				`${ result.affected } ${ result.affected === 1 ? 'entry' : 'entries' } ${ labels[ action ] || 'updated' }`
			);
			setSelected( [] );
			if (
				ids.includes( openId ) &&
				[ 'spam', 'trash', 'delete', 'restore', 'not_spam' ].includes(
					action
				)
			) {
				setOpenId( null );
			}
			load();
		} catch ( e ) {
			notify(
				describeError( e, 'POST', '/formline/v1/entries/bulk' ).message
			);
		}
	};

	const exportUrl = () => {
		const params = new URLSearchParams( {
			form_id: String( formId ),
			view,
			search: query,
			_wpnonce: config.restNonce,
		} );
		selected.forEach( ( id ) => params.append( 'ids[]', String( id ) ) );
		return `${ config.restUrl }formline/v1/entries/export?${ params }`;
	};

	const allChecked =
		items.length > 0 &&
		items.every( ( item ) => selected.includes( item.id ) );
	const counts = data ? data.counts : null;

	// ---- No forms at all --------------------------------------------------------------------
	if ( forms && forms.length === 0 ) {
		return (
			<div className="formline-page">
				<PluginNav current="entries" />
				<div className="formline-surface formline-empty-state">
					<p className="formline-t-heading">No forms yet</p>
					<p className="formline-secondary">
						Entries show up here once someone submits one of your
						forms.
					</p>
					<Button variant="primary" href={ config.formsUrl }>
						Create a form
					</Button>
				</div>
			</div>
		);
	}

	let bulkActions = [
		{ label: 'Mark as read', run: () => runBulk( 'read' ) },
		{ label: 'Spam', run: () => runBulk( 'spam' ) },
		{ label: 'Move to trash', run: () => runBulk( 'trash' ) },
	];
	if ( view === 'trash' || view === 'spam' ) {
		bulkActions = [
			view === 'trash'
				? { label: 'Restore', run: () => runBulk( 'restore' ) }
				: { label: 'Not spam', run: () => runBulk( 'not_spam' ) },
			{
				label: 'Delete permanently',
				run: () => setConfirm( { ids: selected } ),
			},
		];
	}

	const bulkBar = (
		<div
			className="formline-bulk-bar"
			role="toolbar"
			aria-label="Bulk actions"
		>
			<span>{ selected.length } selected</span>
			{ bulkActions.map( ( action ) => (
				<button
					key={ action.label }
					type="button"
					onClick={ action.run }
				>
					{ action.label }
				</button>
			) ) }
			<a className="formline-bulk-bar__export" href={ exportUrl() }>
				Export selected
			</a>
			<button
				type="button"
				className="formline-bulk-bar__close"
				aria-label="Clear selection"
				onClick={ () => setSelected( [] ) }
			>
				×
			</button>
		</div>
	);

	const emptyMessage = () => {
		if ( query ) {
			return (
				<p className="formline-secondary">
					No entries match “{ query }”.
				</p>
			);
		}
		if ( view !== 'all' || ! counts || counts.all > 0 ) {
			return <p className="formline-secondary">Nothing here.</p>;
		}
		return (
			<>
				<p className="formline-t-heading">No entries yet</p>
				<p className="formline-secondary">
					Share the form: paste{ ' ' }
					<code className="formline-mono">
						{ shortcode( formId ) }
					</code>{ ' ' }
					into a page
					{ form && form.pageUrl && (
						<>
							{ ' ' }
							or send people to{ ' ' }
							<a href={ form.pageUrl }>its own page</a>
						</>
					) }
					.
				</p>
				<Button variant="secondary" href={ builderUrl( formId ) }>
					Open in builder
				</Button>
			</>
		);
	};

	return (
		<div className="formline-page formline-page--wide">
			<PluginNav current="entries" />

			<header className="formline-page__header">
				<div>
					{ forms && form ? (
						<DropdownMenu
							label="Choose a form"
							popoverProps={ { placement: 'bottom-start' } }
							toggleProps={ {
								className: 'formline-form-switch',
								children: (
									<>
										<span className="formline-display">
											{ form.title || 'Untitled form' }
										</span>
										<Icon
											icon={ chevronDown }
											size={ 28 }
										/>
									</>
								),
							} }
							icon={ null }
						>
							{ ( { onClose } ) => (
								<MenuGroup>
									{ forms.map( ( item ) => (
										<MenuItem
											key={ item.id }
											isSelected={ item.id === formId }
											role="menuitemradio"
											onClick={ () => {
												setFormId( item.id );
												setPage( 1 );
												setSelected( [] );
												setOpenId( null );
												onClose();
											} }
										>
											{ item.title || 'Untitled form' }
										</MenuItem>
									) ) }
								</MenuGroup>
							) }
						</DropdownMenu>
					) : (
						<h1 className="formline-display">Entries</h1>
					) }
					{ counts && (
						<p className="formline-secondary">
							{ counts.all.toLocaleString() }{ ' ' }
							{ counts.all === 1 ? 'entry' : 'entries' } ·{ ' ' }
							{ counts.unread } unread
							{ counts.latest
								? ` · last one ${ relativeDate( counts.latest ).toLowerCase() }`
								: '' }
						</p>
					) }
				</div>
				<div className="formline-page__actions">
					<SearchControl
						__nextHasNoMarginBottom
						label="Search entries"
						placeholder="Search name, email, any answer"
						value={ search }
						onChange={ setSearch }
					/>
					<Button
						variant="secondary"
						className="formline-button-lg"
						icon={ download }
						href={ formId ? exportUrl() : undefined }
						disabled={ ! formId }
					>
						Export CSV
					</Button>
				</div>
			</header>

			{ error && <ErrorBox { ...error } onRetry={ load } /> }

			{ selected.length > 0 ? (
				bulkBar
			) : (
				<div
					className="formline-filters"
					role="tablist"
					aria-label="Entry status"
				>
					{ VIEWS.map( ( item ) => (
						<button
							key={ item.key }
							type="button"
							role="tab"
							aria-selected={ view === item.key }
							className={
								'formline-filter' +
								( view === item.key ? ' is-active' : '' )
							}
							onClick={ () => {
								setView( item.key );
								setPage( 1 );
								setOpenId( null );
							} }
						>
							{ item.label }{ ' ' }
							<span className="formline-mono">
								{ counts ? counts[ item.key ] : '' }
							</span>
						</button>
					) ) }
				</div>
			) }

			<div
				className={
					'formline-entries-layout' + ( open ? ' has-detail' : '' )
				}
			>
				<div className="formline-surface formline-table-wrap">
					<table className="formline-table formline-entries-table">
						<thead>
							<tr>
								<th className="formline-col-check">
									<CheckboxControl
										__nextHasNoMarginBottom
										aria-label="Select all on this page"
										checked={ allChecked }
										onChange={ ( on ) =>
											setSelected(
												on
													? items.map(
															( item ) => item.id
														)
													: []
											)
										}
									/>
								</th>
								<th className="formline-col-star">
									<span className="screen-reader-text">
										Starred
									</span>
								</th>
								{ columns.map( ( field ) => (
									<th key={ field.id } scope="col">
										{ field.label || field.name }
									</th>
								) ) }
								<th scope="col" className="formline-num">
									Received
								</th>
							</tr>
						</thead>
						<tbody>
							{ ! data &&
								[ 0, 1, 2, 3 ].map( ( i ) => (
									<tr
										key={ i }
										className="formline-skeleton-row"
										aria-hidden="true"
									>
										<td colSpan={ columns.length + 3 }>
											<span className="formline-skeleton" />
										</td>
									</tr>
								) ) }
							{ data &&
								items.map( ( entry ) => (
									<tr
										key={ entry.id }
										className={ [
											entry.status === 'new' &&
												'is-unread',
											entry.id === openId && 'is-open',
										]
											.filter( Boolean )
											.join( ' ' ) }
										onClick={ () => openEntry( entry ) }
									>
										<td
											className="formline-col-check"
											onClick={ ( e ) =>
												e.stopPropagation()
											}
										>
											<CheckboxControl
												__nextHasNoMarginBottom
												aria-label={ `Select entry ${ entry.id }` }
												checked={ selected.includes(
													entry.id
												) }
												onChange={ ( on ) =>
													setSelected( ( ids ) =>
														on
															? [
																	...ids,
																	entry.id,
																]
															: ids.filter(
																	( id ) =>
																		id !==
																		entry.id
																)
													)
												}
											/>
										</td>
										<td className="formline-col-star">
											<button
												type="button"
												className={
													'formline-star' +
													( entry.starred
														? ' is-on'
														: '' )
												}
												aria-label={
													entry.starred
														? `Unstar entry ${ entry.id }`
														: `Star entry ${ entry.id }`
												}
												aria-pressed={ entry.starred }
												onClick={ ( e ) => {
													e.stopPropagation();
													patch( entry, {
														starred:
															! entry.starred,
													} );
												} }
											>
												<Icon
													icon={
														entry.starred
															? starFilled
															: starEmpty
													}
													size={ 20 }
												/>
											</button>
										</td>
										{ columns.map( ( field, index ) => (
											<td key={ field.id }>
												{ index === 0 &&
													entry.status === 'new' && (
														<span
															className="formline-unread-dot"
															aria-label="Unread"
														/>
													) }
												{ index === 0 ? (
													<button
														type="button"
														className="formline-row-open"
														onClick={ ( e ) => {
															e.stopPropagation();
															openEntry( entry );
														} }
													>
														{ formatValue(
															field,
															entry.values[
																field.id
															]
														) ||
															`Entry #${ entry.id }` }
													</button>
												) : (
													formatValue(
														field,
														entry.values[ field.id ]
													)
												) }
											</td>
										) ) }
										<td className="formline-num formline-secondary">
											{ relativeDate( entry.createdAt ) }
										</td>
									</tr>
								) ) }
							{ data && items.length === 0 && (
								<tr>
									<td
										colSpan={ columns.length + 3 }
										className="formline-empty-row"
									>
										{ emptyMessage() }
									</td>
								</tr>
							) }
						</tbody>
					</table>
					{ data && data.total > 0 && (
						<div className="formline-pagination">
							<span className="formline-secondary">
								{ ( page - 1 ) * PER_PAGE + 1 }–
								{ Math.min( page * PER_PAGE, data.total ) } of{ ' ' }
								{ data.total.toLocaleString() }
							</span>
							<div>
								<Button
									variant="secondary"
									size="compact"
									disabled={ page <= 1 }
									onClick={ () => setPage( page - 1 ) }
									accessibleWhenDisabled
								>
									Previous
								</Button>
								<Button
									variant="secondary"
									size="compact"
									disabled={ page >= data.pages }
									onClick={ () => setPage( page + 1 ) }
									accessibleWhenDisabled
								>
									Next
								</Button>
							</div>
						</div>
					) }
				</div>

				{ open && (
					<EntryDetail
						entry={ open }
						fields={ fields }
						onStar={ () =>
							patch( open, { starred: ! open.starred } )
						}
						onStatus={ ( status ) =>
							patch(
								open,
								{ status },
								{
									trash: 'Moved to trash',
									new: 'Marked as unread',
									read: 'Marked as read',
								}[ status ]
							)
						}
						onDelete={ () => setConfirm( { ids: [ open.id ] } ) }
					/>
				) }
			</div>

			{ confirm && (
				<Modal
					title="Delete permanently?"
					size="small"
					onRequestClose={ () => setConfirm( null ) }
				>
					<p>
						{ confirm.ids.length === 1
							? 'This entry'
							: `${ confirm.ids.length } entries` }{ ' ' }
						will be deleted for good. This can’t be undone.
					</p>
					<div className="formline-modal-actions">
						<Button
							variant="tertiary"
							onClick={ () => setConfirm( null ) }
						>
							Cancel
						</Button>
						<Button
							variant="primary"
							isDestructive
							onClick={ async () => {
								const ids = confirm.ids;
								setConfirm( null );
								if ( ids.length === 1 ) {
									try {
										await deleteEntry( ids[ 0 ] );
										notify( 'Entry deleted permanently' );
										setOpenId( null );
										setSelected( ( list ) =>
											list.filter(
												( id ) => id !== ids[ 0 ]
											)
										);
										load();
									} catch ( e ) {
										notify(
											describeError(
												e,
												'DELETE',
												'/formline/v1/entries'
											).message
										);
									}
								} else {
									runBulk( 'delete', ids );
								}
							} }
						>
							Delete permanently
						</Button>
					</div>
				</Modal>
			) }

			<Toasts toasts={ toasts } dismiss={ dismiss } />
		</div>
	);
}
