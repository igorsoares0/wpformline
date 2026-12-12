<?php
/**
 * Style pack: surface color, hidden labels, typography, bundled fonts, image shapes and the
 * lead capture templates.
 *
 * @package Formline
 */

namespace Formline\Tests\Pro;

use Formline\Forms\FormRepository;
use Formline\Plan;
use Formline\Schema\Sanitizer;
use Formline\Style\Style;
use Formline\Templates\Templates;

/**
 * @covers \Formline\Style\Style
 * @covers \Formline\Pro\Fonts
 * @covers \Formline\Pro\Styling
 */
class StylePackTest extends ProTestCase {

	private function styled( array $style, array $fields = null ) {
		$schema          = $this->contact_schema();
		$schema['style'] = $style;
		if ( null !== $fields ) {
			$schema['fields'] = $fields;
		}
		return $this->create_form( $schema );
	}

	public function test_sanitize_keeps_new_options_and_rejects_junk() {
		$style = Style::sanitize(
			array(
				'colors'        => array(
					'background' => '#fdf0dc',
					'heading'    => 'not-a-color',
					'fieldText'  => '',
				),
				'font'          => array(
					'heading'       => 'Fraunces"; } body { display:none',
					'headingSize'   => 'xl',
					'headingWeight' => 300,
					'headingCase'   => 'upper',
					'controlsCase'  => 'shout',
				),
				'labelPosition' => 'hidden',
				'align'         => 'center',
				'button'        => array(
					'align' => 'center',
					'shape' => 'pill',
				),
			)
		);
		$this->assertSame( '#FDF0DC', $style['colors']['background'] );
		$this->assertArrayNotHasKey( 'heading', $style['colors'] );
		$this->assertSame( '', $style['colors']['fieldText'], 'Optional colors can be cleared' );
		$this->assertSame( 'Fraunces  body  displaynone', $style['font']['heading'], 'Only letters, digits, spaces and dashes survive' );
		$this->assertSame( 'xl', $style['font']['headingSize'] );
		$this->assertSame( 300, $style['font']['headingWeight'] );
		$this->assertArrayNotHasKey( 'controlsCase', $style['font'] );
		$this->assertSame( 'hidden', $style['labelPosition'] );
		$this->assertSame( 'pill', $style['button']['shape'] );
	}

	public function test_free_plan_drops_the_style_pack() {
		Plan::set_override( false );
		$style = ( new Sanitizer() )->sanitize(
			array(
				'fields' => array(),
				'style'  => array(
					'preset'        => 'minimal',
					'labelPosition' => 'hidden',
					'colors'        => array( 'background' => '#000000' ),
				),
			)
		)['style'];
		$this->assertSame( array( 'preset' => 'minimal' ), $style );
	}

	public function test_variables_and_classes() {
		$s       = Style::resolve(
			Style::sanitize(
				array(
					'colors'        => array(
						'background' => '#000000',
						'fieldText'  => '#111111',
					),
					'font'          => array(
						'heading'     => 'Oswald',
						'headingSize' => 'lg',
						'headingCase' => 'upper',
					),
					'labelPosition' => 'hidden',
					'align'         => 'center',
					'button'        => array( 'shape' => 'pill' ),
				)
			)
		);
		$vars    = Style::css_vars( $s );
		$classes = Style::classes( $s );
		$this->assertSame( '#000000', $vars['--formline-surface'] );
		$this->assertSame( '#111111', $vars['--formline-field-text'] );
		$this->assertSame( '"Oswald", sans-serif', $vars['--formline-heading-font'] );
		$this->assertSame( '2.25em', $vars['--formline-heading-size'] );
		foreach ( array( 'formline-has-surface', 'formline-labels-hidden', 'formline-text-center', 'formline-heading-upper', 'formline-button-pill' ) as $class ) {
			$this->assertContains( $class, $classes );
		}
		$this->assertNotContains( 'formline-controls-upper', $classes );
		$this->assertContains( 'formline-heading-font', $classes );
		$this->assertContains( 'formline-heading-sized', $classes );
		$this->assertSame( '"Fraunces", Georgia, serif', Style::font_stack( 'Fraunces' ), 'Bundled serifs fall back to a serif' );
		$this->assertSame( '"Brand Sans", sans-serif', Style::font_stack( 'Brand Sans' ), 'Never "inherit" inside a font list' );

		$plain = Style::classes( Style::resolve( array() ) );
		$this->assertNotContains( 'formline-has-surface', $plain, 'Nothing changes for existing forms' );
		$this->assertNotContains( 'formline-heading-sized', $plain, 'Untouched headings keep the theme’s type' );
	}

	public function test_hidden_labels_become_placeholders_but_stay_for_screen_readers() {
		$fields = array(
			array(
				'id'    => 'f_name',
				'type'  => 'text',
				'name'  => 'name',
				'label' => 'Your name',
			),
			array(
				'id'          => 'f_mail',
				'type'        => 'email',
				'name'        => 'email',
				'label'       => 'Email',
				'placeholder' => 'you@example.com',
			),
			array(
				'id'      => 'f_pick',
				'type'    => 'select',
				'name'    => 'pick',
				'label'   => 'Topic',
				'options' => array( 'A', 'B' ),
			),
		);
		$html   = do_shortcode( '[formline id="' . $this->styled( array( 'labelPosition' => 'hidden' ), $fields ) . '"]' );
		$this->assertStringContainsString( 'formline-labels-hidden', $html );
		$this->assertMatchesRegularExpression( '/<label class="formline-label"[^>]*>Your name/', $html );
		$this->assertStringContainsString( 'placeholder="Your name"', $html );
		$this->assertStringContainsString( 'placeholder="you@example.com"', $html, 'An explicit placeholder wins' );
		$this->assertStringContainsString( '<option value="">Topic</option>', $html );

		$classic = do_shortcode( '[formline id="' . $this->styled( array(), $fields ) . '"]' );
		$this->assertStringNotContainsString( 'placeholder="Your name"', $classic );
	}

	public function test_bundled_fonts_load_only_when_used() {
		$this->styled( array() );
		do_shortcode(
			'[formline id="' . $this->styled(
				array(
					'font' => array(
						'family'  => 'Inter',
						'heading' => 'Fraunces',
					),
				)
			) . '"]'
		);
		$this->assertTrue( wp_style_is( 'formline-font-inter', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'formline-font-fraunces', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'formline-font-oswald', 'enqueued' ) );
		$this->assertSame( array(), \Formline\Pro\Fonts::used( Style::resolve( array( 'font' => array( 'family' => 'Georgia' ) ) ) ), 'Theme fonts are not ours to load' );
		foreach ( \Formline\Pro\Fonts::LIBRARY as $slug ) {
			$this->assertFileExists( FORMLINE_PLUGIN_DIR . 'assets/fonts__premium_only/' . $slug . '.css' );
			$this->assertFileExists( FORMLINE_PLUGIN_DIR . 'assets/fonts__premium_only/' . $slug . '-OFL.txt' );
		}
	}

	public function test_image_shape() {
		$fields = array(
			array(
				'id'         => 'f_img',
				'type'       => 'image',
				'image'      => array( 'url' => 'https://example.com/me.jpg' ),
				'shape'      => 'circle',
				'imageWidth' => 25,
			),
		);
		$html   = do_shortcode( '[formline id="' . $this->styled( array(), $fields ) . '"]' );
		$this->assertStringContainsString( 'formline-image formline-image--circle', $html );
		$saved = ( new FormRepository() )->get( $this->styled( array(), array( array_merge( $fields[0], array( 'shape' => 'blob' ) ) ) ) )['schema']['fields'][0];
		$this->assertSame( 'default', $saved['shape'] );
	}

	public function test_own_page_follows_the_form() {
		$split               = Style::resolve(
			array(
				'colors'    => array( 'background' => '#000000' ),
				'container' => array(
					'type'  => 'split',
					'image' => array( 'url' => 'https://example.com/a.jpg' ),
				),
			)
		);
		list( $class, $css ) = \Formline\Forms\FormPage::page_look( $split );
		$this->assertSame( 'formline-form-page formline-form-page--full formline-form-page--split', $class );
		$this->assertSame( '--formline-page-bg:#000000', $css );

		list( $class, $css ) = \Formline\Forms\FormPage::page_look( Style::resolve( array( 'container' => array( 'type' => 'split' ) ) ) );
		$this->assertSame( 'formline-form-page', $class, 'No image, no full-screen layout' );
		$this->assertSame( '', $css );
	}

	public function test_lead_templates_create_working_forms() {
		$templates = Templates::all();
		foreach ( array( 'lead-magnet-guide', 'meal-plan', 'discount-split', 'newsletter-split' ) as $id ) {
			$this->assertArrayHasKey( $id, $templates );
			$this->assertTrue( $templates[ $id ]['pro'] );
			$this->assertStringNotContainsString( '{assets}', wp_json_encode( $templates[ $id ] ) );

			$form_id = $this->create_form( $templates[ $id ]['schema'] );
			$html    = do_shortcode( '[formline id="' . $form_id . '"]' );
			$this->assertStringContainsString( 'formline-labels-hidden', $html, $id );
			$this->assertStringContainsString( FORMLINE_PLUGIN_URL . 'assets/templates/images/', $html, $id );
		}

		$discount = ( new FormRepository() )->get( $this->create_form( $templates['discount-split']['schema'] ) )['schema']['style'];
		$this->assertTrue( $discount['container']['inset'] );
		$html = do_shortcode( '[formline id="' . $this->create_form( $templates['discount-split']['schema'] ) . '"]' );
		$this->assertStringContainsString( 'formline-split--inset formline-split--surface', $html );
		$this->assertStringContainsString( '--formline-surface:#000000', $html );
	}
}
