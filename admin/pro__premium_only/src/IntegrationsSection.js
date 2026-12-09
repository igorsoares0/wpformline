/**
 * Form settings › Integrations (Pro): webhooks, Mailchimp and Google Sheets.
 */
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';

import { config } from '../../src/config';
import Section from '../../src/components/Section';
import ConditionsEditor, { ruleSources, summarize } from './ConditionsEditor';

const control = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

const TYPES = {
	webhook: {
		label: 'Webhook',
		help: 'Posts every entry as JSON. Paste a Zapier “Catch Hook”, a Make webhook or your own URL.',
	},
	mailchimp: {
		label: 'Mailchimp',
		help: 'Adds or updates the person in a Mailchimp audience.',
	},
	sheets: {
		label: 'Google Sheets',
		help: 'Adds a row per entry to a spreadsheet.',
	},
};

const randomSecret = () =>
	Array.from( window.crypto.getRandomValues( new Uint8Array( 18 ) ), ( b ) =>
		b.toString( 16 ).padStart( 2, '0' )
	).join( '' );

function useProSettings() {
	const [ settings, setSettings ] = useState( null );
	useEffect( () => {
		apiFetch( { path: '/formline/v1/pro-settings' } ).then(
			setSettings,
			() => setSettings( {} )
		);
	}, [] );
	return settings;
}

function MailchimpConfig( { cfg, set, fields, pro } ) {
	const [ lists, setLists ] = useState( null );
	const [ error, setError ] = useState( '' );
	useEffect( () => {
		if ( pro && pro.has_mailchimp_api_key ) {
			apiFetch( {
				path: '/formline/v1/integrations/mailchimp/lists',
			} ).then( setLists, ( e ) => setError( e.message ) );
		}
	}, [ pro ] );
	if ( pro && ! pro.has_mailchimp_api_key ) {
		return (
			<p className="formline-warn-box">
				Add your Mailchimp API key in{ ' ' }
				<a href={ `${ config.settingsUrl }&section=integrations` }>
					Settings › Integrations
				</a>{ ' ' }
				first.
			</p>
		);
	}
	const named = fields.filter(
		( f ) =>
			f.name &&
			! [ 'heading', 'image', 'html', 'divider', 'page_break' ].includes(
				f.type
			)
	);
	const merge = cfg.mergeFields || {};
	return (
		<>
			{ error && <p className="formline-warn-box">{ error }</p> }
			<SelectControl
				{ ...control }
				label="Audience"
				value={ cfg.listId || '' }
				options={ [
					{
						label: lists ? 'Choose an audience…' : 'Loading…',
						value: '',
					},
					...( lists || [] ).map( ( l ) => ( {
						label: l.name,
						value: l.id,
					} ) ),
				] }
				onChange={ ( listId ) => set( { listId } ) }
			/>
			<SelectControl
				{ ...control }
				label="Email address from"
				value={ cfg.emailField || '' }
				options={ [
					{ label: 'Choose a field…', value: '' },
					...named
						.filter( ( f ) => f.type === 'email' )
						.map( ( f ) => ( {
							label: f.label || f.name,
							value: f.name,
						} ) ),
				] }
				onChange={ ( emailField ) => set( { emailField } ) }
			/>
			<div>
				<p className="formline-label-text">Merge fields</p>
				{ Object.entries( merge ).map( ( [ tag, field ], index ) => (
					<div
						key={ index }
						className="formline-row-2 formline-merge-row"
					>
						<TextControl
							{ ...control }
							className="formline-mono-input"
							label="Mailchimp tag"
							hideLabelFromVision
							value={ tag }
							onChange={ ( next ) => {
								const entries = Object.entries( merge ).map(
									( [ t, f ], i ) =>
										i === index
											? [ next.toUpperCase(), f ]
											: [ t, f ]
								);
								set( {
									mergeFields: Object.fromEntries( entries ),
								} );
							} }
						/>
						<SelectControl
							{ ...control }
							label="Field"
							hideLabelFromVision
							value={ field }
							options={ named.map( ( f ) => ( {
								label: f.label || f.name,
								value: f.name,
							} ) ) }
							onChange={ ( next ) =>
								set( {
									mergeFields: { ...merge, [ tag ]: next },
								} )
							}
						/>
					</div>
				) ) }
				<button
					type="button"
					className="formline-link-button formline-accent-link"
					onClick={ () =>
						set( {
							mergeFields: {
								...merge,
								[ Object.keys( merge ).length
									? `FIELD${ Object.keys( merge ).length + 1 }`
									: 'FNAME' ]: named[ 0 ]
									? named[ 0 ].name
									: '',
							},
						} )
					}
				>
					+ Map a merge field
				</button>
			</div>
			<ToggleControl
				__nextHasNoMarginBottom
				label="Double opt-in"
				help="Mailchimp emails new people to confirm before they’re subscribed."
				checked={ !! cfg.doubleOptIn }
				onChange={ ( doubleOptIn ) => set( { doubleOptIn } ) }
			/>
			<TextControl
				{ ...control }
				label="Tags"
				help="Separate tags with commas."
				value={ ( cfg.tags || [] ).join( ', ' ) }
				onChange={ ( v ) =>
					set( {
						tags: v
							.split( ',' )
							.map( ( t ) => t.trim() )
							.filter( Boolean ),
					} )
				}
			/>
		</>
	);
}

function SheetsConfig( { cfg, set, pro } ) {
	if ( pro && ! pro.google_client_email ) {
		return (
			<p className="formline-warn-box">
				Paste your Google service-account key in{ ' ' }
				<a href={ `${ config.settingsUrl }&section=integrations` }>
					Settings › Integrations
				</a>{ ' ' }
				first.
			</p>
		);
	}
	return (
		<>
			<TextControl
				{ ...control }
				label="Spreadsheet"
				placeholder="Paste the spreadsheet’s link"
				value={ cfg.spreadsheetId || '' }
				onChange={ ( spreadsheetId ) => set( { spreadsheetId } ) }
			/>
			<TextControl
				{ ...control }
				label="Sheet (tab) name"
				value={ cfg.sheet || 'Sheet1' }
				onChange={ ( sheet ) => set( { sheet } ) }
			/>
			{ pro && (
				<p className="formline-help">
					Share the spreadsheet with{ ' ' }
					<code className="formline-mono">
						{ pro.google_client_email }
					</code>{ ' ' }
					as Editor. A header row is added when the sheet is empty.
				</p>
			) }
		</>
	);
}

function WebhookConfig( { cfg, set } ) {
	return (
		<>
			<TextControl
				{ ...control }
				className="formline-mono-input"
				type="url"
				label="URL"
				placeholder="https://hooks.zapier.com/…"
				value={ cfg.url || '' }
				onChange={ ( url ) => set( { url } ) }
			/>
			<div className="formline-inline-form">
				<TextControl
					{ ...control }
					className="formline-mono-input"
					label="Signing secret (optional)"
					help="Sent as X-Formline-Signature: sha256=HMAC of the body, so your endpoint can check the request came from this site."
					value={ cfg.secret || '' }
					onChange={ ( secret ) => set( { secret } ) }
				/>
				<Button
					variant="secondary"
					onClick={ () => set( { secret: randomSecret() } ) }
				>
					Generate
				</Button>
			</div>
		</>
	);
}

function IntegrationCard( { item, form, pro, onChange, onRemove, notify } ) {
	const [ testing, setTesting ] = useState( false );
	const set = ( patch ) =>
		onChange( { ...item, config: { ...( item.config || {} ), ...patch } } );
	const cfg = item.config || {};
	const fields = form.schema.fields;

	return (
		<div className="formline-settings-card">
			<div className="formline-setting-row">
				<div>
					<p className="formline-t-heading">
						{ item.name || TYPES[ item.type ].label }
					</p>
					<p className="formline-help">{ TYPES[ item.type ].help }</p>
				</div>
				<ToggleControl
					__nextHasNoMarginBottom
					label="On"
					checked={ item.enabled !== false }
					onChange={ ( enabled ) => onChange( { ...item, enabled } ) }
				/>
			</div>
			<TextControl
				{ ...control }
				label="Name"
				placeholder={ TYPES[ item.type ].label }
				value={ item.name || '' }
				onChange={ ( name ) => onChange( { ...item, name } ) }
			/>
			{ item.type === 'webhook' && (
				<WebhookConfig cfg={ cfg } set={ set } />
			) }
			{ item.type === 'mailchimp' && (
				<MailchimpConfig
					cfg={ cfg }
					set={ set }
					fields={ fields }
					pro={ pro }
				/>
			) }
			{ item.type === 'sheets' && (
				<SheetsConfig cfg={ cfg } set={ set } pro={ pro } />
			) }

			<Section
				title="Send only when…"
				summary={ summarize( item.conditions ) }
				initialOpen={ !! item.conditions }
			>
				<ConditionsEditor
					value={ item.conditions }
					sources={ ruleSources( fields ) }
					subject="send it"
					onChange={ ( conditions ) =>
						onChange( { ...item, conditions } )
					}
				/>
			</Section>

			<div className="formline-notification-actions">
				<Button
					variant="secondary"
					size="compact"
					isBusy={ testing }
					disabled={ testing }
					onClick={ async () => {
						setTesting( true );
						try {
							const result = await apiFetch( {
								path: '/formline/v1/integrations/test',
								method: 'POST',
								data: {
									formId: form.id,
									schema: form.schema,
									integration: item,
								},
							} );
							notify(
								result.status === 'sent'
									? 'Test sent'
									: `Test ${ result.status }: ${ result.message || `HTTP ${ result.code }` }`
							);
						} catch ( e ) {
							notify(
								e.message || 'The test could not be sent.'
							);
						}
						setTesting( false );
					} }
				>
					Send test
				</Button>
				<Button
					variant="tertiary"
					size="compact"
					isDestructive
					onClick={ onRemove }
				>
					Remove
				</Button>
			</div>
		</div>
	);
}

/**
 * @param {Object}   props
 * @param {Object}   props.form     Draft form.
 * @param {Function} props.dispatch Reducer dispatch.
 * @param {Function} props.notify   Toast.
 */
export default function IntegrationsSection( { form, dispatch, notify } ) {
	const pro = useProSettings();
	const [ type, setType ] = useState( 'webhook' );
	const list = form.schema.integrations || [];
	const set = ( integrations ) =>
		dispatch( { type: 'UPDATE_SCHEMA', patch: { integrations } } );
	const nextId = () => {
		let n = list.length + 1;
		while ( list.some( ( item ) => item.id === `i${ n }` ) ) {
			n++;
		}
		return `i${ n }`;
	};

	return (
		<>
			<h2 className="formline-title">Integrations</h2>
			{ list.length === 0 && (
				<p className="formline-help formline-gap-bottom">
					Send every entry somewhere else as well: a CRM, a
					newsletter, a spreadsheet.
				</p>
			) }
			{ list.map( ( item, index ) => (
				<IntegrationCard
					key={ item.id }
					item={ item }
					form={ form }
					pro={ pro }
					notify={ notify }
					onChange={ ( next ) =>
						set(
							list.map( ( it, i ) => ( i === index ? next : it ) )
						)
					}
					onRemove={ () =>
						set( list.filter( ( _, i ) => i !== index ) )
					}
				/>
			) ) }
			<div className="formline-inline-form">
				<SelectControl
					{ ...control }
					label="Add an integration"
					value={ type }
					options={ Object.entries( TYPES ).map(
						( [ value, t ] ) => ( { label: t.label, value } )
					) }
					onChange={ setType }
				/>
				<Button
					variant="secondary"
					onClick={ () =>
						set( [
							...list,
							{
								id: nextId(),
								type,
								name: '',
								enabled: true,
								config:
									type === 'sheets'
										? { sheet: 'Sheet1' }
										: {},
							},
						] )
					}
				>
					Add
				</Button>
			</div>
		</>
	);
}
