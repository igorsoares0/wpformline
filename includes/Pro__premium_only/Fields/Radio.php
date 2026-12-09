<?php
/**
 * Radio group with the Pro card display.
 *
 * @package Formline
 */

namespace Formline\Pro\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the core `radio` type when Pro is active.
 */
class Radio extends \Formline\Fields\Radio {
	use ChoiceDisplay;
}
