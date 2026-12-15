/**
 * Full-screen form builder.
 */
import { Button, Modal, Spinner } from '@wordpress/components';
import {
	useCallback,
	useEffect,
	useReducer,
	useRef,
	useState,
} from '@wordpress/element';

import {
	deleteForm,
	describeError,
	duplicateForm,
	getForm,
	getPresets,
	getSettings,
	saveForm,
} from '../api';
import { builderUrl, config, entriesUrl, shortcode, typeMeta } from '../config';
import { resolveStyle } from '../style';
import { applyFilters } from '../extensions';
import { fieldDisplayName, mapServerErrors } from '../schema';
import { copyText, downloadJson, isTyping } from '../utils';
import ErrorBox from '../components/ErrorBox';
import Toasts from '../components/Toasts';
import BuilderToolbar from './BuilderToolbar';
import Canvas from './Canvas';
import FieldPicker from './FieldPicker';
import PropertiesPanel from './PropertiesPanel';
import SettingsTab from './SettingsTab';
import StyleTab from './StyleTab';
import { HISTORY_LIMIT, initialState, isDirty, reducer } from './reducer';

let toastSeq = 0;

/**
 * @param {Object} props
 * @param {number} props.formId Form ID.
 */
export default function Builder( { formId } ) {
	const [ state, dispatch ] = useReducer( reducer, initialState );
	const [ loadError, setLoadError ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ saveError, setSaveError ] = useState( null ); // { message, technical, details, byField }
	const [ savedAt, setSavedAt ] = useState( 0 );
	const [ tab, setTab ] = useState( 'fields' );
	const [ meta, setMeta ] = useState( {} ); // pageUrl, previewUrl from the server.
	const [ presets, setPresets ] = useState( [] );
	const [ globals, setGlobals ] = useState( null );

	useEffect( () => {
		getPresets()
			.then( setPresets )
			.catch( () => setPresets( [] ) );
		getSettings()
			.then( setGlobals )
			.catch( () => setGlobals( null ) );
	}, [] );
	const [ picker, setPicker ] = useState( null ); // { anchorId } while open.
	const [ toasts, setToasts ] = useState( [] );
	const [ confirmDelete, setConfirmDelete ] = useState( false );
	const [ , forceTick ] = useState( 0 );

	const dirty = isDirty( state );
	const stateRef = useRef( state );
	stateRef.current = state;

	const load = useCallback( () => {
		setLoadError( null );
		getForm( formId )
			.then( ( form ) => {
				dispatch( { type: 'LOAD', form } );
				setMeta( {
					pageUrl: form.pageUrl,
					previewUrl: form.previewUrl,
				} );
			} )
			.catch( ( error ) =>
				setLoadError(
					describeError(
						error,
						'GET',
						`/formline/v1/forms/${ formId }`
					)
				)
			);
	}, [ formId ] );

	useEffect( load, [ load ] );

	// ---- Toasts -------------------------------------------------------------------------
	const dismiss = useCallback(
		( id ) => setToasts( ( list ) => list.filter( ( t ) => t.id !== id ) ),
		[]
	);
	const notify = useCallback( ( message, extra = {} ) => {
		const toast = { id: ++toastSeq, message, ...extra };
		setToasts( ( list ) => [ ...list.slice( -2 ), toast ] );
	}, [] );

	/**
	 * Toast with Undo that only reverts if nothing else changed since.
	 *
	 * @param {string} message Message.
	 */
	const notifyUndoable = ( message ) => {
		// Called right after a structural dispatch, which always adds one history step.
		const depth = Math.min(
			stateRef.current.past.length + 1,
			HISTORY_LIMIT
		);
		notify( message, {
			actionLabel: 'Undo',
			onAction: () => {
				// Only undo if that change is still the latest one.
				if ( stateRef.current.past.length === depth ) {
					dispatch( { type: 'UNDO' } );
				}
			},
		} );
	};

	// ---- Saving -------------------------------------------------------------------------
	const save = useCallback( async () => {
		const current = stateRef.current;
		if ( saving || ! current.form || ! isDirty( current ) ) {
			return;
		}
		const sent = {
			title: current.form.title,
			status: current.form.status,
			schema: current.form.schema,
		};
		setSaving( true );
		setSaveError( null );
		try {
			const form = await saveForm( formId, sent );
			dispatch( { type: 'SAVED', form, sent } );
			setMeta( { pageUrl: form.pageUrl, previewUrl: form.previewUrl } );
			setSavedAt( Date.now() );
			if ( current.saved.status !== form.status ) {
				notify(
					form.status === 'publish'
						? 'Published. The form now accepts submissions.'
						: 'Form turned off. Visitors no longer see it.'
				);
			}
		} catch ( error ) {
			const details = describeError(
				error,
				'PUT',
				`/formline/v1/forms/${ formId }`
			);
			const mapped = mapServerErrors(
				details.errors,
				sent.schema.fields
			);
			const fieldLines = Object.entries( mapped.byField ).map(
				( [ id, messages ] ) => {
					const field = sent.schema.fields.find(
						( f ) => f.id === id
					);
					return `${ field ? fieldDisplayName( field, typeMeta( field.type ) ) : id }: ${ messages.join( ' ' ) }`;
				}
			);
			setSaveError( {
				...details,
				details: [ ...fieldLines, ...mapped.general ],
				byField: mapped.byField,
			} );
		} finally {
			setSaving( false );
		}
	}, [ formId, saving, notify ] );

	// "Saved just now" fades to "Saved".
	useEffect( () => {
		if ( ! savedAt ) {
			return;
		}
		const timer = setTimeout( () => forceTick( ( n ) => n + 1 ), 10000 );
		return () => clearTimeout( timer );
	}, [ savedAt ] );

	// Warn before leaving with unsaved changes.
	useEffect( () => {
		const onBeforeUnload = ( event ) => {
			if ( isDirty( stateRef.current ) ) {
				event.preventDefault();
				event.returnValue = '';
			}
		};
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [] );

	// ---- Field actions --------------------------------------------------------------------
	const openPicker = useCallback( ( anchorId ) => {
		setTab( 'fields' );
		setPicker( {
			anchorId:
				anchorId === undefined ? stateRef.current.selectedId : anchorId,
		} );
	}, [] );

	const insert = ( typeInfo ) => {
		const fields = stateRef.current.form.schema.fields;
		const anchor =
			picker && picker.anchorId
				? fields.findIndex( ( f ) => f.id === picker.anchorId )
				: -1;
		dispatch( {
			type: 'ADD_FIELD',
			meta: typeInfo,
			index: anchor >= 0 ? anchor + 1 : fields.length,
		} );
		setPicker( null );
	};

	const removeField = ( field ) => {
		dispatch( { type: 'REMOVE_FIELD', id: field.id } );
		notifyUndoable(
			`Deleted “${ fieldDisplayName( field, typeMeta( field.type ) ) }”`
		);
	};

	const onMoved = ( field, other, position ) =>
		notifyUndoable(
			`Moved “${ fieldDisplayName( field, typeMeta( field.type ) ) }” ${ position } “${ fieldDisplayName( other, typeMeta( other.type ) ) }”`
		);

	// ---- Keyboard ---------------------------------------------------------------------------
	useEffect( () => {
		const onKeyDown = ( event ) => {
			const mod = event.metaKey || event.ctrlKey;
			const key = event.key.toLowerCase();

			if ( mod && key === 's' ) {
				event.preventDefault();
				save();
				return;
			}
			if (
				isTyping( event ) ||
				document.querySelector( '.components-modal__frame' )
			) {
				return; // Let inputs keep their native undo and typing.
			}
			if ( mod && key === 'z' ) {
				event.preventDefault();
				dispatch( { type: event.shiftKey ? 'REDO' : 'UNDO' } );
			} else if ( mod && key === 'y' ) {
				event.preventDefault();
				dispatch( { type: 'REDO' } );
			} else if ( event.key === '/' && ! mod && ! picker ) {
				event.preventDefault();
				openPicker();
			} else if (
				event.key === 'Escape' &&
				! picker &&
				stateRef.current.selectedId
			) {
				dispatch( { type: 'SELECT', id: null } );
			}
		};
		window.addEventListener( 'keydown', onKeyDown );
		return () => window.removeEventListener( 'keydown', onKeyDown );
	}, [ save, picker, openPicker ] );

	// ---- Overflow actions --------------------------------------------------------------------
	const actions = {
		entriesHref: entriesUrl( formId ),
		copyPageLink: async () =>
			notify(
				( await copyText( meta.pageUrl || '' ) )
					? 'Page link copied'
					: 'Couldn’t copy the link.'
			),
		copyShortcode: async () =>
			notify(
				( await copyText( shortcode( formId ) ) )
					? 'Shortcode copied'
					: 'Couldn’t copy. Open Settings to select it.'
			),
		exportJson: () =>
			downloadJson( `form-${ formId }.json`, state.form.schema ),
		duplicate: async () => {
			try {
				const copy = await duplicateForm( formId );
				notify( `Duplicated as “${ copy.title }”`, {
					actionLabel: 'Open',
					onAction: () =>
						window.location.assign( builderUrl( copy.id ) ),
				} );
			} catch ( error ) {
				notify(
					describeError(
						error,
						'POST',
						`/formline/v1/forms/${ formId }/duplicate`
					).message
				);
			}
		},
		remove: () => setConfirmDelete( true ),
	};

	const trash = async () => {
		try {
			await deleteForm( formId );
			dispatch( { type: 'LOAD', form: state.form } ); // Clear "dirty" so leaving doesn't prompt.
			window.location.assign( config.formsUrl );
		} catch ( error ) {
			setConfirmDelete( false );
			notify(
				describeError(
					error,
					'DELETE',
					`/formline/v1/forms/${ formId }`
				).message
			);
		}
	};

	// ---- Render ------------------------------------------------------------------------------
	if ( loadError ) {
		return (
			<div className="formline-builder formline-builder--center">
				<div className="formline-load-error">
					<h1 className="formline-title">
						This form couldn’t be opened
					</h1>
					<ErrorBox { ...loadError } onRetry={ load } />
					<a href={ config.formsUrl }>← Back to forms</a>
				</div>
			</div>
		);
	}

	if ( ! state.form ) {
		return (
			<div
				className="formline-builder formline-builder--center"
				aria-busy="true"
			>
				<Spinner />
			</div>
		);
	}

	let saveState = 'saved';
	if ( saving ) {
		saveState = 'saving';
	} else if ( saveError && dirty ) {
		saveState = 'error';
	} else if ( dirty ) {
		saveState = 'dirty';
	} else if ( savedAt && Date.now() - savedAt < 10000 ) {
		saveState = 'savedNow';
	}

	const fields = state.form.schema.fields;
	const resolvedStyle = resolveStyle(
		state.form.schema.style || {},
		presets
	);
	const presetTitle = (
		presets.find( ( p ) => p.id === resolvedStyle.preset ) || {}
	).title;
	const selected =
		fields.find( ( field ) => field.id === state.selectedId ) || null;
	const fieldErrors = ( saveError && saveError.byField ) || {};
	const anchor =
		picker && picker.anchorId
			? fields.find( ( f ) => f.id === picker.anchorId )
			: null;

	// Extensions (Pro) can edit selections that aren't fields, e.g. a welcome or ending screen.
	const customPanel = selected
		? null
		: applyFilters( 'formline.builder.panel', null, {
				selectedId: state.selectedId,
				schema: state.form.schema,
				dispatch,
			} );

	return (
		<div className="formline-builder">
			<BuilderToolbar
				form={ state.form }
				saveState={ saveState }
				canSave={ dirty && ! saving }
				tab={ tab }
				onTab={ setTab }
				onTitle={ ( title ) =>
					dispatch( { type: 'SET_TITLE', title } )
				}
				onSave={ save }
				actions={ actions }
				previewUrl={ meta.previewUrl }
				pageUrl={ meta.pageUrl }
			/>

			{ saveError && dirty && (
				<div className="formline-save-error">
					<ErrorBox
						{ ...saveError }
						onRetry={ save }
						retryLabel="Retry"
					/>
				</div>
			) }

			{ tab === 'fields' || tab === 'style' ? (
				<div className="formline-workspace">
					{ applyFilters(
						'formline.builder.canvas',
						<Canvas
							schema={ state.form.schema }
							style={ resolvedStyle }
							presetTitle={ presetTitle }
							selectedId={ state.selectedId }
							fieldErrors={ fieldErrors }
							dispatch={ dispatch }
							openPicker={ openPicker }
							onDelete={ removeField }
							onMoved={ onMoved }
						/>,
						{
							schema: state.form.schema,
							style: resolvedStyle,
							selectedId: state.selectedId,
							dispatch,
							openPicker,
						}
					) }
					<aside
						className="formline-panel"
						aria-label={
							tab === 'style' ? 'Style' : 'Field properties'
						}
					>
						{ tab === 'style' && (
							<StyleTab
								style={ state.form.schema.style }
								presets={ presets }
								dispatch={ dispatch }
							/>
						) }
						{ tab === 'fields' && selected && (
							<PropertiesPanel
								key={ selected.id }
								schema={ state.form.schema }
								field={ selected }
								meta={ typeMeta( selected.type ) }
								errors={ fieldErrors[ selected.id ] }
								update={ ( patch ) =>
									dispatch( {
										type: 'UPDATE_FIELD',
										id: selected.id,
										patch,
									} )
								}
								onDuplicate={ () =>
									dispatch( {
										type: 'DUPLICATE_FIELD',
										id: selected.id,
									} )
								}
								onDelete={ () => removeField( selected ) }
							/>
						) }
						{ tab === 'fields' && ! selected && customPanel }
						{ tab === 'fields' && ! selected && ! customPanel && (
							<div className="formline-panel__empty">
								<p className="formline-t-heading">
									No field selected
								</p>
								<p className="formline-help">
									Click a field in the form to edit it, or
									press <kbd>/</kbd> to add one.
								</p>
								<p className="formline-help formline-shortcuts">
									<kbd>Ctrl</kbd>+<kbd>S</kbd> update ·{ ' ' }
									<kbd>Ctrl</kbd>+<kbd>Z</kbd> undo ·{ ' ' }
									<kbd>Space</kbd> on a field to move it
								</p>
							</div>
						) }
					</aside>
				</div>
			) : (
				<div className="formline-workspace formline-workspace--settings">
					<SettingsTab
						form={ state.form }
						meta={ meta }
						globals={ globals }
						dispatch={ dispatch }
						notify={ notify }
						goToFields={ () => setTab( 'fields' ) }
					/>
				</div>
			) }

			{ picker && (
				<FieldPicker
					anchorLabel={
						anchor
							? fieldDisplayName(
									anchor,
									typeMeta( anchor.type )
								)
							: ''
					}
					onClose={ () => setPicker( null ) }
					onInsert={ insert }
				/>
			) }

			{ confirmDelete && (
				<Modal
					title="Move this form to the trash?"
					onRequestClose={ () => setConfirmDelete( false ) }
					size="small"
				>
					<p>
						“{ state.form.title || 'Untitled form' }” will stop
						showing on your site. Its entries are kept.
					</p>
					<div className="formline-modal-actions">
						<Button
							variant="tertiary"
							onClick={ () => setConfirmDelete( false ) }
						>
							Cancel
						</Button>
						<Button
							variant="primary"
							isDestructive
							onClick={ trash }
						>
							Move to trash
						</Button>
					</div>
				</Modal>
			) }

			<Toasts toasts={ toasts } dismiss={ dismiss } />
		</div>
	);
}
