# 共通データベース

各担当の機能で共通利用するSQLiteデータベースの基盤。

関連Issue：#1、#13、#22

詳細な設計は [共通データベース設計書](../docs/database-design.md) を参照する。

## 動作環境

- PHP 8.1以上を想定
- PDO
- pdo_sqlite

追加のライブラリやフレームワークは不要。

PHP 8.4.8で動作確認を実施している。

## ディレクトリ構成

```text
database/
  connection.php
  schema.sql
  init.php
  README.md
  tests/
```

- connection.php：共通DB接続処理
- schema.sql：テーブル・制約・インデックスの定義
- init.php：CLI専用のDB初期化処理
- tests/：DB関連テスト

## 初期設定

以下のコマンドはリポジトリのルートで実行する。

### 1. DB保存用ディレクトリの作成

DBファイルはリポジトリおよびWeb公開範囲の外に配置する。

Macでの設定例：

```bash
mkdir -p -m 700 "$HOME/Desktop/2026-autumn-gw-t7-data"
```

保存場所は各自の環境に合わせて変更してよい。

### 2. 環境変数の設定

```bash
export DB_PATH="$HOME/Desktop/2026-autumn-gw-t7-data/app.sqlite"
```

DB_PATHには絶対パスを指定する。

設定例はリポジトリ直下の `.env.example` を参照する。

リポジトリ直下の `.env` からもDB_PATHを読み込む。
読み込みには共通の `config/env.php` を使用する。
`.env` には展開済みの絶対パスを記載する。
実行環境で設定済みの環境変数は `.env` より優先される。

exportによる設定は現在のターミナル内で有効となる。
PHPの開発用サーバーを起動する場合は、事前に環境変数または `.env` でDB_PATHを設定する。

### 3. DBの初期化

```bash
php database/init.php
```

初回実行時：

```text
共通DBの初期化が完了しました。
```

初期化済みの場合：

```text
共通DBは初期化済みです。
```

初期化処理はCLI専用とする。

既存DBの削除・上書きやダミーデータの登録は行わない。

## 共通DBへの接続

各担当のPHPファイルから `connection.php` を読み込み、`getCommonPdo()` を使用する。

リポジトリ直下のPHPファイルから接続する例：

```php
require_once __DIR__ . '/database/connection.php';

$pdo = getCommonPdo();
```

担当ディレクトリ直下のPHPファイルから接続する例：

```php
require_once __DIR__ . '/../database/connection.php';

$pdo = getCommonPdo();
```

ファイルの配置場所に応じて読み込みパスを調整する。

既存の③のgetPdo()との二重定義を避けるため、共通接続関数にはgetCommonPdo()を使用する。

## 接続仕様

- PDOの例外モードを使用する。
- データの取得形式はPDO::FETCH_ASSOCとする。
- 外部キー制約を有効にする。
- ロック競合時の待機時間は5000msとする。
- 同一実行内ではPDO接続を再利用する。
- スキーマバージョンと必須テーブルの存在を確認する。
- 通常接続時にDBファイルを新規作成しない。

接続エラーが発生した場合は、各担当の画面やAPIで適切に例外処理を行う。
DBの保存先などの内部情報を利用者に表示しない。

## スキーマ

現在のスキーマバージョン：1

### 実装済みテーブル

| テーブル | 用途 |
|---|---|
| users | 匿名ユーザーの管理 |
| tasks | 共通タスクの管理 |

### 今後実装予定のテーブル

| テーブル | 用途 |
|---|---|
| task_info | AI情報収集結果 |
| collect_log | AI情報収集の実行間隔管理 |
| task_plans | 行動計画 |
| task_steps | 細分化された行動 |
| notifications | 通知管理 |
| progress_history | 進捗履歴 |
| learning_contents | 学習コンテンツ |
| learning_history | 学習履歴 |

各担当の要件を確認しながら段階的に追加する。

## データ管理方針

- IDはINTEGERを使用する。
- 日時は秒単位のUnixタイムスタンプで保存する。
- 日時の表示にはAsia/Tokyoを使用する。
- 締切日は指定日の日本時間午前0時として保存する。
- タスクの削除にはdeleted_atによる論理削除を使用する。
- 通常のタスク取得時は削除済みデータを除外する。
- SQLの実行にはプリペアドステートメントを使用する。
- データの取得・更新・削除時には所有者を確認する。

匿名セッションによるユーザー識別と所有者の確認処理は、各機能との連携時に実装する。

現時点ではDB基盤のみであり、ユーザー間のアクセス制御は完成していない。

## DBファイルの管理

DBファイルやSQLiteの補助ファイルはGitにコミットしない。

.envなどの機密情報を含む設定ファイルもコミットしない。

既存の各担当のDBや保存データは、担当者の了承なく削除・移行しない。

## 実装範囲

今回の共通DB基盤では、接続処理、初期化処理、users・tasksテーブルを実装する。

各担当の既存機能への接続、セッションの共通化、既存データの移行、追加テーブルの実装は別のIssue・PRで対応する。


## テスト

### テストの実行環境

- PHP CLI
- PDO
- pdo_sqlite
- proc_openが利用可能であること
- allow_url_fopenが有効であること
- ローカルでPHPの開発用サーバーを起動できること

追加のテストライブラリは不要。

### テスト構成

| ファイル | 検証内容 | テスト件数 |
|---|---|---:|
| test_connection.php | DB接続・接続設定・不正な保存先の拒否 | 19 |
| test_init.php | 初期化・再実行・既存データの保持 | 23 |
| test_schema.php | テーブル構成・外部キー・各種制約 | 35 |
| test_transaction.php | コミット・ロールバック・データの整合性 | 18 |
| test_init_failure.php | 初期化失敗時のファイル削除・既存ファイルの保護 | 8 |
| test_web_security.php | Web経由の初期化拒否・DB保存先の制限 | 7 |
| 合計 | | 110 |

test_helpers.phpは各テストで使用する共通処理であり、単独で実行するテストではない。

### テストの実行方法

以下のコマンドはリポジトリのルートで実行する。

個別に実行する場合：

```bash
php database/tests/test_connection.php
php database/tests/test_init.php
php database/tests/test_schema.php
php database/tests/test_transaction.php
php database/tests/test_init_failure.php
php database/tests/test_web_security.php
```

まとめて実行する場合：

```bash
bash <<'BASH'
set -e

for test in \
    test_connection.php \
    test_init.php \
    test_schema.php \
    test_transaction.php \
    test_init_failure.php \
    test_web_security.php
do
    printf '\n===== %s =====\n' "$test"

    php \
        -d error_reporting=E_ALL \
        -d display_errors=1 \
        "database/tests/$test"
done

printf '\nすべての共通DBテストが正常に終了しました。\n'
BASH
```

各テストの成功件数・失敗件数を確認する。

いずれかのテストが異常終了した場合は、後続のテストを実行しない。

### テストデータの管理

- テスト専用の一時ディレクトリとSQLiteファイルを使用する。
- 実際の共通DBや各担当の既存DBは使用しない。
- テスト用のDB_PATHは検証用の環境に設定する。
- テスト終了時に一時ファイルを削除する。
- Web関連のテストでは一時的なローカルサーバーを使用する。
- 外部APIへの接続は行わない。

共通DBの初期設定やDB_PATHの事前設定は不要。

### テスト結果

2026年12月12日時点の検証結果（PHP 8.4.8）：

| 検証対象 | 成功 | 失敗 |
|---|---:|---:|
| 共通DB基盤 | 110 | 0 |
| ② ToDoリスト | 58 | 0 |
| ④ AI行動提案 | 63 | 0 |
| ⑤ 学習コンテンツ | 19 | 0 |
| 合計 | 250 | 0 |

共通DB基盤の開発ブランチ上で、最新main（9e7a52c）との統合後に全テストを実施した。

④ AI行動提案のテストには、PR #17で追加されたおすすめ行動のテスト15件を含む。

全15テストファイル、250件のテストが正常に終了し、PHPの警告やエラーも確認されなかった。


### 現時点での検証範囲

今回のテストは共通DB基盤の動作と既存機能への影響を確認するものであり、アプリケーション全体の統合テストではない。

以下の項目は今後の検証対象とする。

- 複数プロセスによる同時初期化
- 各担当機能からの共通DBへの接続
- 匿名セッションによるユーザー識別
- 共通DBを使用したユーザー間のアクセス制御
- 追加テーブルの実装と各機能の連携
- 外部APIへの実接続

Web関連のテストでは、初期化処理の実行制限とDB保存先の制限を確認している。
Web経由での共通DBへの実際の接続や各機能の動作は、今後の連携時に検証する。
