<?php
/**
 * Server-side form rendering.
 *
 * @package Formline
 */

namespace Formline\Render;

use Formline\Install\Installer;
use Formline\Plugin;
use Formline\Schema\Schema;
use Formline\Settings;
use Formline\Style\Style;
use Formline\Submission\Antispam;
use Formline\Submission\Captcha;
use Formline\Submission\Handler;

defined( 'ABSPATH' ) || exit;

/**
 * Renders a form from its schema. The output is identical for every visitor, so it can be page-cached.
 */
final class FormRenderer {

	/**
	 * Number of forms rendered in this request, used to keep HTML ids unique.
	 *
	 * @var int
	 */
	private static $instances = 0;

	/**
	 * Renders a form.
	 *
	 * @param int                  $form_id Form post ID.
	 * @param array<string, mixed> $args    `preview` (bool): render inactive forms too (admin preview).
	 * @return string HTML.
	 */
	public static function render( $form_id, array $args = array() ) {
		$preview = ! empty( $args['preview'] );
		$schema  = Schema::load( $form_id, ! $preview );
		if ( ! $schema ) {
			return current_user_can( Installer::CAPABILITY )
				? '<p class="formline-admin-notice">' . esc_html__( 'This form does not exist or is inactive. Only admins see this message.', 'formline' ) . '</p>'
				: '';
		}

		Assets::enqueue();
		++self::$instances;

		$form_id  = $schema->form_id();
		$settings = $schema->settings();
		$uid      = 'formline-' . $form_id . '-' . self::$instances;
		$page_url = SmartTags::current_url();
		$style    = $schema->style();
		$ctx      = array(
			'form_id'  => $form_id,
			'uid'      => $uid,
			'schema'   => $schema,
			'page_url' => $page_url,
			// With hidden labels, the label doubles as the placeholder (it stays for screen readers).
			'labels'   => isset( $style['labelPosition'] ) ? $style['labelPosition'] : 'top',
		);

		$status = self::nojs_status( $form_id );
		if ( 'success' === $status ) {
			return self::render_nojs_success( $schema, $uid );
		}

		$classes  = trim( 'formline-form ' . $settings['cssClass'] );
		$layout   = sanitize_html_class( $settings['layout'] );
		$provider = Captcha::active_provider( $settings['challenge'] );

		$html  = sprintf(
			'<div class="%s" id="%s" style="%s">',
			esc_attr( implode( ' ', array_merge( array( 'formline-form-wrap', 'formline-layout-' . $layout ), Style::classes( $style ) ) ) ),
			esc_attr( $uid ),
			esc_attr( Style::inline( Style::css_vars( $style ) ) )
		);
		$html .= sprintf(
			'<form class="%s" data-formline-id="%d" action="%s" method="post"%s>',
			esc_attr( $classes ),
			$form_id,
			esc_url( rest_url( 'formline/v1/submit/' . $form_id ) ),
			'recaptcha' === $provider ? ' data-formline-recaptcha="' . esc_attr( (string) Settings::get( 'recaptcha_site_key' ) ) . '"' : ''
		);
		$html .= sprintf(
			'<div class="formline-notice%s" role="status" aria-live="polite" tabindex="-1">%s</div>',
			'' !== $status && 'success' !== $status ? ' formline-notice--error' : '',
			'' !== $status && 'success' !== $status ? esc_html( self::status_notices()[ $status ] ) : ''
		);

		$html .= '<div class="formline-fields">';
		foreach ( $schema->fields() as $field ) {
			$html .= self::render_field( $field, $ctx );
		}
		$html .= '</div>';

		$html .= self::render_protection( $form_id, $uid, $page_url );
		$html .= self::render_captcha( $provider );
		$html .= sprintf(
			'<div class="formline-actions"><button type="submit" class="formline-submit">%s</button></div>',
			esc_html( $settings['submitLabel'] )
		);
		$html .= '</form></div>';

		/**
		 * Filters the whole form HTML (e.g. to wrap it in a layout).
		 *
		 * @param string               $html   Form HTML.
		 * @param Schema               $form   Form schema.
		 * @param array<string, mixed> $style  Resolved style.
		 */
		return (string) apply_filters( 'formline_form_html', $html, $schema, $style );
	}

	/**
	 * Renders one field through its type and the `formline_render_field_{type}` filter.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param array<string, mixed> $ctx   Render context.
	 * @return string
	 */
	private static function render_field( array $field, array $ctx ) {
		$type = Plugin::instance()->fields()->get( isset( $field['type'] ) ? $field['type'] : '' );
		if ( ! $type ) {
			return '';
		}
		if ( $type->has_value() && isset( $field['defaultValue'] ) && '' !== $field['defaultValue'] && 'hidden' !== $field['type'] ) {
			$ctx['value'] = $field['defaultValue'];
		}

		$html = $type->render( $field, $ctx );

		/**
		 * Filters the HTML of a field of a given type.
		 *
		 * @param string               $html  Field HTML.
		 * @param array<string, mixed> $field Field definition.
		 * @param Schema               $form  Form schema.
		 */
		$html = (string) apply_filters( "formline_render_field_{$field['type']}", $html, $field, $ctx['schema'] );

		/**
		 * Filters the HTML of any field (after the type-specific filter).
		 *
		 * @param string               $html  Field HTML.
		 * @param array<string, mixed> $field Field definition.
		 * @param Schema               $form  Form schema.
		 */
		return (string) apply_filters( 'formline_render_field', $html, $field, $ctx['schema'] );
	}

	/**
	 * Honeypot, time-trap and request metadata.
	 *
	 * @param int    $form_id  Form ID.
	 * @param string $uid      Instance id.
	 * @param string $page_url Current page URL.
	 * @return string
	 */
	private static function render_protection( $form_id, $uid, $page_url ) {
		$honeypot = Antispam::honeypot_name( $form_id );

		// Hidden with CSS (not type=hidden) so naive bots still fill it in.
		$html  = sprintf(
			'<div class="formline-hp" aria-hidden="true"><label for="%1$s">%2$s</label><input type="text" id="%1$s" name="%3$s" value="" tabindex="-1" autocomplete="off"></div>',
			esc_attr( $uid . '-hp' ),
			esc_html__( 'Leave this field empty', 'formline' ),
			esc_attr( $honeypot )
		);
		$html .= sprintf( '<input type="hidden" name="%s" value="%s">', esc_attr( Antispam::TIME_KEY ), esc_attr( Antispam::time_token( $form_id ) ) );
		$html .= sprintf( '<input type="hidden" name="_formline_source" value="%s">', esc_attr( $page_url ) );
		// The JS sets this to 0; without JS the endpoint answers with a redirect.
		$html .= '<input type="hidden" name="_formline_nojs" value="1">';

		return $html;
	}

	/**
	 * Challenge widget and its provider script (loaded only where a form uses it).
	 *
	 * @param string $provider `none`, `turnstile` or `recaptcha`.
	 * @return string
	 */
	private static function render_captcha( $provider ) {
		if ( 'turnstile' === $provider ) {
			wp_enqueue_script( 'formline-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, array( 'strategy' => 'defer' ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion, PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent -- the provider's challenge script must load from the provider (disclosed in readme.txt › External services).
			return sprintf( '<div class="formline-captcha cf-turnstile" data-sitekey="%s" data-size="flexible"></div>', esc_attr( (string) Settings::get( 'turnstile_site_key' ) ) );
		}
		if ( 'recaptcha' === $provider ) {
			wp_enqueue_script( 'formline-recaptcha', add_query_arg( 'render', rawurlencode( (string) Settings::get( 'recaptcha_site_key' ) ), 'https://www.google.com/recaptcha/api.js' ), array(), null, array( 'strategy' => 'defer' ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion, PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent -- the provider's challenge script must load from the provider (disclosed in readme.txt › External services).
			return '<input type="hidden" name="g-recaptcha-response" value="">';
		}
		return '';
	}

	/**
	 * Status passed back by the no-JS redirect (`?formline_status=success&formline_form=42`).
	 *
	 * @param int $form_id Form ID.
	 * @return string `success`, a notice key (`error`, `rate_limit`, …) or ''.
	 */
	private static function nojs_status( $form_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only display flag.
		if ( ! isset( $_GET['formline_form'], $_GET['formline_status'] ) || absint( $_GET['formline_form'] ) !== (int) $form_id ) {
			return '';
		}
		$status = sanitize_key( wp_unslash( $_GET['formline_status'] ) );
		// phpcs:enable
		return 'success' === $status || array_key_exists( $status, self::status_notices() ) ? $status : '';
	}

	/**
	 * Notices shown above the form for `?formline_status=<key>` (after a no-JS submit or a payment).
	 *
	 * @return array<string, string>
	 */
	private static function status_notices() {
		/**
		 * Filters the notices shown for return statuses, keyed by status.
		 *
		 * @param array<string, string> $notices Notices.
		 */
		return (array) apply_filters(
			'formline_status_notices',
			array(
				'error'      => __( 'There was a problem with your submission. Please check the fields and try again.', 'formline' ),
				'rate_limit' => Handler::rate_limit_message(),
			)
		);
	}

	/**
	 * Confirmation shown after a no-JS submission. Field values are not available here, so smart tags resolve empty.
	 *
	 * @param Schema $schema Schema.
	 * @param string $uid    Instance id.
	 * @return string
	 */
	private static function render_nojs_success( Schema $schema, $uid ) {
		$confirmation = $schema->confirmation();
		$message      = SmartTags::replace( $confirmation['message'], array( 'schema' => $schema ), 'html' );

		$style = $schema->style();
		return sprintf(
			'<div class="%s" id="%s" style="%s"><div class="formline-confirmation" role="status" tabindex="-1">%s</div></div>',
			esc_attr( implode( ' ', array_merge( array( 'formline-form-wrap' ), Style::classes( $style ) ) ) ),
			esc_attr( $uid ),
			esc_attr( Style::inline( Style::css_vars( $style ) ) ),
			wp_kses_post( $message )
		);
	}

	/**
	 * Resets the instance counter. Intended for tests.
	 *
	 * @return void
	 */
	public static function reset() {
		self::$instances = 0;
	}
}
