<?php
/**
 * Stand-alone, full-screen page for each form: /{base}/{slug}/.
 *
 * @package Formline
 */

namespace Formline\Forms;

use Formline\Install\Installer;
use Formline\Render\Assets;
use Formline\Render\FormRenderer;
use Formline\Schema\Schema;
use Formline\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Rewrite rule, routing and a minimal template without the theme's header and footer.
 * Admins can preview any form (also inactive ones) with ?formline_form_preview=<id>.
 */
final class FormPage {

	const QUERY_VAR   = 'formline_form_page';
	const PREVIEW_VAR = 'formline_form_preview';
	const FLUSH_FLAG  = 'formline_flush_rewrite';

	/**
	 * Form being shown on this request.
	 *
	 * @var Schema|null
	 */
	private static $schema = null;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rule' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'template_redirect' ) );
		add_action(
			'formline_form_page_base_changed',
			static function () {
				update_option( self::FLUSH_FLAG, 1, true );
			}
		);
	}

	/**
	 * URL base, e.g. `form`.
	 *
	 * @return string
	 */
	public static function base() {
		return (string) Settings::get( 'form_page_base' );
	}

	/**
	 * Adds `^form/([^/]+)/?$`.
	 *
	 * @return void
	 */
	public static function add_rewrite_rule() {
		add_rewrite_rule( '^' . preg_quote( self::base(), '/' ) . '/([^/]+)/?$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/**
	 * Flushes rewrite rules once after the base changed.
	 *
	 * @return void
	 */
	public static function maybe_flush() {
		if ( get_option( self::FLUSH_FLAG ) ) {
			delete_option( self::FLUSH_FLAG );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Registers query vars.
	 *
	 * @param string[] $vars Vars.
	 * @return string[]
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		$vars[] = self::PREVIEW_VAR;
		return $vars;
	}

	/**
	 * Public URL of a form's page, or null when it has none (inactive, disabled or no slug yet).
	 *
	 * @param \WP_Post $post Form post.
	 * @return string|null
	 */
	public static function url( $post ) {
		if ( 'publish' !== $post->post_status || '' === $post->post_name ) {
			return null;
		}
		$schema = new Schema( Schema::decode( $post->post_content ), $post->ID );
		if ( empty( $schema->settings()['formPage']['enabled'] ) ) {
			return null;
		}
		$path = self::base() . '/' . $post->post_name . '/';
		return get_option( 'permalink_structure' )
			? home_url( user_trailingslashit( $path ) )
			: add_query_arg( self::QUERY_VAR, $post->post_name, home_url( '/' ) );
	}

	/**
	 * Preview URL for admins (works for inactive forms).
	 *
	 * @param int $form_id Form ID.
	 * @return string
	 */
	public static function preview_url( $form_id ) {
		return add_query_arg( self::PREVIEW_VAR, (int) $form_id, home_url( '/' ) );
	}

	/**
	 * Serves the form page.
	 *
	 * @return void
	 */
	public static function template_redirect() {
		$slug    = (string) get_query_var( self::QUERY_VAR );
		$preview = absint( get_query_var( self::PREVIEW_VAR ) );
		if ( '' === $slug && ! $preview ) {
			return;
		}

		if ( $preview ) {
			if ( ! current_user_can( Installer::CAPABILITY ) ) {
				return;
			}
			$schema = Schema::load( $preview );
		} else {
			$post   = get_page_by_path( sanitize_title( $slug ), OBJECT, PostType::NAME );
			$schema = $post ? Schema::load( $post->ID, true ) : null;
			if ( $schema && empty( $schema->settings()['formPage']['enabled'] ) ) {
				$schema = null;
			}
		}

		if ( ! $schema ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}

		self::$schema = $schema;
		if ( $preview || ! empty( $schema->settings()['formPage']['noindex'] ) ) {
			add_filter( 'wp_robots', 'wp_robots_no_robots' );
		}
		add_filter(
			'pre_get_document_title',
			static function () use ( $schema ) {
				return get_the_title( $schema->form_id() );
			}
		);

		Assets::enqueue();
		wp_enqueue_style( 'formline-form-page', FORMLINE_PLUGIN_URL . 'assets/css/form-page.css', array( 'formline-form' ), FORMLINE_VERSION );

		status_header( 200 );
		self::render( (bool) $preview );
		exit;
	}

	/**
	 * The page follows the form: its background color fills the page, and layouts with an image
	 * (split, background) go edge to edge.
	 *
	 * @param array<string, mixed> $style Resolved style.
	 * @return array{0: string, 1: string} Body class and inline style.
	 */
	public static function page_look( array $style ) {
		$classes   = array( 'formline-form-page' );
		$container = isset( $style['container'] ) ? $style['container'] : array();
		$type      = isset( $container['type'] ) ? (string) $container['type'] : 'none';
		if ( in_array( $type, array( 'split', 'background' ), true ) && ! empty( $container['image'] ) ) {
			$classes[] = 'formline-form-page--full';
			$classes[] = 'formline-form-page--' . $type;
		}
		$surface = isset( $style['colors']['background'] ) ? (string) $style['colors']['background'] : '';
		return array( implode( ' ', $classes ), '' !== $surface ? '--formline-page-bg:' . $surface : '' );
	}

	/**
	 * Prints the page.
	 *
	 * @param bool $preview Whether this is an admin preview.
	 * @return void
	 */
	private static function render( $preview ) {
		$schema                          = self::$schema;
		list( $body_class, $body_style ) = self::page_look( $schema->style() );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php wp_head(); ?>
</head>
<body class="<?php echo esc_attr( $body_class ); ?>"<?php echo '' !== $body_style ? ' style="' . esc_attr( $body_style ) . '"' : ''; ?>>
		<?php if ( $preview ) : ?>
<div class="formline-preview-bar" role="status">
			<?php
			echo esc_html(
				'publish' === get_post_status( $schema->form_id() )
					? __( 'Preview of the saved version. Unsaved changes in the builder are not shown.', 'formline' )
					: __( 'Preview. This form is inactive, so submissions are turned off.', 'formline' )
			);
			?>
</div>
		<?php endif; ?>
<main class="formline-form-page__main">
		<?php echo FormRenderer::render( $schema->form_id(), array( 'preview' => $preview ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the renderer. ?>
</main>
		<?php wp_footer(); ?>
</body>
</html>
		<?php
	}
}
