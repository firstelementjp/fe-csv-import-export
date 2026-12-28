# 📋 Changelog

## [1.2.0] - 2026-12-28

### ✨ New Features

- **Info tab for related products** - Administrators now have an Info tab introducing related First Element products and the Pro version. Pricing is shown in yen for Japanese locales and in USD for other locales.
- **Remembered export/import form settings** - The export and import forms now restore the last used settings in the browser, reducing repetitive setup for recurring CSV work. The safety-sensitive Dry Run option is intentionally not remembered.
- **Reset saved form settings** - Advanced Settings now includes a button that clears the remembered export/import form settings and restores the defaults.

### 🐛 Bug Fixes

- **UTF-8 BOM no longer breaks quoted CSV headers** - Files that start with a UTF-8 BOM before a quoted header row could fail with `Invalid CSV format: ID column is required` because the BOM was parsed as part of the first header field. The BOM is now stripped before header parsing for comma, semicolon, and tab-delimited CSVs. Thanks @trailwww-cell.

### 🎨 UI Improvements

- **Update Existing is enabled by default** - The import option now starts enabled because most CSV round-trips update exported posts, and the last used choice is remembered with the other form settings. Uncheck it when you intentionally want to create only new posts.
- **Clearer active tab state** - Active settings tabs now have a colored top edge so the current tab is easier to identify.

### 📚 Documentation and Maintenance

- Expanded the ACF round-trip and Pro feature descriptions in the plugin readme and documentation.
- Updated Japanese translations.
- Updated contributor setup documentation and removed the obsolete standalone PHPUnit script.

---

## [1.1.3] - 2026-12-19

### 🐛 Bug Fixes

- **The ID column can no longer be dropped from exports** - A whitelist-style `fe_csv_import_export_export_headers` filter could remove the `ID` column entirely, producing CSVs that cannot update existing posts on re-import. The column is now mandatory and is automatically re-added at the beginning of the header list even when the filter removes it.

### 🎨 UI Improvements

- **Clearer filter customization notice** - The export settings warning now lists the columns that will actually be exported (after filter customization) instead of the removed ones, so you can see the effective CSV layout at a glance. The notice is displayed in a highlighted warning box directly above the Export button rather than before the execution timing settings.
- **Relaxed layout width constraints** - Removed the fixed minimum width on select elements and narrowed the single-column breakpoint so the two-column layout is preserved on medium-width screens.

### 🔧 Maintenance

- Improved the release announcement draft generation workflow.

---

## [1.1.2] - 2026-12-18

### 🐛 Bug Fixes

- **Fixed author loss when re-importing exported CSVs** - Exports write author display names, but the import update path coerced the raw string into the numeric author field, resetting every updated post to author ID 0. Display names are now resolved back to user IDs on import, and empty cells preserve the existing author.
- **Fixed zero-valued custom field rows being dropped on export** - Multi-row meta values such as `["1", "0"]` exported only the non-zero rows because a falsy-value filter discarded the legitimate string `"0"`, so re-importing silently deleted those rows.
- **Fixed false Dry Run diffs on datetime columns** - Spreadsheets strip zero padding when round-tripping CSVs (e.g. `09:13:27` becoming `9:13:27`), which made nearly every row look changed. Datetime columns are now canonicalized before comparison, matching what MySQL would actually store.
- **Excluded volatile edit lock meta from export and import** - `_edit_lock` is runtime state rewritten every time the editor opens, so round-tripping it only produced meaningless diff noise. The exclusion list can be customized with the new `fe_csv_import_export_volatile_meta_keys` filter, and import drops matching `cf_` columns so older CSVs remain safe to reuse.
- **Dry Runs no longer create missing terms** - Term resolution created missing taxonomy terms (including whole hierarchical parent chains) even during test imports, leaving unassigned terms behind. Resolution is now write-free during Dry Runs; the log marks such entries as "New term: ... (would be created)" and the diff still shows exactly what a real import would assign.
- **Dry Runs no longer require step-up authentication** - When the Pro execution password or re-authentication (password/authenticator) is enabled, test imports no longer prompt for credentials because they never modify data. The prompt still appears for the actual import.

### 🎨 UI Improvements

- **Balanced the two-column settings layout** - The settings and log columns now keep equal widths regardless of content.
- **Filter customization notices** - The export settings screen now shows a warning when code hooked into `fe_csv_import_export_export_headers` alters the exported columns, listing added/removed columns so accidental changes (such as dropping the required `ID` column) are visible.
- Minor polish: vertically centered header title, reordered settings tabs so extension tabs appear before Advanced Settings, and warning-style highlighting for customization notices.

### 🔧 Maintenance

- Added the `fe_csv_import_export_dry_run_diff_rows` filter so extensions (notably the Pro ACF integration) can contribute their own field comparisons to the Dry Run diff.
- Updated development dependencies for security (`serialize-javascript` and related Dependabot alerts) and dropped the unused `@wordpress/scripts` dependency.

---

## [1.1.1] - 2026-11-27

### 🐛 Bug Fixes

- **Fixed "No file selected" error after drag-and-drop file selection** - Dropping a CSV onto the upload area now registers the file on the file input instead of only updating the display, so imports started after a drag-and-drop no longer fail. The selected file is also kept after an import completes, so a real import can follow a Dry Run without re-selecting the file.
- **Fixed a fatal error when the CSV ID column is empty** - Create-mode imports and Dry Runs no longer crash with a TypeError when the `ID` column is blank.

---

## [1.1.0] - 2026-11-23

### ✨ New Features

- **Dry Run diff preview** - A test import now computes and displays a per-field before/after diff for every row (post fields, taxonomy terms, and `cf_` custom fields), so you can verify exactly what will change before applying the import.
- **Extension hooks for scheduled execution** - New filters `fe_csv_import_export_response_handler`, `fe_csv_import_export_import_file_path`, and `fe_csv_import_export_import_csv_store_ttl`, plus the `fe_csv_import_export_import_batch_completed` action, let the Pro version (1.1.0+) run one-time scheduled imports and exports.
- **Automatic temporary file cleanup** - Uploaded import CSVs and stored Dry Run diff data are removed on a TTL basis (configurable via `fe_csv_import_export_import_csv_store_ttl`), and leftover files are swept on plugin uninstall.

### 🔧 Maintenance

- Post GUIDs are now updated via a direct query instead of `wp_update_post()` during import, avoiding unnecessary hook execution.
- Bumped `actions/setup-node` in CI workflows.

---

## [1.0.3] - 2026-11-09

### 🔒 Security Fixes

- **Blocked direct web access to uploaded import CSVs** - Uploaded CSV files are now moved directly into a protected temporary directory instead of the public `uploads/YYYY/MM/` path, with `.htaccess`/`index.php` protection files written on every use and randomized temp file names. A one-time cleanup also removes orphaned CSV files left behind by earlier versions.
- **Prevented PHP object injection via imported custom field values** - `cf_` column values written directly to postmeta are now validated so crafted serialized payloads cannot instantiate PHP objects.
- **Neutralized spreadsheet formula injection in CSV exports** - Cells starting with `=`, `+`, `-`, `@`, tab, or carriage return (including `cf_` headers derived from meta keys) are prefixed with a single quote on export and restored on import, preventing formula execution when the CSV is opened in spreadsheet applications.
- **Applied the pre-import authentication filter on the import AJAX endpoint** - `fe_csv_import_export_pre_ajax_import` now runs before any file processing so Pro access checks cover the full import flow.
- **Applied kses to imported posts and meta for users without `unfiltered_html`** - Imported content is now sanitized when the importing role cannot post unfiltered HTML.

### � Bug Fixes

- **Fixed import errors displaying as "undefined" in the log** - Server-side rejections sent via `wp_send_json_error()` (e.g., Pro pre-check failures such as required re-authentication) now display the actual error message instead of `undefined`.

### �🔧 Maintenance

- Added a release announcement workflow for the development release process.

---

## [1.0.2] - 2026-10-19

### 🛠️ Bug Fixes

- **Fixed missing JavaScript module files in the release ZIP** - The release archive now includes all minified module files under `assets/js/` and `assets/js/export/`, resolving missing admin scripts (404 errors) in the packaged plugin.

### 🎨 UI Improvements

- **Improved admin header styling** - Refined plugin header spacing, full-width layout, and subtle shadows for a cleaner admin appearance.

### 🌐 Localization

- **Improved Japanese translations** - Updated wording for consistency across admin screens and refreshed the `l10n.php` translation format.

### 🔧 Maintenance

- Updated development dependencies and GitHub Actions, including ESLint 10, @wordpress/scripts 34, actions/checkout v7, and related security updates.
- Added explicit `permissions` to the security scan workflow.

---

## [1.0.1] - 2026-07-09

### 🛠️ Bug Fixes

- **Fixed README banner image accessibility** - Changed banner image URL from GitHub blob to GitHub Pages to ensure visibility for non-logged-in users.
- **Fixed memory exhaustion on PHP 7.4** - Export batch size calculation now caps batch size more conservatively for PHP 7.x and low-memory environments (≤256MB), preventing memory exhaustion during first export with custom fields.

---

## [1.0.0] - 2026-06-02

### 🚀 Performance Improvements

- **Taxonomy optimization for unchanged terms** - Import now skips `wp_set_post_terms()` calls when taxonomy terms are unchanged, significantly reducing processing time for update-heavy imports.
- **Increased default batch size** - Default import batch size increased from 100 to 500 rows, reducing AJAX overhead for large imports.
- **Configurable batch size limit** - New `fe_csv_import_export_import_max_batch_size` filter allows per-site customization of the maximum batch size.
- **Detailed import profiling** - Added granular profiling for import phases (preload, row context, row processor, meta/taxonomy preparation and application) with WP_DEBUG batch profile logging.

### 🛠️ Bug Fixes

- **Fixed JavaScript ES module import syntax** - Removed static ES module imports from main JS file to resolve browser syntax errors.

---

## [0.9.9.4] - 2026-05-27

### 🚀 Performance Improvements

- **Bundled JavaScript files** - Bundled JavaScript files to reduce HTTP requests and improve page load performance.
- **Updated export batch planner** - Updated export batch planner to use memory_limit for dynamic batch size calculation.

## [0.9.9.3] - 2026-05-22

### 🛠️ Maintenance

- Removed load_plugin_textdomain() as WordPress 4.6+ handles text domain loading automatically.
- Renamed image files to remove special characters for WordPress.org compliance.
- Updated image references in PHP and CSS files.
- Added README.md to .gitattributes export-ignore for release ZIP.
- Refactored uninstall.php to use WordPress API instead of direct database calls.
- Removed hidden files (.DS_Store, .eslintignore, .prettierignore) from distribution.

## [0.9.9.2] - 2026-04-14

### 🛠️ Maintenance

- Maintenance release for the latest public package.

## [0.9.9] - 2026-03-28

### 🚀 Import Reliability and Performance

- **Lower memory usage for large imports** - Import batches now read CSV data incrementally and reuse cached file offsets instead of keeping full CSV content in memory.
- **Reduced duplicate CSV parsing** - Batch processing reuses parsed row data within the same batch to cut repeated parsing overhead.
- **Improved batch diagnostics** - Import profiling logs now make it easier to identify time and memory hotspots while debugging large imports.

### 🛠️ CSV Parsing and Import UI Fixes

- **RFC 4180-aligned CSV parsing** - Core `str_getcsv()` usage now disables backslash escaping so quoted fields are interpreted more predictably.
- **Import log stability improvements** - Import log tabs initialize more reliably, recent logs remain available at completion, and error logs stay aligned with error counts.
- **Safer log cleanup behavior** - UI log clearing now targets the current import panels more precisely.

### 📦 Release Workflow Updates

- **Branch-aware release script** - `test-release.sh` can build a release ZIP from the current branch or an explicitly provided branch.
- **Automatic artifact cleanup** - Temporary `test-release` output and generated minified assets are removed after local release builds.
- **Cleaner repository state** - Generated release artifacts and minified distribution files are no longer expected to remain tracked in Git.

---

## [0.9.8] - 2026-03-19

### 🏗️ Architecture Improvements

- **Interface-based import system** - New base classes and WP-compatible implementations
- **Enhanced taxonomy handling** - Dedicated taxonomy writer interface and utilities
- **Object-type PHPDoc** - IDE compatibility improvements with generic object types
- **Modular JavaScript architecture** - Organized export modules with 6 separate files

### 🛠️ Development Experience

- **Environment setup guide** - Comprehensive direnv + wp-config.php integration documentation
- **PHPUnit configuration fix** - Local development testing now works out of the box
- **Enhanced developer documentation** - Updated skills/ directory with latest patterns
- **Build process improvements** - Streamlined npm scripts and development workflow

### 📚 Documentation Updates

- **Complete hooks reference** - Updated for current implementation with new import hooks
- **Environment setup conventions** - New guide for AI feature development and API key management
- **Troubleshooting guides** - Updated for current architecture and common issues
- **Coding standards refresh** - Object-type PHPDoc guidelines and modern practices

### 🔧 Technical Improvements

- **WordPress 6.6+ compatibility** - Updated minimum requirements and tested compatibility
- **PHP 8.1+ optimization** - Modern PHP features and performance improvements
- **Enhanced error handling** - Better cleanup on error paths and exception management
- **Improved logging system** - Transient-based log storage with configurable limits

### 🎯 Breaking Changes

- **ACF references removed** - Documentation updated to use "enhanced features" terminology
- **PHPUnit bootstrap path** - Fixed for local development (may require configuration update)
- **Hook signature updates** - Some import hooks have updated parameters for better extensibility

---

## [0.9.7] - 2026-02-15

### 🎉 Major Features

- **Progress bar UI overhaul** - Complete redesign with beautiful shimmer animations
- **Real-time export details** - 1-by-1 processing status with post titles
- **Enhanced license detection** - Accurate status detection for 3 different scenarios
- **Complete Japanese localization** - Full translation support with proper HTML rendering

### 🎨 UI/UX Improvements

- **Shimmer animations** - 6 different animation patterns (standard, reverse, alternate, pulse, fast, slow)
- **Progress tracking** - Accurate 1% increment updates during processing
- **Visual feedback** - Processing state with animated gradients, completed state with green color
- **Consistent experience** - Unified UI between import and export operations

### 🌐 Internationalization

- **Complete Japanese translation** - All interface elements translated to natural Japanese
- **HTML tag rendering** - Proper `<code>` tag display for technical documentation
- **Natural terminology** - 'All statuses' instead of 'All posts' for better clarity
- **Context-aware messaging** - Different messages for different license states

### 🔧 Technical Improvements

- **Export batch size fix** - Correctly respects export limits instead of total post count
- **License status detection** - Distinguishes between not installed, inactive, and server unconfigured
- **Error handling** - Enhanced error messages and state management
- **Code cleanup** - Removed all debug code for clean production build

### 📊 User Experience

- **Detailed processing display** - Shows individual post titles during export/import
- **Natural Japanese messaging** - User-friendly messages in proper Japanese
- **Visual progress indicators** - Beautiful animations and color transitions
- **Intuitive operation flow** - Clear next-step instructions for each scenario

### 🛠️ Development

- **Asset management** - Updated .gitattributes with correct file names
- **Build system** - Proper minified asset inclusion for distribution
- **Version requirements** - Updated to WordPress 6.0+ and PHP 8.0+
- **Documentation** - Updated README and changelog with latest features

### 🐛 Bug Fixes

- **Progress bar completion** - Fixed import progress bar not turning green on completion
- **Button state management** - Fixed export button text inconsistency after completion
- **Message display** - Fixed undefined messages in license handling
- **Translation rendering** - Fixed HTML tag display in translated strings

---

## [0.9.6] - 2026-02-13

### Improvements

- **Import refactoring** - Split responsibilities into utility classes for better maintainability

### Technical Debt

- **Release cleanup** - Removed unconditional server/client debug logs for normal usage

---

## [0.9.5] - 2026-02-08

### Improvements

- **Code cleanup and optimization** - Removed duplicate code and unnecessary comments across all PHP files
- **Debug logging system** - Added comprehensive debug logging with `[FE CSV Import & Export]` prefix for better troubleshooting
- **JavaScript debugging** - Implemented conditional debug logging in admin scripts based on WP_DEBUG
- **Documentation improvements** - Updated SKILL.md with troubleshooting knowledge base
- **Build system enhancements** - Improved GitHub Actions workflows for better automation

### Bug Fixes

- **CSS optimization issues** - Fixed design breaks caused by aggressive CSS cleanup
- **File naming consistency** - Updated references to use correct JavaScript file names
- **Translation file cleanup** - Removed outdated translation JSON files

### Technical Debt

- **Removed duplicate functions** - Cleaned up redundant PHP functions and CSS rules
- **Code standardization** - Applied consistent coding standards across all files
- **Documentation updates** - Ensured all documentation reflects current implementation

---

## [0.9.4] - 2026-02-07

### New Features

- **Environment setup improvements** - Enhanced direnv configuration for better development experience
- **Debug logging enhancements** - Improved debug output with consistent formatting
- **Build process optimization** - Streamlined npm build scripts

### Improvements

- **Development environment** - Better WP-CLI compatibility and database connection handling
- **Error handling** - Enhanced error messages and debugging information
- **Code quality** - Improved code organization and maintainability

### Bug Fixes

- **WP-CLI connection issues** - Fixed database variable quoting problems
- **Environment variable handling** - Resolved path issues with spaces in directory names

---

## [0.9.3] - 2026-02-06

### New Features

- **AJAX import/export system** - Complete rewrite with modern AJAX handling
- **Real-time progress tracking** - Dynamic progress bars for large file processing
- **Enhanced error handling** - Better error reporting and user feedback
- **WordPress coding standards** - Full compliance with WPCS

### Improvements

- **Performance optimization** - Chunked processing for large CSV files
- **User interface** - Modern responsive design with better UX
- **Memory management** - Optimized memory usage for large datasets
- **Internationalization** - Complete Japanese translation support

### Bug Fixes

- **ACF field export** - Fixed empty ACF columns in exported CSV
- **JavaScript progress elements** - Resolved DOM selector issues after UI refactor
- **Date formatting** - Fixed filename date format bug
- **AJAX response format** - Added proper success flag for WordPress compatibility

---

## [0.9.2] - 2024-01-31

### New Features

- **Multi-value custom fields support** - Import/export multiple values using pipe separator (e.g., "value1|value2|value3")
- **WordPress coding standards compliance** - Applied WPCS to exporter class

### Improvements

- Backward compatible with single-value custom fields
- Automatic empty value filtering in multi-value processing
- Updated documentation with usage examples
- Enhanced code quality and maintainability

## [0.9.1] - 2024-01-31

### New Features

- Docsify-based documentation system
- Automatic API documentation generation
- GitHub Pages deployment support

### Improvements

- CSV processing performance improvements
- Memory usage optimization
- Enhanced error handling

### Bug Fixes

- Memory leak fix for large file processing
- Japanese character encoding issue fix

## [0.9.0] - 2024-01-15

### New Features

- Batch processing functionality
- Custom field support
- Export functionality

---

For complete changelog, see [GitHub repository](https://github.com/firstelementjp/fe-csv-import-export/commits/main).
