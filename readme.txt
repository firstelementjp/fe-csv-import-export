=== FE CSV Import & Export ===
Contributors: firstelement, dxd5001
Tags: csv, import, export, custom post types, custom fields
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Import and export WordPress posts, custom post types, taxonomies, and custom fields as CSV with batch processing and dry-run previews.

== Description ==

FE CSV Import & Export helps you import and export WordPress content as CSV from the admin area.
It is designed for site owners who want a stress-free CSV workflow for daily operations and for developers who need extensibility through WordPress hooks.

The free version provides the core workflow for round-tripping standard post data, taxonomies, and simple custom fields, with progress feedback, test imports, and safety protections for large datasets.

= Main features: =

* Import and export posts, pages, and custom post types as CSV
* Fast export of approximately 10,000 posts in about 15 seconds (depending on site configuration and server environment)
* Export either frequently edited basic post fields or all post fields
* Create new posts or update existing posts by ID; the ID column is always retained in exports for round-trip updates
* Option to target published posts or all post statuses, plus an optional export row limit
* Include or exclude custom taxonomy columns
* Export and import taxonomy terms by name or term ID
* Proper handling of hierarchical terms, with missing terms created on import (currently using the term name as the slug)
* Include or exclude custom field columns and private meta; volatile internal meta such as `_edit_lock` is excluded by default
* Create or update custom fields with the `cf_` prefix, including pipe-separated multi-value fields
* Automatic detection of comma, semicolon, and tab delimiters, with standard double-quote CSV parsing
* Drag-and-drop CSV upload in the admin interface
* Dry Run functionality with a per-field before/after diff preview for post fields, taxonomy terms, and custom fields (100 rows on screen by default)
* Automatic batch sizing based on server execution and memory limits
* Memory-conscious CSV streaming, batched meta writes, and optimized taxonomy updates for large datasets
* Real-time progress display, categorized created/updated/error/diff logs, and cancellation during processing
* Optional detailed logging, which can be disabled when speed is the priority
* Optional removal of plugin data on uninstall
* Protected temporary storage for uploaded import CSVs, with automatic cleanup
* Protection against spreadsheet formula injection in exported CSV files
* Validation of serialized custom field values to prevent PHP object injection
* Includes Japanese translations
* Extensibility through filter/action hooks for custom workflows

= FE CSV Import & Export is suitable for tasks such as: =

* Bulk updating existing posts from spreadsheet data
* Exporting content for reporting or external processing
* Importing structured content into custom post types
* Migrating content between sites
* Validating bulk changes with a Dry Run before applying them

For large imports, this plugin processes data in batches to reduce memory usage and improve reliability. It automatically adjusts batch size based on server settings (max_execution_time, memory_limit) to efficiently process large datasets without timeout.

Using filter hooks, you can output only necessary columns for external editing, customize which posts are sampled for custom field detection, transform row data, adjust batch sizes, and integrate import/export processing into custom workflows.

= Note: Custom fields and ACF data =

**Custom fields in the free version**

The free version treats custom field values as raw WordPress postmeta. It does not inspect ACF field definitions, even when Advanced Custom Fields is active. ACF field values therefore use the same `cf_` columns as regular custom fields.

Simple scalar values usually round-trip unchanged. Array-based values, such as checkbox or multi-select values, are exported as PHP serialized data. They can often be re-imported correctly when left unchanged, but they are difficult and risky to edit manually in a spreadsheet.

Complex nested ACF structures, such as repeater, group, clone, and flexible content fields, are stored across multiple internal meta rows. The free version does not understand that structure, so raw `cf_` columns for these fields are not a safe editable round-trip format. If you only need to update standard post fields, exclude custom field columns from the export or remove ACF-related `cf_` columns before importing.

**ACF fields with FE CSV Import & Export Pro**

When the Pro version's ACF integration is enabled, registered ACF fields are exported as `acf_` columns generated from the ACF field group definitions assigned to the selected post type. These columns therefore appear even when the sampled posts do not contain saved values for them. For supported field types, the Pro version converts values into editable representations and validates structured input on import instead of passing internal meta rows through unchanged.

In the current Pro implementation, type-aware handling includes simple scalar, true/false, single-value select/radio, and checkbox fields, taxonomy fields in term-name mode, user fields, image/file/gallery fields, and supported composite structures. Format-dependent types such as Post Object, Relationship, Page Link, Link, Google Map, oEmbed, date/time pickers, Button Group, and Icon Picker are not guaranteed to round-trip losslessly. Multi-value select fields, term-ID taxonomy output, and array-based sub-field values other than gallery and nested composite structures also have limitations. Exclude those columns or verify them with a Dry Run before importing edited data.

**Custom field column discovery**

Standard custom field (`cf_`) columns are detected from meta keys present on sampled posts. In the free version, the most recent post is sampled by default, so custom fields that exist only on other posts may be omitted. To avoid this, consider these two approaches:

**Pattern A**
Create a temporary dummy post immediately before export and fill it with dummy values for all necessary custom field items. This ensures those items are expanded as CSV columns.

**Pattern B**
Use the `fe_csv_import_export_export_sample_query_args` filter hook to customize the query that selects sample posts for meta key detection. For example, target a post known to contain all required custom field items.

= Documentation and support resources: =

* [Documentation](https://firstelementjp.github.io/fe-csv-import-export/)
* [GitHub Repository](https://github.com/firstelementjp/fe-csv-import-export)
* [Issue Tracker](https://github.com/firstelementjp/fe-csv-import-export/issues)

= Pro Version: =

The free version is fully functional on its own. When combined with FE CSV Import & Export Pro and an active license, you can access these advanced features:

* **ACF integration** - Works with both the free and Pro versions of Advanced Custom Fields. The field types available depend on the ACF plugin installed on your site
* **Schema-driven ACF columns** - Registered fields are exported as `acf_` columns based on the field group definitions assigned to the post type, even when no exported post contains a value yet
* **Type-aware ACF handling** - Simple scalar, true/false, and single-value select/radio fields use plain values; checkbox fields use pipe-separated values, taxonomy fields use readable term names in term-name mode, user fields use display names, and image/file/gallery fields use attachment IDs
* **Structured nested ACF editing** - Repeater, group, and clone fields use compact JSON keyed by sub-field names, with sanitization for scalar, media, and nested composite sub-field values. Flexible content fields use layout-validated JSON. Invalid JSON, unknown layouts, and legacy formats are left untouched rather than erasing existing data
* **ACF import safety and review** - Internal ACF meta rows are kept out of `cf_` columns by default so stale raw meta cannot overwrite edited composite values. Scalar, media, and composite ACF field changes also appear in the Dry Run diff. Advanced users can customize type exclusions and internal-meta filtering through hooks
* **Direct SQL Export Mode** - Query the database directly for maximum export performance and advanced high-volume workflows
* **Scheduled one-time imports and exports** - Schedule a WP-compatible operation for later, run it through WP-Cron or a secret per-job trigger URL, and optionally receive email notification on completion or failure. Jobs can be run or cancelled, trigger URLs can be rotated, export results can be downloaded, and finished jobs can be deleted; operators manage their own jobs and administrators manage all jobs
* **Full Dry Run diff CSV download** - Download the complete per-row field diff produced by a Dry Run, including rows beyond the on-screen preview limit
* **UpdraftPlus Database Backup** - When UpdraftPlus is installed, optionally run a database backup before an import so you can restore quickly if a problem is discovered
* **Enhanced access control** - Restrict import/export tools to administrators or allow editors, with execution permissions enforced for both import and export operations
* **Execution password protection** - Require a shared execution password independently for import and export, either on every execution or after a configurable time window
* **Login password re-authentication** - Require operators to re-enter their own account password before running an import or export
* **Authenticator app (TOTP) authentication** - Use a time-based one-time code from an authenticator app as an alternative step-up authentication method. Secrets are stored encrypted, replayed codes are rejected, repeated failures are rate limited, and administrators can reset a user's registration when a device is lost
* **Dedicated Support** - Priority customer support from the development team
* **Automatic Updates** - License-based seamless updates from our update server

[Pro Version](https://www.firstelement.co.jp/en/products/fe-csv-import-export-plugin/)

== External Services ==

FE CSV Import & Export Pro uses an external license API service for license validation and activation. This service is used solely for:

* License key validation
* License activation and deactivation
* License status checks

[Privacy Policy](https://www.firstelement.co.jp/en/legal/privacy-policy/privacy-statement-eu/)
[Terms of Service](https://www.firstelement.co.jp/en/legal/terms-of-use/fe-csv-import-export-pro/)

The license API service is operated by FirstElement K.K. and is used exclusively for license management purposes. No content data is transmitted to this service.

== Installation ==

= From WordPress Admin =

1. Search for the plugin from the WordPress admin plugin add screen, or upload the plugin ZIP file.
2. Activate the plugin.
3. Open **Tools > FE CSV Import & Export** from the WordPress admin area.
4. Run a small import or export test first.

= Manual Installation =

1. Upload the `fe-csv-import-export` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the WordPress Plugins screen.
3. Open **Tools > FE CSV Import & Export** from the admin area.

== Frequently Asked Questions ==

= What content can I import or export? =

This plugin supports posts, pages, custom post types, taxonomies, and custom fields. The free version handles custom fields as raw WordPress postmeta with the `cf_` prefix. With the Pro version, ACF fields can also be handled as type-aware `acf_` columns.

= What CSV format does an import require? =

The first row must contain headers. The `ID` column is required: leave it empty to create a new post, or use an existing post ID when updating. Taxonomy columns use the `tax_` prefix, custom field columns use `cf_`, and Pro ACF columns use `acf_`. Regular multi-value custom fields use the pipe (`|`) separator; serialized array values must remain valid serialized data.

= Can I test an import before applying it? =

Yes. Run a Dry Run to validate the CSV without writing posts. The diff preview shows before/after values for post fields, taxonomy terms, and custom fields so you can review the changes first.

= Does the free version support ACF? =

The free version does not inspect ACF field definitions. Simple ACF values may round-trip as raw postmeta in `cf_` columns, but array-based values are serialized and complex nested fields are not a safe editable round-trip format. For type-aware handling of supported ACF field types, use FE CSV Import & Export Pro.

= Can I use this plugin for large CSV files? =

Yes. This plugin uses batch processing to improve reliability and reduce memory usage during large imports and exports. Batch size is adjusted automatically based on server execution and memory limits.

= Does it support updating existing posts? =

Yes. CSV workflows can be used for both creating new content and updating existing content. Exports always retain the ID column so exported posts can be matched again on import.

= Is this plugin developer-friendly? =

Yes. This plugin provides WordPress hooks for customizing headers, row data, sample post selection, batch sizes, validation, and other import/export behavior.

= Is the Pro version required? =

No. The free version works on its own. The Pro version adds type-aware ACF integration, Direct SQL export, scheduled jobs, full diff downloads, UpdraftPlus backup integration, enhanced execution security, dedicated support, and automatic updates.

== Screenshots ==

1. Export interface with post type, taxonomy, custom field, and export limit settings
2. Import interface with CSV upload, update mode, taxonomy format, and Dry Run options
3. Advanced settings for logging and uninstall data removal
4. License management and Pro feature overview

== Changelog ==

= 1.2.0 =

* **Fixed UTF-8 BOM handling for quoted CSV headers** - BOM-prefixed files with quoted headers now recognize the required ID column correctly across comma, semicolon, and tab delimiters.
* **Export/import forms remember last used settings** - Settings are restored in the browser, and Advanced Settings includes a reset button. Dry Run is intentionally not remembered.
* **Update Existing is enabled by default** - The choice is remembered with the import form settings; uncheck it when importing only new posts.
* **Added an Info tab and UI refinements** - Administrators can view related product information, and active tabs are easier to identify.

= 1.1.3 =

* **The ID column can no longer be dropped from exports** - Even when the `fe_csv_import_export_export_headers` filter removes it, the ID column is automatically re-added so exported CSVs can always update existing posts on re-import.
* **Clearer filter customization notice** - The export settings warning now lists the columns that will actually be exported and appears in a highlighted box directly above the Export button.
* **UI refinements** - Relaxed layout width constraints so the two-column layout is preserved on medium-width screens.

= 1.1.2 =

* **Fixed author and custom field data loss on round-trip imports** - Re-importing an exported CSV no longer strips post authors or deletes custom field rows whose value is zero.
* **Dry Run improvements** - Datetime columns no longer produce false diffs after spreadsheet round-trips, and test runs no longer create missing terms; terms that would be created are marked in the log.
* **Dry Runs no longer require step-up authentication** - When Pro execution password or re-authentication is enabled, test imports skip the prompt because they never modify data.
* **Excluded volatile edit lock meta** - `_edit_lock` is no longer exported or imported; the exclusion list is filterable.
* **UI refinements** - Balanced two-column layout, export column customization notices, and minor header/tab polish.
* Updated development dependencies for security.

= 1.1.1 =

* **Fixed "No file selected" error after drag-and-drop file selection** - Dropped CSV files are now registered on the file input, and the selection is kept after an import completes so a real import can follow a Dry Run.
* **Fixed a fatal error when the CSV ID column is empty** - Create-mode imports and Dry Runs no longer crash on blank ID cells.

= 1.1.0 =

* **Added Dry Run diff preview** - A test import now shows a per-field before/after diff for each row, so you can verify exactly what will change before applying it.
* **Added extension hooks for scheduled execution** - New filters (response handler, import file path, CSV store TTL) and a batch-completed action let the Pro version run one-time scheduled imports and exports.
* **Automatic temporary file cleanup** - Import temporary files are removed on a TTL basis, and remaining files are swept on plugin uninstall.
* Updated development tooling.

= 1.0.3 =

* **Security fix: blocked direct web access to uploaded import CSVs** - Uploads are now stored in a protected temporary directory with randomized file names, and a one-time cleanup removes orphaned files left by earlier versions.
* **Security fix: prevented PHP object injection via imported custom field values** - cf_ column values are now validated before being written to postmeta.
* **Security fix: neutralized spreadsheet formula injection in CSV exports** - Values starting with =, +, -, @, tab, or carriage return are prefixed with a single quote on export and restored on import.
* **Fixed missing pre-import authentication filter on the import AJAX endpoint** - The fe_csv_import_export_pre_ajax_import filter now applies to the full import flow.

= 1.0.2 =

* **Fixed missing JavaScript module files in the release ZIP** - The release archive now includes all minified module files, resolving missing admin scripts (404 errors) in the packaged plugin.
* **Improved admin header styling** - Refined header spacing and layout for a cleaner admin appearance.
* **Improved Japanese translations** - Updated wording for consistency across admin screens.
* Updated development dependencies and CI workflow security settings.

= 1.0.1 =

* Fixed README banner image accessibility.
* Fixed memory exhaustion on PHP 7.4 and low-memory environments during export with custom fields.

= 1.0.0 =

* **Taxonomy optimization for unchanged terms** - Import now skips wp_set_post_terms() calls when taxonomy terms are unchanged, significantly reducing processing time for update-heavy imports.
* **Increased default batch size** - Default import batch size increased from 100 to 500 rows, reducing AJAX overhead for large imports.
* **Configurable batch size limit** - New fe_csv_import_export_import_max_batch_size filter allows per-site customization of the maximum batch size.
* **Detailed import profiling** - Added granular profiling for import phases with WP_DEBUG batch profile logging.
* **Fixed JavaScript ES module import syntax** - Removed static ES module imports from main JS file to resolve browser syntax errors.

= 0.9.9.4 =

* Bundled JavaScript files to reduce HTTP requests and improve page load performance.
* Updated export batch planner to use memory_limit for dynamic batch size calculation.

= 0.9.9.3 =

* Removed load_plugin_textdomain() as WordPress 4.6+ handles text domain loading automatically.
* Renamed image files to remove special characters for WordPress.org compliance.
* Updated image references in PHP and CSS files.
* Added README.md to .gitattributes export-ignore for release ZIP.
* Refactored uninstall.php to use WordPress API instead of direct database calls.
* Removed hidden files (.DS_Store, .eslintignore, .prettierignore) from distribution.

= 0.9.9.2 =

* Maintenance release for the latest public package.

= 0.9.9 =

* Reduced memory usage for large CSV imports by streaming batch reads and reusing file offsets.
* Reduced duplicate CSV parsing within the same import batch.
* Improved import profiling and diagnostics for debugging large imports.
* Updated CSV quote parsing behavior for better RFC 4180 compatibility.
* Improved import log stability and cleanup behavior in the admin UI.

= 0.9.8 =

* Improved architecture for import handling.
* Enhanced taxonomy handling and utilities.
* Updated documentation and development workflow.
* Improved WordPress 6.6+ and PHP 8.1+ compatibility.

== Upgrade Notice ==

= 0.9.9.2 =

Recommended maintenance update for current users.
