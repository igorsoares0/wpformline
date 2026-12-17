<?php
/**
 * wp-admin screens: forms list and the full-screen builder (one React app).
 *
 * @package Formline
 */

namespace Formline\Admin;

use Formline\Install\Installer;
use Formline\Plan;
use Formline\Plugin;
use Formline\Render\Shortcode;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the "Formline" menu and loads the admin app.
 * `admin.php?page=formline-forms` shows the list; `&form=<id>` opens the builder.
 */
final class AdminPage {

	/**
	 * Menu icon: the Formline "F" as a monochrome SVG (WordPress paints it in the admin colors).
	 * Source: four rounded bars on a 20×20 grid, like .wordpress-org/icon.svg without the tile.
	 */
	const MENU_ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHJlY3QgeD0iMy41IiB5PSIzIiB3aWR0aD0iMy4yIiBoZWlnaHQ9IjE0IiByeD0iMS42IiBmaWxsPSJibGFjayIvPjxyZWN0IHg9IjMuNSIgeT0iMyIgd2lkdGg9IjEyLjUiIGhlaWdodD0iMy4yIiByeD0iMS42IiBmaWxsPSJibGFjayIvPjxyZWN0IHg9IjMuNSIgeT0iOC42IiB3aWR0aD0iOC4zIiBoZWlnaHQ9IjMuMiIgcng9IjEuNiIgZmlsbD0iYmxhY2siLz48cmVjdCB4PSIxMy40IiB5PSI4IiB3aWR0aD0iMS44IiBoZWlnaHQ9IjQuNCIgcng9IjAuOSIgZmlsbD0iYmxhY2siLz48L3N2Zz4=';

	const SLUG          = 'formline-forms';
	const ENTRIES_SLUG  = 'formline-entries';
	const SETTINGS_SLUG = 'formline-settings';

	/**
	 * Hook suffixes of our screens, keyed by screen name.
	 *
	 * @var array<string, string>
	 */
	private static $hooks = array();

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Adds the top-level menu.
	 *
	 * @return void
	 */
	public static function add_menu() {
		self::$hooks['forms'] = (string) add_menu_page(
			__( 'Formline', 'formline' ),
			__( 'Formline', 'formline' ),
			Installer::CAPABILITY,
			self::SLUG,
			array( __CLASS__, 'render' ),
			self::MENU_ICON,
			30
		);
		add_submenu_page( self::SLUG, __( 'All forms', 'formline' ), __( 'All forms', 'formline' ), Installer::CAPABILITY, self::SLUG );
		self::$hooks['entries']  = (string) add_submenu_page( self::SLUG, __( 'Entries', 'formline' ), __( 'Entries', 'formline' ), Installer::CAPABILITY, self::ENTRIES_SLUG, array( __CLASS__, 'render' ) );
		self::$hooks['settings'] = (string) add_submenu_page( self::SLUG, __( 'Form settings', 'formline' ), __( 'Settings', 'formline' ), Installer::CAPABILITY, self::SETTINGS_SLUG, array( __CLASS__, 'render' ) );
	}

	/**
	 * App mount point.
	 *
	 * @return void
	 */
	public static function render() {
		echo '<div id="formline-admin-root" class="formline-admin"></div>';
	}

	/**
	 * Whether the current screen is the builder.
	 *
	 * @return bool
	 */
	private static function is_builder() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return isset( $_GET['page'], $_GET['form'] ) && self::SLUG === $_GET['page'] && absint( $_GET['form'] ) > 0;
	}

	/**
	 * Marks the builder screen so CSS can hide the wp-admin chrome.
	 *
	 * @param string $classes Body classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		return self::is_builder() ? $classes . ' formline-is-builder' : $classes;
	}

	/**
	 * Loads the admin app on our screen only.
	 *
	 * @param string $hook_suffix Current screen hook.
	 * @return void
	 */
	public static function enqueue( $hook_suffix ) {
		$screen = array_search( $hook_suffix, self::$hooks, true );
		if ( false === $screen || '' === $hook_suffix ) {
			return;
		}
		if ( 'forms' === $screen && self::is_builder() ) {
			$screen = 'builder';
			wp_enqueue_media(); // Image and heading blocks pick images from the media library.
		}

		$asset_file = FORMLINE_PLUGIN_DIR . 'build/admin/index.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'The Forms admin app is not built. Run `npm run build`.', 'formline' ) . '</p></div>';
				}
			);
			return;
		}
		$asset = require $asset_file;

		// The canvas previews forms with the same stylesheet the site uses.
		wp_enqueue_style( 'formline-form', FORMLINE_PLUGIN_URL . 'assets/css/form.css', array(), FORMLINE_VERSION );
		wp_enqueue_style( 'formline-admin', FORMLINE_PLUGIN_URL . 'build/admin/index.css', array( 'wp-components', 'formline-form' ), $asset['version'] );
		$deps = $asset['dependencies'];

		// Pro's admin bundle registers its UI on the app's extension points, so it loads first.
		$pro_asset = FORMLINE_PLUGIN_DIR . 'build/pro__premium_only/index.asset.php';
		if ( Plan::is_pro() && file_exists( $pro_asset ) ) {
			$pro = require $pro_asset;
			wp_enqueue_style( 'formline-admin-pro', FORMLINE_PLUGIN_URL . 'build/pro__premium_only/index.css', array(), $pro['version'] );
			wp_register_script( 'formline-admin-pro', FORMLINE_PLUGIN_URL . 'build/pro__premium_only/index.js', $pro['dependencies'], $pro['version'], true );
			$deps[] = 'formline-admin-pro';
			// The canvas previews Pro field displays with the same stylesheet as the site.
			wp_enqueue_style( 'formline-form-pro', FORMLINE_PLUGIN_URL . 'assets/css/form-pro__premium_only.css', array( 'formline-form' ), FORMLINE_VERSION );
			// …and previews conversational forms screen by screen with the site's stylesheet.
			wp_enqueue_style( 'formline-conversational', FORMLINE_PLUGIN_URL . 'assets/css/conversational__premium_only.css', array( 'formline-form' ), FORMLINE_VERSION );
		}

		wp_enqueue_script( 'formline-admin', FORMLINE_PLUGIN_URL . 'build/admin/index.js', $deps, $asset['version'], true );
		wp_set_script_translations( 'formline-admin', 'formline', FORMLINE_PLUGIN_DIR . 'languages' );

		// Printed before the first script that loads (Pro's bundle loads first when present), so
		// both bundles read the same data when their modules are evaluated.
		wp_add_inline_script(
			in_array( 'formline-admin-pro', $deps, true ) ? 'formline-admin-pro' : 'formline-admin',
			'window.formlineAdmin=' . wp_json_encode( self::app_data( $screen ) ) . ';',
			'before'
		);

		// The theme's own fonts (theme.json), so the canvas can use the site's typography.
		if ( function_exists( 'wp_print_font_faces' ) ) {
			add_action( 'admin_print_styles', 'wp_print_font_faces', 50 );
		}
	}

	/**
	 * The site's base and heading typography from the theme's global styles, with presets resolved.
	 * Empty on classic themes without theme.json typography.
	 *
	 * @return array<string, string>
	 */
	public static function site_typography() {
		if ( ! function_exists( 'wp_get_global_styles' ) ) {
			return array();
		}
		$options = array( 'transforms' => array( 'resolve-variables' ) );
		$get     = static function ( array $path ) use ( $options ) {
			$value = wp_get_global_styles( $path, $options );
			return is_array( $value ) ? $value : array();
		};
		$root    = $get( array( 'typography' ) );
		$heading = $get( array( 'elements', 'heading', 'typography' ) );
		$h2      = $get( array( 'elements', 'h2', 'typography' ) );
		$h3      = $get( array( 'elements', 'h3', 'typography' ) );

		$map = array(
			'font'              => array( $root, 'fontFamily' ),
			'size'              => array( $root, 'fontSize' ),
			'weight'            => array( $root, 'fontWeight' ),
			'lineHeight'        => array( $root, 'lineHeight' ),
			'letterSpacing'     => array( $root, 'letterSpacing' ),
			'headingFont'       => array( $heading, 'fontFamily' ),
			'headingWeight'     => array( $heading, 'fontWeight' ),
			'headingLineHeight' => array( $heading, 'lineHeight' ),
			'h2'                => array( $h2, 'fontSize' ),
			'h3'                => array( $h3, 'fontSize' ),
		);
		$out = array();
		foreach ( $map as $key => $source ) {
			$value = isset( $source[0][ $source[1] ] ) ? $source[0][ $source[1] ] : '';
			// Plain CSS values only (no braces or tags), as the theme defines them.
			if ( is_scalar( $value ) && '' !== (string) $value && ! preg_match( '/[{};<>]/', (string) $value ) ) {
				$out[ $key ] = (string) $value;
			}
		}
		return $out;
	}

	/**
	 * Pro field types shown locked in the free picker (names and descriptions only, no code).
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function pro_teasers() {
		$teasers = array(
			array( 'file', __( 'File upload', 'formline' ), '↥', __( 'Let people attach files, with type and size limits.', 'formline' ) ),
			array( 'page_break', __( 'Page break', 'formline' ), '⤓', __( 'Split a long form into steps with a progress bar.', 'formline' ) ),
			array( 'rating', __( 'Rating', 'formline' ), '★', __( 'Stars or emoji, from 1 to 5.', 'formline' ) ),
			array( 'nps', __( 'NPS', 'formline' ), '0–10', __( 'How likely are you to recommend us, from 0 to 10.', 'formline' ) ),
			array( 'calculation', __( 'Calculation', 'formline' ), '∑', __( 'Totals and quotes computed from other answers.', 'formline' ) ),
			array( 'payment', __( 'Payment', 'formline' ), '$', __( 'Take a payment with Stripe when the form is sent.', 'formline' ) ),
		);
		return array_map(
			static function ( $t ) {
				return array(
					'type'        => $t[0],
					'title'       => $t[1],
					'glyph'       => $t[2],
					'description' => $t[3],
				);
			},
			$teasers
		);
	}

	/**
	 * Bootstrap data for the app.
	 *
	 * @param string $screen forms | builder | entries | settings.
	 * @return array<string, mixed>
	 */
	private static function app_data( $screen ) {
		$types = array();
		foreach ( Plugin::instance()->fields()->all() as $field ) {
			$types[] = $field->to_builder_meta();
		}

		return array(
			'screen'          => $screen,
			'entriesUrl'      => admin_url( 'admin.php?page=' . self::ENTRIES_SLUG ),
			'settingsUrl'     => admin_url( 'admin.php?page=' . self::SETTINGS_SLUG ),
			'restUrl'         => esc_url_raw( rest_url() ),
			'restNonce'       => wp_create_nonce( 'wp_rest' ),
			'privacyToolsUrl' => admin_url( 'export-personal-data.php' ),
			'formsUrl'        => admin_url( 'admin.php?page=' . self::SLUG ),
			'shortcodeTag'    => Shortcode::TAG,
			'fieldTypes'      => $types,
			'siteName'        => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'isPro'           => Plan::is_pro(),
			'upgradeUrl'      => Plan::upgrade_url(),
			'proTeasers'      => Plan::is_pro() ? array() : self::pro_teasers(),
			'siteType'        => self::site_typography(),
		);
	}
}
