<?php
/**
 * Meta and taxonomy processing for FE CSV Import & Export import.
 *
 * @since 0.9.0
 * @package FE_CSV_Import_Export
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta and taxonomy processing for import rows.
 *
 * This class intentionally mirrors the existing behavior of the import handler
 * and is designed to be called from FE_CSV_Import_Export_Ajax_Import via delegation.
 *
 * @since 0.9.0
 * @package FE_CSV_Import_Export
 */
class FE_CSV_Import_Export_Import_Meta_Tax {
	/**
	 * CSV utility.
	 *
	 * @since 0.9.8
	 * @var object|null
	 */
	private $csv_util;

	/**
	 * Taxonomy utility.
	 *
	 * @since 0.9.8
	 * @var object|null
	 */
	private $taxonomy_util;

	/**
	 * Taxonomy writer strategy.
	 *
	 * @since 0.9.8
	 * @var object
	 */
	private $taxonomy_writer;

	/**
	 * Constructor.
	 *
	 * @since 0.9.8
	 * @param object|null $taxonomy_writer Taxonomy writer.
	 * @param object|null $taxonomy_util Taxonomy util.
	 */
	public function __construct(
		?FE_CSV_Import_Export_Import_Taxonomy_Writer_Interface $taxonomy_writer = null,
		?FE_CSV_Import_Export_Import_Taxonomy_Util $taxonomy_util = null
	) {
		$this->taxonomy_util   = $taxonomy_util;
		$this->taxonomy_writer = $taxonomy_writer ? $taxonomy_writer : new FE_CSV_Import_Export_Import_Taxonomy_Writer_WP( $this->taxonomy_util );
	}

	/**
	 * Get CSV utility instance.
	 *
	 * @since 0.9.8
	 * @return object
	 */
	private function get_csv_util(): object {
		if ( null === $this->csv_util ) {
			$this->csv_util = new FE_CSV_Import_Export_Import_Csv();
		}
		return $this->csv_util;
	}

	/**
	 * Get taxonomy utility instance.
	 *
	 * @since 0.9.8
	 * @return object
	 */
	private function get_taxonomy_util(): object {
		if ( null === $this->taxonomy_util ) {
			$this->taxonomy_util = new FE_CSV_Import_Export_Import_Taxonomy_Util();
		}
		return $this->taxonomy_util;
	}

	/**
	 * Process meta fields and taxonomies for a post using explicit arguments
	 *
	 * @since 0.9.0
	 * @param wpdb   $wpdb WordPress database handler.
	 * @param int    $post_id Post ID.
	 * @param array  $headers CSV headers.
	 * @param array  $data CSV row data.
	 * @param array  $allowed_post_fields Allowed WP post fields.
	 * @param string $taxonomy_format Taxonomy format.
	 * @param array  $taxonomy_format_validation Taxonomy format validation.
	 * @param bool   $dry_run Dry run flag.
	 * @param array  $counters Counters (by reference).
	 * @return array{
	 *   meta_fields: array<string,string>,
	 *   taxonomies:  array<string,array<int,string>>
	 * }
	 */
	public function process_meta_and_taxonomies_for_row_with_args(
		wpdb $wpdb,
		int $post_id,
		array $headers,
		array $data,
		array $allowed_post_fields,
		string $taxonomy_format,
		array $taxonomy_format_validation,
		bool $dry_run,
		array &$counters
	): array {
		$dry_run_log = &$counters['dry_run_log'];

		// Process custom fields and taxonomies like original FE CSV Import & Export.
		$collected_fields = $this->collect_taxonomies_and_meta_fields_from_row( $headers, $data, $allowed_post_fields );

		/**
		 * Filter field mapping before processing.
		 *
		 * This hook is called after basic field collection but before database operations.
		 *
		 * @since 0.9.0
		 * @param array{
		 *   meta_fields:     array<string,string>,
		 *   taxonomies:      array<string,array<int,string>>,
		 *   taxonomy_term_ids: array<string,array<int,int>>
		 * } $collected_fields Collected fields.
		 * @param array<int, string> $headers CSV headers.
		 * @param array $data CSV row data.
		 * @param array<int, string> $allowed_post_fields Allowed WP post fields.
		 * @return array{
		 *   meta_fields:     array<string,string>,
		 *   taxonomies:      array<string,array<int,string>>,
		 *   taxonomy_term_ids: array<string,array<int,int>>
		 * } Modified collected fields.
		 */
		$collected_fields = apply_filters(
			'fe_csv_import_export_import_field_mapping',
			$collected_fields,
			$headers,
			$data,
			$allowed_post_fields
		);
		do_action(
			'fe_csv_import_export_import_phase_map',
			$collected_fields,
			$headers,
			$data,
			$allowed_post_fields
		);
		$taxonomies  = $collected_fields['taxonomies'];
		$meta_fields = $collected_fields['meta_fields'];

		$context = [
			'post_id'                    => $post_id,
			'dry_run'                    => $dry_run,
			'headers'                    => $headers,
			'data'                       => $data,
			'allowed_post_fields'        => $allowed_post_fields,
			'taxonomy_format'            => $taxonomy_format,
			'taxonomy_format_validation' => $taxonomy_format_validation,
		];

		// Process taxonomies.
		$this->apply_taxonomies_for_post( $wpdb, $post_id, $taxonomies, $context, $dry_run_log );

		// Process custom fields with multi-value support.
		$this->apply_meta_fields_for_post( $wpdb, $post_id, $meta_fields, $context, $dry_run_log );

		return [
			'meta_fields' => $meta_fields,
			'taxonomies'  => $taxonomies,
		];
	}

	/**
	 * Prepare meta fields and taxonomies for a post using explicit arguments.
	 *
	 * @since 0.9.0
	 * @param int               $post_id Post ID.
	 * @param array<int,string> $headers CSV headers.
	 * @param array<int,string> $data CSV row data.
	 * @param array<int,string> $allowed_post_fields Allowed WP post fields.
	 * @return array{
	 *   post_id: int,
	 *   meta_fields: array<string,string>,
	 *   taxonomies:  array<string,array<int,string>>,
	 *   context_data: array<int,string>
	 * }
	 */
	public function prepare_meta_and_taxonomies_for_row_with_args(
		int $post_id,
		array $headers,
		array $data,
		array $allowed_post_fields
	): array {
		$collected_fields = $this->collect_taxonomies_and_meta_fields_from_row( $headers, $data, $allowed_post_fields );

		$collected_fields = apply_filters(
			'fe_csv_import_export_import_field_mapping',
			$collected_fields,
			$headers,
			$data,
			$allowed_post_fields
		);
		do_action(
			'fe_csv_import_export_import_phase_map',
			$collected_fields,
			$headers,
			$data,
			$allowed_post_fields
		);

		return [
			'post_id'      => $post_id,
			'meta_fields'  => $collected_fields['meta_fields'],
			'taxonomies'   => $collected_fields['taxonomies'],
			'context_data' => $data,
		];
	}

	/**
	 * Apply prepared meta fields and taxonomies for a batch.
	 *
	 * @since 0.9.0
	 * @param wpdb       $wpdb WordPress database handler.
	 * @param array      $items Prepared batch items.
	 * @param array      $context Context values for row processing.
	 * @param array      $dry_run_log Dry run log.
	 * @param array|null $profile Import profile counters.
	 * @param array|null $diff_rows Dry run diff rows keyed by row number.
	 * @return void
	 */
	public function apply_prepared_meta_and_taxonomies_for_batch(
		wpdb $wpdb,
		array $items,
		array $context,
		array &$dry_run_log,
		?array &$profile = null,
		?array &$diff_rows = null
	): void {
		if ( null === $profile ) {
			$profile = [];
		}

		$meta_started_at = microtime( true );
		$this->apply_prepared_meta_fields_for_batch( $wpdb, $items, $context, $dry_run_log, $diff_rows );
		$profile['meta_apply'] = (float) ( $profile['meta_apply'] ?? 0.0 ) + microtime( true ) - $meta_started_at;

		$tax_started_at = microtime( true );
		$this->apply_prepared_taxonomies_for_batch( $wpdb, $items, $context, $dry_run_log, $profile, $diff_rows );
		$profile['tax_apply'] = (float) ( $profile['tax_apply'] ?? 0.0 ) + microtime( true ) - $tax_started_at;

		if ( ! empty( $context['dry_run'] ) && null !== $diff_rows ) {
			/**
			 * Filters the dry run diff rows after post field, meta and
			 * taxonomy diffs have been merged.
			 *
			 * Extensions that persist fields outside the cf_/tax_ pipeline
			 * (e.g. the Pro ACF integration) can append their own field
			 * entries keyed by row number:
			 * $rows[row_number]['fields'][label] = [ 'old' => ?string, 'new' => ?string ].
			 *
			 * @since 1.1.1
			 * @param array $diff_rows Diff rows keyed by CSV row number.
			 * @param array $items Prepared batch items (post_id, row_number, meta_fields).
			 * @param array $context Batch context including dry_run flag.
			 */
			$filtered = apply_filters( 'fe_csv_import_export_dry_run_diff_rows', $diff_rows, $items, $context );
			if ( is_array( $filtered ) ) {
				$diff_rows = $filtered;
			}
		}
	}

	/**
	 * Collect taxonomy fields from a CSV row.
	 *
	 * @since 0.9.0
	 * @param array<int, string> $headers CSV headers.
	 * @param array<int, string> $data CSV row data.
	 * @return array{
	 *   taxonomies:      array<string,array<int,string>>,
	 *   taxonomy_term_ids: array<string,array<int,int>>
	 * }
	 */
	public function collect_taxonomy_fields_from_row( array $headers, array $data ): array {
		$taxonomies        = [];
		$taxonomy_term_ids = [];

		$headers_count = count( $headers );
		for ( $j = 0; $j < $headers_count; $j++ ) {
			$header_name            = $headers[ $j ] ?? '';
			$header_name_normalized = $this->normalize_field_name( (string) $header_name );

			// Skip empty headers and ID.
			if ( '' === $header_name_normalized || 'ID' === $header_name_normalized ) {
				continue;
			}

			if ( 0 !== strpos( $header_name_normalized, 'tax_' ) ) {
				continue;
			}

			if ( empty( trim( $data[ $j ] ?? '' ) ) ) {
				continue; // Skip empty fields.
			}

			$meta_value = (string) ( $data[ $j ] ?? '' );

			// Handle taxonomy (pipe-separated with escaping).
			$terms_raw                    = $this->get_csv_util()->split_pipe_separated_values( $meta_value );
			$terms                        = array_values( array_filter( array_map( 'trim', (array) $terms_raw ), 'strlen' ) );
			$taxonomy_name                = substr( $header_name_normalized, 4 ); // Remove 'tax_'.
			$taxonomies[ $taxonomy_name ] = $terms;

		}

		return [
			'taxonomies'        => $taxonomies,
			'taxonomy_term_ids' => $taxonomy_term_ids,
		];
	}

	/**
	 * Collect meta fields from a CSV row.
	 *
	 * @since 0.9.0
	 * @param array<int, string> $headers CSV headers.
	 * @param array<int, string> $data CSV row data.
	 * @param array<int, string> $allowed_post_fields Allowed WP post fields.
	 * @return array<string, string>
	 */
	public function collect_meta_fields_from_row( array $headers, array $data, array $allowed_post_fields ): array {
		$meta_fields = [];

		$headers_count      = count( $headers );
		$volatile_meta_keys = (array) apply_filters( 'fe_csv_import_export_volatile_meta_keys', [ '_edit_lock' ] );
		for ( $j = 0; $j < $headers_count; $j++ ) {
			$header_name            = $headers[ $j ] ?? '';
			$header_name_normalized = $this->normalize_field_name( (string) $header_name );

			// Skip empty headers and post fields.
			if ( '' === $header_name_normalized || 'ID' === $header_name_normalized ) {
				continue;
			}
			if ( in_array( $header_name_normalized, $allowed_post_fields, true ) ) {
				continue;
			}

			if ( empty( trim( $data[ $j ] ?? '' ) ) ) {
				continue; // Skip empty fields.
			}

			$meta_value = (string) ( $data[ $j ] ?? '' );

			// Handle regular custom fields (cf_<field> => <field>) ONLY.
			if ( 0 !== strpos( $header_name_normalized, 'cf_' ) ) {
				continue; // Skip non-cf_ fields.
			}

			// Volatile runtime meta (for example _edit_lock) is stale by
			// definition; drop it even when present in older CSVs.
			if ( in_array( substr( $header_name_normalized, 3 ), $volatile_meta_keys, true ) ) {
				continue;
			}

			$clean_field_name                 = substr( $header_name_normalized, 3 );
			$meta_fields[ $clean_field_name ] = (string) $meta_value;
		}

		return $meta_fields;
	}

	/**
	 * Collect taxonomies and meta fields from a CSV row.
	 *
	 * @since 0.9.0
	 * @param array<int, string> $headers CSV headers.
	 * @param array<int, string> $data CSV row data.
	 * @param array<int, string> $allowed_post_fields Allowed WP post fields.
	 * @return array{
	 *   meta_fields:     array<string,string>,
	 *   taxonomies:      array<string,array<int,string>>,
	 *   taxonomy_term_ids: array<string,array<int,int>>
	 * }
	 */
	public function collect_taxonomies_and_meta_fields_from_row(
		array $headers,
		array $data,
		array $allowed_post_fields
	): array {
		$taxonomy_data = $this->collect_taxonomy_fields_from_row( $headers, $data );
		$meta_fields   = $this->collect_meta_fields_from_row( $headers, $data, $allowed_post_fields );

		return [
			'meta_fields'       => $meta_fields,
			'taxonomies'        => $taxonomy_data['taxonomies'],
			'taxonomy_term_ids' => $taxonomy_data['taxonomy_term_ids'],
		];
	}

	/**
	 * Resolve term IDs for a single taxonomy.
	 *
	 * @since 0.9.0
	 * @param string             $taxonomy Taxonomy name.
	 * @param array<int, string> $terms Term values.
	 * @param string             $taxonomy_format Taxonomy format.
	 * @param array              $taxonomy_format_validation Taxonomy format validation.
	 * @return array<int, int>
	 */
	public function resolve_taxonomy_term_ids(
		string $taxonomy,
		array $terms,
		string $taxonomy_format,
		array $taxonomy_format_validation
	): array {
		$term_ids = [];
		foreach ( $terms as $term_value ) {
			$term_value = trim( (string) $term_value );
			if ( '' === $term_value ) {
				continue;
			}

			$resolved_term_ids = $this->resolve_term_ids_for_term_value(
				$taxonomy,
				$term_value,
				$taxonomy_format,
				$taxonomy_format_validation
			);
			foreach ( $resolved_term_ids as $resolved_term_id ) {
				$term_ids[] = $resolved_term_id;
			}
		}
		return $term_ids;
	}

	/**
	 * Apply taxonomy terms to a post.
	 *
	 * @since 0.9.0
	 * @param int                $post_id Post ID.
	 * @param string             $taxonomy Taxonomy name.
	 * @param array<int, int>    $term_ids Term IDs.
	 * @param bool               $dry_run Dry run flag.
	 * @param array<int, string> $dry_run_log Dry run log.
	 * @return void
	 */
	public function apply_taxonomy_terms_to_post(
		int $post_id,
		string $taxonomy,
		array $term_ids,
		bool $dry_run,
		array &$dry_run_log
	): void {
		if ( empty( $term_ids ) ) {
			return;
		}

		if ( $dry_run ) {
			foreach ( $term_ids as $term_id ) {
				$term = get_term( $term_id, $taxonomy );
				if ( $term && ! is_wp_error( $term ) ) {
					$dry_run_log[] = sprintf(
						/* translators: 1: term name, 2: term ID, 3: taxonomy name */
						__( 'Existing term: %1$s (ID: %2$s, taxonomy: %3$s)', 'fe-csv-import-export' ),
						$term->name,
						$term_id,
						$taxonomy
					);
					continue;
				}

				$virtual_term = FE_CSV_Import_Export_Import_Taxonomy_Util::get_virtual_term_data( (int) $term_id );
				if ( null !== $virtual_term ) {
					$dry_run_log[] = sprintf(
						/* translators: 1: term name, 2: taxonomy name */
						__( 'New term: %1$s (taxonomy: %2$s, would be created)', 'fe-csv-import-export' ),
						$virtual_term['name'],
						$taxonomy
					);
				}
			}
			return;
		}

		wp_set_post_terms( $post_id, $term_ids, $taxonomy, false );
	}

	/**
	 * Apply taxonomy terms for a post.
	 *
	 * @since 0.9.0
	 * @param wpdb                              $wpdb WordPress database handler.
	 * @param int                               $post_id Post ID.
	 * @param array<string, array<int, string>> $taxonomies Taxonomy terms map.
	 * @param array                             $context Context values for row processing.
	 * @param array<int, string>                $dry_run_log Dry run log.
	 * @return void
	 */
	public function apply_taxonomies_for_post(
		wpdb $wpdb,
		int $post_id,
		array $taxonomies,
		array $context,
		array &$dry_run_log
	): void {
		$this->taxonomy_writer->apply_taxonomies_for_post( $wpdb, $post_id, $taxonomies, $context, $dry_run_log );
	}

	/**
	 * Apply prepared taxonomies for a batch.
	 *
	 * @since 0.9.0
	 * @param wpdb       $wpdb WordPress DB instance.
	 * @param array      $items Prepared batch items.
	 * @param array      $context Context values for row processing.
	 * @param array      $dry_run_log Dry run log.
	 * @param array|null $profile Import profile counters.
	 * @param array|null $diff_rows Dry run diff rows keyed by row number.
	 * @return void
	 */
	private function apply_prepared_taxonomies_for_batch(
		wpdb $wpdb,
		array $items,
		array $context,
		array &$dry_run_log,
		?array &$profile = null,
		?array &$diff_rows = null
	): void {
		if ( null === $profile ) {
			$profile = [];
		}

		$dry_run                    = (bool) ( $context['dry_run'] ?? false );
		$want_diff                  = $dry_run && null !== $diff_rows;
		$taxonomy_format            = (string) ( $context['taxonomy_format'] ?? 'name' );
		$taxonomy_format_validation = isset( $context['taxonomy_format_validation'] ) && is_array( $context['taxonomy_format_validation'] ) ? $context['taxonomy_format_validation'] : [];
		$term_id_cache              = [];
		$existing_term_map          = ( ! $dry_run || $want_diff ) ? $this->get_existing_term_ids_for_batch( $wpdb, $items ) : [];

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$post_id    = (int) ( $item['post_id'] ?? 0 );
			$taxonomies = isset( $item['taxonomies'] ) && is_array( $item['taxonomies'] ) ? $item['taxonomies'] : [];
			if ( empty( $taxonomies ) || ( $post_id <= 0 && ! $dry_run ) ) {
				continue;
			}

			foreach ( $taxonomies as $taxonomy => $terms ) {
				if ( ! is_string( $taxonomy ) || ! is_array( $terms ) || empty( $terms ) ) {
					continue;
				}

				$resolve_started_at     = microtime( true );
				$term_ids               = $this->resolve_taxonomy_term_ids_with_cache(
					$taxonomy,
					$terms,
					$taxonomy_format,
					$taxonomy_format_validation,
					$term_id_cache,
					! $dry_run
				);
				$profile['tax_resolve'] = (float) ( $profile['tax_resolve'] ?? 0.0 ) + microtime( true ) - $resolve_started_at;

				if ( ! $dry_run && $this->are_taxonomy_terms_unchanged( $existing_term_map, $post_id, $taxonomy, $term_ids ) ) {
					$profile['tax_set_terms_skipped'] = (int) ( $profile['tax_set_terms_skipped'] ?? 0 ) + 1;
					continue;
				}

				if ( $want_diff ) {
					$this->append_taxonomy_diff_entry( $diff_rows, $item, $taxonomy, $term_ids, $existing_term_map );
				}

				$set_terms_started_at = microtime( true );
				$this->apply_taxonomy_terms_to_post( $post_id, $taxonomy, $term_ids, $dry_run, $dry_run_log );
				$profile['tax_set_terms']       = (float) ( $profile['tax_set_terms'] ?? 0.0 ) + microtime( true ) - $set_terms_started_at;
				$profile['tax_set_terms_calls'] = (int) ( $profile['tax_set_terms_calls'] ?? 0 ) + 1;
			}
		}
	}

	/**
	 * Get existing taxonomy term IDs for all post/taxonomy pairs in a batch.
	 *
	 * @since 0.9.9.5
	 * @param wpdb  $wpdb WordPress DB instance.
	 * @param array $items Prepared batch items.
	 * @return array<int, array<string, array<int, int>>>
	 */
	private function get_existing_term_ids_for_batch( wpdb $wpdb, array $items ): array {
		$post_ids   = [];
		$taxonomies = [];

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$post_id = (int) ( $item['post_id'] ?? 0 );
			if ( $post_id <= 0 ) {
				continue;
			}

			$item_taxonomies = isset( $item['taxonomies'] ) && is_array( $item['taxonomies'] ) ? $item['taxonomies'] : [];
			foreach ( $item_taxonomies as $taxonomy => $terms ) {
				if ( ! is_string( $taxonomy ) || ! is_array( $terms ) || empty( $terms ) ) {
					continue;
				}

				$post_ids[]   = $post_id;
				$taxonomies[] = $taxonomy;
			}
		}

		$post_ids   = array_values( array_unique( array_map( 'intval', $post_ids ) ) );
		$taxonomies = array_values( array_unique( array_map( 'strval', $taxonomies ) ) );
		if ( empty( $post_ids ) || empty( $taxonomies ) ) {
			return [];
		}

		$post_placeholders     = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
		$taxonomy_placeholders = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
		$query_args            = array_merge( $post_ids, $taxonomies );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = "SELECT tr.object_id, tt.taxonomy, tt.term_id
			FROM {$wpdb->term_relationships} tr
			INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
			WHERE tr.object_id IN ({$post_placeholders})
			AND tt.taxonomy IN ({$taxonomy_placeholders})";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $query_args ), ARRAY_A );
		if ( empty( $rows ) ) {
			return [];
		}

		$existing_term_map = [];
		foreach ( $rows as $row ) {
			$post_id  = (int) ( $row['object_id'] ?? 0 );
			$taxonomy = (string) ( $row['taxonomy'] ?? '' );
			$term_id  = (int) ( $row['term_id'] ?? 0 );
			if ( $post_id <= 0 || '' === $taxonomy || $term_id <= 0 ) {
				continue;
			}

			if ( ! isset( $existing_term_map[ $post_id ] ) ) {
				$existing_term_map[ $post_id ] = [];
			}
			if ( ! isset( $existing_term_map[ $post_id ][ $taxonomy ] ) ) {
				$existing_term_map[ $post_id ][ $taxonomy ] = [];
			}

			$existing_term_map[ $post_id ][ $taxonomy ][] = $term_id;
		}

		foreach ( $existing_term_map as $post_id => $taxonomy_terms ) {
			foreach ( $taxonomy_terms as $taxonomy => $term_ids ) {
				$existing_term_map[ $post_id ][ $taxonomy ] = $this->normalize_term_ids_for_comparison( $term_ids );
			}
		}

		return $existing_term_map;
	}

	/**
	 * Check whether taxonomy terms are unchanged for a post.
	 *
	 * @since 0.9.9.5
	 * @param array  $existing_term_map Existing term IDs by post and taxonomy.
	 * @param int    $post_id Post ID.
	 * @param string $taxonomy Taxonomy name.
	 * @param array  $term_ids Resolved term IDs.
	 * @return bool Whether the terms are unchanged.
	 */
	private function are_taxonomy_terms_unchanged( array $existing_term_map, int $post_id, string $taxonomy, array $term_ids ): bool {
		$existing_term_ids = isset( $existing_term_map[ $post_id ][ $taxonomy ] ) && is_array( $existing_term_map[ $post_id ][ $taxonomy ] )
			? $existing_term_map[ $post_id ][ $taxonomy ]
			: [];
		$new_term_ids      = $this->normalize_term_ids_for_comparison( $term_ids );

		return $existing_term_ids === $new_term_ids;
	}

	/**
	 * Normalize term IDs for deterministic comparison.
	 *
	 * @since 0.9.9.5
	 * @param array $term_ids Term IDs.
	 * @return array<int, int>
	 */
	private function normalize_term_ids_for_comparison( array $term_ids ): array {
		// Zero means an unresolvable term value and is dropped. Negative IDs are
		// virtual dry run terms and must be kept so the diff reflects terms that
		// a real import would create and assign.
		$term_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $term_ids ),
					static function ( int $term_id ): bool {
						return 0 !== $term_id;
					}
				)
			)
		);
		sort( $term_ids, SORT_NUMERIC );

		return $term_ids;
	}

	/**
	 * Resolve taxonomy term IDs using a batch-local cache.
	 *
	 * @since 0.9.0
	 * @param string             $taxonomy Taxonomy name.
	 * @param array<int, string> $terms Term values.
	 * @param string             $taxonomy_format Taxonomy format.
	 * @param array              $taxonomy_format_validation Taxonomy format validation.
	 * @param array              $term_id_cache Resolved term ID cache.
	 * @param bool               $allow_create Whether missing terms may be created.
	 * @return array<int, int>
	 */
	private function resolve_taxonomy_term_ids_with_cache(
		string $taxonomy,
		array $terms,
		string $taxonomy_format,
		array $taxonomy_format_validation,
		array &$term_id_cache,
		bool $allow_create = true
	): array {
		$term_ids = [];
		foreach ( $terms as $term_value ) {
			$term_value = trim( (string) $term_value );
			if ( '' === $term_value ) {
				continue;
			}

			$cache_key = $taxonomy . "\n" . $taxonomy_format . "\n" . $term_value;
			if ( ! array_key_exists( $cache_key, $term_id_cache ) ) {
				$term_id_cache[ $cache_key ] = $this->resolve_term_ids_for_term_value(
					$taxonomy,
					$term_value,
					$taxonomy_format,
					$taxonomy_format_validation,
					$allow_create
				);
			}

			foreach ( $term_id_cache[ $cache_key ] as $resolved_term_id ) {
				$term_ids[] = (int) $resolved_term_id;
			}
		}

		return array_values( array_unique( $term_ids ) );
	}

	/**
	 * Resolve term IDs from a term value.
	 *
	 * @since 0.9.0
	 * @param string $taxonomy Taxonomy name.
	 * @param string $term_value Term value.
	 * @param string $taxonomy_format Taxonomy format.
	 * @param array  $taxonomy_format_validation Taxonomy format validation.
	 * @param bool   $allow_create Whether missing terms may be created.
	 * @return array<int, int>
	 */
	public function resolve_term_ids_for_term_value(
		string $taxonomy,
		string $term_value,
		string $taxonomy_format,
		array $taxonomy_format_validation,
		bool $allow_create = true
	): array {
		$term_ids = $this->get_taxonomy_util()->resolve_term_ids_from_value(
			$taxonomy,
			$term_value,
			$taxonomy_format,
			$taxonomy_format_validation,
			$allow_create
		);

		return $term_ids;
	}

	/**
	 * Apply meta fields for a post.
	 *
	 * @since 0.9.0
	 * @param wpdb  $wpdb WordPress DB instance.
	 * @param int   $post_id Post ID.
	 * @param array $meta_fields Meta fields.
	 * @param array $context Context values for row processing.
	 * @param array $dry_run_log Dry run log.
	 * @return void
	 */
	public function apply_meta_fields_for_post(
		wpdb $wpdb,
		int $post_id,
		array $meta_fields,
		array $context,
		array &$dry_run_log
	): void {
		$dry_run     = $context['dry_run'];
		$meta_fields = $this->filter_meta_fields_for_current_user( $meta_fields );

		foreach ( $meta_fields as $key => $value ) {
			// Skip empty values.
			if ( '' === $value || null === $value ) {
				continue;
			}

			if ( ! is_string( $value ) ) {
				$value = maybe_serialize( $value );
			}

			if ( $dry_run ) {
				$dry_run_log_limit = (int) apply_filters( 'fe_csv_import_export_dry_run_log_limit', 50 );
				// Handle multi-value custom fields (pipe-separated with escaping).
				$values = $this->get_csv_util()->split_pipe_separated_values( $value );
				if ( count( $values ) > 1 ) {
					foreach ( array_map( 'trim', $values ) as $single_value ) {
						if ( '' !== $single_value ) {
							$dry_run_log[] = sprintf(
								/* translators: 1: field name, 2: field value */
								__( 'Custom field (multi-value): %1$s = %2$s', 'fe-csv-import-export' ),
								$key,
								$single_value
							);
							if ( count( $dry_run_log ) > $dry_run_log_limit ) {
								$dry_run_log = array_slice( $dry_run_log, -1 * $dry_run_log_limit );
							}
						}
					}
				} else {
					$single_value  = trim( (string) ( $values[0] ?? '' ) );
					$dry_run_log[] = sprintf(
						/* translators: 1: field name, 2: field value */
						__( 'Custom field: %1$s = %2$s', 'fe-csv-import-export' ),
						$key,
						$single_value
					);
					if ( count( $dry_run_log ) > $dry_run_log_limit ) {
						$dry_run_log = array_slice( $dry_run_log, -1 * $dry_run_log_limit );
					}
				}
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->postmeta}
	                         WHERE post_id = %d
	                         AND meta_key = %s",
					$post_id,
					$key
				)
			);

			$values = $this->get_csv_util()->split_pipe_separated_values( $value );
			if ( count( $values ) > 1 ) {
				foreach ( array_map( 'trim', $values ) as $single_value ) {
					if ( '' !== $single_value ) {
						$single_value = $this->sanitize_meta_value_for_storage( $single_value );
						if ( null === $single_value ) {
							continue;
						}
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,
						// WordPress.DB.DirectDatabaseQuery.NoCaching,
						// WordPress.DB.SlowDBQuery.slow_db_query_meta_key,
						// WordPress.DB.SlowDBQuery.slow_db_query_meta_value.
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
						$wpdb->insert(
							$wpdb->postmeta,
							[
								'post_id'    => $post_id,
								'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
								'meta_value' => $single_value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
							],
							[ '%d', '%s', '%s' ]
						);
					}
				}
				continue;
			}

			$value = $this->sanitize_meta_value_for_storage( trim( (string) ( $values[0] ?? '' ) ) );
			if ( null === $value ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,
			// WordPress.DB.DirectDatabaseQuery.NoCaching,
			// WordPress.DB.SlowDBQuery.slow_db_query_meta_key,
			// WordPress.DB.SlowDBQuery.slow_db_query_meta_value.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->insert(
				$wpdb->postmeta,
				[
					'post_id'    => $post_id,
					'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value' => $value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				],
				[ '%d', '%s', '%s' ]
			);
		}
	}

	/**
	 * Restrict meta fields for users without the unfiltered_html capability.
	 *
	 * Meta is written with direct DB queries, so protected meta keys are skipped
	 * and string values containing HTML are passed through kses for such users.
	 *
	 * @since 1.0.3
	 * @param array $meta_fields Meta fields keyed by meta key.
	 * @return array Filtered meta fields.
	 */
	private function filter_meta_fields_for_current_user( array $meta_fields ): array {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return $meta_fields;
		}

		/**
		 * Filters whether protected meta keys may be imported by users without unfiltered_html.
		 *
		 * @since 1.0.3
		 * @param bool $allow_protected_meta Whether to allow protected meta keys. Default false.
		 */
		$allow_protected_meta = (bool) apply_filters( 'fe_csv_import_export_allow_protected_meta_import', false );

		$filtered = [];
		foreach ( $meta_fields as $key => $value ) {
			$key = (string) $key;
			if ( ! $allow_protected_meta && is_protected_meta( $key, 'post' ) ) {
				continue;
			}

			$filtered[ $key ] = ( is_string( $value ) && false !== strpos( $value, '<' ) ) ? wp_kses_post( $value ) : $value;
		}

		return $filtered;
	}

	/**
	 * Apply prepared meta fields for a batch.
	 *
	 * @since 0.9.0
	 * @param wpdb       $wpdb WordPress DB instance.
	 * @param array      $items Prepared batch items.
	 * @param array      $context Context values for row processing.
	 * @param array      $dry_run_log Dry run log.
	 * @param array|null $diff_rows Dry run diff rows keyed by row number.
	 * @return void
	 */
	private function apply_prepared_meta_fields_for_batch(
		wpdb $wpdb,
		array $items,
		array $context,
		array &$dry_run_log,
		?array &$diff_rows = null
	): void {
		$dry_run       = (bool) ( $context['dry_run'] ?? false );
		$want_diff     = $dry_run && null !== $diff_rows;
		$existing_meta = $want_diff
			? FE_CSV_Import_Export_Import_Dry_Run_Diff::get_existing_meta_values_for_batch( $wpdb, $items )
			: [];
		$delete_keys   = [];
		$insert_rows   = [];

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$post_id     = (int) ( $item['post_id'] ?? 0 );
			$meta_fields = isset( $item['meta_fields'] ) && is_array( $item['meta_fields'] ) ? $item['meta_fields'] : [];
			$meta_fields = $this->filter_meta_fields_for_current_user( $meta_fields );
			if ( empty( $meta_fields ) || ( $post_id <= 0 && ! $dry_run ) ) {
				continue;
			}

			foreach ( $meta_fields as $key => $value ) {
				if ( '' === $value || null === $value ) {
					continue;
				}

				if ( ! is_string( $value ) ) {
					$value = maybe_serialize( $value );
				}

				if ( $dry_run ) {
					if ( $want_diff ) {
						$this->append_meta_diff_entry( $diff_rows, $item, (string) $key, (string) $value, $existing_meta );
					}
					$this->append_meta_dry_run_log( (string) $key, (string) $value, $dry_run_log );
					continue;
				}

				$delete_keys[ $post_id . "\n" . $key ] = [
					'post_id'  => $post_id,
					'meta_key' => (string) $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				];

				$values = $this->get_csv_util()->split_pipe_separated_values( $value );
				foreach ( array_map( 'trim', $values ) as $single_value ) {
					if ( '' === $single_value ) {
						continue;
					}
					$single_value = $this->sanitize_meta_value_for_storage( $single_value );
					if ( null === $single_value ) {
						continue;
					}
					$insert_rows[] = [
						'post_id'    => $post_id,
						'meta_key'   => (string) $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
						'meta_value' => $single_value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					];
				}
			}
		}

		if ( $dry_run || empty( $delete_keys ) ) {
			return;
		}

		foreach ( array_chunk( array_values( $delete_keys ), 200 ) as $delete_chunk ) {
			$where_parts = [];
			$params      = [];
			foreach ( $delete_chunk as $delete_item ) {
				$where_parts[] = '(post_id = %d AND meta_key = %s)';
				$params[]      = (int) $delete_item['post_id'];
				$params[]      = (string) $delete_item['meta_key'];
			}

			$sql = "DELETE FROM {$wpdb->postmeta} WHERE " . implode( ' OR ', $where_parts );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( $wpdb->prepare( $sql, $params ) );
		}

		foreach ( array_chunk( $insert_rows, 500 ) as $insert_chunk ) {
			$placeholders = [];
			$params       = [];
			foreach ( $insert_chunk as $insert_row ) {
				$placeholders[] = '(%d, %s, %s)';
				$params[]       = (int) $insert_row['post_id'];
				$params[]       = (string) $insert_row['meta_key'];
				$params[]       = (string) $insert_row['meta_value'];
			}

			if ( empty( $placeholders ) ) {
				continue;
			}

			$sql = "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES " . implode( ', ', $placeholders );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( $wpdb->prepare( $sql, $params ) );
		}
	}

	/**
	 * Append a taxonomy diff entry to the dry run diff rows.
	 *
	 * Compares the resolved term ID set against the currently assigned terms.
	 * Unchanged term sets produce no diff entry, matching the write path where
	 * wp_set_post_terms() would leave the assignments identical.
	 *
	 * @since 1.1.0
	 * @param array  $diff_rows Dry run diff rows keyed by row number.
	 * @param array  $item Prepared batch item.
	 * @param string $taxonomy Taxonomy name.
	 * @param array  $term_ids Resolved term IDs that would be assigned.
	 * @param array  $existing_term_map Existing term IDs keyed by post ID and taxonomy.
	 * @return void
	 */
	private function append_taxonomy_diff_entry( array &$diff_rows, array $item, string $taxonomy, array $term_ids, array $existing_term_map ): void {
		$row_number = (int) ( $item['row_number'] ?? 0 );
		if ( $row_number <= 0 || ! isset( $diff_rows[ $row_number ] ) ) {
			return;
		}

		$post_id      = (int) ( $item['post_id'] ?? 0 );
		$existing_ids = isset( $existing_term_map[ $post_id ][ $taxonomy ] ) && is_array( $existing_term_map[ $post_id ][ $taxonomy ] )
			? $existing_term_map[ $post_id ][ $taxonomy ]
			: [];
		$new_ids      = $this->normalize_term_ids_for_comparison( $term_ids );

		if ( $existing_ids === $new_ids ) {
			return;
		}

		$old_names = FE_CSV_Import_Export_Import_Dry_Run_Diff::resolve_term_names( $taxonomy, $existing_ids );
		$new_names = FE_CSV_Import_Export_Import_Dry_Run_Diff::resolve_term_names( $taxonomy, $new_ids );

		$diff_rows[ $row_number ]['fields'][ 'tax_' . $taxonomy ] = [
			'old' => empty( $existing_ids ) ? null : implode( ' | ', $old_names ),
			'new' => implode( ' | ', $new_names ),
		];
	}

	/**
	 * Append a meta field diff entry to the dry run diff rows.
	 *
	 * Compares the values that would be written (after pipe splitting, trimming
	 * and storage sanitization, matching the write path) against the currently
	 * stored meta values using strict comparison.
	 *
	 * @since 1.1.0
	 * @param array  $diff_rows Dry run diff rows keyed by row number.
	 * @param array  $item Prepared batch item.
	 * @param string $key Meta key.
	 * @param string $value Raw meta value from CSV.
	 * @param array  $existing_meta Existing meta values keyed by post ID and meta key.
	 * @return void
	 */
	private function append_meta_diff_entry( array &$diff_rows, array $item, string $key, string $value, array $existing_meta ): void {
		$row_number = (int) ( $item['row_number'] ?? 0 );
		if ( $row_number <= 0 || ! isset( $diff_rows[ $row_number ] ) ) {
			return;
		}

		$post_id    = (int) ( $item['post_id'] ?? 0 );
		$new_values = [];
		foreach ( $this->get_csv_util()->split_pipe_separated_values( $value ) as $single_value ) {
			$single_value = trim( (string) $single_value );
			if ( '' === $single_value ) {
				continue;
			}
			$single_value = $this->sanitize_meta_value_for_storage( $single_value );
			if ( null === $single_value ) {
				continue;
			}
			$new_values[] = $single_value;
		}

		$old_values = isset( $existing_meta[ $post_id ][ $key ] ) && is_array( $existing_meta[ $post_id ][ $key ] )
			? $existing_meta[ $post_id ][ $key ]
			: [];

		if ( ! FE_CSV_Import_Export_Import_Dry_Run_Diff::meta_values_differ( $old_values, $new_values ) ) {
			return;
		}

		$diff_rows[ $row_number ]['fields'][ 'cf_' . $key ] = [
			'old' => $post_id > 0 ? FE_CSV_Import_Export_Import_Dry_Run_Diff::format_diff_value( $old_values ) : null,
			'new' => FE_CSV_Import_Export_Import_Dry_Run_Diff::format_diff_value( $new_values ),
		];
	}

	/**
	 * Append meta dry run log.
	 *
	 * @since 0.9.0
	 * @param string $key Meta key.
	 * @param string $value Meta value.
	 * @param array  $dry_run_log Dry run log.
	 * @return void
	 */
	private function append_meta_dry_run_log( string $key, string $value, array &$dry_run_log ): void {
		$dry_run_log_limit = (int) apply_filters( 'fe_csv_import_export_dry_run_log_limit', 50 );
		$values            = $this->get_csv_util()->split_pipe_separated_values( $value );
		if ( count( $values ) > 1 ) {
			foreach ( array_map( 'trim', $values ) as $single_value ) {
				if ( '' === $single_value ) {
					continue;
				}
				$dry_run_log[] = sprintf(
					/* translators: 1: field name, 2: field value */
					__( 'Custom field (multi-value): %1$s = %2$s', 'fe-csv-import-export' ),
					$key,
					$single_value
				);
				if ( count( $dry_run_log ) > $dry_run_log_limit ) {
					$dry_run_log = array_slice( $dry_run_log, -1 * $dry_run_log_limit );
				}
			}
			return;
		}

		$single_value  = trim( (string) ( $values[0] ?? '' ) );
		$dry_run_log[] = sprintf(
			/* translators: 1: field name, 2: field value */
			__( 'Custom field: %1$s = %2$s', 'fe-csv-import-export' ),
			$key,
			$single_value
		);
		if ( count( $dry_run_log ) > $dry_run_log_limit ) {
			$dry_run_log = array_slice( $dry_run_log, -1 * $dry_run_log_limit );
		}
	}

	/**
	 * Sanitize a meta value before it is written to postmeta.
	 *
	 * Meta values are inserted into postmeta directly via $wpdb, bypassing the
	 * double-serialization that add_post_meta() applies to serialized-looking
	 * strings. A crafted serialized string stored raw would be turned into an
	 * object by maybe_unserialize() on the next get_post_meta() call (PHP object
	 * injection). Serialized input is only kept when it can be restored without
	 * instantiating any class; anything else is rejected.
	 *
	 * @since 1.0.3
	 * @param string $value Meta value candidate.
	 * @return string|null Safe value to store, or null when the value must be skipped.
	 */
	private function sanitize_meta_value_for_storage( string $value ): ?string {
		if ( ! is_serialized( $value ) ) {
			return $value;
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize,WordPress.PHP.NoSilencedErrors.Discouraged -- Object creation is disabled to detect and reject PHP object injection payloads; malformed input may emit a warning.
		$unserialized = @unserialize( $value, [ 'allowed_classes' => false ] );
		if ( false === $unserialized && 'b:0;' !== $value ) {
			return null;
		}

		if ( $this->meta_value_contains_incomplete_class( $unserialized ) ) {
			return null;
		}

		return $value;
	}

	/**
	 * Check whether a value contains __PHP_Incomplete_Class instances.
	 *
	 * With allowed_classes disabled, unserialize() replaces every object with
	 * __PHP_Incomplete_Class, so their presence means the payload contained
	 * object data that must not be stored raw.
	 *
	 * @since 1.0.3
	 * @param mixed $value Value to inspect.
	 * @return bool True when the value contains an incomplete class instance.
	 */
	private function meta_value_contains_incomplete_class( $value ): bool {
		if ( $value instanceof \__PHP_Incomplete_Class ) {
			return true;
		}

		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				if ( $this->meta_value_contains_incomplete_class( $item ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Normalize header/field name.
	 *
	 * @since 0.9.0
	 * @param string $name Field name.
	 * @return string
	 */
	private function normalize_field_name( string $name ): string {
		return $this->get_csv_util()->normalize_field_name( $name );
	}
}
