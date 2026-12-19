<?php
/**
 * Tests for the export headers filter customization summary.
 *
 * @package FE_CSV_Import_Export\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

/**
 * Export headers filter customization tests
 *
 * Verifies that get_headers_filter_customization() reports baseline,
 * filtered, removed, and added columns correctly when the
 * fe_csv_import_export_export_headers filter is registered.
 *
 * @since 1.1.2
 */
class ExportHeadersFilterCustomizationTest extends TestCase {

	/**
	 * Build a minimal valid export configuration.
	 *
	 * @return array Export configuration.
	 */
	private function build_test_config(): array {
		return [
			'post_type'             => 'post',
			'post_status'           => 'publish',
			'export_scope'          => 'all',
			'include_taxonomies'    => true,
			'include_custom_fields' => true,
		];
	}

	/**
	 * Without any filter, removed and added are empty and lists match.
	 *
	 * @return void
	 */
	public function test_summary_without_filter_has_no_differences() {
		$export  = new FE_CSV_Import_Export_Export_WP_Compatible( $this->build_test_config() );
		$summary = $export->get_headers_filter_customization( $this->build_test_config(), 'wp_compatible' );

		$this->assertSame( [], $summary['removed'] );
		$this->assertSame( [], $summary['added'] );
		$this->assertSame( $summary['baseline'], $summary['filtered'] );
		$this->assertContains( 'ID', $summary['baseline'] );
		$this->assertContains( 'post_title', $summary['baseline'] );
	}

	/**
	 * A whitelist-style filter is reported as removed columns.
	 *
	 * @return void
	 */
	public function test_summary_reports_removed_columns() {
		$filter = static function ( array $headers ): array {
			return array_values( array_intersect( $headers, [ 'ID', 'post_title' ] ) );
		};
		add_filter( 'fe_csv_import_export_export_headers', $filter );

		try {
			$export  = new FE_CSV_Import_Export_Export_WP_Compatible( $this->build_test_config() );
			$summary = $export->get_headers_filter_customization( $this->build_test_config(), 'wp_compatible' );
		} finally {
			remove_filter( 'fe_csv_import_export_export_headers', $filter );
		}

		$this->assertSame( [ 'ID', 'post_title' ], $summary['filtered'] );
		$this->assertSame( [], $summary['added'] );
		$this->assertNotEmpty( $summary['removed'] );
		$this->assertNotContains( 'ID', $summary['removed'] );
		$this->assertNotContains( 'post_title', $summary['removed'] );
		$this->assertContains( 'post_content', $summary['removed'] );
	}

	/**
	 * A filter adding a custom column is reported as added.
	 *
	 * @return void
	 */
	public function test_summary_reports_added_columns() {
		$filter = static function ( array $headers ): array {
			$headers[] = 'my_custom_column';
			return $headers;
		};
		add_filter( 'fe_csv_import_export_export_headers', $filter );

		try {
			$export  = new FE_CSV_Import_Export_Export_WP_Compatible( $this->build_test_config() );
			$summary = $export->get_headers_filter_customization( $this->build_test_config(), 'wp_compatible' );
		} finally {
			remove_filter( 'fe_csv_import_export_export_headers', $filter );
		}

		$this->assertSame( [ 'my_custom_column' ], $summary['added'] );
		$this->assertSame( [], $summary['removed'] );
		$this->assertContains( 'my_custom_column', $summary['filtered'] );
	}

	/**
	 * A filter returning a non-array falls back to the required columns only.
	 *
	 * @return void
	 */
	public function test_summary_tolerates_broken_filter_return_type() {
		$filter = static function () {
			return 'not-an-array';
		};
		add_filter( 'fe_csv_import_export_export_headers', $filter );

		try {
			$export  = new FE_CSV_Import_Export_Export_WP_Compatible( $this->build_test_config() );
			$summary = $export->get_headers_filter_customization( $this->build_test_config(), 'wp_compatible' );
		} finally {
			remove_filter( 'fe_csv_import_export_export_headers', $filter );
		}

		$this->assertSame( [ 'ID' ], $summary['filtered'] );
		$this->assertNotEmpty( $summary['removed'] );
	}

	/**
	 * The ID column is always enforced even when the filter removes it.
	 *
	 * @return void
	 */
	public function test_summary_enforces_id_column() {
		$filter = static function ( array $headers ): array {
			return array_values( array_intersect( $headers, [ 'post_title' ] ) );
		};
		add_filter( 'fe_csv_import_export_export_headers', $filter );

		try {
			$export  = new FE_CSV_Import_Export_Export_WP_Compatible( $this->build_test_config() );
			$summary = $export->get_headers_filter_customization( $this->build_test_config(), 'wp_compatible' );
		} finally {
			remove_filter( 'fe_csv_import_export_export_headers', $filter );
		}

		$this->assertSame( [ 'ID', 'post_title' ], $summary['filtered'] );
		$this->assertContains( 'ID', $summary['filtered'] );
	}
}
