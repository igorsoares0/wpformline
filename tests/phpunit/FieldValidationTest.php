<?php
/**
 * Field type validation tests.
 *
 * @package Formline
 */

namespace Formline\Tests;

use Formline\Submission\Validator;

/**
 * @covers \Formline\Submission\Validator
 * @covers \Formline\Fields\AbstractField
 */
class FieldValidationTest extends TestCase {

	/**
	 * Validates one value for one field definition.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $value Raw value.
	 * @return array{values: array<string, mixed>, errors: array<string, string>}
	 */
	private function run_field( array $field, $value ) {
		$field = array_merge(
			array(
				'id'       => 'f_x',
				'name'     => 'x',
				'label'    => 'X',
				'required' => false,
			),
			$field
		);
		return Validator::validate( array( $field ), array( 'f_x' => $value ) );
	}

	/**
	 * Cases: field definition, raw value, expected to be valid.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: mixed, 2: bool}>
	 */
	public function cases() {
		$options = array(
			'options' => array(
				array(
					'label' => 'A',
					'value' => 'a',
				),
				array(
					'label' => 'B',
					'value' => 'b',
				),
			),
		);

		return array(
			'text ok'               => array(
				array(
					'type'      => 'text',
					'maxLength' => 5,
				),
				'abc',
				true,
			),
			'text too long'         => array(
				array(
					'type'      => 'text',
					'maxLength' => 2,
				),
				'abc',
				false,
			),
			'text too short'        => array(
				array(
					'type'      => 'text',
					'minLength' => 4,
				),
				'abc',
				false,
			),
			'text pattern ok'       => array(
				array(
					'type'    => 'text',
					'pattern' => '[A-Z]{3}',
				),
				'ABC',
				true,
			),
			'text pattern fail'     => array(
				array(
					'type'    => 'text',
					'pattern' => '[A-Z]{3}',
				),
				'ABCD',
				false,
			),
			'textarea ok'           => array( array( 'type' => 'textarea' ), "line 1\nline 2", true ),
			'email ok'              => array( array( 'type' => 'email' ), 'jane@example.com', true ),
			'email bad'             => array( array( 'type' => 'email' ), 'jane@', false ),
			'number ok'             => array(
				array(
					'type' => 'number',
					'min'  => 1,
					'max'  => 10,
					'step' => 0.5,
				),
				'2.5',
				true,
			),
			'number not numeric'    => array( array( 'type' => 'number' ), '12a', false ),
			'number below min'      => array(
				array(
					'type' => 'number',
					'min'  => 1,
				),
				'0',
				false,
			),
			'number off step'       => array(
				array(
					'type' => 'number',
					'step' => 2,
				),
				'3',
				false,
			),
			'phone ok'              => array( array( 'type' => 'phone' ), '+55 (11) 91234-5678', true ),
			'phone letters'         => array( array( 'type' => 'phone' ), '555-CALL', false ),
			'select ok'             => array( array_merge( array( 'type' => 'select' ), $options ), 'a', true ),
			'select not in options' => array( array_merge( array( 'type' => 'select' ), $options ), 'z', false ),
			'radio ok'              => array( array_merge( array( 'type' => 'radio' ), $options ), 'b', true ),
			'checkbox ok'           => array( array_merge( array( 'type' => 'checkbox' ), $options ), array( 'a', 'b' ), true ),
			'checkbox bad option'   => array( array_merge( array( 'type' => 'checkbox' ), $options ), array( 'a', 'z' ), false ),
			'date ok'               => array(
				array(
					'type' => 'date',
					'min'  => '2026-01-01',
				),
				'2026-02-28',
				true,
			),
			'date impossible'       => array( array( 'type' => 'date' ), '2026-02-30', false ),
			'date before min'       => array(
				array(
					'type' => 'date',
					'min'  => '2026-01-01',
				),
				'2025-12-31',
				false,
			),
			'hidden ok'             => array( array( 'type' => 'hidden' ), 'anything', true ),
		);
	}

	/**
	 * @dataProvider cases
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $value Raw value.
	 * @param bool                 $valid Expected validity.
	 */
	public function test_field_validation( array $field, $value, $valid ) {
		$result = $this->run_field( $field, $value );

		if ( $valid ) {
			$this->assertSame( array(), $result['errors'] );
			$this->assertArrayHasKey( 'f_x', $result['values'] );
		} else {
			$this->assertArrayHasKey( 'f_x', $result['errors'] );
			$this->assertArrayNotHasKey( 'f_x', $result['values'] );
		}
	}

	public function test_required_field_must_not_be_empty() {
		$result = $this->run_field(
			array(
				'type'     => 'text',
				'required' => true,
			),
			'   '
		);
		$this->assertArrayHasKey( 'f_x', $result['errors'] );
	}

	public function test_optional_empty_field_is_skipped() {
		$result = $this->run_field( array( 'type' => 'email' ), '' );
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( array(), $result['values'] );
	}

	public function test_layout_fields_and_unknown_keys_are_ignored() {
		$result = Validator::validate(
			array(
				array(
					'id'   => 'f_div',
					'type' => 'divider',
				),
			),
			array(
				'f_div'   => 'x',
				'f_other' => 'y',
			)
		);
		$this->assertSame( array(), $result['values'] );
	}

	public function test_text_is_sanitized() {
		$result = $this->run_field( array( 'type' => 'text' ), '<b>Jane</b> ' );
		$this->assertSame( 'Jane', $result['values']['f_x'] );
	}
}
