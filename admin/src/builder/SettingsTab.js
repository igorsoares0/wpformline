/**
 * Form settings: General, Notifications, Confirmation, Behavior and Privacy.
 */
import {
	Button,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';
import { useState } from '@wordpress/element';

import { sendTestEmail } from '../api';
import { config, shortcode, typeMeta } from '../config';
import { defaultNotification } from '../schema';
import { copyText } from '../utils';
import { applyFilters } from '../extensions';
import { ProUpsell } from '../components/Pro';

const control = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

const SECTIONS = [
	{ key: 'general', label: 'General' },
	{ key: 'notifications', label: 'Notifications' },
	{ key: 'confirmation', label: 'Confirmation' },
	{ key: 'behavior', label: 'Form behavior' },
	{ key: 'privacy', label: 'Privacy & retention' },
];

/**
 * Buttons that append a smart tag to a text value.
 *
 * @param {Object}   props
 * @param {Array}    props.fields Fields (with names).
 * @param {Array}    props.extra  Extra tags `{ label, tag }`.
 * @param {Function} props.onPick ( tag ) => void.
 */
function TagChips( { fields, extra = [], onPick } ) {
	const tags = [
		...extra,
		...fields
			.filter( ( field ) => field.name && field.type !== 'hidden' )
			.map( ( field ) => ( {
				label: field.label || field.name,
				tag: `{field:${ field.name }}`,
			} ) ),
	];
	if ( ! tags.length ) {
		return null;
	}
	return (
		<div className="formline-tag-chips">
			<span className="formline-help">Insert:</span>
			{ tags.map( ( item ) => (
				<button
					key={ item.tag }
					type="button"
					className="formline-tag-chip"
					title={ item.tag }
					onClick={ () => onPick( item.tag ) }
				>
					{ item.label }
				</button>
			) ) }
		</div>
	);
}

function CopyRow( { value, notify, label = 'Copy' } ) {
	return (
		<div className="formline-copy-row">
			<code className="formline-mono">{ value }</code>
			<Button
				variant="secondary"
				size="compact"
				onClick={ async () =>
					notify(
						( await copyText( value ) )
							? 'Copied'
							: 'Couldn’t copy. Select the text instead.'
					)
				}
			>
				{ label }
			</Button>
		</div>
	);
}

function General( { form, meta, dispatch, notify } ) {
	const page = form.schema.settings.formPage || {
		enabled: true,
		noindex: true,
	};
	const setPage = ( patch ) =>
		dispatch( { type: 'UPDATE_SETTINGS', patch: { formPage: patch } } );

	return (
		<>
			<h2 className="formline-title">General</h2>
			<div className="formline-settings-card">
				<TextControl
					{ ...control }
					label="Form name"
					value={ form.title }
					onChange={ ( title ) =>
						dispatch( { type: 'SET_TITLE', title } )
					}
				/>
				<TextControl
					{ ...control }
					label="Submit button text"
					value={ form.schema.settings.submitLabel || '' }
					onChange={ ( submitLabel ) =>
						dispatch( {
							type: 'UPDATE_SETTINGS',
							patch: { submitLabel },
						} )
					}
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label="Accept submissions"
					help={
						form.status === 'publish'
							? 'Active: the form shows on your site and saves entries.'
							: 'Inactive: the form is hidden from visitors until you turn this on and update.'
					}
					checked={ form.status === 'publish' }
					onChange={ ( on ) =>
						dispatch( {
							type: 'SET_STATUS',
							status: on ? 'publish' : 'draft',
						} )
					}
				/>
			</div>

			<div className="formline-settings-card">
				<ToggleControl
					__nextHasNoMarginBottom
					label="Own page"
					help="A full-screen page with just this form, handy for links in emails and social posts."
					checked={ !! page.enabled }
					onChange={ ( enabled ) => setPage( { enabled } ) }
				/>
				{ page.enabled && (
					<>
						{ meta.pageUrl ? (
							<CopyRow
								value={ meta.pageUrl }
								notify={ notify }
								label="Copy link"
							/>
						) : (
							<p className="formline-help">
								The link appears once the form is active and
								updated.
							</p>
						) }
						<ToggleControl
							__nextHasNoMarginBottom
							label="Hide from search engines (noindex)"
							checked={ !! page.noindex }
							onChange={ ( noindex ) => setPage( { noindex } ) }
						/>
					</>
				) }
			</div>

			<div className="formline-settings-card">
				<p className="formline-label-text">Embed</p>
				<CopyRow value={ shortcode( form.id ) } notify={ notify } />
				<p className="formline-help">
					Paste the shortcode into any page or post, or add the Form
					block in the editor.
				</p>
			</div>
		</>
	);
}

function Notifications( { form, dispatch, notify } ) {
	const notification =
		( form.schema.notifications && form.schema.notifications[ 0 ] ) ||
		defaultNotification();
	const update = ( patch ) =>
		dispatch( { type: 'UPDATE_NOTIFICATION', index: 0, patch } );
	const fields = form.schema.fields;
	const emailFields = fields.filter(
		( field ) => field.type === 'email' && field.name
	);
	const [ sending, setSending ] = useState( false );

	return (
		<>
			<h2 className="formline-title">Notifications</h2>
			<div className="formline-settings-card">
				<ToggleControl
					__nextHasNoMarginBottom
					label="Team alert"
					help="An email to you for every new entry."
					checked={ notification.enabled !== false }
					onChange={ ( enabled ) => update( { enabled } ) }
				/>
				{ notification.enabled !== false && (
					<>
						<TextControl
							{ ...control }
							className="formline-mono-input"
							label="Send to"
							help="Separate addresses with commas. {admin_email} is the site’s admin address."
							value={ notification.to }
							onChange={ ( to ) => update( { to } ) }
						/>
						<SelectControl
							{ ...control }
							label="Reply-to"
							help="Hitting Reply in your email goes to this address."
							value={ notification.replyTo || '' }
							options={ [
								{ label: 'None', value: '' },
								...emailFields.map( ( field ) => ( {
									label: `${ field.label || field.name } (answer)`,
									value: `{field:${ field.name }}`,
								} ) ),
							] }
							onChange={ ( replyTo ) => update( { replyTo } ) }
						/>
						<div>
							<TextControl
								{ ...control }
								label="Subject"
								placeholder={ `New entry: ${ form.title || 'Untitled form' }` }
								value={ notification.subject }
								onChange={ ( subject ) =>
									update( { subject } )
								}
							/>
							<TagChips
								fields={ fields }
								onPick={ ( tag ) =>
									update( {
										subject: `${ notification.subject || '' }${ tag }`,
									} )
								}
							/>
						</div>
						<div>
							<TextareaControl
								__nextHasNoMarginBottom
								className="formline-mono-input"
								label="Message"
								rows={ 5 }
								value={ notification.body }
								onChange={ ( body ) => update( { body } ) }
							/>
							<TagChips
								fields={ fields }
								extra={ [
									{
										label: 'All answers',
										tag: '{all_fields}',
									},
									{ label: 'Page URL', tag: '{page_url}' },
									{ label: 'Entry ID', tag: '{entry_id}' },
								] }
								onPick={ ( tag ) =>
									update( {
										body: `${ notification.body || '' }${ tag }`,
									} )
								}
							/>
						</div>
						<div>
							<Button
								variant="secondary"
								isBusy={ sending }
								disabled={ sending }
								onClick={ async () => {
									setSending( true );
									try {
										const result = await sendTestEmail( {
											formId: form.id,
											schema: form.schema,
											notification,
										} );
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
								Send test email
							</Button>
							<p className="formline-help">
								Uses sample answers and these settings, even
								before you update.
							</p>
						</div>
					</>
				) }
			</div>
			<RespondentCopy
				form={ form }
				dispatch={ dispatch }
				notify={ notify }
			/>
			<ProUpsell
				feature="More notifications"
				text="Add more notifications, or send one only when an answer matches (for example, sales leads to sales@)."
			/>
		</>
	);
}

/**
 * The second free notification: a copy of the answers to the person who filled in the form.
 *
 * @param {Object}   props
 * @param {Object}   props.form     Draft form.
 * @param {Function} props.dispatch Reducer dispatch.
 * @param {Function} props.notify   Toast.
 */
function RespondentCopy( { form, dispatch, notify } ) {
	const fields = form.schema.fields;
	const emailFields = fields.filter(
		( field ) => field.type === 'email' && field.name
	);
	const fallback = {
		enabled: false,
		to: emailFields.length ? `{field:${ emailFields[ 0 ].name }}` : '',
		replyTo: '',
		subject: 'We got your message',
		body: 'Thanks for getting in touch! Here is a copy of what you sent:\n\n{all_fields}',
	};
	const notification = ( form.schema.notifications || [] )[ 1 ] || fallback;
	const update = ( patch ) =>
		dispatch( { type: 'UPDATE_NOTIFICATION', index: 1, patch, fallback } );
	const [ sending, setSending ] = useState( false );
	const on = !! notification.enabled;

	return (
		<div className="formline-settings-card">
			<ToggleControl
				__nextHasNoMarginBottom
				label="Auto-reply to the person who answered"
				help={
					emailFields.length
						? 'Sends them a confirmation with a copy of their answers.'
						: 'Add an Email field to the form to send a copy.'
				}
				checked={ on }
				disabled={ ! emailFields.length && ! on }
				onChange={ ( enabled ) => update( { enabled } ) }
			/>
			{ on && (
				<>
					<SelectControl
						{ ...control }
						label="Send to"
						help="The address they typed in this field."
						value={ notification.to }
						options={ emailFields.map( ( field ) => ( {
							label: field.label || field.name,
							value: `{field:${ field.name }}`,
						} ) ) }
						onChange={ ( to ) => update( { to } ) }
					/>
					<div>
						<TextControl
							{ ...control }
							label="Subject"
							value={ notification.subject }
							onChange={ ( subject ) => update( { subject } ) }
						/>
						<TagChips
							fields={ fields }
							onPick={ ( tag ) =>
								update( {
									subject: `${ notification.subject || '' }${ tag }`,
								} )
							}
						/>
					</div>
					<div>
						<TextareaControl
							__nextHasNoMarginBottom
							label="Message"
							rows={ 5 }
							value={ notification.body }
							onChange={ ( body ) => update( { body } ) }
						/>
						<TagChips
							fields={ fields }
							extra={ [
								{ label: 'All answers', tag: '{all_fields}' },
							] }
							onPick={ ( tag ) =>
								update( {
									body: `${ notification.body || '' }${ tag }`,
								} )
							}
						/>
					</div>
					<div>
						<Button
							variant="secondary"
							isBusy={ sending }
							disabled={ sending }
							onClick={ async () => {
								setSending( true );
								try {
									// The test goes to you: the real recipient is only known once someone answers.
									const result = await sendTestEmail( {
										formId: form.id,
										schema: form.schema,
										notification: {
											...notification,
											to: '{admin_email}',
										},
									} );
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
							Send test email
						</Button>
						<p className="formline-help">
							The test goes to the site admin address.
						</p>
					</div>
				</>
			) }
		</div>
	);
}

function Confirmation( { form, dispatch } ) {
	const confirmation = form.schema.confirmation;
	const update = ( patch ) =>
		dispatch( { type: 'UPDATE_CONFIRMATION', patch } );

	return (
		<>
			<h2 className="formline-title">Confirmation</h2>
			<div className="formline-settings-card">
				<ToggleGroupControl
					{ ...control }
					isBlock
					label="After someone submits"
					value={ confirmation.type }
					onChange={ ( type ) => type && update( { type } ) }
				>
					<ToggleGroupControlOption
						value="message"
						label="Show a message"
					/>
					<ToggleGroupControlOption
						value="redirect"
						label="Go to a page"
					/>
				</ToggleGroupControl>

				{ confirmation.type === 'message' ? (
					<div>
						<TextareaControl
							__nextHasNoMarginBottom
							label="Message"
							rows={ 4 }
							value={ confirmation.message || '' }
							onChange={ ( message ) => update( { message } ) }
						/>
						<TagChips
							fields={ form.schema.fields }
							onPick={ ( tag ) =>
								update( {
									message: `${ confirmation.message || '' }${ tag }`,
								} )
							}
						/>
					</div>
				) : (
					<TextControl
						{ ...control }
						className="formline-mono-input"
						type="url"
						label="Page URL"
						placeholder="https://example.com/thank-you?ref={entry_id}"
						help="Smart tags work here too, for example ?ref={entry_id}."
						value={ confirmation.redirectUrl || '' }
						onChange={ ( redirectUrl ) =>
							update( { redirectUrl } )
						}
					/>
				) }
			</div>
		</>
	);
}

function Behavior( { form, dispatch, globals } ) {
	const settings = form.schema.settings;
	const set = ( patch ) => dispatch( { type: 'UPDATE_SETTINGS', patch } );
	const keys = {
		turnstile:
			globals &&
			globals.turnstile_site_key &&
			globals.has_turnstile_secret,
		recaptcha:
			globals &&
			globals.recaptcha_site_key &&
			globals.has_recaptcha_secret,
	};

	return (
		<>
			<h2 className="formline-title">Form behavior</h2>
			<div className="formline-settings-card">
				<div className="formline-setting-row">
					<div>
						<p className="formline-t-heading">
							Honeypot and time trap
						</p>
						<p className="formline-help">
							Invisible to people, and they keep working with page
							caching.
						</p>
					</div>
					<span className="formline-always-on">Always on</span>
				</div>
				<TextControl
					{ ...control }
					type="number"
					min={ 0 }
					label="Rate limit (submissions per minute, per visitor)"
					placeholder={
						globals
							? `Site default: ${ globals.rate_limit }`
							: 'Site default'
					}
					help="Leave empty to use the site default."
					value={
						settings.rateLimit === null ||
						settings.rateLimit === undefined
							? ''
							: String( settings.rateLimit )
					}
					onChange={ ( v ) =>
						set( {
							rateLimit:
								v === ''
									? null
									: Math.max( 0, Number( v ) || 0 ),
						} )
					}
				/>
				<SelectControl
					{ ...control }
					label="Spam"
					value={ settings.spamAction || '' }
					options={ [
						{
							label: `Site default${ globals ? ` (${ globals.spam_action === 'mark' ? 'keep in Spam' : 'discard' })` : '' }`,
							value: '',
						},
						{ label: 'Keep in Spam', value: 'mark' },
						{ label: 'Discard', value: 'discard' },
					] }
					onChange={ ( v ) => set( { spamAction: v || null } ) }
				/>
			</div>

			<div className="formline-settings-card">
				<ToggleGroupControl
					{ ...control }
					isBlock
					label="Challenge"
					value={ settings.challenge || 'none' }
					onChange={ ( v ) => v && set( { challenge: v } ) }
				>
					<ToggleGroupControlOption value="none" label="None" />
					<ToggleGroupControlOption
						value="turnstile"
						label="Turnstile"
					/>
					<ToggleGroupControlOption
						value="recaptcha"
						label="reCAPTCHA v3"
					/>
				</ToggleGroupControl>
				{ settings.challenge &&
					settings.challenge !== 'none' &&
					! keys[ settings.challenge ] && (
						<p className="formline-warn-box">
							Add your{ ' ' }
							{ settings.challenge === 'turnstile'
								? 'Turnstile'
								: 'reCAPTCHA' }{ ' ' }
							keys in{ ' ' }
							<a href={ config.settingsUrl }>
								Settings › Spam & security
							</a>
							. Until then the form works without a challenge.
						</p>
					) }
			</div>
		</>
	);
}

function Privacy( { form, dispatch, globals, onAddConsent } ) {
	const days = form.schema.settings.retentionDays;
	let mode = 'days';
	if ( days === null || days === undefined ) {
		mode = 'default';
	} else if ( days === 0 ) {
		mode = 'forever';
	}
	const daysFor = { default: null, forever: 0, days: 90 };
	const set = ( retentionDays ) =>
		dispatch( { type: 'UPDATE_SETTINGS', patch: { retentionDays } } );
	const hasConsent = form.schema.fields.some(
		( field ) =>
			field.type === 'checkbox' &&
			/consent|privacy|agree/i.test( `${ field.name } ${ field.label }` )
	);
	const globalDays = globals ? Number( globals.retention_days ) : 0;

	return (
		<>
			<h2 className="formline-title">Privacy & retention</h2>
			<div className="formline-settings-card">
				<SelectControl
					{ ...control }
					label="Keep entries"
					value={ mode }
					options={ [
						{
							label: `Site default (${ globalDays ? `${ globalDays } days` : 'forever' })`,
							value: 'default',
						},
						{ label: 'Forever', value: 'forever' },
						{
							label: 'Delete after a number of days',
							value: 'days',
						},
					] }
					onChange={ ( v ) => set( daysFor[ v ] ) }
				/>
				{ mode === 'days' && (
					<TextControl
						{ ...control }
						type="number"
						min={ 1 }
						label="Days"
						help="Older entries are deleted once a day."
						value={ String( days ) }
						onChange={ ( v ) =>
							set( Math.max( 1, Number( v ) || 1 ) )
						}
					/>
				) }
				<p className="formline-help">
					IP and browser storage is set for the whole site in{ ' ' }
					<a href={ config.settingsUrl }>Settings › Privacy</a>.
				</p>
			</div>
			<div className="formline-settings-card">
				<div className="formline-setting-row">
					<div>
						<p className="formline-t-heading">Consent checkbox</p>
						<p className="formline-help">
							A required checkbox with your privacy policy text.
						</p>
					</div>
					{ hasConsent ? (
						<span className="formline-always-on">In the form</span>
					) : (
						<Button variant="secondary" onClick={ onAddConsent }>
							Add to form
						</Button>
					) }
				</div>
			</div>
		</>
	);
}

/**
 * @param {Object}   props
 * @param {Object}   props.form       Draft form.
 * @param {Object}   props.meta       Server facts about the form (pageUrl, previewUrl).
 * @param {Object}   props.globals    Global settings (for defaults and challenge keys), or null.
 * @param {Function} props.dispatch   Reducer dispatch.
 * @param {Function} props.notify     ( message ) => void.
 * @param {Function} props.goToFields Switches to the Fields tab.
 */
export default function SettingsTab( {
	form,
	meta,
	globals,
	dispatch,
	notify,
	goToFields,
} ) {
	// Pro swaps in a component that manages several notifications with conditions.
	const NotificationsSection = applyFilters(
		'formline.settings.notifications',
		Notifications
	);
	const [ section, setSection ] = useState( 'general' );

	const addConsent = () => {
		dispatch( {
			type: 'ADD_FIELD',
			meta: typeMeta( 'checkbox' ),
			index: form.schema.fields.length,
			patch: {
				label: 'Privacy',
				required: true,
				options: [
					{ label: 'I agree to the privacy policy.', value: 'yes' },
				],
			},
		} );
		notify( 'Consent checkbox added at the end of the form' );
		goToFields();
	};

	// Extensions add sections (Pro: Integrations). The free plugin shows what Integrations would do.
	const extra = applyFilters(
		'formline.settings.sections',
		config.isPro
			? []
			: [
					{
						key: 'conversational',
						label: 'Conversational',
						render: () => (
							<>
								<h2 className="formline-title">
									Conversational
								</h2>
								<ProUpsell
									feature="Conversational mode"
									text="Show one question per screen, full screen, with a welcome screen, several endings, jump logic and an image or video per question."
								/>
							</>
						),
					},
					{
						key: 'integrations',
						label: 'Integrations',
						render: () => (
							<>
								<h2 className="formline-title">Integrations</h2>
								<ProUpsell
									feature="Integrations"
									text="Send entries to Mailchimp, Google Sheets, Zapier, Make or any webhook, with retries and a delivery log."
								/>
							</>
						),
					},
				],
		{ form, meta, globals, dispatch, notify }
	);
	const current = extra.find( ( item ) => item.key === section );

	return (
		<div className="formline-settings">
			<nav className="formline-settings__nav" aria-label="Form settings">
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
			</nav>
			<div className="formline-settings__content">
				{ section === 'general' && (
					<General
						form={ form }
						meta={ meta }
						dispatch={ dispatch }
						notify={ notify }
					/>
				) }
				{ section === 'notifications' && (
					<NotificationsSection
						form={ form }
						dispatch={ dispatch }
						notify={ notify }
					/>
				) }
				{ section === 'confirmation' && (
					<Confirmation form={ form } dispatch={ dispatch } />
				) }
				{ section === 'behavior' && (
					<Behavior
						form={ form }
						dispatch={ dispatch }
						globals={ globals }
					/>
				) }
				{ current && current.render() }
				{ section === 'privacy' && (
					<Privacy
						form={ form }
						dispatch={ dispatch }
						globals={ globals }
						onAddConsent={ addConsent }
					/>
				) }
			</div>
		</div>
	);
}
