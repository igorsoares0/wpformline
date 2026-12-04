<?php
/**
 * Plugin bootstrap: wires services to WordPress hooks.
 *
 * @package Formline
 */

namespace Formline;

use Formline\Admin\AdminPage;
use Formline\Blocks\FormBlock;
use Formline\Cli\FormCommand;
use Formline\Forms\FormPage;
use Formline\Forms\PostType;
use Formline\Notifications\NotificationRunner;
use Formline\Privacy\Privacy;
use Formline\Install\Installer;
use Formline\Render\Assets;
use Formline\Render\Shortcode;
use Formline\Rest\EntriesController;
use Formline\Rest\FormsController;
use Formline\Rest\SettingsController;
use Formline\Rest\SubmitController;
use Formline\Rest\TemplatesController;
use Formline\Schema\FieldRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin container.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Field type registry, built lazily on first use.
	 *
	 * @var FieldRegistry|null
	 */
	private $fields = null;

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Returns the singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Registers all hooks. Safe to call more than once.
	 *
	 * @return void
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		add_action( 'plugins_loaded', array( Installer::class, 'maybe_upgrade' ) );
		add_action( 'init', array( PostType::class, 'register' ) );
		add_action( 'init', array( Shortcode::class, 'register' ) );
		add_action( 'init', array( FormBlock::class, 'register' ) );
		add_action( 'init', array( Privacy::class, 'register' ) );
		FormPage::register();
		NotificationRunner::register();
		add_action( 'wp_enqueue_scripts', array( Assets::class, 'register' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

		if ( is_admin() ) {
			AdminPage::register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'formline form', FormCommand::class );
		}
	}

	/**
	 * Registers REST controllers.
	 *
	 * @return void
	 */
	public function register_rest_routes() {
		( new SubmitController() )->register_routes();
		( new FormsController() )->register_routes();
		( new EntriesController() )->register_routes();
		( new SettingsController() )->register_routes();
		( new TemplatesController() )->register_routes();
	}

	/**
	 * Returns the field type registry. Third parties add types on `formline_register_field_types`.
	 *
	 * @return FieldRegistry
	 */
	public function fields() {
		if ( null === $this->fields ) {
			$this->fields = new FieldRegistry();
			$this->fields->register_defaults();

			/**
			 * Fires once the core field types are registered.
			 *
			 * @param FieldRegistry $registry Field registry.
			 */
			do_action( 'formline_register_field_types', $this->fields );
		}
		return $this->fields;
	}

	/**
	 * Resets the field registry. Intended for tests.
	 *
	 * @return void
	 */
	public function reset_fields() {
		$this->fields = null;
	}
}
