# FE CSV Import & Export

![FE CSV Import & Export Banner](https://firstelementjp.github.io/fe-csv-import-export/assets/images/img-sns-banner-80.jpg)

[![Version](https://img.shields.io/badge/version-1.1.3-green.svg)](https://github.com/firstelementjp/fe-csv-import-export/releases)
[![License](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)
[![WordPress](https://img.shields.io/badge/WordPress-6.6%2B-blue.svg)](https://wordpress.org/)
[![Ask DeepWiki](https://img.shields.io/badge/Ask-DeepWiki-blue)](https://deepwiki.com/firstelementjp/fe-csv-import-export)

FE CSV Import & Export is an easy-to-use WordPress plugin for importing and exporting CSV data.
It combines a simple admin experience with extensibility through WordPress hooks.

This repository contains the plugin source code, tests, and developer resources.
For end-user guides and full documentation, see the links below.

## ✨ Recent Highlights

- Dry Run diff preview shows per-field before/after changes for every row before an import is applied
- New extension hooks (`fe_csv_import_export_response_handler`, `fe_csv_import_export_import_file_path`, `fe_csv_import_export_import_csv_store_ttl`, `fe_csv_import_export_import_batch_completed`) enable Pro scheduled import/export jobs
- Temporary import files are cleaned up automatically on a TTL basis, including a sweep on plugin uninstall

## 📖 Overview

FE CSV Import & Export provides:

- CSV import/export for WordPress content (including UTF-8 CSV files with a BOM before a quoted header)
- Support for custom post types, taxonomies, and custom fields
- Batch processing for large CSV files
- Real-time progress logging
- Hook-based extensibility for developers

## ⚡ Quick Links

- **Documentation**: https://firstelementjp.github.io/fe-csv-import-export/
- **Installation Guide**: https://firstelementjp.github.io/fe-csv-import-export/#/installation
- **Getting Started**: https://firstelementjp.github.io/fe-csv-import-export/#/getting-started
- **Configuration**: https://firstelementjp.github.io/fe-csv-import-export/#/configuration
- **Examples**: https://firstelementjp.github.io/fe-csv-import-export/#/examples
- **Troubleshooting**: https://firstelementjp.github.io/fe-csv-import-export/#/troubleshooting
- **Releases**: https://github.com/firstelementjp/fe-csv-import-export/releases
- **Issues**: https://github.com/firstelementjp/fe-csv-import-export/issues

## ⚙️ Requirements

- WordPress 6.6 or higher
- PHP 7.4 or higher
- OpenSSL extension

## 🚀 Installation

### From WordPress Admin

1. Download the latest release ZIP from the [Releases page](https://github.com/firstelementjp/fe-csv-import-export/releases)
2. Go to **Plugins → Add New → Upload Plugin**
3. Select the ZIP file and upload it
4. Activate the plugin

### Manual Installation

1. Download the latest release ZIP from the [Releases page](https://github.com/firstelementjp/fe-csv-import-export/releases)
2. Extract the ZIP file
3. Upload the `fe-csv-import-export/` directory to `/wp-content/plugins/`
4. Activate the plugin from the WordPress admin screen

> [!IMPORTANT]
> Use the release ZIP file for installation, not **Source code (zip)**.

## 💻 Local Development

Clone the repository into the `wp-content/plugins/` directory of your local WordPress site. The PHPUnit bootstrap detects the WordPress installation relative to the plugin location.

```bash
cd /path/to/wordpress/wp-content/plugins
git clone https://github.com/firstelementjp/fe-csv-import-export.git
cd fe-csv-import-export
composer install
npm ci
```

Activate the plugin from the WordPress admin dashboard. The plugin falls back to the unminified source files when minified assets are absent, so it works without a build; run `npm run build` after changing files under `assets/`.

## 🧪 Testing

PHPUnit tests are WordPress integration tests. They expect the plugin checkout to be located at `wp-content/plugins/fe-csv-import-export` and create `wptests_` tables in the configured database. Use a disposable local development site.

### PHPUnit setup for Local by Flywheel

1. Start the site in Local.
2. Install Composer dependencies if you have not already:

   ```bash
   composer install
   ```

3. Copy the test configuration template:

   ```bash
   cp wp-tests-config.php.example wp-tests-config.php
   ```

4. Configure the database connection for the test process. Local's default database name, user, and password are `local`, `root`, and `root`; usually only `DB_HOST` needs to include the MySQL socket path shown in Local's **Database** tab:

   ```bash
   export DB_HOST="localhost:/Users/your-name/Library/Application Support/Local/run/xxxxxxx/mysql/mysqld.sock"
   export DB_NAME=local
   export DB_USER=root
   export DB_PASSWORD=root
   ```

   You can export these variables in the current shell, add them to a gitignored `.envrc` when using `direnv`, or edit the defaults in `wp-tests-config.php` directly. If you use `direnv`, copy `.envrc.example` to `.envrc`, adjust the database values, and run `direnv allow`.

5. Run the test suite from the plugin root:

   ```bash
   composer test
   ```

> [!NOTE]
> `wp-tests-config.php` also supports the `MYSQL_UNIX_PORT` variable for setting the mysqli socket instead of embedding the socket path in `DB_HOST`.

The equivalent direct PHPUnit command is:

```bash
./vendor/bin/phpunit
```

Run coverage:

```bash
composer run test-coverage
```

Coverage reports are generated in `tests/coverage/`.

Run specific test suites:

```bash
composer run test-unit
composer run test-integration
```

> [!NOTE]
> The `test-integration` suite currently has no tests (`tests/Integration/` is empty) and is a placeholder for future integration tests.

If the test database connection fails in Local, confirm that the database variables are loaded in the current shell:

```bash
printenv | grep '^DB_'
```

If `.envrc` was updated, reload it before running PHPUnit:

```bash
direnv allow
direnv reload
composer test
```

## 🛠️ Development Commands

```bash
# PHP/Composer
composer test              # Run test suite
composer phpcs             # Check coding standards
composer phpcbf            # Fix coding standards automatically

# Node.js/npm
npm run build              # Build/minify frontend assets
npm run lint:js            # Check JavaScript coding standards
npm run lint:js:fix        # Fix JavaScript coding standards
npm run dev                # Watch mode: rebuild JavaScript and CSS on change (alias for watch:all)
npm run format             # Format files with Prettier

# Release
./test-release.sh          # Create a release ZIP locally
```

See `package.json` for the complete list of available npm scripts.

`./test-release.sh` now builds release assets, assembles the ZIP, and then removes temporary release artifacts from the working tree.

See the project documentation for detailed development and release workflows.

## 📝 Developer Notes

- Import/export operations are designed to work in batches for large datasets.
- Gutenberg block content is preserved during import/export.
- The plugin provides extensibility through WordPress hooks.

For detailed implementation notes, see:

- [Developer documentation](https://firstelementjp.github.io/fe-csv-import-export/#/developer)
- [Architecture overview](https://firstelementjp.github.io/fe-csv-import-export/#/architecture)
- [Hooks documentation](https://firstelementjp.github.io/fe-csv-import-export/#/hooks)

## 🤝 Contributing

Contributions are welcome.

Basic workflow:

- Fork the repository
- Create a feature branch from develop
- Make changes and run tests
- Open a Pull Request against develop

Please check existing issues before opening a new feature request or bug report.

## 📄 License

GPLv2+

See LICENSE for details.

## 👨‍💻 Authors

- [Daijiro Miyazawa](https://x.com/dxd5001)
- [FirstElement K.K.](https://www.firstelement.co.jp)
