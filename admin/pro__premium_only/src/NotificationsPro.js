/**
 * Settings › Notifications in Pro: several notifications, each with optional conditions.
 */
import {
	Button,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';

import { sendTestEmail } from '../../src/api';
import { defaultNotification } from '../../src/schema';
import Section from '../../src/components/Section';
import ConditionsEditor, { ruleSources, summarize } from './ConditionsEditor';

const control = { __nextHasNoMarginBottom: true, __next40pxDefaultSize: true };

function NotificationCard( {
	notification,
	index,
	form,
	onChange,
	onRemove,
	onDuplicate,
	notify,
} ) {
	const [ sending, setSending ] = useState( false );
	const fields = form.schema.fields;
	const emailFields = fields.filter( ( f ) => f.type === 'email' && f.name );
	const update = ( patch ) => onChange( { ...notification, ...patch } );

	return (
		<div className="formline-settings-card">
			<div className="formline-setting-row">
				<TextControl
					{ ...control }
					label="Name"
					hideLabelFromVision
					className="formline-notification-name"
					placeholder={
						index === 0
							? 'Team alert'
							: `Notification ${ index + 1 }`
					}
					value={ notification.name || '' }
					onChange={ ( name ) => update( { name } ) }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label="On"
					checked={ notification.enabled !== false }
					onChange={ ( enabled ) => update( { enabled } ) }
				/>
			</div>
			<TextControl
				{ ...control }
				className="formline-mono-input"
				label="Send to"
				help="Separate addresses with commas. Answers work too, e.g. {field:email} for an auto-reply."
				value={ notification.to }
				onChange={ ( to ) => update( { to } ) }
			/>
			<SelectControl
				{ ...control }
				label="Reply-to"
				value={ notification.replyTo || '' }
				options={ [
					{ label: 'None', value: '' },
					...emailFields.map( ( f ) => ( {
						label: `${ f.label || f.name } (answer)`,
						value: `{field:${ f.name }}`,
					} ) ),
				] }
				onChange={ ( replyTo ) => update( { replyTo } ) }
			/>
			<TextControl
				{ ...control }
				label="Subject"
				placeholder={ `New entry: ${ form.title || 'Untitled form' }` }
				value={ notification.subject }
				onChange={ ( subject ) => update( { subject } ) }
			/>
			<TextareaControl
				__nextHasNoMarginBottom
				className="formline-mono-input"
				label="Message"
				rows={ 4 }
				value={ notification.body }
				onChange={ ( body ) => update( { body } ) }
			/>

			<Section
				title="Send only when…"
				summary={ summarize( notification.conditions ) }
				initialOpen={ !! notification.conditions }
			>
				<ConditionsEditor
					value={ notification.conditions }
					sources={ ruleSources( fields ) }
					subject="send it"
					onChange={ ( conditions ) => update( { conditions } ) }
				/>
			</Section>

			<div className="formline-notification-actions">
				<Button
					variant="secondary"
					size="compact"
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
								e.message || 'The test email could not be sent.'
							);
						}
						setSending( false );
					} }
				>
					Send test email
				</Button>
				<Button
					variant="tertiary"
					size="compact"
					onClick={ onDuplicate }
				>
					Duplicate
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
export default function NotificationsPro( { form, dispatch, notify } ) {
	const list = form.schema.notifications || [];
	const set = ( notifications ) =>
		dispatch( { type: 'SET_NOTIFICATIONS', notifications } );
	const nextId = () => {
		let n = list.length + 1;
		while ( list.some( ( item ) => item.id === `n${ n }` ) ) {
			n++;
		}
		return `n${ n }`;
	};

	return (
		<>
			<h2 className="formline-title">Notifications</h2>
			{ list.length === 0 && (
				<p className="formline-help">
					No notifications. New entries still appear in Entries.
				</p>
			) }
			{ list.map( ( notification, index ) => (
				<NotificationCard
					key={ notification.id || index }
					notification={ notification }
					index={ index }
					form={ form }
					notify={ notify }
					onChange={ ( next ) =>
						set(
							list.map( ( item, i ) =>
								i === index ? next : item
							)
						)
					}
					onRemove={ () =>
						set( list.filter( ( _, i ) => i !== index ) )
					}
					onDuplicate={ () =>
						set( [
							...list.slice( 0, index + 1 ),
							{
								...notification,
								id: nextId(),
								name: `${ notification.name || 'Notification' } (copy)`,
							},
							...list.slice( index + 1 ),
						] )
					}
				/>
			) ) }
			<Button
				variant="secondary"
				onClick={ () =>
					set( [
						...list,
						{ ...defaultNotification(), id: nextId(), name: '' },
					] )
				}
			>
				+ Add notification
			</Button>
		</>
	);
}
