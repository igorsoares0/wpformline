<?php
/**
 * Visual fields and the full style editor.
 *
 * @package Formline
 */

namespace Formline\Tests\Pro;

use Formline\Forms\FormRepository;
use Formline\Plan;
use Formline\Schema\Sanitizer;
use Formline\Submission\Validator;

/**
 * @covers \Formline\Pro\VisualFields
 * @covers \Formline\Pro\Styling
 * @covers \Formline\Pro\Fields\Rating
 * @covers \Formline\Pro\Fields\Nps
 */
class VisualAndStyleTest extends ProTestCase {

	public function test_cards_toggle_and_input_icon_render() {
		$schema                      = $this->contact_schema();
		$schema['fields'][0]['icon'] = 'user';
		$schema['fields'][]          = array(
			'id'      => 'f_srv',
			'type'    => 'radio',
			'label'   => 'Service',
			'display' => 'cards',
			'options' => array(
				array(
					'label' => 'Design',
					'value' => 'design',
					'icon'  => 'brush',
				),
				array(
					'label' => 'Code',
					'value' => 'code',
					'icon'  => 'nope',
				),
			),
		);
		$schema['fields'][]          = array(
			'id'      => 'f_nl',
			'type'    => 'checkbox',
			'label'   => 'Newsletter',
			'display' => 'toggle',
			'options' => array( 'Yes' ),
		);
		$html                        = do_shortcode( '[formline id="' . $this->create_form( $schema ) . '"]' );

		$this->assertStringContainsString( 'formline-choices--cards', $html );
		$this->assertStringContainsString( 'formline-choice__icon', $html );
		$this->assertSame( 1, substr_count( $html, 'formline-choice__icon' ), 'Unknown icons are dropped' );
		$this->assertStringContainsString( 'formline-choices--toggle', $html );
		$this->assertStringContainsString( 'formline-input-icon', $html );
	}

	public function test_rating_and_nps_validation() {
		$fields = array(
			array(
				'id'          => 'f_r',
				'type'        => 'rating',
				'label'       => 'Rate',
				'max'         => 5,
				'ratingStyle' => 'stars',
				'required'    => true,
			),
			array(
				'id'       => 'f_n',
				'type'     => 'nps',
				'label'    => 'NPS',
				'required' => true,
			),
		);
		$ok     = Validator::validate(
			$fields,
			array(
				'f_r' => '4',
				'f_n' => '0',
			)
		);
		$this->assertSame( array(), $ok['errors'] );
		$this->assertSame( '0', $ok['values']['f_n'], 'Zero is a valid NPS answer' );

		$bad = Validator::validate(
			$fields,
			array(
				'f_r' => '6',
				'f_n' => '11',
			)
		);
		$this->assertArrayHasKey( 'f_r', $bad['errors'] );
		$this->assertArrayHasKey( 'f_n', $bad['errors'] );
	}

	public function test_stars_are_highest_first_for_the_css_highlight() {
		$schema             = $this->contact_schema();
		$schema['fields'][] = array(
			'id'    => 'f_r',
			'type'  => 'rating',
			'label' => 'Rate',
			'max'   => 5,
		);
		$html               = do_shortcode( '[formline id="' . $this->create_form( $schema ) . '"]' );

		preg_match_all( '/class="formline-rating__input" name="[^"]+" value="(\d)"/', $html, $m );
		$this->assertSame( array( '5', '4', '3', '2', '1' ), $m[1] );
	}

	public function test_full_style_and_split_layout_with_pro() {
		$attachment      = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$schema          = $this->contact_schema();
		$schema['style'] = array(
			'preset'     => 'bold',
			'fieldStyle' => 'underline',
			'container'  => array(
				'type'  => 'split',
				'side'  => 'right',
				'image' => array( 'attachmentId' => $attachment ),
			),
		);
		$form_id         = $this->create_form( $schema );
		$style           = ( new FormRepository() )->get( $form_id )['schema']['style'];

		$this->assertSame( 'bold', $style['preset'] );
		$this->assertSame( 'underline', $style['fieldStyle'] );
		$this->assertSame( 'split', $style['container']['type'] );

		$html = do_shortcode( '[formline id="' . $form_id . '"]' );
		$this->assertStringContainsString( 'formline-split formline-split--right', $html );
		$this->assertStringContainsString( 'formline-fields-underline', $html );
	}

	public function test_free_plan_keeps_only_free_style_and_refuses_pro_presets() {
		Plan::set_override( false );
		$style = ( new Sanitizer() )->sanitize(
			array(
				'fields' => array(),
				'style'  => array(
					'preset'     => 'minimal',
					'radius'     => 3,
					'fieldStyle' => 'underline',
					'colors'     => array(
						'primary' => '#123456',
						'border'  => '#000000',
					),
				),
			)
		)['style'];
		$this->assertSame(
			array(
				'preset' => 'minimal',
				'colors' => array( 'primary' => '#123456' ),
				'radius' => 3,
			),
			$style
		);

		$result = ( new Sanitizer() )->sanitize(
			array(
				'fields' => array(),
				'style'  => array( 'preset' => 'dark' ),
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'style.preset', $result->get_error_data()['errors'][0]['path'] );
	}
}
