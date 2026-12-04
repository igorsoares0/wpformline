/**
 * Picks an image from the WordPress media library (wp.media) and returns the shared image object:
 * `{ attachmentId, url, alt, focalPoint }`. `url` is kept for the preview and as a fallback.
 */
import { Button } from '@wordpress/components';

/**
 * Opens the media modal.
 *
 * @param {Function} onSelect ( image ) => void.
 */
function openLibrary( onSelect ) {
	if ( ! window.wp || ! window.wp.media ) {
		return;
	}
	const frame = window.wp.media( {
		title: 'Choose an image',
		button: { text: 'Use this image' },
		library: { type: 'image' },
		multiple: false,
	} );
	frame.on( 'select', () => {
		const attachment = frame.state().get( 'selection' ).first().toJSON();
		const sizes = attachment.sizes || {};
		onSelect( {
			attachmentId: attachment.id,
			url: ( sizes.large || sizes.full || attachment ).url,
			alt: attachment.alt || '',
			focalPoint: [ 0.5, 0.5 ],
		} );
	} );
	frame.open();
}

/**
 * @param {Object}   props
 * @param {string}   props.label    Label.
 * @param {Object}   props.image    Current image object or null.
 * @param {Function} props.onChange ( image|null ) => void.
 */
export default function MediaPicker( { label, image, onChange } ) {
	return (
		<div className="formline-media-picker">
			<p className="formline-label-text">{ label }</p>
			{ image && image.url ? (
				<div className="formline-media-picker__current">
					<img src={ image.url } alt="" />
					<div className="formline-media-picker__actions">
						<Button
							variant="secondary"
							size="compact"
							onClick={ () => openLibrary( onChange ) }
						>
							Replace
						</Button>
						<Button
							variant="tertiary"
							size="compact"
							isDestructive
							onClick={ () => onChange( null ) }
						>
							Remove
						</Button>
					</div>
				</div>
			) : (
				<Button
					variant="secondary"
					onClick={ () => openLibrary( onChange ) }
				>
					Choose from media library
				</Button>
			) }
		</div>
	);
}
