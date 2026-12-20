=== FE CSV Import & Export ===
Contributors: firstelement, dxd5001
Tags: csv, import, export, custom post types, custom fields
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Import and export WordPress posts, custom post types, taxonomies, and custom fields as CSV with batch processing.

== Description ==

FE CSV Import & Export helps you import and export WordPress content as CSV from the admin area.
It is designed for site owners who want a stress-free CSV workflow for daily operations and for developers who need extensibility through WordPress hooks.

= Main features: =

* Import and export WordPress content as CSV
* Fast export of approximately 10,000 posts in about 15 seconds (depending on site configuration and server environment)
* Support for posts, pages, and custom post types
* Option to include or exclude custom taxonomies
* Support for term ID or term name input/output
* Proper handling of hierarchical terms
* Import of unregistered terms (currently uses term name as slug)
* Option to include or exclude custom fields
* Option to include or exclude private meta
* New custom field items can be registered with the "cf_" prefix
* Option to target published status or all post statuses
* Option to export only frequently edited "basic fields" or "all fields"
* Option to update (overwrite) existing posts with the same ID or create new ones
* Dry run functionality with a per-field before/after diff preview for every row
* Batch processing for large CSV files
* Real-time progress display in the admin interface
* Option to enable/disable logging (speed priority)
* Extensibility through filter/action hooks for custom workflows

= FE CSV Import & Export is suitable for tasks such as: =

* Bulk updating existing posts from spreadsheet data
* Exporting content for reporting or external processing
* Importing structured content into custom post types
* Migrating content between sites

For large imports, this plugin processes data in batches to reduce memory usage and improve reliability. It automatically adjusts batch size based on server settings (max_execution_time, memory_limit) to efficiently process large datasets without timeout.

Using filter hooks, you can output only necessary columns for external editing (e.g., title and content only) or add custom processing when exporting ACF (Advanced Custom Fields) related custom fields.

= Note: =

Custom field columns are detected differently depending on the field type:

**ACF fields (Pro version)**
When ACF integration is enabled, `acf_` columns are generated from the ACF field group definitions assigned to the selected post type. Registered ACF fields are therefore exported as columns even when the sampled posts do not contain saved values for them.

**Other custom fields**
Standard custom fields (`cf_` columns) are detected from meta keys present on sampled posts. With the free version, the most recent post is sampled by default, so custom fields that exist only on other posts may be omitted. To avoid this, consider these two approaches:

**Pattern A**
Create a temporary dummy post immediately before export and fill it with dummy values for all necessary custom field items. This ensures those items are expanded as CSV columns.

**Pattern B**
Use the `fe_csv_import_export_export_sample_query_args` filter hook to customize the query that selects sample posts for meta key detection. For example, target a post known to contain all required custom field items.

= Documentation and support resources: =

* [Documentation](https://firstelementjp.github.io/fe-csv-import-export/)
* [GitHub Repository](https://github.com/firstelementjp/fe-csv-import-export)
* [Issue Tracker](https://github.com/firstelementjp/fe-csv-import-export/issues)

= Pro Version: =

This plugin works completely on its own with the free version and provides sufficient functionality, but when used with the Pro version, you can access these convenient features:

* **ACF Integration** - Import and export ACF data while preserving field formatting. Export taxonomy values as readable names and handle multi-value fields with pipe-separated values. Support major ACF field types including Taxonomy, User, File, Relationship, Repeater, and Flexible Content fields
* **Direct SQL Export Mode** - Customize export queries directly for advanced workflows and integrations
* **UpdraftPlus Database Backup** - When used with the backup plugin 'UpdraftPlus', automatic SQL backup is executed during import and import begins after completion. If problems are discovered after import, you can immediately restore from backup
* **Enhanced Security** - Import/export execution permissions can be assigned to editors in addition to administrators. You can set a shared password for import/export execution. You can require users to enter their login password for import/export execution
* **Dedicated Support** - Priority customer support from the development team
* **Automatic Updates** - Seamless updates from our update server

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
3. Open the FE CSV Import & Export screen from the WordPress admin area.
4. Run a small import or export test first.

= Manual Installation =

1. Upload the `fe-csv-import-export` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the WordPress Plugins screen.
3. Open the FE CSV Import & Export screen from the admin area.

== Frequently Asked Questions ==

= What content can I import or export? =

This plugin supports standard WordPress posts and can also work with custom post types, taxonomies, and custom fields.

= Can I use this plugin for large CSV files? =

Yes. This plugin uses batch processing to improve reliability and reduce memory usage during large imports and exports.

= Does it support updating existing posts? =

Yes. CSV workflows can be used for both creating new content and updating existing content depending on your data and mapping.

= Is this plugin developer-friendly? =

Yes. This plugin provides WordPress hooks so developers can customize import/export behavior.

= Is the Pro version required? =

No. The free version works on its own. A Pro version is available separately for advanced use cases.

== Screenshots ==

1. Export interface with post type and field selection
2. Import interface with CSV upload and configuration options
3. Additional settings for import/export configuration
4. License management and Pro version features

== Changelog ==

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
