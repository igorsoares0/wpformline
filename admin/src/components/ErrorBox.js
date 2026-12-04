/**
 * Inline error: cause in plain language, a technical line for support, and actions.
 */
import { Button } from '@wordpress/components';
import { useState } from '@wordpress/element';

import { copyText } from '../utils';

/**
 * @param {Object}   props
 * @param {string}   props.message    Plain-language cause and next step.
 * @param {string}   props.technical  One-line technical detail.
 * @param {string[]} props.details    Extra lines (e.g. validation problems).
 * @param {Function} props.onRetry    Retry callback.
 * @param {string}   props.retryLabel Retry button label.
 */
export default function ErrorBox( {
	message,
	technical,
	details = [],
	onRetry,
	retryLabel = 'Try again',
} ) {
	const [ copied, setCopied ] = useState( false );

	return (
		<div className="formline-error-box" role="alert">
			<p className="formline-error-box__message">{ message }</p>
			{ details.length > 0 && (
				<ul className="formline-error-box__details">
					{ details.map( ( line ) => (
						<li key={ line }>{ line }</li>
					) ) }
				</ul>
			) }
			{ technical && (
				<code className="formline-error-box__technical">
					{ technical }
				</code>
			) }
			<div className="formline-error-box__actions">
				{ onRetry && (
					<Button
						variant="secondary"
						size="compact"
						onClick={ onRetry }
					>
						{ retryLabel }
					</Button>
				) }
				{ technical && (
					<Button
						variant="tertiary"
						size="compact"
						onClick={ async () =>
							setCopied(
								await copyText(
									[ message, ...details, technical ].join(
										'\n'
									)
								)
							)
						}
					>
						{ copied ? 'Copied' : 'Copy details' }
					</Button>
				) }
			</div>
		</div>
	);
}
