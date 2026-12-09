/**
 * Global Settings › Integrations & payments (Pro): API keys and secrets, saved separately.
 */
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Spinner,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';

const control = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

function SecretField( {
	label,
	help,
	saved,
	value,
	onChange,
	multiline = false,
} ) {
	const props = {
		label,
		help,
		value,
		onChange,
		placeholder: saved ? '•••••••• (saved, type to replace)' : '',
		className: 'formline-mono-input',
	};
	return multiline ? (
		<TextareaControl __nextHasNoMarginBottom rows={ 4 } { ...props } />
	) : (
		<TextControl
			{ ...control }
			type="password"
			autoComplete="off"
			{ ...props }
		/>
	);
}

/**
 * @param {Object}   props
 * @param {Function} props.notify Toast.
 */
export default function ProSettingsSection( { notify } ) {
	const [ saved, setSaved ] = useState( null );
	const [ draft, setDraft ] = useState( {} );
	const [ saving, setSaving ] = useState( false );

	useEffect( () => {
		apiFetch( { path: '/formline/v1/pro-settings' } ).then( setSaved, () =>
			setSaved( {} )
		);
	}, [] );

	if ( ! saved ) {
		return <Spinner />;
	}
	const set = ( key ) => ( value ) =>
		setDraft( ( d ) => ( { ...d, [ key ]: value } ) );
	const dirty = Object.values( draft ).some( ( v ) => v && v.trim() !== '' );

	return (
		<>
			<h2 className="formline-title">Integrations & payments</h2>
			<div className="formline-settings-card">
				<p className="formline-t-heading">Mailchimp</p>
				<SecretField
					label="API key"
					help="Mailchimp › Profile › Extras › API keys. It ends with your data center, e.g. -us21."
					saved={ saved.has_mailchimp_api_key }
					value={ draft.mailchimp_api_key || '' }
					onChange={ set( 'mailchimp_api_key' ) }
				/>
			</div>
			<div className="formline-settings-card">
				<p className="formline-t-heading">Google Sheets</p>
				<SecretField
					multiline
					label="Service-account key (JSON)"
					help="Google Cloud › IAM › Service accounts › Keys › Add key (JSON), with the Google Sheets API enabled. Paste the whole file."
					saved={ !! saved.google_client_email }
					value={ draft.google_service_account || '' }
					onChange={ set( 'google_service_account' ) }
				/>
				{ saved.google_client_email && (
					<p className="formline-help">
						Connected as{ ' ' }
						<code className="formline-mono">
							{ saved.google_client_email }
						</code>
						. Share each spreadsheet with this address.
					</p>
				) }
			</div>
			<div className="formline-settings-card">
				<p className="formline-t-heading">
					Stripe{ ' ' }
					{ saved.stripe_mode && (
						<span className="formline-badge">
							{ saved.stripe_mode } mode
						</span>
					) }
				</p>
				<SecretField
					label="Secret key"
					help="Stripe › Developers › API keys. A test key (sk_test_…) takes test payments only."
					saved={ saved.has_stripe_secret_key }
					value={ draft.stripe_secret_key || '' }
					onChange={ set( 'stripe_secret_key' ) }
				/>
				<SecretField
					label="Webhook signing secret"
					help="Add an endpoint in Stripe › Developers › Webhooks with the URL below, for the event checkout.session.completed, then paste its signing secret (whsec_…)."
					saved={ saved.has_stripe_webhook_secret }
					value={ draft.stripe_webhook_secret || '' }
					onChange={ set( 'stripe_webhook_secret' ) }
				/>
				<div className="formline-copy-row">
					<code className="formline-mono">
						{ saved.stripe_webhook_url }
					</code>
				</div>
			</div>
			<Button
				variant="primary"
				className="formline-button-lg"
				disabled={ ! dirty || saving }
				isBusy={ saving }
				accessibleWhenDisabled
				onClick={ async () => {
					setSaving( true );
					try {
						setSaved(
							await apiFetch( {
								path: '/formline/v1/pro-settings',
								method: 'PUT',
								data: draft,
							} )
						);
						setDraft( {} );
						notify( 'Saved' );
					} catch ( e ) {
						notify( e.message || 'Couldn’t save.' );
					}
					setSaving( false );
				} }
			>
				Save keys
			</Button>
		</>
	);
}
