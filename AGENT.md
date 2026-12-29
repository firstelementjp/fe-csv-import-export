# AGENT.md - AI Assistant Guide for FE CSV Import & Export

> Read this file first when working on this project.
> For past bug fixes and troubleshooting knowledge, see `SKILL.md`.

## Project Overview

**FE CSV Import & Export** is a WordPress plugin for CSV import/export.
Supports custom post types, custom taxonomies, and custom fields.

- **Version**: 1.2.0
- **License**: GPL-2.0+
- **PHP**: >= 7.4
- **Repository**: https://github.com/firstelementjp/fe-csv-import-export

## Architecture

```
fe-csv-import-export.php                               # Entry point, constants, bootstrap
includes/
  class-fe-csv-import-export-ajax-util.php            # Shared AJAX utilities and response helpers
  class-fe-csv-import-export-file-util.php            # File helper utilities
  class-fe-csv-import-export-helper.php               # Shared CSV and formatting helpers
  admin/
    class-fe-csv-import-export-admin.php              # Admin bootstrap
    class-fe-csv-import-export-admin-page.php         # Admin UI rendering
    class-fe-csv-import-export-admin-assets.php       # Script/style registration
    class-fe-csv-import-export-admin-settings.php     # Plugin settings
    class-fe-csv-import-export-license-handler.php    # License management
    class-fe-csv-import-export-updater.php            # Plugin update checker
  export/
    class-fe-csv-import-export-ajax-export-unified.php        # Export AJAX entry point
    class-fe-csv-import-export-ajax-export-handler-wp-compatible.php # WP-compatible export handler
    class-fe-csv-import-export-export-base.php                # Export base class
    class-fe-csv-import-export-export-wp-compatible.php       # WP-compatible export implementation
    class-fe-csv-import-export-export-log-store.php           # Export log persistence
  import/
    class-fe-csv-import-export-ajax-import-unified.php        # Import AJAX entry point (routes to import method)
    class-fe-csv-import-export-ajax-import-handler-wp-compatible.php # WP-compatible import handler
    class-fe-csv-import-export-ajax-import-batch-planner.php  # Shared batch-size planning
    class-fe-csv-import-export-import-base.php                # Import base class
    class-fe-csv-import-export-import-batch-processor-base.php # Batch processor template method
    class-fe-csv-import-export-import-batch-processor.php     # Import batch processing engine
    class-fe-csv-import-export-import-cancel-manager.php      # Import cancellation flags
    class-fe-csv-import-export-import-csv.php                 # CSV parsing utilities
    class-fe-csv-import-export-import-csv-parser.php          # Streamed CSV parsing and batch reads
    class-fe-csv-import-export-import-csv-store.php           # Transient-based parsed CSV storage
    class-fe-csv-import-export-import-dry-run-diff.php        # Dry Run diff computation and persistence
    class-fe-csv-import-export-import-file-processor.php      # Uploaded file processing
    class-fe-csv-import-export-import-meta-tax.php            # Batched meta/taxonomy preparation and application
    class-fe-csv-import-export-import-persister.php           # wp_posts row persistence
    class-fe-csv-import-export-import-request-parser.php      # Import request parsing and sanitizing
    class-fe-csv-import-export-import-response-manager.php    # Import AJAX response assembly
    class-fe-csv-import-export-import-wp-compatible.php       # WP-compatible import implementation
    class-fe-csv-import-export-import-row-context.php         # Import row context management
    class-fe-csv-import-export-import-row-processor.php       # Import row processing
    class-fe-csv-import-export-import-taxonomy-util.php       # Import taxonomy helpers
    class-fe-csv-import-export-import-taxonomy-writer-interface.php # Taxonomy writer interface
    class-fe-csv-import-export-import-taxonomy-writer-wp.php  # WP-compatible taxonomy writer
    class-fe-csv-import-export-import-log-store.php           # Import log persistence
assets/
  js/fe-csv-import-export-core.js                    # Shared JS utilities
  js/fe-csv-import-export-export-unified.js          # Export UI and AJAX flow
  js/fe-csv-import-export-import.js                  # Import UI and AJAX flow
  js/fe-csv-import-export-license.js                 # License UI logic
  js/fe-csv-import-export-main.js                    # Main initializer
  js/export/fe-csv-import-export/*.js                # Export module files
  css/fe-csv-import-export-style.css                 # Admin styles
languages/                                # i18n files
docs/                                     # Docsify documentation site
.github/skills/                           # AI/developer guidance and troubleshooting knowledge
```

## CSV Column Prefix Convention

| Prefix | Source         | Example        |
| ------ | -------------- | -------------- |
| (none) | WP post fields | `post_title`   |
| `tax_` | Taxonomy terms | `tax_category` |
| `cf_`  | Custom fields  | `cf_my_field`  |

## Build & Dev Commands

```bash
npm run build          # Build all minified assets
npm run dev            # Watch mode for JS + CSS
composer phpcs         # Run PHP CodeSniffer
composer phpcbf        # Auto-fix PHP style
npm run lint:js        # ESLint
npm run format         # Prettier
./test-release.sh      # Build a local release ZIP and clean artifacts afterward
```

**After editing JS/CSS, always rebuild the minified files.**

## Branching Discipline

Before implementing a change, compare the task with the current branch name and purpose:

- If the work matches the branch purpose (or you are on `main`/`develop`), proceed on the current branch.
- If the work diverges from the branch purpose, STOP and propose creating a dedicated branch before writing code or committing. Do not silently stack unrelated work onto a topical branch — mixed-purpose branches have repeatedly caused confusion when reviewing and releasing.
- When the work spans both plugins, each repository gets its own appropriately named branch.
- If you inherit a dirty working tree or unpushed commits from a previous session, identify what they belong to before adding new work on top.

## Coding Rules

### PHP

- Follow WordPress Coding Standards (WPCS)
- Add PHPDoc to all classes, functions, and methods
- Comments in English
- Use `sanitize_text_field()`, `intval()`, `check_ajax_referer()` for security
- Use `wp_send_json_success()` / `wp_send_json_error()` for AJAX responses

### JavaScript

- Add JSDoc to all functions
- Comments in English
- Use `addLogEntry(message, level, context)` for user-facing log output
- Always check DOM element existence before use
- Use `fetch()` for AJAX (no jQuery dependency)

### CSS

- Use `.fe-csv-import-export-` prefix for all custom classes
- Two-column layout: `.fe-csv-import-export-layout` > `.fe-csv-import-export-settings` + `.fe-csv-import-export-log`

## Critical Constraints

### Import/Export Architecture

**Always use proper type hints and PHPDoc with object types for IDE compatibility.**

```php
// PHPDoc - Use object for IDE compatibility
/** @param object $util Utility instance. */
public function method( object $util ): void

// Method signature - Use specific class for type safety
public function method( Specific_Class $util ): void
```

### JavaScript DOM Selectors

After any UI structure change, update all JS selectors. Always check existence:

```javascript
const container = document.querySelector('.fe-csv-import-export-progress');
if (!container) return;
```

### Export Filename Format

```
fe_csv_export_{postType}_{YYYY-MM-DD_HH-mm-ss}.csv
```

Use local time, not UTC.

## UI Structure

- **Admin page**: Two-column layout per tab (Export / Import)
- **Left column**: Settings form
- **Right column**: Progress bar + real-time log + action area
- **Log levels**: `info`, `success`, `warning`, `error`, `debug`
- **Log containers**: `#export-log-content`, `#import-log-content`
- **Progress**: `.fe-csv-import-export-progress .progress-bar-fill`

## Workflow Checklists

### Adding New Import/Export Features

1. Create interface/base class if needed
2. Implement WP-compatible version
3. Add proper PHPDoc with object types
4. Update request parser if needed
5. Test with real data, then inspect the relevant WordPress or PHP error log destination
6. Update documentation if new pattern discovered

### Changing Admin UI

1. Edit PHP template in `includes/admin/class-fe-csv-import-export-admin-page.php`
2. Update CSS in `assets/css/fe-csv-import-export-style.css`
3. Update JS selectors in `assets/js/fe-csv-import-export-import.js`, `assets/js/fe-csv-import-export-export-unified.js`, or `assets/js/fe-csv-import-export-main.js`
4. Rebuild minified assets: `npm run build`
5. Test all element references in JS

### Debugging Export/Import

1. Add `error_log()` at the suspected point
2. Run the operation, then inspect the relevant WordPress or PHP error log destination
3. Look for: field detection → value retrieval → CSV output
4. Fix root cause, not symptoms
5. Document the fix in `SKILL.md`

## Related Files

- `SKILL.md` — Past bug fixes and troubleshooting knowledge base
- `ROADMAP.md` — Long-term plans, including the PSR-4/namespace migration plan (covers both Free and Pro)
- `docs/` — User-facing documentation (Docsify)
- `README.md` — Project overview and setup instructions
- `phpcs.xml.dist` — PHP CodeSniffer configuration

## CSS Ownership Policy

- Free owns styles for elements it renders itself (including the license tab Pro promotion and the header Pro badge).
- Pro owns styles for its own UI in `assets/css/fe-csv-import-export-pro-admin.css`. New Pro visuals must never be added to the Free stylesheet.
- Exception during migration: legacy Pro progress rules (`#fe-csv-import-export-pro-export-progress`, `#fe-csv-import-export-pro-ajax-export-progress`) exist in both stylesheets because old Pro releases depend on the Free copies. Once those old Pro versions have aged out (a few releases), delete the duplicates from Free. Keep the two copies byte-identical until then.

## Documentation Maintenance

- `docs/pro.md` and `docs/ja/pro.md` document Pro version features, but the Pro code lives in the separate `fe-csv-import-export-pro` repository. When the Pro plugin ships a new feature, update both pages here so the docs stay in sync.

## GitHub Actions Workflows

- **release-zip.yml**: Release ZIP creation and GitHub Release (tags), plus optional announcement posts and WordPress.org SVN deploy
- **update-announcement-post.yml**: Manual correction workflow for updating one existing JA/EN announcement draft on the company WordPress site without creating a duplicate

Required GitHub Secrets for WordPress.org SVN deploy (`deploy-to-svn` job; also requires the `WORDPRESS_ORG_SVN_ENABLED` variable set to `true`):

- `SVN_USERNAME`
- `SVN_PASSWORD`

Optional announcement integrations (`announce` job in release-zip.yml, all opt-in):

- Runs on a self-hosted macOS runner (`runs-on: [self-hosted, macOS]`) because the company site blocks overseas IPs and GitHub-hosted runners run in Azure US regions
- Variables: `WP_BASE_URL` (company site URL), `WP_CATEGORY_ID` (fallback post category), `WP_JA_CATEGORY_ID` / `WP_EN_CATEGORY_ID` (per-language categories), `ENABLE_X_POST` (`true` to post to X; otherwise draft texts go to the job summary)
- Secrets: `WP_USERNAME` + `WP_APP_PASSWORD` (WordPress Application Password; creates JA/EN draft posts, linked via Polylang Pro REST `translations` field), `X_API_KEY`, `X_API_SECRET`, `X_ACCESS_TOKEN`, `X_ACCESS_TOKEN_SECRET` (X API OAuth 1.0a user context)
- Scripts: `.github/scripts/announce-release.sh`, `.github/scripts/post-x.mjs`
- Article bodies: `.github/announce/<tag>.ja.md` and `.github/announce/<tag>.en.md` (concise user-facing Markdown created during release prep; required for draft creation). Use plain headings without emoji; keep articles short and non-technical
- Post title highlight: `.github/announce/<tag>.ja.txt` and `.github/announce/<tag>.en.txt` (single-line text created during release prep; appended after a pipe, omitted when absent)
- The self-hosted runner needs `bash`, `jq`, `curl`, `node`/`npx` (for `marked` and `twitter-api-v2`) installed
- To correct an already-created draft, merge the corrected `.github/announce/<tag>.<lang>.md` file into `main`, then run `update-announcement-post.yml` manually with the tag, language, and existing post ID

## Import Optimization

### Current batching approach

- The WP-compatible import keeps post insert/update row-based.
- Successful row meta/tax data is collected during the loop and applied at the end of the batch.
- Meta fields use batched `postmeta` DELETE/INSERT chunks.
- Phase 2 skips `wp_set_post_terms()` when the normalized term_id set is unchanged by fetching existing term IDs for the whole batch in one SELECT.
- Batch profiles track `tax_set_terms_calls` and `tax_set_terms_skipped`.

### Deferred hooks idea (not yet implemented)

For future import speed improvements, consider bulk post registration with deferred `save_post` hooks executed via Action Scheduler:

- Benefits: faster import, hook compatibility, lower timeout risk, visible admin progress.
- Concerns: error recovery during deferred execution, hook prioritization, cancelability.
- Priority order:
    1. Track changed post IDs.
    2. Schedule deferred hook execution.
    3. Show admin progress UI.
    4. Add error handling and recovery.

### Batched ACF scalar field writes idea (not yet implemented)

For future Pro import speed improvements, route scalar ACF field updates through the
same batched `postmeta` DELETE/INSERT path used for `cf_` fields instead of per-row
`update_post_meta()` calls:

- Motivation: typical deployments are high-volume imports (tens of thousands of
  real-estate or job posts) with many ACF fields, where two `update_post_meta()`
  calls per field per row (value + `_field_name` companion meta) dominate.
- Approach: during the prepare phase, treat scalar-type ACF fields as regular
  `meta_fields` entries and also queue the `_field_name` → `field_key` companion
  meta, then apply both via the existing batch chunks.
- Eligible field types (scalar only): text, textarea, number, url, email,
  single select, radio, true_false, date/time picker, etc.
- Keep the current `update_post_meta()` / `update_field()` path for array types
  (taxonomy, relationship, post_object, user, gallery, checkbox) and composite
  types (repeater, flexible, group). Taxonomy fields also need
  `wp_set_object_terms()` when `save_terms` is set.
- Requirements and trade-offs:
    - Values must pass through `sanitize_meta_value_for_storage()` (or a shared
      equivalent) because direct SQL bypasses `maybe_serialize()` protection.
    - `update_post_meta` hooks are skipped — same trade-off as `cf_` fields.
    - Direct SQL does not update the in-request postmeta cache.
- Measure first: extend `import_timing_stats` to cover simple-field
  `update_post_meta()` time and confirm its share of total import time before
  implementing.

## Profiling

Phase 1 profiling counters in WP-compatible import batches include: preload, row_context, row_processor, success_log, success_counter_guid, prepare_meta_tax, compat_hooks, meta_apply, tax_apply, tax_resolve, tax_set_terms, and rows_profiled.
