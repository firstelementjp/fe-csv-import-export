# FE CSV Import & Export

[English](README.md) | **日本語**

![FE CSV Import & Export Banner](https://firstelementjp.github.io/fe-csv-import-export/assets/images/img-sns-banner-80.jpg)

[![WordPress.org Plugin](https://img.shields.io/badge/WordPress.org-Plugin-21759B?logo=wordpress&logoColor=white)](https://wordpress.org/plugins/fe-csv-import-export/)
[![Version](https://img.shields.io/badge/version-1.2.0-green.svg)](https://github.com/firstelementjp/fe-csv-import-export/releases)
[![License](https://img.shields.io/badge/License-GPLv2%2B-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)
[![WordPress](https://img.shields.io/badge/WordPress-6.6%2B-blue.svg)](https://wordpress.org/)
[![Ask DeepWiki](https://img.shields.io/badge/Ask-DeepWiki-blue)](https://deepwiki.com/firstelementjp/fe-csv-import-export)

FE CSV Import & Export は、CSV データのインポート・エクスポートを簡単に行える WordPress プラグインです。
シンプルな管理画面と、WordPress フックによる拡張性を両立しています。

このリポジトリには、プラグインのソースコード、テスト、開発者向けリソースが含まれています。
エンドユーザー向けガイドと完全なドキュメントは、以下のリンクをご覧ください。

## ✨ 最近のハイライト

- BOM 付き UTF-8 で引用符付きヘッダーの CSV ファイルを正しくインポートできるようになりました
- エクスポート/インポートフォームが最後に使用した設定を記憶するようになりました(詳細設定でリセット可能)
- 管理者限定の新しい Info タブで関連製品や Pro 版の機能を紹介しています

## 📖 概要

FE CSV Import & Export の機能:

- WordPress コンテンツの CSV インポート/エクスポート(引用符付きヘッダーの前に BOM を持つ UTF-8 CSV ファイルを含む)
- カスタム投稿タイプ、タクソノミー、カスタムフィールドのサポート
- 大容量 CSV ファイルのバッチ処理
- リアルタイムの進捗ログ
- 開発者向けのフックベースの拡張性

![管理画面](docs/assets/images/fecsv-admin-01.png)

## ⭐ Pro 版

商用アドオンの [FE CSV Import & Export Pro](https://www.firstelement.co.jp/products/fe-csv-import-export-plugin/) は、このプラグインに以下の高度な機能を追加します:

- **Advanced Custom Fields (ACF) サポート** — `acf_` プレフィックス列で ACF フィールド値をインポート/エクスポート。すべてのコアフィールドタイプに対応
- **Direct SQL エクスポート** — 非常に大規模なデータセット向けの高性能エクスポート方式
- **スケジュール実行** — WP-Cron または外部トリガーで、将来の指定時刻に一度だけインポート/エクスポートを実行
- **Dry Run 差分 CSV ダウンロード** — Dry Run プレビューで生成された行ごとのフィールド差分を完全にダウンロード
- **UpdraftPlus 連携** — インポート実行前の自動データベースバックアップ
- **セキュリティ機能** — 実行パスワード、再認証、認証アプリ(TOTP)によるステップアップ認証

詳しくは [Pro 版のドキュメント](https://firstelementjp.github.io/fe-csv-import-export/#/ja/pro)をご覧ください。

## ⚡ クイックリンク

- **ドキュメント**: https://firstelementjp.github.io/fe-csv-import-export/#/ja/
- **インストールガイド**: https://firstelementjp.github.io/fe-csv-import-export/#/ja/install
- **はじめかた**: https://firstelementjp.github.io/fe-csv-import-export/#/ja/start
- **設定**: https://firstelementjp.github.io/fe-csv-import-export/#/ja/config
- **使用例**: https://firstelementjp.github.io/fe-csv-import-export/#/ja/example
- **トラブルシューティング**: https://firstelementjp.github.io/fe-csv-import-export/#/ja/help
- **リリース**: https://github.com/firstelementjp/fe-csv-import-export/releases
- **Issues**: https://github.com/firstelementjp/fe-csv-import-export/issues

## ⚙️ 動作要件

- WordPress 6.6 以上
- PHP 7.4 以上
- OpenSSL 拡張モジュール

## 🚀 インストール

### WordPress 公式プラグインディレクトリから(推奨)

このプラグインは [WordPress 公式プラグインディレクトリ](https://wordpress.org/plugins/fe-csv-import-export/)で公開されています:

1. WordPress 管理画面で **プラグイン → 新規追加**へ移動
2. **FE CSV Import & Export** で検索
3. **今すぐインストール**をクリックし、**有効化**

### 手動インストール

1. [Releases ページ](https://github.com/firstelementjp/fe-csv-import-export/releases)から最新のリリース ZIP をダウンロード
2. WordPress 管理画面で **プラグイン → 新規追加 → プラグインのアップロード**へ移動
3. ZIP ファイルを選択してアップロード
4. プラグインを有効化

> [!IMPORTANT]
> インストールには **Source code (zip)** ではなく、リリース ZIP ファイルを使用してください。

## 💻 ローカル開発

ローカルの WordPress サイトの `wp-content/plugins/` ディレクトリにリポジトリをクローンします。PHPUnit のブートストラップはプラグインの配置場所から WordPress インストールを自動検出します。

```bash
cd /path/to/wordpress/wp-content/plugins
git clone https://github.com/firstelementjp/fe-csv-import-export.git
cd fe-csv-import-export
composer install
npm ci
```

WordPress 管理画面からプラグインを有効化します。minify 済みアセットがない場合は minify 前のソースファイルにフォールバックするため、ビルドなしでも動作します。`assets/` 配下のファイルを変更した後は `npm run build` を実行してください。

## 🧪 テスト

PHPUnit テストは WordPress 統合テストです。プラグインが `wp-content/plugins/fe-csv-import-export` に配置されていることを前提とし、設定されたデータベースに `wptests_` テーブルを作成します。使い捨て可能なローカル開発サイトを使用してください。

### Local by Flywheel での PHPUnit セットアップ

1. Local でサイトを起動します。
2. Composer 依存関係が未インストールの場合はインストールします:

   ```bash
   composer install
   ```

3. テスト設定テンプレートをコピーします:

   ```bash
   cp wp-tests-config.php.example wp-tests-config.php
   ```

4. テストプロセス用のデータベース接続を設定します。Local のデフォルトのデータベース名・ユーザー・パスワードは `local`、`root`、`root` です。通常は `DB_HOST` に、Local の **Database** タブに表示される MySQL ソケットパスを含めるだけで済みます:

   ```bash
   export DB_HOST="localhost:/Users/your-name/Library/Application Support/Local/run/xxxxxxx/mysql/mysqld.sock"
   export DB_NAME=local
   export DB_USER=root
   export DB_PASSWORD=root
   ```

   これらの変数は現在のシェルで export するか、`direnv` を使用している場合は gitignore 対象の `.envrc` に追加するか、`wp-tests-config.php` のデフォルト値を直接編集できます。`direnv` を使う場合は `.envrc.example` を `.envrc` にコピーし、データベースの値を調整して `direnv allow` を実行してください。

5. プラグインルートからテストスイートを実行します:

   ```bash
   composer test
   ```

> [!NOTE]
> `wp-tests-config.php` は、`DB_HOST` にソケットパスを埋め込む代わりに、`MYSQL_UNIX_PORT` 変数で mysqli ソケットを設定することもサポートしています。

同等の PHPUnit 直接コマンドは次のとおりです:

```bash
./vendor/bin/phpunit
```

カバレッジの実行:

```bash
composer run test-coverage
```

カバレッジレポートは `tests/coverage/` に生成されます。

特定のテストスイートの実行:

```bash
composer run test-unit
composer run test-integration
```

> [!NOTE]
> `test-integration` スイートには現在テストがなく(`tests/Integration/` は空)、将来の統合テスト用のプレースホルダーです。

Local でテストデータベース接続に失敗する場合は、現在のシェルにデータベース変数が読み込まれているか確認してください:

```bash
printenv | grep '^DB_'
```

`.envrc` を更新した場合は、PHPUnit を実行する前に再読み込みしてください:

```bash
direnv allow
direnv reload
composer test
```

## 🛠️ 開発コマンド

```bash
# PHP/Composer
composer test              # テストスイートを実行
composer phpcs             # コーディング規約をチェック
composer phpcbf            # コーディング規約を自動修正

# Node.js/npm
npm run build              # フロントエンドアセットをビルド/minify
npm run lint:js            # JavaScript のコーディング規約をチェック
npm run lint:js:fix        # JavaScript のコーディング規約を修正
npm run dev                # ウォッチモード: 変更時に JavaScript と CSS を再ビルド(watch:all のエイリアス)
npm run format             # Prettier でファイルをフォーマット

# リリース
./test-release.sh          # ローカルでリリース ZIP を作成
```

利用可能な npm スクリプトの完全な一覧は `package.json` をご覧ください。

`./test-release.sh` はリリースアセットをビルドし、ZIP を組み立てた後、作業ツリーから一時的なリリース成果物を削除します。

詳細な開発およびリリースワークフローについては、プロジェクトのドキュメントをご覧ください。

## 📝 開発者向けメモ

- インポート/エクスポート処理は、大規模データセット向けにバッチ処理で動作するよう設計されています。
- Gutenberg のブロックコンテンツはインポート/エクスポート時に保持されます。
- プラグインは WordPress フックによる拡張性を提供します。

詳細な実装メモについては以下をご覧ください:

- [開発者ドキュメント](https://firstelementjp.github.io/fe-csv-import-export/#/developer)(英語)
- [アーキテクチャ概要](https://firstelementjp.github.io/fe-csv-import-export/#/architecture)(英語)
- [フック ドキュメント](https://firstelementjp.github.io/fe-csv-import-export/#/ja/hooks)
- [DeepWiki](https://deepwiki.com/firstelementjp/fe-csv-import-export) — このコードベースの AI 生成インタラクティブドキュメント(英語)

## 🤝 コントリビューション

コントリビューションを歓迎します。

基本的なワークフロー:

- リポジトリをフォーク
- develop からフィーチャーブランチを作成
- 変更を加えてテストを実行
- develop に向けて Pull Request を作成

新しい機能リクエストやバグ報告を作成する前に、既存の Issue をご確認ください。

## 📄 ライセンス

GPLv2+

詳細は LICENSE をご覧ください。

## 👨‍💻 作者

- [Daijiro Miyazawa](https://x.com/dxd5001)
- [FirstElement K.K.](https://www.firstelement.co.jp)
