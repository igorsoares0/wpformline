<?php
/**
 * Registry of field types.
 *
 * @package Formline
 */

namespace Formline\Schema;

use Formline\Fields;
use Formline\Fields\AbstractField;

defined( 'ABSPATH' ) || exit;

/**
 * Holds one AbstractField instance per type slug.
 */
final class FieldRegistry {

	/**
	 * Registered types keyed by slug.
	 *
	 * @var array<string, AbstractField>
	 */
	private $types = array();

	/**
	 * Registers the free field types.
	 *
	 * @return void
	 */
	public function register_defaults() {
		$defaults = array(
			new Fields\Text(),
			new Fields\Textarea(),
			new Fields\Email(),
			new Fields\Number(),
			new Fields\Phone(),
			new Fields\Select(),
			new Fields\Radio(),
			new Fields\Checkbox(),
			new Fields\Date(),
			new Fields\Hidden(),
			new Fields\Heading(),
			new Fields\Image(),
			new Fields\Html(),
			new Fields\Divider(),
		);
		foreach ( $defaults as $field ) {
			$this->register( $field );
		}
	}

	/**
	 * Registers (or replaces) a field type.
	 *
	 * @param AbstractField $field Field type.
	 * @return void
	 */
	public function register( AbstractField $field ) {
		$this->types[ $field->type() ] = $field;
	}

	/**
	 * Removes a field type.
	 *
	 * @param string $type Type slug.
	 * @return void
	 */
	public function unregister( $type ) {
		unset( $this->types[ $type ] );
	}

	/**
	 * Whether a type is registered.
	 *
	 * @param string $type Type slug.
	 * @return bool
	 */
	public function has( $type ) {
		return is_string( $type ) && isset( $this->types[ $type ] );
	}

	/**
	 * Gets a field type.
	 *
	 * @param string $type Type slug.
	 * @return AbstractField|null
	 */
	public function get( $type ) {
		return $this->has( $type ) ? $this->types[ $type ] : null;
	}

	/**
	 * All registered types.
	 *
	 * @return array<string, AbstractField>
	 */
	public function all() {
		return $this->types;
	}
}
