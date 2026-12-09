/**
 * Pro upsell pieces for the free plugin: a "PRO" badge that opens an upgrade dialog.
 * No Pro feature code lives here; the Pro bundle replaces these slots when it's active.
 */
import { Button, Modal } from '@wordpress/components';
import { useState } from '@wordpress/element';

import { config } from '../config';

/**
 * Dialog explaining what the feature does and where to get it.
 *
 * @param {Object}   props
 * @param {string}   props.feature Feature name.
 * @param {string}   props.text    One or two sentences.
 * @param {Function} props.onClose Close callback.
 */
export function UpgradeModal( { feature, text, onClose } ) {
	return (
		<Modal
			title={ `${ feature } is part of Formline Pro` }
			size="small"
			onRequestClose={ onClose }
		>
			<p>{ text }</p>
			<p className="formline-help">
				Included in every paid plan, from Starter. Your forms and
				entries stay exactly as they are.
			</p>
			<div className="formline-modal-actions">
				<Button variant="tertiary" onClick={ onClose }>
					Not now
				</Button>
				<Button
					variant="primary"
					href={ config.upgradeUrl }
					target="_blank"
					rel="noopener noreferrer"
				>
					See plans
				</Button>
			</div>
		</Modal>
	);
}

/**
 * Clickable "PRO" label.
 *
 * @param {Object} props
 * @param {string} props.feature Feature name for the dialog.
 * @param {string} props.text    Dialog text.
 */
export function ProBadge( { feature, text } ) {
	const [ open, setOpen ] = useState( false );
	return (
		<>
			<button
				type="button"
				className="formline-pro formline-pro--button"
				aria-label={ `${ feature }: Pro feature, learn more` }
				onClick={ ( event ) => {
					event.stopPropagation();
					setOpen( true );
				} }
			>
				Pro
			</button>
			{ open && (
				<UpgradeModal
					feature={ feature }
					text={ text }
					onClose={ () => setOpen( false ) }
				/>
			) }
		</>
	);
}

/**
 * Dashed upsell row with a "See plans" action.
 *
 * @param {Object} props
 * @param {string} props.feature Feature name.
 * @param {string} props.text    Short description.
 */
export function ProUpsell( { feature, text } ) {
	const [ open, setOpen ] = useState( false );
	return (
		<div className="formline-upsell">
			<span>{ text }</span>
			<button
				type="button"
				className="formline-pro formline-pro--button"
				onClick={ () => setOpen( true ) }
			>
				Pro
			</button>
			{ open && (
				<UpgradeModal
					feature={ feature }
					text={ text }
					onClose={ () => setOpen( false ) }
				/>
			) }
		</div>
	);
}

/**
 * "See plans" link-button that opens the upgrade dialog.
 *
 * @param {Object} props
 * @param {string} props.feature Feature name.
 * @param {string} props.text    Dialog text.
 */
export function SeePlans( { feature, text } ) {
	const [ open, setOpen ] = useState( false );
	return (
		<>
			<button
				type="button"
				className="formline-link-button formline-accent-link"
				onClick={ () => setOpen( true ) }
			>
				See plans →
			</button>
			{ open && (
				<UpgradeModal
					feature={ feature }
					text={
						text || `${ feature } is included in every paid plan.`
					}
					onClose={ () => setOpen( false ) }
				/>
			) }
		</>
	);
}
