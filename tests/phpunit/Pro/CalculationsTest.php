<?php
/**
 * Formulas and calculation fields.
 *
 * @package Formline
 */

namespace Formline\Tests\Pro;

use Formline\Entries\Repository;
use Formline\Pro\Formula;

/**
 * @covers \Formline\Pro\Formula
 * @covers \Formline\Pro\Calculations
 * @covers \Formline\Pro\Fields\Calculation
 */
class CalculationsTest extends ProTestCase {

	/**
	 * Formula cases.
	 *
	 * @return array<string, array{0: string, 1: array<string, float>, 2: float}>
	 */
	public function formulas() {
		return array(
			'precedence'       => array( '2 + 3 * 4', array(), 14.0 ),
			'parentheses'      => array( '(2 + 3) * 4', array(), 20.0 ),
			'unary minus'      => array( '-(2 + 3) * 2', array(), -10.0 ),
			'references'       => array(
				'{qty} * {price} + 10',
				array(
					'qty'   => 3,
					'price' => 2.5,
				),
				17.5,
			),
			'unknown ref is 0' => array( '{missing} + 1', array(), 1.0 ),
			'division by zero' => array( '{x} / 0', array( 'x' => 5 ), 0.0 ),
			'modulo'           => array( '10 % 4', array(), 2.0 ),
			'functions'        => array( 'max({a}, 5) - min(1, 2) + round(10 / 3, 2)', array( 'a' => 9 ), 11.33 ),
			'ceil floor abs'   => array( 'ceil(1.2) + floor(1.8) + abs(-2)', array(), 5.0 ),
		);
	}

	/**
	 * @dataProvider formulas
	 *
	 * @param string               $formula  Formula.
	 * @param array<string, float> $vars     Variables.
	 * @param float                $expected Result.
	 */
	public function test_formulas( $formula, $vars, $expected ) {
		$this->assertEqualsWithDelta( $expected, Formula::evaluate( $formula, $vars ), 1e-9 );
	}

	public function test_a_hidden_calculation_counts_as_zero_and_is_not_stored() {
		$schema             = $this->contact_schema();
		$schema['fields'][] = array(
			'id'    => 'f_qty',
			'type'  => 'number',
			'name'  => 'qty',
			'label' => 'Seats',
		);
		$schema['fields'][] = array(
			'id'         => 'f_sub',
			'type'       => 'calculation',
			'name'       => 'extra',
			'label'      => 'Extra',
			'formula'    => '{qty} * 10',
			'conditions' => array(
				'action' => 'show',
				'match'  => 'all',
				'rules'  => array(
					array(
						'field' => 'f_qty',
						'op'    => 'gt',
						'value' => '100',
					),
				),
			),
		);
		$schema['fields'][] = array(
			'id'      => 'f_tot',
			'type'    => 'calculation',
			'name'    => 'total',
			'label'   => 'Total',
			'formula' => '{extra} + 1',
		);
		$form_id            = $this->create_form( $schema );
		$this->submit(
			$form_id,
			$this->valid_params(
				$form_id,
				array(
					'f_name'  => 'Ana',
					'f_email' => 'ana@example.com',
					'f_qty'   => '2',
				)
			)
		);

		global $wpdb;
		$values = ( new Repository() )->find( (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}formline_entries" ) )['values']; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertArrayNotHasKey( 'f_sub', $values, 'Hidden fields are not stored' );
		$this->assertSame( '1', $values['f_tot'], 'The hidden calculation counts as 0, like in the browser' );
	}

	public function test_no_code_execution_and_clear_errors() {
		$this->assertNotNull( Formula::error( 'system("ls")', array() ) );
		$this->assertNotNull( Formula::error( '2 +', array() ) );
		$this->assertNotNull( Formula::error( '{nope} * 2', array( 'qty' ) ) );
		$this->assertNull( Formula::error( '{qty} * 2', array( 'qty' ) ) );
	}

	public function test_server_recomputes_and_ignores_the_browser() {
		$schema                 = $this->contact_schema();
		$schema['fields']       = array(
			array(
				'id'    => 'f_qty',
				'type'  => 'number',
				'name'  => 'qty',
				'label' => 'Quantity',
			),
			array(
				'id'      => 'f_size',
				'type'    => 'radio',
				'name'    => 'size',
				'label'   => 'Size',
				'options' => array(
					array(
						'label'  => 'Small',
						'value'  => 'small',
						'amount' => 10,
					),
					array(
						'label'  => 'Large',
						'value'  => 'large',
						'amount' => 25,
					),
				),
			),
			array(
				'id'      => 'f_extras',
				'type'    => 'checkbox',
				'name'    => 'extras',
				'label'   => 'Extras',
				'options' => array(
					array(
						'label'  => 'Gift wrap',
						'value'  => 'gift',
						'amount' => 5,
					),
					array(
						'label'  => 'Express',
						'value'  => 'express',
						'amount' => 15,
					),
				),
			),
			array(
				'id'       => 'f_sub',
				'type'     => 'calculation',
				'name'     => 'subtotal',
				'label'    => 'Subtotal',
				'formula'  => '{qty} * {size}',
				'format'   => 'currency',
				'currency' => 'BRL',
			),
			array(
				'id'       => 'f_tot',
				'type'     => 'calculation',
				'name'     => 'total',
				'label'    => 'Total',
				'formula'  => '{subtotal} + {extras}',
				'format'   => 'currency',
				'currency' => 'BRL',
			),
		);
		$schema['confirmation'] = array(
			'type'    => 'message',
			'message' => 'Total: {field:total}',
		);
		$form_id                = $this->create_form( $schema );

		$response = $this->submit(
			$form_id,
			$this->valid_params(
				$form_id,
				array(
					'f_qty'    => '3',
					'f_size'   => 'large',
					'f_extras' => array( 'gift', 'express' ),
					'f_tot'    => '1', // Tampered value from the browser: ignored.
				)
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( 'R$ 95.00', $response->get_data()['html'] );

		global $wpdb;
		$entry_id = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$wpdb->prefix}formline_entries" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$values   = ( new Repository() )->find( $entry_id )['values'];
		$this->assertSame( '75', $values['f_sub'] );
		$this->assertSame( '95', $values['f_tot'] );
	}

	public function test_render_carries_formula_and_references() {
		$schema             = $this->contact_schema();
		$schema['fields'][] = array(
			'id'    => 'f_n',
			'type'  => 'number',
			'name'  => 'n',
			'label' => 'N',
		);
		$schema['fields'][] = array(
			'id'      => 'f_c',
			'type'    => 'calculation',
			'name'    => 'c',
			'label'   => 'Double',
			'formula' => '{n} * 2',
		);
		$html               = do_shortcode( '[formline id="' . $this->create_form( $schema ) . '"]' );

		$this->assertStringContainsString( 'data-formline-calc=', $html );
		$this->assertStringContainsString( '&quot;f_n&quot;', $html, 'Reference map names the field id' );
	}
}
