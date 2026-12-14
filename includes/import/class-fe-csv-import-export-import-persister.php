<?php
/**
 * Post persistence for FE CSV Import & Export import.
 *
 * @since 0.9.0
 * @package FE_CSV_Import_Export
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persist wp_posts rows for CSV import.
 *
 * This class intentionally mirrors the existing behavior of the import handler
 * and is designed to be called from FE_CSV_Import_Export_Ajax_Import via delegation.
 *
 * @since 0.9.0
 * @package FE_CSV_Import_Export
 */
class FE_CSV_Import_Export_Import_Persister {
	/**
	 * Resolve post author ID from display name or ID.
	 *
	 * @since 0.9.0
	 * @param string $author_display_name Author display name or ID.
	 * @return int Author ID.
	 */
	private function resolve_post_author_id( string $author_display_name ): int {
		$post_author_id = 1;

		if ( '' !== $author_display_name ) {
			$author_display_name = trim( $author_display_name );

			if ( is_numeric( $author_display_name ) ) {
				$post_author_id = (int) $author_display_name;
			} else {
				$resolved_user_id = $this->find_user_id_by_display_name( $author_display_name );
				if ( $resolved_user_id > 0 ) {
					$post_author_id = $resolved_user_id;
				} elseif ( get_current_user_id() ) {
					$post_author_id = (int) get_current_user_id();
				}
			}
		} elseif ( get_current_user_id() ) {
			$post_author_id = (int) get_current_user_id();
		}

		return $post_author_id;
	}

	/**
	 * Find a user ID by exact display name.
	 *
	 * The get_user_by() function does not support the display_name field, so the lookup
	 * queries the users table directly. Display names are not unique in
	 * WordPress; when multiple users share a name the first match wins.
	 *
	 * @since 1.1.2
	 * @param string $display_name Author display name.
	 * @return int User ID, or 0 when no user matches.
	 */
	private function find_user_id_by_display_name( string $display_name ): int {
		global $wpdb;

		static $display_name_cache = [];

		if ( array_key_exists( $display_name, $display_name_cache ) ) {
			return $display_name_cache[ $display_name ];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in the static array above; user data has no object-cache-backed display name lookup.
		$user_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM $wpdb->users WHERE display_name = %s LIMIT 1",
				$display_name
			)
		);

		$display_name_cache[ $display_name ] = $user_id ? (int) $user_id : 0;

		return $display_name_cache[ $display_name ];
	}

	/**
	 * Persist one CSV row into wp_posts (insert/update) and return a structured result.
	 *
	 * This method makes the return value semantics explicit, avoiding ambiguity
	 * between insert/update operations.
	 *
	 * @since 0.9.0
	 * @param wpdb               $wpdb WordPress database handler.
	 * @param bool               $is_update Whether this row updates an existing post.
	 * @param int|null           $post_id Target post ID (by reference, updated on insert).
	 * @param array              $post_fields_from_csv Post fields collected from CSV.
	 * @param string             $post_type Post type.
	 * @param bool               $dry_run Whether this is a dry run.
	 * @param array<int, string> $dry_run_log Dry run log (by reference).
	 * @return array{success:bool,operation:string,post_id:int|null,db_result:int|false}
	 */
	public function persist_post_row_from_csv_with_result(
		wpdb $wpdb,
		bool $is_update,
		&$post_id,
		array $post_fields_from_csv,
		string $post_type,
		bool $dry_run,
		array &$dry_run_log
	): array {
		$post_data = $this->build_post_data_for_import( $is_update, $post_fields_from_csv, $post_type );
		$result    = $this->execute_post_db_operation( $wpdb, $is_update, $post_id, $post_data, $dry_run, $dry_run_log );

		return [
			'success'   => ( false !== $result ),
			'operation' => $is_update ? 'update' : 'insert',
			'post_id'   => null === $post_id ? null : (int) $post_id,
			'db_result' => $result,
		];
	}

	/**
	 * Build post data array for insert/update during import.
	 *
	 * @since 0.9.0
	 * @param bool   $is_update Whether this row updates an existing post.
	 * @param array  $post_fields_from_csv Post fields collected from CSV.
	 * @param string $post_type Post type.
	 * @return array Post data array for wp_posts insert/update.
	 */
	public function build_post_data_for_import( bool $is_update, array $post_fields_from_csv, string $post_type ): array {
		if ( $is_update ) {
			$post_data = $this->build_post_data_for_update( $post_fields_from_csv );
		} else {
			$post_data = $this->build_post_data_for_insert( $post_fields_from_csv, $post_type );
		}

		return $this->sanitize_post_data_for_current_user( $post_data );
	}

	/**
	 * Apply kses to HTML post fields when the current user lacks unfiltered_html.
	 *
	 * Posts are written with direct DB queries, so the kses filters that
	 * wp_insert_post() / wp_update_post() would normally apply must be run here.
	 *
	 * @since 1.0.3
	 * @param array<string, mixed> $post_data Post data array for wp_posts insert/update.
	 * @return array<string, mixed> Sanitized post data.
	 */
	public function sanitize_post_data_for_current_user( array $post_data ): array {
		if ( current_user_can( 'unfiltered_html' ) ) {
			return $post_data;
		}

		foreach ( [ 'post_content', 'post_excerpt', 'post_content_filtered' ] as $field ) {
			if ( isset( $post_data[ $field ] ) && is_scalar( $post_data[ $field ] ) ) {
				$post_data[ $field ] = wp_kses_post( (string) $post_data[ $field ] );
			}
		}

		if ( isset( $post_data['post_title'] ) && is_scalar( $post_data['post_title'] ) ) {
			$post_data['post_title'] = wp_kses( (string) $post_data['post_title'], 'title_save_pre' );
		}

		return $post_data;
	}

	/**
	 * Persist one CSV row into wp_posts (insert/update).
	 *
	 * @since 0.9.0
	 * @param wpdb               $wpdb WordPress database handler.
	 * @param bool               $is_update Whether this row updates an existing post.
	 * @param int|null           $post_id Target post ID (by reference, updated on insert).
	 * @param array              $post_fields_from_csv Post fields collected from CSV.
	 * @param string             $post_type Post type.
	 * @param bool               $dry_run Whether this is a dry run.
	 * @param array<int, string> $dry_run_log Dry run log (by reference).
	 * @return int|false Result of DB operation (post ID on insert, rows affected on update, or false on failure).
	 */
	public function persist_post_row_from_csv(
		wpdb $wpdb,
		bool $is_update,
		&$post_id,
		array $post_fields_from_csv,
		string $post_type,
		bool $dry_run,
		array &$dry_run_log
	) {
		$result = $this->persist_post_row_from_csv_with_result(
			$wpdb,
			$is_update,
			$post_id,
			$post_fields_from_csv,
			$post_type,
			$dry_run,
			$dry_run_log
		);
		return $result['db_result'];
	}

	/**
	 * Execute post insert/update operation during import.
	 *
	 * @since 0.9.0
	 * @param wpdb               $wpdb WordPress database handler.
	 * @param bool               $is_update Whether this row updates an existing post.
	 * @param int                $post_id Target post ID.
	 * @param array              $post_data Post data array for wp_posts insert/update.
	 * @param bool               $dry_run Whether this is a dry run.
	 * @param array<int, string> $dry_run_log Dry run log (by reference).
	 * @return int|false Result of DB operation (post ID on insert, rows affected on update, or false on failure).
	 */
	public function execute_post_db_operation(
		wpdb $wpdb,
		bool $is_update,
		&$post_id,
		array $post_data,
		bool $dry_run,
		array &$dry_run_log
	) {
		if ( $is_update ) {
			return $this->execute_post_update( $wpdb, $post_id, $post_data, $dry_run, $dry_run_log );
		}

		return $this->execute_post_insert( $wpdb, $post_data, $dry_run, $dry_run_log, $post_id );
	}

	/**
	 * Build post data for update.
	 *
	 * @since 0.9.0
	 * @param array<string, string> $post_fields_from_csv Post fields.
	 * @return array<string, mixed>
	 */
	public function build_post_data_for_update( $post_fields_from_csv ) {
		$post_data = [];
		foreach ( $post_fields_from_csv as $key => $value ) {
			$post_data[ $key ] = $value;
		}

		if ( array_key_exists( 'post_author', $post_data ) ) {
			$author_value = trim( (string) $post_data['post_author'] );
			if ( '' === $author_value ) {
				// An empty author cell would be coerced to 0 by the %d write format;
				// preserve the existing author instead.
				unset( $post_data['post_author'] );
			} else {
				// The export writes author display names, so resolve them back to
				// user IDs the same way the insert path does. Without this the raw
				// display name reaches the %d write format and becomes 0.
				$post_data['post_author'] = $this->resolve_post_author_id( $author_value );
			}
		}

		$post_data['post_modified']     = current_time( 'mysql' );
		$post_data['post_modified_gmt'] = current_time( 'mysql', true );
		return $post_data;
	}

	/**
	 * Build post data for insert.
	 *
	 * @since 0.9.0
	 * @param array<string, string> $post_fields_from_csv Post fields.
	 * @param string                $post_type Post type.
	 * @return array<string, mixed>
	 */
	public function build_post_data_for_insert( $post_fields_from_csv, $post_type ) {
		$post_author_id = $this->resolve_post_author_id( (string) ( $post_fields_from_csv['post_author'] ?? '' ) );
		$post_title     = (string) ( $post_fields_from_csv['post_title'] ?? '' );

		return [
			'post_author'       => $post_author_id,
			'post_date'         => $post_fields_from_csv['post_date'] ?? current_time( 'mysql' ),
			'post_date_gmt'     => $post_fields_from_csv['post_date_gmt'] ?? current_time( 'mysql', true ),
			'post_content'      => $post_fields_from_csv['post_content'] ?? '',
			'post_title'        => $post_title,
			'post_excerpt'      => $post_fields_from_csv['post_excerpt'] ?? '',
			'post_status'       => $post_fields_from_csv['post_status'] ?? 'publish',
			'post_name'         => $post_fields_from_csv['post_name'] ?? sanitize_title( $post_title ),
			'post_type'         => $post_type,
			'comment_status'    => $post_fields_from_csv['comment_status'] ?? 'closed',
			'ping_status'       => $post_fields_from_csv['ping_status'] ?? 'closed',
			'post_modified'     => current_time( 'mysql' ),
			'post_modified_gmt' => current_time( 'mysql', true ),
			'post_parent'       => (int) ( $post_fields_from_csv['post_parent'] ?? 0 ),
			'menu_order'        => (int) ( $post_fields_from_csv['menu_order'] ?? 0 ),
			'post_mime_type'    => '',
			'comment_count'     => 0,
		];
	}

	/**
	 * Execute post update.
	 *
	 * @since 0.9.0
	 * @param wpdb                 $wpdb WordPress DB instance.
	 * @param int|null             $post_id Post ID.
	 * @param array<string, mixed> $post_data Post data.
	 * @param bool                 $dry_run Dry run flag.
	 * @param array<int, string>   $dry_run_log Dry run log.
	 * @return int|false
	 */
	public function execute_post_update( $wpdb, $post_id, $post_data, $dry_run, &$dry_run_log ) {
		if ( empty( $post_data ) ) {
			return 0;
		}

		$post_data_formats = [];
		foreach ( array_keys( $post_data ) as $key ) {
			$post_data_formats[] = in_array( $key, [ 'post_author', 'post_parent', 'menu_order' ], true ) ? '%d' : '%s';
		}

		if ( $dry_run ) {
			$dry_run_log_limit = (int) apply_filters( 'fe_csv_import_export_dry_run_log_limit', 50 );
			$dry_run_log[]     = sprintf(
				/* translators: 1: post ID, 2: post title */
				__( 'Update post: ID=%1$s, title=%2$s', 'fe-csv-import-export' ),
				$post_id,
				$post_data['post_title'] ?? 'Untitled'
			);
			if ( count( $dry_run_log ) > $dry_run_log_limit ) {
				$dry_run_log = array_slice( $dry_run_log, -1 * $dry_run_log_limit );
			}
			return 1;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->update(
			$wpdb->posts,
			$post_data,
			[ 'ID' => $post_id ],
			$post_data_formats,
			[ '%d' ]
		);
	}

	/**
	 * Execute post insert.
	 *
	 * @since 0.9.0
	 * @param wpdb                 $wpdb WordPress DB instance.
	 * @param array<string, mixed> $post_data Post data.
	 * @param bool                 $dry_run Dry run flag.
	 * @param array<int, string>   $dry_run_log Dry run log.
	 * @param int|null             $post_id Post ID.
	 * @return int|false
	 */
	public function execute_post_insert( $wpdb, $post_data, $dry_run, &$dry_run_log, &$post_id ) {
		$post_data_formats = [];
		foreach ( array_keys( $post_data ) as $key ) {
			$post_data_formats[] = in_array( $key, [ 'post_author', 'post_parent', 'menu_order' ], true ) ? '%d' : '%s';
		}

		if ( $dry_run ) {
			$dry_run_log_limit = (int) apply_filters( 'fe_csv_import_export_dry_run_log_limit', 50 );
			$dry_run_log[]     = sprintf(
				/* translators: 1: post title */
				__( 'New post: title=%1$s', 'fe-csv-import-export' ),
				$post_data['post_title'] ?? 'Untitled'
			);
			if ( count( $dry_run_log ) > $dry_run_log_limit ) {
				$dry_run_log = array_slice( $dry_run_log, -1 * $dry_run_log_limit );
			}
			$post_id = 0;
			return 1;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$result = $wpdb->insert( $wpdb->posts, $post_data, $post_data_formats );
		if ( false !== $result ) {
			$post_id = $wpdb->insert_id;
		}
		return $result;
	}
}
