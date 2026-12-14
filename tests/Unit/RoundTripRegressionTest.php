<?php
/**
 * Regression tests for export/import round-trip data loss bugs
 *
 * Covers:
 * - post_author display names must resolve back to user IDs on update
 * - multi-row meta values of "0" must survive the export pipeline
 *
 * @package FE_CSV_Import_Export\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

/**
 * Round-trip regression tests
 */
class RoundTripRegressionTest extends TestCase {

	/**
	 * Created user IDs for cleanup
	 *
	 * @var array<int>
	 */
	private array $created_user_ids = [];

	/**
	 * Delete users created during tests
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ( $this->created_user_ids as $user_id ) {
			wp_delete_user( $user_id );
		}
		$this->created_user_ids = [];
		parent::tearDown();
	}

	/**
	 * Create a user with a unique display name
	 *
	 * @param string $display_name Display name.
	 * @return int User ID.
	 */
	private function create_test_user( string $display_name ): int {
		$user_id = wp_insert_user(
			[
				'user_login'   => 'roundtrip_' . wp_generate_uuid4(),
				'user_pass'    => 'password',
				'user_email'   => 'roundtrip-' . wp_generate_uuid4() . '@example.com',
				'display_name' => $display_name,
			]
		);
		$this->assertFalse( is_wp_error( $user_id ), "wp_insert_user/wp_insert_post failed" );
		$this->created_user_ids[] = (int) $user_id;
		return (int) $user_id;
	}

	/**
	 * Update post data must resolve author display names to user IDs
	 *
	 * @return void
	 */
	public function test_build_post_data_for_update_resolves_author_display_name(): void {
		$display_name = 'RoundTrip Author ' . wp_generate_uuid4();
		$user_id      = $this->create_test_user( $display_name );

		$persister = new FE_CSV_Import_Export_Import_Persister();
		$post_data = $persister->build_post_data_for_update( [ 'post_author' => $display_name ] );

		$this->assertSame( $user_id, $post_data['post_author'], 'Display names must resolve to the user ID, not be written as a string.' );
	}

	/**
	 * Update post data must pass through numeric author IDs
	 *
	 * @return void
	 */
	public function test_build_post_data_for_update_accepts_numeric_author(): void {
		$user_id  = $this->create_test_user( 'Numeric Author' );
		$persister = new FE_CSV_Import_Export_Import_Persister();
		$post_data = $persister->build_post_data_for_update( [ 'post_author' => (string) $user_id ] );

		$this->assertSame( $user_id, $post_data['post_author'] );
	}

	/**
	 * Update post data must drop empty author cells instead of zeroing the author
	 *
	 * @return void
	 */
	public function test_build_post_data_for_update_drops_empty_author(): void {
		$persister = new FE_CSV_Import_Export_Import_Persister();
		$post_data = $persister->build_post_data_for_update( [ 'post_author' => '' ] );

		$this->assertArrayNotHasKey( 'post_author', $post_data, 'An empty author cell must not overwrite the existing author.' );
	}

	/**
	 * Multi-row meta values of "0" must survive the export pipeline
	 *
	 * array_filter() without a callback drops the falsy string "0", so a
	 * post with meta rows ["1", "0"] used to export only "1".
	 *
	 * @return void
	 */
	public function test_export_keeps_zero_valued_meta_rows(): void {
		$post_id = wp_insert_post(
			[
				'post_title'  => 'Round-trip zero test ' . wp_generate_uuid4(),
				'post_status' => 'publish',
				'post_type'   => 'post',
			]
		);
		$this->assertFalse( is_wp_error( $post_id ), "wp_insert_user/wp_insert_post failed" );

		add_post_meta( $post_id, 'roundtrip_zero', '1' );
		add_post_meta( $post_id, 'roundtrip_zero', '0' );

		$config = [
			'post_type'             => 'post',
			'post_status'           => 'publish',
			'export_scope'          => 'all',
			'include_custom_fields' => true,
			'include_taxonomies'    => false,
			'include_private_meta'  => false,
		];

		$exporter = new FE_CSV_Import_Export_Export_WP_Compatible( $config );
		$rows     = $exporter->wp_compatible_batch_fetch_posts( 0, 10 );

		$this->assertNotEmpty( $rows );

		$target_row = null;
		foreach ( $rows as $row ) {
			if ( isset( $row['ID'] ) && (int) $row['ID'] === (int) $post_id ) {
				$target_row = $row;
				break;
			}
		}

		$this->assertNotNull( $target_row, 'Exported rows must include the test post.' );
		$this->assertArrayHasKey( 'cf_roundtrip_zero', $target_row );
		$this->assertSame( '1 | 0', $target_row['cf_roundtrip_zero'], 'The "0" meta row must not be dropped during export.' );
	}
}
