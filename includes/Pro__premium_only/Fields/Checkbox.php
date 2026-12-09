<?php
/**
 * Checkbox group with the Pro card and toggle displays.
 *
 * @package Formline
 */

namespace Formline\Pro\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the core `checkbox` type when Pro is active.
 */
class Checkbox extends \Formline\Fields\Checkbox {
	use ChoiceDisplay;
}
