# FE CSV Import & Export

**English** | [日本語](README.ja.md)

![FE CSV Import & Export Banner](https://firstelementjp.github.io/fe-csv-import-export/assets/images/img-sns-banner-80.jpg)

[![WordPress.org Plugin](https://img.shields.io/badge/WordPress.org-Plugin-21759B?logo=wordpress&logoColor=white)](https://wordpress.org/plugins/fe-csv-import-export/)
[![Version](https://img.shields.io/badge/version-1.2.0-green.svg)](https://github.com/firstelementjp/fe-csv-import-export/releases)
[![License](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)
[![WordPress](https://img.shields.io/badge/WordPress-6.6%2B-blue.svg)](https://wordpress.org/)
[![Ask DeepWiki](https://img.shields.io/badge/Ask-DeepWiki-blue)](https://deepwiki.com/firstelementjp/fe-csv-import-export)

FE CSV Import & Export is an easy-to-use WordPress plugin for importing and exporting CSV data.
It combines a simple admin experience with extensibility through WordPress hooks.

This repository contains the plugin source code, tests, and developer resources.
For end-user guides and full documentation, see the links below.

## ✨ Recent Highlights

- UTF-8 BOM-prefixed CSV files with quoted headers are imported correctly
- Export/import forms remember the last used settings, with a reset option in Advanced Settings
- A new administrator-only Info tab introduces related products and Pro features

## 📖 Overview

FE CSV Import & Export provides:

- CSV import/export for WordPress content (including UTF-8 CSV files with a BOM before a quoted header)
- Support for custom post types, taxonomies, and custom fields
- Batch processing for large CSV files
- Real-time progress logging
- Hook-based extensibility for developers

![Admin screen](docs/assets/images/fecsv-admin-01.png)

## ⭐ Pro Version

A commercial add-on, [FE CSV Import & Export Pro](https://www.firstelement.co.jp/en/products/fe-csv-import-export-plugin/), extends this plugin with advanced features:

- **Advanced Custom Fields (ACF) support** — import/export ACF field values with `acf_` prefixed columns, covering all core field types
- **Direct SQL export** — a high-performance export method for very large datasets
- **Scheduled jobs** — run imports/exports once at a future time via WP-Cron or an external trigger
- **Dry Run diff CSV download** — download the complete per-row field diff from the Dry Run preview
- **UpdraftPlus integration** — automatic database backup before import operations
- **Security features** — execution passwords, re-authentication, and authenticator app (TOTP) step-up authentication

See the [Pro version documentation](https://firstelementjp.github.io/fe-csv-import-export/#/pro) for details.

## ⚡ Quick Links

- **Documentation**: https://firstelementjp.github.io/fe-csv-import-export/
- **Installation Guide**: https://firstelementjp.github.io/fe-csv-import-export/#/install
- **Getting Started**: https://firstelementjp.github.io/fe-csv-import-export/#/start
- **Configuration**: https://firstelementjp.github.io/fe-csv-import-export/#/config
- **Examples**: https://firstelementjp.github.io/fe-csv-import-export/#/example
- **Troubleshooting**: https://firstelementjp.github.io/fe-csv-import-export/#/help
- **Releases**: https://github.com/firstelementjp/fe-csv-import-export/releases
- **Issues**: https://github.com/firstelementjp/fe-csv-import-export/issues

## ⚙️ Requirements

- WordPress 6.6 or higher
- PHP 7.4 or higher
- OpenSSL extension

## 🚀 Installation

### From the WordPress Plugin Directory (Recommended)

The plugin is available in the [official WordPress plugin directory](https://wordpress.org/plugins/fe-csv-import-export/):

1. Go to **Plugins → Add New** in your WordPress admin
2. Search for **FE CSV Import & Export**
3. Click **Install Now**, then **Activate**

### Manual Installation

1. Download the latest release ZIP from the [Releases page](https://github.com/firstelementjp/fe-csv-import-export/releases)
2. Go to **Plugins → Add New → Upload Plugin** in your WordPress admin
3. Select the ZIP file and upload it
4. Activate the plugin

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
- [DeepWiki](https://deepwiki.com/firstelementjp/fe-csv-import-export) — AI-powered interactive documentation for this codebase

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
