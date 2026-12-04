/**
 * Bottom toasts with an optional action (Undo). Dark, short-lived, announced politely.
 */
import { useEffect } from '@wordpress/element';

/**
 * @param {Object}   props
 * @param {Array}    props.toasts  `{ id, message, actionLabel?, onAction?, actionDisabled? }`.
 * @param {Function} props.dismiss ( id ) => void.
 */
export default function Toasts( { toasts, dismiss } ) {
	return (
		<div className="formline-toasts" role="status" aria-live="polite">
			{ toasts.map( ( toast ) => (
				<Toast key={ toast.id } toast={ toast } dismiss={ dismiss } />
			) ) }
		</div>
	);
}

function Toast( { toast, dismiss } ) {
	useEffect( () => {
		const timer = setTimeout(
			() => dismiss( toast.id ),
			toast.onAction ? 7000 : 4000
		);
		return () => clearTimeout( timer );
	}, [ toast, dismiss ] );

	return (
		<div className="formline-toast">
			<span>{ toast.message }</span>
			{ toast.onAction && ! toast.actionDisabled && (
				<button
					type="button"
					className="formline-toast__action"
					onClick={ () => {
						toast.onAction();
						dismiss( toast.id );
					} }
				>
					{ toast.actionLabel || 'Undo' }
				</button>
			) }
		</div>
	);
}
