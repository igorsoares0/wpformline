/**
 * Entry detail (Pro): where the entry was sent, with a Retry button.
 */
import apiFetch from '@wordpress/api-fetch';
import { Button } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';

const LABELS = { sent: 'Sent', failed: 'Failed', skipped: 'Skipped' };

/**
 * @param {Object} props
 * @param {Object} props.entry Entry.
 */
export default function Deliveries( { entry } ) {
	const [ log, setLog ] = useState( null );
	const [ busy, setBusy ] = useState( '' );
	useEffect( () => {
		apiFetch( {
			path: `/formline/v1/entries/${ entry.id }/deliveries`,
		} ).then( setLog, () => setLog( {} ) );
	}, [ entry.id ] );

	const items = log ? Object.entries( log ) : [];
	if ( ! items.length ) {
		return null;
	}
	return (
		<div className="formline-deliveries">
			<p className="formline-label-text">Integrations</p>
			<ul>
				{ items.map( ( [ id, item ] ) => (
					<li key={ id }>
						<span
							className={ `formline-delivery formline-delivery--${ item.status }` }
						>
							{ LABELS[ item.status ] || item.status }
						</span>{ ' ' }
						{ item.name || item.type }
						{ item.message && (
							<span className="formline-muted">
								{ ' ' }
								· { item.message }
							</span>
						) }
						{ item.pending && (
							<span className="formline-muted">
								{ ' ' }
								· retrying automatically
							</span>
						) }
						{ item.status === 'failed' && (
							<Button
								variant="link"
								isBusy={ busy === id }
								onClick={ async () => {
									setBusy( id );
									try {
										await apiFetch( {
											path: `/formline/v1/entries/${ entry.id }/deliveries/${ id }/retry`,
											method: 'POST',
										} );
										setLog(
											await apiFetch( {
												path: `/formline/v1/entries/${ entry.id }/deliveries`,
											} )
										);
									} catch {
										// The list below still shows the last known state.
									}
									setBusy( '' );
								} }
							>
								Retry
							</Button>
						) }
					</li>
				) ) }
			</ul>
		</div>
	);
}
