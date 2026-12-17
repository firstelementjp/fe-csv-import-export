<?php
/**
 * Tests for datetime canonicalization in the dry run diff.
 *
 * @package FE_CSV_Import_Export\Tests\Unit
 */

use PHPUnit\Framework\TestCase;

/**
 * Dry run diff datetime canonicalization tests
 */
class DryRunDiffDatetimeTest extends TestCase {

	/**
	 * Padding differences that MySQL would normalize produce no diff.
	 *
	 * @return void
	 */
	public function test_zero_padding_difference_produces_no_diff(): void {
		$post_id = wp_insert_post(
			[
				'post_title'    => 'datetime-diff-test',
				'post_status'   => 'publish',
				'post_date'     => '2026-02-24 09:13:27',
				'post_date_gmt' => '2026-02-24 09:13:27',
			]
		);

		$diff = FE_CSV_Import_Export_Import_Dry_Run_Diff::diff_post_fields(
			$post_id,
			[ 'post_date' => '2026-02-24 9:13:27' ]
		);

		$this->assertArrayNotHasKey( 'post_date', $diff, 'Padding-only difference must not produce a diff.' );
	}

	/**
	 * A genuinely different datetime still produces a diff.
	 *
	 * @return void
	 */
	public function test_real_datetime_change_produces_diff(): void {
		$post_id = wp_insert_post(
			[
				'post_title'    => 'datetime-diff-test-2',
				'post_status'   => 'publish',
				'post_date'     => '2026-02-24 09:13:27',
				'post_date_gmt' => '2026-02-24 09:13:27',
			]
		);

		$diff = FE_CSV_Import_Export_Import_Dry_Run_Diff::diff_post_fields(
			$post_id,
			[ 'post_date' => '2026-02-24 09:13:28' ]
		);

		$this->assertArrayHasKey( 'post_date', $diff );
		$this->assertSame( '2026-02-24 09:13:28', $diff['post_date']['new'] );
	}

	/**
	 * An unparseable spreadsheet corruption still produces a diff.
	 *
	 * @return void
	 */
	public function test_unparseable_value_produces_diff(): void {
		$post_id = wp_insert_post(
			[
				'post_title'    => 'datetime-diff-test-3',
				'post_status'   => 'publish',
				'post_date'     => '2026-02-24 09:13:27',
				'post_date_gmt' => '2026-02-24 09:13:27',
			]
		);

		$diff = FE_CSV_Import_Export_Import_Dry_Run_Diff::diff_post_fields(
			$post_id,
			[ 'post_date' => 'corrupted-by-spreadsheet' ]
		);

		$this->assertArrayHasKey( 'post_date', $diff, 'Unparseable values must surface as real diffs.' );
	}

	/**
	 * Non-datetime fields are not affected by canonicalization.
	 *
	 * @return void
	 */
	public function test_non_datetime_fields_stay_strict(): void {
		$post_id = wp_insert_post(
			[
				'post_title'  => 'datetime-diff-test-4',
				'post_status' => 'publish',
				'post_name'   => 'datetime-test-slug',
			]
		);

		$diff = FE_CSV_Import_Export_Import_Dry_Run_Diff::diff_post_fields(
			$post_id,
			[ 'post_name' => 'datetime-test-slug ' ]
		);

		$this->assertArrayHasKey( 'post_name', $diff, 'Non-datetime fields must keep strict comparison.' );
	}
}
