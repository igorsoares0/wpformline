/**
 * "Forms" screen inside wp-admin: the list of forms and the New form action.
 * Template library, sparklines and unread counts arrive with phase 3.
 */
import {
	Button,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	SearchControl,
} from '@wordpress/components';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { moreHorizontal } from '@wordpress/icons';

import {
	createForm,
	deleteForm,
	describeError,
	duplicateForm,
	listForms,
} from '../api';
import { builderUrl, entriesUrl, shortcode } from '../config';
import { emptySchema } from '../schema';
import { copyText, relativeDate } from '../utils';
import ErrorBox from '../components/ErrorBox';
import PluginNav from '../components/PluginNav';
import TemplateLibrary from './TemplateLibrary';
import Toasts from '../components/Toasts';

let toastSeq = 0;

const FILTERS = [
	{ key: 'all', label: 'All' },
	{ key: 'publish', label: 'Active' },
	{ key: 'draft', label: 'Inactive' },
];

function SkeletonRows() {
	return [ 0, 1, 2 ].map( ( i ) => (
		<tr key={ i } className="formline-skeleton-row" aria-hidden="true">
			<td colSpan={ 5 }>
				<span className="formline-skeleton" />
			</td>
		</tr>
	) );
}

export default function FormsList() {
	const [ forms, setForms ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ filter, setFilter ] = useState( 'all' );
	const [ search, setSearch ] = useState( '' );
	const [ creating, setCreating ] = useState( false );
	const [ library, setLibrary ] = useState( false );
	const [ toasts, setToasts ] = useState( [] );

	const notify = ( message, extra = {} ) =>
		setToasts( ( list ) => [
			...list.slice( -2 ),
			{ id: ++toastSeq, message, ...extra },
		] );
	const dismiss = useCallback(
		( id ) => setToasts( ( list ) => list.filter( ( t ) => t.id !== id ) ),
		[]
	);

	const load = useCallback( () => {
		setError( null );
		listForms()
			.then( setForms )
			.catch( ( e ) =>
				setError( describeError( e, 'GET', '/formline/v1/forms' ) )
			);
	}, [] );

	useEffect( load, [ load ] );

	const visible = useMemo( () => {
		if ( ! forms ) {
			return [];
		}
		const q = search.trim().toLowerCase();
		return forms.filter(
			( form ) =>
				( filter === 'all' || form.status === filter ) &&
				( ! q || form.title.toLowerCase().includes( q ) )
		);
	}, [ forms, filter, search ] );

	const counts = useMemo( () => {
		const list = forms || [];
		return {
			all: list.length,
			publish: list.filter( ( f ) => f.status === 'publish' ).length,
			draft: list.filter( ( f ) => f.status === 'draft' ).length,
		};
	}, [ forms ] );

	const newForm = () => setLibrary( true );

	const createFrom = async ( template ) => {
		setCreating( true );
		try {
			const form = await createForm(
				template
					? {
							title: template.title,
							status: 'draft',
							schema: template.schema,
						}
					: {
							title: 'Untitled form',
							status: 'draft',
							schema: emptySchema(),
						}
			);
			window.location.assign( builderUrl( form.id ) );
		} catch ( e ) {
			setCreating( false );
			notify( describeError( e, 'POST', '/formline/v1/forms' ).message );
		}
	};

	const duplicate = async ( form ) => {
		try {
			const copy = await duplicateForm( form.id );
			setForms( ( list ) => [
				{ ...copy, entries: 0, fieldCount: form.fieldCount },
				...list,
			] );
			notify( `Duplicated as “${ copy.title }”` );
		} catch ( e ) {
			notify(
				describeError(
					e,
					'POST',
					`/formline/v1/forms/${ form.id }/duplicate`
				).message
			);
		}
	};

	const trash = async ( form ) => {
		try {
			await deleteForm( form.id );
			setForms( ( list ) => list.filter( ( f ) => f.id !== form.id ) );
			notify(
				`Moved “${ form.title }” to the trash. Its entries are kept.`
			);
		} catch ( e ) {
			notify(
				describeError( e, 'DELETE', `/formline/v1/forms/${ form.id }` )
					.message
			);
		}
	};

	const totalEntries = ( forms || [] ).reduce(
		( sum, f ) => sum + ( f.entries || 0 ),
		0
	);

	return (
		<div className="formline-page">
			<PluginNav current="forms" />
			<header className="formline-page__header">
				<div>
					<h1 className="formline-display">Forms</h1>
					{ forms && (
						<p className="formline-secondary">
							{ counts.all }{ ' ' }
							{ counts.all === 1 ? 'form' : 'forms' } ·{ ' ' }
							{ totalEntries.toLocaleString() }{ ' ' }
							{ totalEntries === 1 ? 'entry' : 'entries' }
						</p>
					) }
				</div>
				<div className="formline-page__actions">
					<SearchControl
						__nextHasNoMarginBottom
						label="Search forms"
						value={ search }
						onChange={ setSearch }
					/>
					<Button
						variant="primary"
						className="formline-button-lg"
						onClick={ newForm }
						isBusy={ creating }
						disabled={ creating }
						accessibleWhenDisabled
					>
						New form
					</Button>
				</div>
			</header>

			{ error ? (
				<ErrorBox { ...error } onRetry={ load } />
			) : (
				<>
					<div
						className="formline-filters"
						role="tablist"
						aria-label="Filter forms"
					>
						{ FILTERS.map( ( item ) => (
							<button
								key={ item.key }
								type="button"
								role="tab"
								aria-selected={ filter === item.key }
								className={
									'formline-filter' +
									( filter === item.key ? ' is-active' : '' )
								}
								onClick={ () => setFilter( item.key ) }
							>
								{ item.label }{ ' ' }
								<span className="formline-mono">
									{ forms ? counts[ item.key ] : '' }
								</span>
							</button>
						) ) }
					</div>

					<div className="formline-surface formline-table-wrap">
						<table className="formline-table">
							<thead>
								<tr>
									<th scope="col">Name</th>
									<th scope="col">Status</th>
									<th scope="col" className="formline-num">
										Entries
									</th>
									<th scope="col">Edited</th>
									<th scope="col">
										<span className="screen-reader-text">
											Actions
										</span>
									</th>
								</tr>
							</thead>
							<tbody>
								{ ! forms && <SkeletonRows /> }
								{ forms &&
									visible.map( ( form ) => (
										<tr key={ form.id }>
											<td>
												<a
													className="formline-t-heading formline-row-link"
													href={ builderUrl(
														form.id
													) }
												>
													{ form.title ||
														'Untitled form' }
												</a>
												<div className="formline-secondary">
													<code className="formline-mono">
														{ shortcode( form.id ) }
													</code>{ ' ' }
													· { form.fieldCount }{ ' ' }
													{ form.fieldCount === 1
														? 'field'
														: 'fields' }
												</div>
											</td>
											<td>
												<span
													className={
														'formline-status is-' +
														form.status
													}
												>
													<span
														className="formline-dot"
														aria-hidden="true"
													/>
													{ form.status === 'publish'
														? 'Active'
														: 'Inactive' }
												</span>
											</td>
											<td className="formline-num formline-mono">
												<a
													className="formline-plain-link"
													href={ entriesUrl(
														form.id
													) }
												>
													{ (
														form.entries || 0
													).toLocaleString() }
												</a>
											</td>
											<td className="formline-secondary">
												{ relativeDate(
													form.modified
												) }
											</td>
											<td className="formline-row-actions">
												<DropdownMenu
													icon={ moreHorizontal }
													label={ `Actions for ${ form.title }` }
													popoverProps={ {
														placement: 'bottom-end',
													} }
												>
													{ ( { onClose } ) => (
														<>
															<MenuGroup>
																<MenuItem
																	href={ builderUrl(
																		form.id
																	) }
																>
																	Edit
																</MenuItem>
																<MenuItem
																	onClick={ async () => {
																		onClose();
																		notify(
																			( await copyText(
																				shortcode(
																					form.id
																				)
																			) )
																				? 'Shortcode copied'
																				: 'Couldn’t copy the shortcode.'
																		);
																	} }
																>
																	Copy
																	shortcode
																</MenuItem>
																<MenuItem
																	onClick={ () => {
																		onClose();
																		duplicate(
																			form
																		);
																	} }
																>
																	Duplicate
																</MenuItem>
															</MenuGroup>
															<MenuGroup>
																<MenuItem
																	isDestructive
																	onClick={ () => {
																		onClose();
																		trash(
																			form
																		);
																	} }
																>
																	Move to
																	trash
																</MenuItem>
															</MenuGroup>
														</>
													) }
												</DropdownMenu>
											</td>
										</tr>
									) ) }
								{ forms && visible.length === 0 && (
									<tr>
										<td
											colSpan={ 5 }
											className="formline-empty-row"
										>
											{ forms.length === 0 ? (
												<>
													<p className="formline-t-heading">
														No forms yet
													</p>
													<p className="formline-secondary">
														Build your first one. It
														takes a minute.
													</p>
													<Button
														variant="primary"
														onClick={ newForm }
														disabled={ creating }
													>
														New form
													</Button>
												</>
											) : (
												<p className="formline-secondary">
													No forms match “
													{ search ||
														FILTERS.find(
															( f ) =>
																f.key === filter
														).label }
													”.
												</p>
											) }
										</td>
									</tr>
								) }
							</tbody>
						</table>
					</div>

					<p className="formline-secondary formline-page__foot">
						Embed a form by pasting its shortcode into any page or
						post. A Gutenberg block is on the way.
					</p>
				</>
			) }

			{ library && (
				<TemplateLibrary
					onClose={ () => setLibrary( false ) }
					onCreate={ createFrom }
				/>
			) }

			<Toasts toasts={ toasts } dismiss={ dismiss } />
		</div>
	);
}
