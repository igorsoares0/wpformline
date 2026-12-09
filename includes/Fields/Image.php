<?php
/**
 * Image block.
 *
 * @package Formline
 */

namespace Formline\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * `image`: layout-only image from the media library, with alignment, width, shape and caption.
 */
class Image extends AbstractField {

	/**
	 * {@inheritDoc}
	 */
	public function type() {
		return 'image';
	}

	/**
	 * {@inheritDoc}
	 */
	public function title() {
		return __( 'Image', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group() {
		return 'layout';
	}

	/**
	 * {@inheritDoc}
	 */
	public function glyph() {
		return '▣';
	}

	/**
	 * {@inheritDoc}
	 */
	public function description() {
		return __( 'A picture from your media library, with an optional caption.', 'formline' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function has_value() {
		return false;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $raw Raw field definition.
	 */
	public function sanitize_definition( array $raw ) {
		$align = isset( $raw['align'] ) && in_array( $raw['align'], array( 'left', 'center', 'right' ), true ) ? $raw['align'] : 'center';
		$width = isset( $raw['imageWidth'] ) && is_numeric( $raw['imageWidth'] ) ? max( 10, min( 100, (int) $raw['imageWidth'] ) ) : 100;

		return array(
			'image'      => self::sanitize_image( isset( $raw['image'] ) ? $raw['image'] : null ),
			'align'      => $align,
			'imageWidth' => $width,
			'caption'    => isset( $raw['caption'] ) && is_scalar( $raw['caption'] ) ? sanitize_text_field( (string) $raw['caption'] ) : '',
			'shape'      => isset( $raw['shape'] ) && in_array( $raw['shape'], array( 'square', 'circle' ), true ) ? $raw['shape'] : 'default',
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 */
	protected function render_control( array $field, array $ctx ) {
		$img = self::render_image( isset( $field['image'] ) ? $field['image'] : null, 'large', 'formline-image__img' );
		if ( '' === $img ) {
			return '';
		}
		$html = sprintf(
			'<figure class="formline-image formline-image--%s formline-align-%s" style="--formline-image-width:%d%%">%s',
			esc_attr( isset( $field['shape'] ) ? $field['shape'] : 'default' ),
			esc_attr( isset( $field['align'] ) ? $field['align'] : 'center' ),
			isset( $field['imageWidth'] ) ? (int) $field['imageWidth'] : 100,
			$img
		);
		if ( ! empty( $field['caption'] ) ) {
			$html .= '<figcaption class="formline-image__caption">' . esc_html( $field['caption'] ) . '</figcaption>';
		}
		return $html . '</figure>';
	}

	/**
	 * Sanitizes the shared image object: `{ attachmentId, url, alt, focalPoint }`.
	 * `attachmentId` is the source of truth; `url` is a fallback for external images.
	 *
	 * @param mixed $raw Raw image.
	 * @return array<string, mixed>|null
	 */
	public static function sanitize_image( $raw ) {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$id  = isset( $raw['attachmentId'] ) ? absint( $raw['attachmentId'] ) : 0;
		$url = isset( $raw['url'] ) ? esc_url_raw( (string) $raw['url'], array( 'http', 'https' ) ) : '';
		if ( ! $id && '' === $url ) {
			return null;
		}
		$focal = array( 0.5, 0.5 );
		if ( isset( $raw['focalPoint'] ) && is_array( $raw['focalPoint'] ) && 2 === count( $raw['focalPoint'] ) ) {
			$focal = array_map(
				static function ( $v ) {
					return max( 0, min( 1, round( (float) $v, 3 ) ) );
				},
				array_values( $raw['focalPoint'] )
			);
		}
		return array(
			'attachmentId' => $id,
			'url'          => $url,
			'alt'          => isset( $raw['alt'] ) ? sanitize_text_field( (string) $raw['alt'] ) : '',
			'focalPoint'   => $focal,
		);
	}

	/**
	 * Renders an image object. Library images go through wp_get_attachment_image() for srcset and lazy loading.
	 *
	 * @param array<string, mixed>|null $image Image object.
	 * @param string                    $size  Image size.
	 * @param string                    $css_class CSS class.
	 * @return string HTML, or '' when there is nothing to show.
	 */
	public static function render_image( $image, $size, $css_class ) {
		if ( ! is_array( $image ) ) {
			return '';
		}
		$alt   = isset( $image['alt'] ) ? (string) $image['alt'] : '';
		$focal = isset( $image['focalPoint'] ) ? $image['focalPoint'] : array( 0.5, 0.5 );
		$pos   = sprintf( 'object-position:%s%% %s%%', round( $focal[0] * 100, 1 ), round( $focal[1] * 100, 1 ) );

		if ( ! empty( $image['attachmentId'] ) && wp_attachment_is_image( (int) $image['attachmentId'] ) ) {
			$attrs = array(
				'class' => $css_class,
				'style' => $pos,
			);
			if ( '' !== $alt ) {
				$attrs['alt'] = $alt;
			}
			return (string) wp_get_attachment_image( (int) $image['attachmentId'], $size, false, $attrs );
		}
		if ( ! empty( $image['url'] ) ) {
			return sprintf(
				'<img class="%s" src="%s" alt="%s" style="%s" loading="lazy" decoding="async">',
				esc_attr( $css_class ),
				esc_url( $image['url'] ),
				esc_attr( $alt ),
				esc_attr( $pos )
			);
		}
		return '';
	}
}
