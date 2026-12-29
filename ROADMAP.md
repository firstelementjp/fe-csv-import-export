# Roadmap: PSR-4 / Namespace Migration Plan

> **Status**: Not started (planning only). No scheduled start date.
> Created: 2026-12-29
>
> This document describes the long-term plan for migrating the class naming and
> directory structure of FE CSV Import & Export (Free) and FE CSV Import & Export Pro
> from the WordPress core-style `class-*.php` convention to a modern PSR-4 + namespace layout.
> The file lives in the Free repository, but the plan **covers both plugins**.

## Background and Motivation

### Current problems

- File names like `class-fe-csv-import-export-pro-acf-integration.php` are extremely long and hard to scan in file trees and editor tabs
- The root cause of the length is not the file naming format itself, but the repeated `fe-csv-import-export(-pro)-` prefix
- Class names like `FE_CSV_Import_Export_Pro_Acf_Integration` are also long, making type hints and PHPDoc noisy

### Why PSR-4

- The WPCS `WordPress.Files.FileName` rule is only a style guide; it is not a requirement of the WordPress.org plugin review process
- Modern WordPress ecosystem code — WooCommerce's new `src/` code, Action Scheduler, and many others — uses PSR-4
- FE Advanced Search already uses PSR-4-style file names in its v3 `src/` directory, so there is an in-house precedent
- Enables a Composer autoloader, eliminating manual `require_once` management
- Improves IDE completion, navigation, and refactoring accuracy

### Target state

```
# Before
includes/integration/class-fe-csv-import-export-pro-acf-integration.php
  → class FE_CSV_Import_Export_Pro_Acf_Integration

# After
src/Integration/AcfIntegration.php
  → namespace FE\CsvImportExport\Pro\Integration;
    class AcfIntegration
```

## Core Principles

1. **Do not migrate everything at once.** Migrating all ~35k lines in one pass carries unacceptable regression risk.
2. **Write new code in PSR-4 from the start** (incremental migration, same strategy as FEAS v3).
3. **Move existing code when it is being modified anyway.** Do not touch files solely for migration.
4. **Keep Free and Pro in lockstep.** Pro references Free classes, so migrating only one side complicates dependencies.
5. **Keep PHP 7.4 compatibility** (namespaces and PSR-4 work fine on PHP 7.4).

## Decisions Required (before starting)

- [ ] Root namespace candidates
    - Option A: `FE\CsvImportExport\` / `FE\CsvImportExport\Pro\`
    - Option B: `FirstElement\CsvImportExport\` (explicit vendor name)
    - Should Pro live under the Free namespace or be independent?
- [ ] Directory name: `src/` is the mainstream choice, but keeping `includes/` and changing only its internals is also an option
- [ ] Composer autoloader vs. a hand-written `spl_autoload_register()`
    - WordPress.org distribution requires bundling `vendor/` if Composer is used; with zero runtime dependencies, bundling only the autoloader is an option
    - A hand-written autoloader keeps the distribution layout unchanged (check how FEAS v3 handles this)
- [ ] What to do with global functions and constants (e.g. `FE_CSV_IMPORT_EXPORT_VERSION`). It is acceptable to leave constants as-is.

## Phase Plan

### Phase 0: Groundwork (no code changes)

- [ ] Decide the namespace, directory layout, and autoloading strategy; record the decisions in this document
- [ ] Add `src/`-specific exclusions to `phpcs.xml.dist` (disable the `WordPress.Files.FileName` sniff for PSR-4 directories)
- [ ] Wire the autoloader into the entry point (must work even while no PSR-4 classes exist yet)
- [ ] Apply the same policy in both repositories

### Phase 1: PSR-4 for all new classes (ongoing rule)

- Every new class created after this point goes into `src/` with PSR-4 + namespace
- Existing `class-*.php` files referencing new classes is fine (avoid the reverse direction where possible)
- Document "new classes go in src/" in AGENT.md / SKILL.md

### Phase 2: Migrate low-dependency utilities first

Migration order (starting with inward-facing, self-contained classes):

1. Helpers/utilities such as `class-fe-csv-import-export-file-util.php`
2. Independent parsers/stores such as `import-csv-parser.php` and `import-csv-store.php`
3. Logging (`export-log-store.php`, `import-log-store.php`)

Migration procedure for each class:

1. Create the new file in `src/` as a namespaced class
2. Rewrite all references to the old class name using `use` imports
3. **Do not create backward-compatibility shims as a rule** (classes are internal to the plugin; exceptions may apply to classes referenced by Pro — judge case by case)
4. Ensure `composer phpcs` and `composer test` (phpunit) pass
5. Smoke-test import/export on a real site

### Phase 3: Migrate the import/export core

- The batch processor, row processor, persister, and meta/tax classes are tightly coupled — **migrate them together in a single PR** (do not leave a half-migrated state lingering)
- When migrating Pro's Direct SQL trait and the ACF integration (a 7,276-line monolith), consider **splitting by field type** at the same time

### Phase 4: Admin layer and entry point

- Migrate admin classes, license handler, and updater
- Remove the `require_once` list from the `fe-csv-import-export.php` entry point, leaving only the autoloader
- Migration is complete when `includes/` is empty

### Phase 5: Cleanup

- Consider deleting `_deprecated/` (which is never migrated)
- Tidy up the phpcs configuration
- Update architecture diagrams in AGENT.md, docs/developer.md, etc.

## Risks and Mitigations

| Risk | Mitigation |
|---|---|
| Pro references Free classes directly | Migrate in lockstep across both repositories; inventory all cross-references beforehand |
| Backward compatibility breaks if hook/filter names use class names | Audit `apply_filters`/`do_action` arguments before migrating. Never change hook names |
| Serialized class names stored via `update_post_meta` etc. | This plugin should not serialize objects, but verify before migrating |
| Release ZIP build scripts (`test-release.sh`, release-zip.yml) must include the new files | Update workflows to bundle `src/` and the autoloader in the ZIP |
| WordPress.org SVN deploy | Visually inspect the ZIP contents on the first release after the layout changes |

## Branching Strategy

- Follow the Branching Discipline in AGENT.md: use dedicated branches such as `feature/psr4-migration-phaseN`
- Create same-named branches in both repositories and proceed together
- One phase = one or more PRs. Phase 2 may be split into per-class-group PRs

## Verification Criteria (all phases)

- `composer phpcs` / `composer test` are green
- Admin screens work correctly with `npm run build` assets
- On-site smoke test: export → import (including dry run) passes with existing data
- Pro: round-trip tests for import/export including ACF fields pass

## References

- FE Advanced Search AGENTS.md — precedent for "v3 `src/` classes keep PSR-4-style filenames"
- WooCommerce `src/` directory — example of legacy `includes/` and PSR-4 `src/` coexisting
- Namespaces and PSR-4 are fully available on PHP 7.4 (no syntax constraints)
