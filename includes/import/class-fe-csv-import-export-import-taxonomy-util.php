<?php
/**
 * Taxonomy utilities for FE CSV Import & Export import.
 *
 * @since 0.9.0
 * @package FE_CSV_Import_Export
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Import taxonomy utilities.
 *
 * @since 0.9.0
 * @package FE_CSV_Import_Export
 */
class FE_CSV_Import_Export_Import_Taxonomy_Util {
	/**
	 * Virtual term registry for dry run resolution, keyed by taxonomy/parent/name.
	 *
	 * Static so every consumer in the same request (batch apply, dry run log,
	 * diff rendering) shares the same negative-ID assignments.
	 *
	 * @since 1.1.2
	 * @var array<string, int>
	 */
	private static $virtual_term_ids = [];

	/**
	 * Virtual term data keyed by negative term ID.
	 *
	 * @since 1.1.2
	 * @var array<int, array{name:string,taxonomy:string,parent:int}>
	 */
	private static $virtual_term_data = [];

	/**
	 * Next negative ID to allocate for a virtual term.
	 *
	 * @since 1.1.2
	 * @var int
	 */
	private static $next_virtual_term_id = -1;

	/**
	 * Analyze term values to determine format type.
	 *
	 * @since 0.9.0
	 * @param array<int, string> $term_values Array of term values.
	 * @return array{all_numeric:bool,all_string:bool,mixed:bool} Format analysis result.
	 */
	public function analyze_term_values_format( array $term_values ): array {
		$all_numeric = true;
		$all_string  = true;
		$mixed       = false;

		foreach ( $term_values as $term_val ) {
			if ( '' === $term_val ) {
				continue;
			}

			if ( is_numeric( $term_val ) ) {
				$all_string = false;
			} else {
				$all_numeric = false;
			}

			if ( ! $all_numeric && ! $all_string ) {
				$mixed = true;
				break;
			}
		}

		return [
			'all_numeric' => $all_numeric,
			'all_string'  => $all_string,
			'mixed'       => $mixed,
		];
	}

	/**
	 * Validate taxonomy format consistency.
	 *
	 * @since 0.9.0
	 * @param string      $taxonomy_format UI selected format.
	 * @param array       $validation Taxonomy validation data.
	 * @param string|null $file_path Optional file path for cleanup.
	 * @return array{valid:bool,error:string|null}
	 */
	public function validate_taxonomy_format_consistency(
		string $taxonomy_format,
		array $validation,
		?string $file_path = null
	): array {
		if ( 'name' === $taxonomy_format && ! empty( $validation['all_numeric'] ) ) {
			$error = sprintf(
				/* translators: 1: taxonomy name, 2: UI format, 3: sample values */
				__( 'Format mismatch detected for taxonomy "%1$s". UI is set to "Names" but CSV contains only numeric values: %2$s. Please check your data format.', 'fe-csv-import-export' ),
				$validation['taxonomy_name'] ?? 'unknown',
				implode( ', ', $validation['sample_values'] ?? [] )
			);

			if ( $file_path && file_exists( $file_path ) ) {
				wp_delete_file( $file_path );
			}

			return [
				'valid' => false,
				'error' => $error,
			];
		}

		if ( 'id' === $taxonomy_format && ! empty( $validation['all_string'] ) ) {
			$error = sprintf(
				/* translators: 1: taxonomy name, 2: UI format, 3: sample values */
				__( 'Format mismatch detected for taxonomy "%1$s". UI is set to "Term IDs" but CSV contains only text values: %2$s. Please check your data format.', 'fe-csv-import-export' ),
				$validation['taxonomy_name'] ?? 'unknown',
				implode( ', ', $validation['sample_values'] ?? [] )
			);

			if ( $file_path && file_exists( $file_path ) ) {
				wp_delete_file( $file_path );
			}

			return [
				'valid' => false,
				'error' => $error,
			];
		}

		return [
			'valid' => true,
			'error' => null,
		];
	}

	/**
	 * Validate ID column exists in CSV headers.
	 *
	 * @since 0.9.0
	 * @param array<int, string> $headers CSV headers.
	 * @param string|null        $file_path Optional file path for cleanup.
	 * @return array{valid:bool,id_col:int|null,error:string|null}
	 */
	public function validate_id_column( array $headers, ?string $file_path = null ): array {
		$id_col = array_search( 'ID', $headers, true );
		if ( false !== $id_col ) {
			return [
				'valid'  => true,
				'id_col' => $id_col,
				'error'  => null,
			];
		}

		if ( $file_path && file_exists( $file_path ) ) {
			wp_delete_file( $file_path );
		}

		return [
			'valid'  => false,
			'id_col' => null,
			'error'  => 'Invalid CSV format: ID column is required',
		];
	}

	/**
	 * Resolve term by ID with validation.
	 *
	 * @since 0.9.0
	 * @param int    $term_id Term ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return array{valid:bool,term_id:int|null,error:string|null}
	 */
	public function resolve_term_by_id( int $term_id, string $taxonomy ): array {
		$term = get_term( $term_id, $taxonomy );
		if ( $term && ! is_wp_error( $term ) ) {
			return [
				'valid'   => true,
				'term_id' => $term_id,
				'error'   => null,
			];
		}

		return [
			'valid'   => false,
			'term_id' => null,
			'error'   => "Invalid term ID: {$term_id} in taxonomy '{$taxonomy}'",
		];
	}

	/**
	 * Determine whether a term ID refers to a virtual dry run term.
	 *
	 * @since 1.1.2
	 * @param int $term_id Term ID.
	 * @return bool Whether the ID belongs to a virtual term.
	 */
	public static function is_virtual_term_id( int $term_id ): bool {
		return $term_id < 0 && isset( self::$virtual_term_data[ $term_id ] );
	}

	/**
	 * Get virtual term data for a negative dry run term ID.
	 *
	 * @since 1.1.2
	 * @param int $term_id Virtual term ID.
	 * @return array{name:string,taxonomy:string,parent:int}|null Virtual term data or null.
	 */
	public static function get_virtual_term_data( int $term_id ): ?array {
		return self::$virtual_term_data[ $term_id ] ?? null;
	}

	/**
	 * Get or allocate a virtual term ID for a not-yet-existing term.
	 *
	 * Virtual IDs are negative so they can never collide with real term IDs.
	 * They exist only for display within a single dry run request and are
	 * never written to the database.
	 *
	 * @since 1.1.2
	 * @param string $term_name Term name.
	 * @param string $taxonomy Taxonomy name.
	 * @param int    $parent_id Parent term ID (may itself be virtual).
	 * @return int Virtual (negative) term ID.
	 */
	private function get_virtual_term_id( string $term_name, string $taxonomy, int $parent_id = 0 ): int {
		$key = $taxonomy . "\n" . $parent_id . "\n" . $term_name;
		if ( isset( self::$virtual_term_ids[ $key ] ) ) {
			return self::$virtual_term_ids[ $key ];
		}

		$virtual_id                             = self::$next_virtual_term_id--;
		self::$virtual_term_ids[ $key ]         = $virtual_id;
		self::$virtual_term_data[ $virtual_id ] = [
			'name'     => $term_name,
			'taxonomy' => $taxonomy,
			'parent'   => $parent_id,
		];

		return $virtual_id;
	}

	/**
	 * Resolve term by name, creating if not found.
	 *
	 * @since 0.9.0
	 * @param string $term_name Term name.
	 * @param string $taxonomy Taxonomy name.
	 * @param bool   $allow_create Whether missing terms may be created. Pass false
	 *                             during dry runs so the database stays unchanged;
	 *                             a virtual negative term ID is returned instead.
	 * @return array{valid:bool,term_id:int|null,error:string|null}
	 */
	public function resolve_term_by_name( string $term_name, string $taxonomy, bool $allow_create = true ): array {
		if ( $this->should_resolve_hierarchical_path( $term_name, $taxonomy ) ) {
			return $this->resolve_term_by_path( $term_name, $taxonomy, $allow_create );
		}

		$term = get_term_by( 'name', $term_name, $taxonomy );
		if ( $term ) {
			return [
				'valid'   => true,
				'term_id' => (int) $term->term_id,
				'error'   => null,
			];
		}

		if ( ! $allow_create ) {
			return [
				'valid'   => true,
				'term_id' => $this->get_virtual_term_id( $term_name, $taxonomy ),
				'error'   => null,
			];
		}

		$created = wp_insert_term( $term_name, $taxonomy );
		if ( is_wp_error( $created ) ) {
			return [
				'valid'   => false,
				'term_id' => null,
				'error'   => "Failed to create term '{$term_name}' in taxonomy '{$taxonomy}'",
			];
		}

		return [
			'valid'   => true,
			'term_id' => (int) $created['term_id'],
			'error'   => null,
		];
	}

	/**
	 * Determine whether a term value should be treated as a hierarchical path
	 *
	 * @since 0.9.8
	 * @param string $term_name Term value from CSV.
	 * @param string $taxonomy Taxonomy name.
	 * @return bool
	 */
	private function should_resolve_hierarchical_path( string $term_name, string $taxonomy ): bool {
		if ( false === strpos( $term_name, '>' ) ) {
			return false;
		}

		$taxonomy_object = get_taxonomy( $taxonomy );

		return $taxonomy_object instanceof \WP_Taxonomy && ! empty( $taxonomy_object->hierarchical );
	}

	/**
	 * Resolve a hierarchical term path such as `Parent > Child`
	 *
	 * Creates missing parent and child terms as needed, preserving hierarchy.
	 *
	 * @since 0.9.8
	 * @param string $term_path Hierarchical term path.
	 * @param string $taxonomy Taxonomy name.
	 * @param bool   $allow_create Whether missing terms may be created.
	 * @return array{valid:bool,term_id:int|null,error:string|null}
	 */
	private function resolve_term_by_path( string $term_path, string $taxonomy, bool $allow_create = true ): array {
		$segments = array_values( array_filter( array_map( 'trim', explode( '>', $term_path ) ), 'strlen' ) );

		if ( empty( $segments ) ) {
			return [
				'valid'   => false,
				'term_id' => null,
				'error'   => "Invalid hierarchical term path '{$term_path}' in taxonomy '{$taxonomy}'",
			];
		}

		$parent_id     = 0;
		$resolved_term = null;

		foreach ( $segments as $segment ) {
			$resolved_term = $this->resolve_term_in_parent( $segment, $taxonomy, $parent_id, $allow_create );

			if ( ! $resolved_term['valid'] ) {
				return $resolved_term;
			}

			$parent_id = (int) $resolved_term['term_id'];
		}

		return $resolved_term;
	}

	/**
	 * Resolve or create a term under a specific parent term
	 *
	 * @since 0.9.8
	 * @param string $term_name Term name.
	 * @param string $taxonomy Taxonomy name.
	 * @param int    $parent_id Parent term ID.
	 * @param bool   $allow_create Whether missing terms may be created.
	 * @return array{valid:bool,term_id:int|null,error:string|null}
	 */
	private function resolve_term_in_parent( string $term_name, string $taxonomy, int $parent_id, bool $allow_create = true ): array {
		// A negative parent is a virtual dry run term, so no real term can exist under it.
		if ( $parent_id >= 0 ) {
			$existing_terms = get_terms(
				[
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'name'       => $term_name,
					'parent'     => $parent_id,
				]
			);

			if ( ! is_wp_error( $existing_terms ) && ! empty( $existing_terms ) ) {
				$term = reset( $existing_terms );

				if ( $term instanceof \WP_Term ) {
					return [
						'valid'   => true,
						'term_id' => (int) $term->term_id,
						'error'   => null,
					];
				}
			}
		}

		if ( ! $allow_create ) {
			return [
				'valid'   => true,
				'term_id' => $this->get_virtual_term_id( $term_name, $taxonomy, $parent_id ),
				'error'   => null,
			];
		}

		$created = wp_insert_term(
			$term_name,
			$taxonomy,
			[
				'parent' => $parent_id,
			]
		);

		if ( is_wp_error( $created ) ) {
			return [
				'valid'   => false,
				'term_id' => null,
				'error'   => "Failed to create hierarchical term '{$term_name}' in taxonomy '{$taxonomy}'",
			];
		}

		return [
			'valid'   => true,
			'term_id' => (int) $created['term_id'],
			'error'   => null,
		];
	}

	/**
	 * Resolve term IDs from a term value based on format.
	 *
	 * @since 0.9.0
	 * @param string $taxonomy Taxonomy name.
	 * @param string $term_value Term value.
	 * @param string $taxonomy_format Taxonomy format.
	 * @param array  $taxonomy_format_validation Taxonomy format validation data.
	 * @param bool   $allow_create Whether missing terms may be created. Pass false
	 *                             during dry runs so the database stays unchanged.
	 * @return array<int, int>
	 */
	public function resolve_term_ids_from_value(
		string $taxonomy,
		string $term_value,
		string $taxonomy_format,
		array $taxonomy_format_validation,
		bool $allow_create = true
	): array {
		if ( 'name' === $taxonomy_format && $this->should_resolve_hierarchical_path( $term_value, $taxonomy ) ) {
			return $this->resolve_term_ids_from_path( $term_value, $taxonomy, $allow_create );
		}

		if ( 'id' === $taxonomy_format ) {
			$term_id = intval( $term_value );

			if ( 0 === $term_id ) {
				if (
				isset( $taxonomy_format_validation[ $taxonomy ] ) &&
				! empty( $taxonomy_format_validation[ $taxonomy ]['mixed'] )
				) {
					$name_result = $this->resolve_term_by_name( $term_value, $taxonomy, $allow_create );
					if ( $name_result['valid'] ) {
						return [ (int) $name_result['term_id'] ];
					}
				}

				return [];
			}

			$id_result = $this->resolve_term_by_id( $term_id, $taxonomy );
			if ( $id_result['valid'] ) {
				return [ (int) $id_result['term_id'] ];
			}

			return [];
		}

		$name_result = $this->resolve_term_by_name( $term_value, $taxonomy, $allow_create );
		if ( $name_result['valid'] ) {
			return [ (int) $name_result['term_id'] ];
		}

		return [];
	}

	/**
	 * Resolve all term IDs included in a hierarchical term path
	 *
	 * Returns parent and child IDs in path order so the post can be assigned to
	 * every hierarchical level represented in the CSV value.
	 *
	 * @since 0.9.8
	 * @param string $term_path Hierarchical term path.
	 * @param string $taxonomy Taxonomy name.
	 * @param bool   $allow_create Whether missing terms may be created.
	 * @return array<int, int>
	 */
	private function resolve_term_ids_from_path( string $term_path, string $taxonomy, bool $allow_create = true ): array {
		$segments = array_values( array_filter( array_map( 'trim', explode( '>', $term_path ) ), 'strlen' ) );

		if ( empty( $segments ) ) {
			return [];
		}

		$resolved_ids = [];
		$parent_id    = 0;

		foreach ( $segments as $segment ) {
			$resolved_term = $this->resolve_term_in_parent( $segment, $taxonomy, $parent_id, $allow_create );

			if ( ! $resolved_term['valid'] || empty( $resolved_term['term_id'] ) ) {
				return [];
			}

			$parent_id      = (int) $resolved_term['term_id'];
			$resolved_ids[] = $parent_id;
		}

		return $resolved_ids;
	}
}
