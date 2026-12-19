<?php
/**
 * Admin class for managing plugin interface
 *
 * This file contains the admin functionality for the FE CSV Import & Export plugin,
 * including menu creation, style enqueueing, and rendering of the
 * import/export interface.
 *
 * @since   0.9.1
 * @package FE_CSV_Import_Export
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin class for FE CSV Import & Export plugin
 *
 * Handles admin menu, settings, and UI for CSV import/export functionality.
 *
 * @since 0.9.0
 * @package FE_CSV_Import_Export
 */
class FE_CSV_Import_Export_Admin {

	/**
	 * Admin assets handler
	 *
	 * @var FE_CSV_Import_Export_Admin_Assets
	 */
	private $assets;

	/**
	 * Admin AJAX handler
	 *
	 * @var FE_CSV_Import_Export_Admin_Ajax
	 */
	private $ajax;

	/**
	 * Admin settings handler
	 *
	 * @var FE_CSV_Import_Export_Admin_Settings
	 */
	private $settings;

	/**
	 * Admin page renderer
	 *
	 * @var FE_CSV_Import_Export_Admin_Page
	 */
	private $page;

	/**
	 * Constructor
	 *
	 * Sets up WordPress hooks for admin menu and styles.
	 *
	 * @since  0.9.0
	 * @return void
	 */
	public function __construct() {
		$this->assets   = new FE_CSV_Import_Export_Admin_Assets();
		$this->ajax     = new FE_CSV_Import_Export_Admin_Ajax();
		$this->settings = new FE_CSV_Import_Export_Admin_Settings( $this );
		$this->page     = new FE_CSV_Import_Export_Admin_Page( $this );

		add_action( 'admin_menu', [ $this, 'add_admin_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this->assets, 'enqueue_styles' ] );
		add_action( 'admin_enqueue_scripts', [ $this->assets, 'enqueue_scripts' ] );

		add_action( 'admin_init', [ $this->settings, 'register_settings' ] );
		// Priority 110 places the notice after extension fields (Pro execution
		// password at 90, execution timing at 95, Pro filter notices at 100),
		// directly above the export button where it is hardest to miss.
		add_action( 'fe_csv_import_export_after_export_settings_fields', [ $this->settings, 'render_export_headers_filter_notice' ], 110 );
		add_action( 'wp_ajax_fe_csv_import_export_save_advanced_settings', [ $this->ajax, 'ajax_save_advanced_settings' ] );
		add_action( 'wp_ajax_fe_csv_import_export_pro_manage_license', [ $this->ajax, 'ajax_manage_license' ] );
	}

	/**
	 * Add admin menu items
	 *
	 * Creates the main FE CSV Import & Export menu in WordPress admin.
	 *
	 * @since  0.9.0
	 * @return void
	 */
	public function add_admin_menu() {
		$capability = 'manage_options';
		$capability = (string) apply_filters( 'fe_csv_import_export_tools_page_capability', $capability );
		if ( '' === $capability ) {
			$capability = 'manage_options';
		}

		add_submenu_page(
			'tools.php',
			'FE CSV Import & Export',
			'FE CSV Import & Export',
			$capability,
			'fe-csv-import-export',
			[ $this->page, 'render_main_page' ]
		);
	}
}
