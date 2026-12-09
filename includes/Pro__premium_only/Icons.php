<?php
/**
 * Small built-in SVG icon set (stroke icons, 24×24) for input icons and option cards.
 *
 * @package Formline
 */

namespace Formline\Pro;

defined( 'ABSPATH' ) || exit;

/**
 * Icons by name.
 */
final class Icons {

	/**
	 * SVG path data keyed by icon name.
	 *
	 * @return array<string, string>
	 */
	public static function paths() {
		return array(
			'mail'     => 'M4 6h16v12H4z M4 7l8 6 8-6',
			'phone'    => 'M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2',
			'user'     => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8z M4 21a8 8 0 0 1 16 0',
			'building' => 'M5 21V4h10v17 M15 9h4v12 M8 8h2 M8 12h2 M8 16h2 M3 21h18',
			'calendar' => 'M4 6h16v14H4z M4 10h16 M8 3v4 M16 3v4',
			'link'     => 'M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1 M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1',
			'globe'    => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z M3 12h18 M12 3a14 14 0 0 1 0 18 M12 3a14 14 0 0 0 0 18',
			'pin'      => 'M12 21s7-6 7-11a7 7 0 0 0-14 0c0 5 7 11 7 11z M12 12a2 2 0 1 0 0-4 2 2 0 0 0 0 4z',
			'money'    => 'M12 3v18 M16 7a4 3 0 0 0-4-2c-2.5 0-4 1.3-4 3s1.5 2.6 4 3 4 1.3 4 3-1.5 3-4 3a4 3 0 0 1-4-2',
			'message'  => 'M4 5h16v11H8l-4 4z',
			'star'     => 'M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z',
			'heart'    => 'M12 20s-7-4.5-9-9a5 5 0 0 1 9-3 5 5 0 0 1 9 3c-2 4.5-9 9-9 9z',
			'check'    => 'M5 12l5 5 9-10',
			'bolt'     => 'M13 3L5 14h6l-1 7 8-11h-6z',
			'brush'    => 'M15 4l5 5-9 9H6v-5z M4 20h4',
			'code'     => 'M8 8l-4 4 4 4 M16 8l4 4-4 4 M13 5l-2 14',
		);
	}

	/**
	 * Inline SVG for an icon, or '' when unknown.
	 *
	 * @param string $name  Icon name.
	 * @param string $css_class CSS class.
	 * @return string
	 */
	public static function svg( $name, $css_class = 'formline-icon' ) {
		$paths = self::paths();
		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}
		return sprintf(
			'<svg class="%s" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="%s"/></svg>',
			esc_attr( $css_class ),
			esc_attr( $paths[ $name ] )
		);
	}
}
