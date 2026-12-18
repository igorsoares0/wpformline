/**
 * Global settings: spam & security, email, privacy and advanced options.
 */
import {
	Button,
	Spinner,
	TextControl,
	ToggleControl,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';

import {
	describeError,
	getSettings,
	saveSettings,
	sendTestEmail,
} from '../api';
import { config } from '../config';
import ErrorBox from '../components/ErrorBox';
import PluginNav from '../components/PluginNav';
import Toasts from '../components/Toasts';
import { applyFilters } from '../extensions';

let toastSeq = 0;

const control = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

const SECTIONS = [
	{ key: 'spam', label: 'Spam & security' },
	{ key: 'email', label: 'Email' },
	{ key: 'privacy', label: 'Privacy' },
	{ key: 'advanced', label: 'Advanced' },
];

const PROVIDERS = [
	{
		key: 'none',
		title: 'None',
		text: 'Honeypot, time trap and rate limit only. Enough for most sites.',
	},
	{
		key: 'turnstile',
		title: 'Cloudflare Turnstile',
		text: 'Invisible for most people. Free.',
	},
	{
		key: 'recaptcha',
		title: 'reCAPTCHA v3',
		text: 'Scores each submission in the background.',
	},
];

function Spam( { values, set } ) {
	return (
		<>
			<h2 className="formline-title">Spam & security</h2>
			<div className="formline-settings-card">
				<div className="formline-setting-row">
					<div>
						<p className="formline-t-heading">
							Honeypot and time trap
						</p>
						<p className="formline-help">
							A hidden field bots fill in, and a check that the
							form wasn’t sent in under { values.min_submit_time }{ ' ' }
							seconds. Works with page caching.
						</p>
					</div>
					<span className="formline-always-on">Always on</span>
				</div>
				<TextControl
					{ ...control }
					type="number"
					min={ 0 }
					label="Rate limit (submissions per minute, per visitor)"
					help="0 turns it off. Forms can override this."
					value={ String( values.rate_limit ) }
					onChange={ ( v ) =>
						set( { rate_limit: Number( v ) || 0 } )
					}
				/>
				<ToggleGroupControl
					{ ...control }
					isBlock
					label="How visitors reach this site"
					help={
						values.client_ip_source === 'cloudflare'
							? 'Visitor addresses are read from Cloudflare, and only from Cloudflare’s own servers.'
							: 'Pick Cloudflare if this site is behind it; otherwise every visitor may share one rate limit.'
					}
					value={ values.client_ip_source || 'direct' }
					onChange={ ( v ) => v && set( { client_ip_source: v } ) }
				>
					<ToggleGroupControlOption
						value="direct"
						label="Direct connection"
					/>
					<ToggleGroupControlOption
						value="cloudflare"
						label="Through Cloudflare"
					/>
				</ToggleGroupControl>
				<ToggleGroupControl
					{ ...control }
					isBlock
					label="When a submission looks like spam"
					value={ values.spam_action }
					onChange={ ( v ) => v && set( { spam_action: v } ) }
				>
					<ToggleGroupControlOption
						value="discard"
						label="Discard it"
					/>
					<ToggleGroupControlOption
						value="mark"
						label="Keep it in Spam"
					/>
				</ToggleGroupControl>
				<ToggleControl
					__nextHasNoMarginBottom
					label="Use the words from Settings › Discussion › Disallowed Comment Keys"
					checked={ !! values.use_comment_blocklist }
					onChange={ ( v ) => set( { use_comment_blocklist: v } ) }
				/>
			</div>

			<h3 className="formline-subtitle">Challenge</h3>
			<p className="formline-help formline-gap-bottom">
				Keys are stored here; each form chooses whether to use the
				challenge (Form settings › Behavior).
			</p>
			<div
				className="formline-choice-cards"
				role="radiogroup"
				aria-label="Challenge provider"
			>
				{ PROVIDERS.map( ( provider ) => (
					<button
						key={ provider.key }
						type="button"
						role="radio"
						aria-checked={
							values.captcha_provider === provider.key
						}
						className={
							'formline-choice-card' +
							( values.captcha_provider === provider.key
								? ' is-selected'
								: '' )
						}
						onClick={ () =>
							set( { captcha_provider: provider.key } )
						}
					>
						<span className="formline-t-heading">
							{ provider.title }
						</span>
						<span className="formline-help">{ provider.text }</span>
					</button>
				) ) }
			</div>
			{ values.captcha_provider === 'turnstile' && (
				<div className="formline-settings-card">
					<TextControl
						{ ...control }
						className="formline-mono-input"
						label="Site key"
						value={ values.turnstile_site_key }
						onChange={ ( v ) => set( { turnstile_site_key: v } ) }
					/>
					<TextControl
						{ ...control }
						className="formline-mono-input"
						type="password"
						autoComplete="off"
						label="Secret key"
						placeholder={
							values.has_turnstile_secret
								? '•••••••• (saved, type to replace)'
								: ''
						}
						value={ values.turnstile_secret || '' }
						onChange={ ( v ) => set( { turnstile_secret: v } ) }
					/>
					<p className="formline-help">
						Create both keys in your Cloudflare dashboard under
						Turnstile. Visitors’ browsers connect to
						challenges.cloudflare.com on pages with a form that uses
						it.
					</p>
				</div>
			) }
			{ values.captcha_provider === 'recaptcha' && (
				<div className="formline-settings-card">
					<TextControl
						{ ...control }
						className="formline-mono-input"
						label="Site key"
						value={ values.recaptcha_site_key }
						onChange={ ( v ) => set( { recaptcha_site_key: v } ) }
					/>
					<TextControl
						{ ...control }
						className="formline-mono-input"
						type="password"
						autoComplete="off"
						label="Secret key"
						placeholder={
							values.has_recaptcha_secret
								? '•••••••• (saved, type to replace)'
								: ''
						}
						value={ values.recaptcha_secret || '' }
						onChange={ ( v ) => set( { recaptcha_secret: v } ) }
					/>
					<TextControl
						{ ...control }
						type="number"
						step={ 0.1 }
						min={ 0 }
						max={ 1 }
						label="Minimum score"
						help="0.5 is Google’s suggested starting point. Higher is stricter."
						value={ String( values.recaptcha_threshold ) }
						onChange={ ( v ) =>
							set( { recaptcha_threshold: Number( v ) } )
						}
					/>
				</div>
			) }
		</>
	);
}

function Email( { values, set, notify } ) {
	const [ to, setTo ] = useState( '' );
	const [ sending, setSending ] = useState( false );
	const fromDomain =
		( values.from_email || values.effective_from_email || '' ).split(
			'@'
		)[ 1 ] || '';
	const differs =
		fromDomain &&
		values.site_host &&
		! values.site_host.endsWith( fromDomain );

	return (
		<>
			<h2 className="formline-title">Email</h2>
			<div className="formline-settings-card">
				<TextControl
					{ ...control }
					label="From name"
					placeholder={ values.effective_from_name }
					value={ values.from_name }
					onChange={ ( v ) => set( { from_name: v } ) }
				/>
				<TextControl
					{ ...control }
					type="email"
					label="From email"
					placeholder={ values.effective_from_email }
					value={ values.from_email }
					onChange={ ( v ) => set( { from_email: v } ) }
				/>
				{ differs && (
					<p className="formline-warn-box">
						This address isn’t on { values.site_host }. Unless that
						domain allows your server to send for it (SPF/DKIM),
						notifications may land in spam.
					</p>
				) }
			</div>
			<div className="formline-settings-card">
				<p className="formline-t-heading">Send a test email</p>
				<div className="formline-inline-form">
					<TextControl
						{ ...control }
						type="email"
						label="Send to"
						placeholder="you@example.com"
						value={ to }
						onChange={ setTo }
					/>
					<Button
						variant="secondary"
						isBusy={ sending }
						disabled={ sending }
						onClick={ async () => {
							setSending( true );
							try {
								const result = await sendTestEmail( { to } );
								notify(
									`Test email sent to ${ result.to.join( ', ' ) }`
								);
							} catch ( e ) {
								notify(
									e.message ||
										'The test email could not be sent.'
								);
							}
							setSending( false );
						} }
					>
						Send test
					</Button>
				</div>
				<p className="formline-help">
					Uses the saved From settings. Leave “Send to” empty to use
					your own address.
				</p>
			</div>
		</>
	);
}

function Privacy( { values, set } ) {
	const forever = ! values.retention_days;
	return (
		<>
			<h2 className="formline-title">Privacy</h2>
			<div className="formline-settings-card">
				<ToggleGroupControl
					{ ...control }
					isBlock
					label="Keep entries"
					value={ forever ? 'forever' : 'days' }
					onChange={ ( v ) =>
						set( {
							retention_days:
								v === 'forever'
									? 0
									: values.retention_days || 90,
						} )
					}
				>
					<ToggleGroupControlOption value="forever" label="Forever" />
					<ToggleGroupControlOption
						value="days"
						label="Delete after a while"
					/>
				</ToggleGroupControl>
				{ ! forever && (
					<TextControl
						{ ...control }
						type="number"
						min={ 1 }
						label="Days to keep entries"
						help="Older entries are deleted once a day. Forms can set their own period."
						value={ String( values.retention_days ) }
						onChange={ ( v ) =>
							set( {
								retention_days: Math.max( 1, Number( v ) || 1 ),
							} )
						}
					/>
				) }
				<ToggleControl
					__nextHasNoMarginBottom
					label="Store a hash of the visitor’s IP address"
					help="Never the IP itself. Used to spot repeated spam."
					checked={ !! values.store_ip }
					onChange={ ( v ) => set( { store_ip: v } ) }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label="Store the visitor’s browser (user agent)"
					checked={ !! values.store_user_agent }
					onChange={ ( v ) => set( { store_user_agent: v } ) }
				/>
			</div>
			<p className="formline-help">
				People can ask for a copy of their entries or for them to be
				erased. Handle requests in{ ' ' }
				<a href={ config.privacyToolsUrl }>
					Tools › Export Personal Data
				</a>{ ' ' }
				and Erase Personal Data; entries are matched by email address.
			</p>
		</>
	);
}

function Advanced( { values, set } ) {
	return (
		<>
			<h2 className="formline-title">Advanced</h2>
			<div className="formline-settings-card">
				<TextControl
					{ ...control }
					className="formline-mono-input"
					label="Form page address"
					help={ `Each active form gets its own page at ${ window.location.origin }/${ values.form_page_base }/form-name/.` }
					value={ values.form_page_base }
					onChange={ ( v ) => set( { form_page_base: v } ) }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label="Delete all forms and entries when the plugin is deleted"
					help="Off by default, so removing the plugin by mistake doesn’t lose data."
					checked={ !! values.delete_data_on_uninstall }
					onChange={ ( v ) => set( { delete_data_on_uninstall: v } ) }
				/>
			</div>
		</>
	);
}

export default function SettingsScreen() {
	// Extensions add sections with their own saving (Pro: Integrations & payments).
	const extra = applyFilters( 'formline.globalSettings.sections', [], {
		notify: ( message ) =>
			setToasts( ( list ) => [
				...list.slice( -2 ),
				{ id: ++toastSeq, message },
			] ),
	} );
	const [ saved, setSaved ] = useState( null );
	const [ draft, setDraft ] = useState( null );
	const [ section, setSection ] = useState( 'spam' );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ toasts, setToasts ] = useState( [] );

	const notify = useCallback(
		( message ) =>
			setToasts( ( list ) => [
				...list.slice( -2 ),
				{ id: ++toastSeq, message },
			] ),
		[]
	);
	const dismiss = useCallback(
		( id ) => setToasts( ( list ) => list.filter( ( t ) => t.id !== id ) ),
		[]
	);

	const load = useCallback( () => {
		setError( null );
		getSettings()
			.then( ( values ) => {
				setSaved( values );
				setDraft( values );
			} )
			.catch( ( e ) =>
				setError( describeError( e, 'GET', '/formline/v1/settings' ) )
			);
	}, [] );
	useEffect( load, [ load ] );

	const extraCurrent = extra.find( ( item ) => item.key === section );
	const dirty =
		saved && draft && JSON.stringify( saved ) !== JSON.stringify( draft );
	const set = ( patch ) =>
		setDraft( ( current ) => ( { ...current, ...patch } ) );

	const save = async () => {
		setSaving( true );
		try {
			const changes = Object.fromEntries(
				Object.entries( draft ).filter(
					( [ key, value ] ) => saved[ key ] !== value
				)
			);
			const values = await saveSettings( changes );
			setSaved( values );
			setDraft( values );
			notify( 'Settings saved' );
		} catch ( e ) {
			notify(
				describeError( e, 'PUT', '/formline/v1/settings' ).message
			);
		}
		setSaving( false );
	};

	useEffect( () => {
		const onBeforeUnload = ( event ) => {
			if ( dirty ) {
				event.preventDefault();
				event.returnValue = '';
			}
		};
		window.addEventListener( 'beforeunload', onBeforeUnload );
		return () =>
			window.removeEventListener( 'beforeunload', onBeforeUnload );
	}, [ dirty ] );

	return (
		<div className="formline-page">
			<PluginNav current="settings" />
			{ error && <ErrorBox { ...error } onRetry={ load } /> }
			{ ! draft && ! error && <Spinner /> }
			{ draft && (
				<div className="formline-settings formline-settings--page">
					<nav
						className="formline-settings__nav"
						aria-label="Settings sections"
					>
						<h1 className="formline-display formline-settings__heading">
							Settings
						</h1>
						{ [ ...SECTIONS, ...extra ].map( ( item ) => (
							<button
								key={ item.key }
								type="button"
								className={
									'formline-settings__nav-item' +
									( section === item.key ? ' is-active' : '' )
								}
								aria-current={
									section === item.key ? 'page' : undefined
								}
								onClick={ () => setSection( item.key ) }
							>
								{ item.label }
							</button>
						) ) }
						<div className="formline-settings__save">
							<Button
								variant="primary"
								className="formline-button-lg"
								disabled={ ! dirty || saving }
								isBusy={ saving }
								onClick={ save }
								accessibleWhenDisabled
							>
								Save changes
							</Button>
						</div>
					</nav>
					<div className="formline-settings__content">
						{ section === 'spam' && (
							<Spam values={ draft } set={ set } />
						) }
						{ section === 'email' && (
							<Email
								values={ draft }
								set={ set }
								notify={ notify }
							/>
						) }
						{ section === 'privacy' && (
							<Privacy values={ draft } set={ set } />
						) }
						{ section === 'advanced' && (
							<Advanced values={ draft } set={ set } />
						) }
						{ extraCurrent && extraCurrent.render() }
					</div>
				</div>
			) }
			<Toasts toasts={ toasts } dismiss={ dismiss } />
		</div>
	);
}
