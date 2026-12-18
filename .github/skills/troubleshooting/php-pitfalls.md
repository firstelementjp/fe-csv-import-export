# PHP Pitfalls

## #001 IDE Static Analysis Warnings (2026-03-19)

**Symptom**: IDE shows static analysis warnings for PHPDoc @param/@return types with specific class names.

**Cause**: IDE cannot resolve class names in PHPDoc while method signatures use strict types.

**Fix** (All import classes):

```php
// BEFORE — Specific class names in PHPDoc
/**
 * @param FE_CSV_Import_Export_Import_Persister $persister Persister utility.
 * @return FE_CSV_Import_Export_Import_Row_Context
 */

// AFTER — Use object type in PHPDoc
/**
 * @param object $persister Persister utility.
 * @return object
 */
public function method( FE_CSV_Import_Export_Import_Persister $persister ): FE_CSV_Import_Export_Import_Row_Context {
    // Implementation
}
```

**Lesson**: Use `object` in PHPDoc for IDE compatibility while maintaining strict type hints in method signatures.

---

## #005 WordPress AJAX Success Flag Missing (2026-02-08)

**Symptom**: AJAX request succeeds but JavaScript throws error. Console shows "Import failed" despite server processing completing successfully.

**Cause**: WordPress AJAX responses must include `success: true` flag. JavaScript checks `if (!data.success)` and throws error when flag is missing.

**Fix** (AJAX handlers):

```php
// BEFORE — Missing success flag
wp_send_json([
    'processed' => $next_row,
    'total' => $total_rows,
]);

// AFTER — Include success flag
wp_send_json([
    'success' => true,
    'processed' => $next_row,
    'total' => $total_rows,
]);

// Or use WordPress standard functions
wp_send_json_success($data);
wp_send_json_error($message);
```

**Lesson**: Always include `success` flag in WordPress AJAX JSON responses. Prefer `wp_send_json_success()` / `wp_send_json_error()`.

---

## #006 Import File Cleanup Issues (2026-03-19)

**Symptom**: Temporary import files persist after errors or completion, causing disk space issues.

**Cause**: Missing cleanup on error paths or exception handling.

**Fix** (Import classes):

```php
// BEFORE — No cleanup on error
try {
    $result = $this->process_import( $file_path );
} catch ( Exception $e ) {
    wp_send_json_error( $e->getMessage() );
    // File not cleaned up!
}

// AFTER — Cleanup on all paths
try {
    $result = $this->process_import( $file_path );
} catch ( Exception $e ) {
    if ( $file_path && file_exists( $file_path ) ) {
        wp_delete_file( $file_path );
    }
    wp_send_json_error( $e->getMessage() );
}

// Always cleanup on completion
if ( $file_path && file_exists( $file_path ) ) {
    wp_delete_file( $file_path );
}
```

**Lesson**: Always include cleanup on ALL execution paths, not just success paths.

---

## #015 TypeError on Import When CSV ID Column Is Empty (2026-11-27)

**Symptom**: Both Dry Run and real import fail with
`TypeError: resolve_post_id_and_update_flag(): Argument #4 ($post_id_from_csv) must be of type int, string given`
whenever the CSV `ID` column is empty (new-post imports).

**Cause**: `get_post_id_from_csv_row()` returns `string` (e.g. `''` for new rows), but
`resolve_post_id_and_update_flag()` declared the parameter as `int`. PHP throws a
TypeError for `''` even in coercive mode, so every create-mode row crashed.
Numeric ID strings only appeared to work because PHP coerces them silently.

**Fix** (`includes/import/class-fe-csv-import-export-import-row-context.php`):

```php
// BEFORE — crashes on '' (empty ID column)
public function resolve_post_id_and_update_flag(
    wpdb $wpdb,
    string $update_existing,
    string $post_type,
    int $post_id_from_csv
): array

// AFTER — matches get_post_id_from_csv_row() return type
public function resolve_post_id_and_update_flag(
    wpdb $wpdb,
    string $update_existing,
    string $post_type,
    string $post_id_from_csv
): array
```

**Lesson**: CSV-derived values are always strings, including "empty" cells (`''`).
Type `int` hints on values read straight from CSV rows will TypeError on empty
cells — keep them `string` at the boundary and cast only after emptiness checks.
This also existed since the file was introduced, so test imports with an empty
ID column (create mode), not only numeric-ID update rows.

## #016 post_author Zeroed on Re-Import (2026-12-14)

**Symptom**: After exporting posts and re-importing the CSV, every updated post
loses its author (`post_author` becomes 0).

**Cause**: Two stacked bugs:

1. The export writes author **display names**, but `build_post_data_for_update()`
   copied the raw CSV string into `$post_data['post_author']`. The `%d` write
   format then coerced the name to 0. Only the insert path resolved names.
2. The resolution itself never worked anywhere: `get_user_by()` does not
   support the `display_name` field (`WP_User::get_data_by()` only accepts
   id/slug/email/login), so the lookup always returned false.

**Fix** (`includes/import/class-fe-csv-import-export-import-persister.php`, v1.1.2):

- `build_post_data_for_update()` now resolves non-empty author values through
  `resolve_post_author_id()` and drops empty author cells entirely (an empty
  cell would otherwise zero the author).
- `find_user_id_by_display_name()` queries `$wpdb->users` directly with a
  static per-request cache.

**Lesson**:

- Any CSV-written representation must have a symmetric reader; test round
  trips export → import with real data, not just insert paths.
- `get_user_by()` supports only id/slug/email/login — display_name lookups
  need `$wpdb` or `WP_User_Query` with exact-match filtering.
- Display names are not unique in WordPress; first match wins, so numeric
  IDs are the only unambiguous author reference.

## #017 Export Drops Zero-Valued Meta Rows (2026-12-14)

**Symptom**: A post with multi-row meta values `["1", "0"]` exports only `1`;
re-importing silently deletes the `0` row.

**Cause**: `array_filter()` without a callback removes every falsy value —
including the legitimate string `"0"` — from the meta rows collected for
pipe-joined export.

**Fix** (`includes/export/class-fe-csv-import-export-export-wp-compatible.php`, v1.1.2):

- Pass `'strlen'` as the callback so only empty strings are dropped.
  Applied to both meta rows and taxonomy term lists (a term literally named
  "0" hits the same bug). The Pro Direct SQL export had the same pattern and
  was fixed in the Pro hotfix.

**Lesson**:

- Never use callback-less `array_filter()` on string data unless dropping
  `"0"` is intentional. Use `array_filter( $arr, 'strlen' )` for "non-empty
  string" semantics.

## #018 Dry Run Created Missing Terms for Real (2026-12-18)

**Symptom**: Running an import in dry run mode still inserted missing taxonomy
terms into the database (including whole hierarchical parent chains). The
terms were never assigned to posts, so they lingered as unused terms even when
the user decided not to run the real import.

**Cause**: Term resolution (`resolve_term_by_name()` / `resolve_term_in_parent()`
in the taxonomy util) called `wp_insert_term()` unconditionally. The batched
apply phase resolves term names for both real and dry run imports — dry runs
need the resolved IDs for log and diff output — so resolution ran with full
write side effects. The Pro ACF taxonomy field resolution had the same problem.

**Fix** (v1.1.2 / Pro v1.2.1):

- Threaded an `$allow_create` flag from the batch context (`! $dry_run`)
  through every resolution layer down to the two `wp_insert_term()` call sites.
- In no-create mode, missing terms resolve to virtual negative IDs allocated
  per request (static registry keyed by taxonomy/parent/name). Negative IDs
  can never collide with real term IDs and never reach `wp_set_post_terms()`
  because dry runs never write.
- Display layers (`resolve_term_names()`, dry run log) resolve negative IDs
  back to their names via the registry; the dry run log marks them as
  "New term: ... (would be created)".
- `normalize_term_ids_for_comparison()` had to keep negative IDs (`0 !==` instead
  of `> 0`) or diff entries for rows assigning only new terms would vanish.
- Pro ACF taxonomy normalization sets a per-row dry run flag and passes
  `$allow_create = false` the same way. ACF taxonomy values are not shown in
  the diff (complex types return null entries), so virtual IDs there are
  simply discarded.

**Lesson**:

- Any resolution/lookup helper with a create-if-missing side effect must take
  the import mode into account; "read-only" dry runs share the same resolution
  code path as real imports.
- When a placeholder identity is needed for not-yet-existing entities, negative
  integer IDs are a compact encoding that survives `int`-typed pipelines — but
  every downstream filter/comparison (`> 0` checks, `array_filter`) must be
  audited for negative-pass-through behavior.
