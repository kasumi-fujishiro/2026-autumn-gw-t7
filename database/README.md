# 共通データベース

各担当の機能で共通利用するSQLiteデータベースの基盤。

関連Issue：#1、#13、#22、#24、#26、#27、#28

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
  migrate.php
  migrations/
    002_add_ai_tables.sql
    003_add_learning_notify_tables.sql
  README.md
  tests/
```

- connection.php：共通DB接続処理
- schema.sql：テーブル・制約・インデックス・トリガーの定義
- init.php：CLI専用のDB初期化処理
- migrate.php：CLI専用のスキーマ更新処理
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

共通DB接続処理では `config/env.php` を通じてリポジトリ直下の `.env` を読み込む。
`.env` には展開済みの絶対パスを記載する。
実行環境で設定済みの環境変数は `.env` より優先される。

exportによる設定は現在のターミナル内で有効となる。
PHPの開発用サーバーを起動する場合は、事前に環境変数または `.env` でDB_PATHを設定する。

### 3. DBの初期化

```bash
# 新規DBまたはVersion 3のDBの場合のみ実行
# Version 1・2の既存DBの場合は実行せず、下記の更新手順へ進む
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

### 4. 既存DBのスキーマ更新

既存のVersion 1またはVersion 2の共通DBを使用する場合は、
アプリケーションを停止し、バックアップを取得してから、
同じDB_PATHを指定して以下を実行する。

```bash
php database/migrate.php
```

新規DBはVersion 3として初期化されるため、
マイグレーションは不要。

- 既存データと採番情報を保持する。
- 更新失敗時はロールバックする。
- 更新済みDBへの再実行では変更しない。
- 通常接続時の自動更新は行わない。
- Web経由の更新は拒否する。
- SQLiteのJSON関数が利用可能であることを前提とする。

更新SQLは以下のファイルで管理する。

- 002_add_ai_tables.sql：Version 1から2への更新
- 003_add_learning_notify_tables.sql：Version 2から3への更新

Version 1から3への更新では、両方の更新SQLを
同一トランザクション内で順番に実行する。

更新済みDBの再実行時は、バージョンと必須テーブルを確認する。
全制約やトリガーの定義を再検証する処理ではない。

### バックアップ

更新前にアプリケーションとDBへの書き込み処理を停止する。
バックアップはリポジトリおよびWeb公開範囲の外に保存する。

SQLite CLIの.backupなどを使用し、既存DBのコピーを取得する。
バックアップ先には既存ファイルと重複しない名前を指定する。
取得後はバックアップDBのintegrity_checkがokであることと、
元のスキーマバージョンを保持していることを確認する。

マイグレーション処理による自動バックアップは行わない。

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

現在のスキーマバージョン：3

### 実装済みテーブル

| テーブル | 用途 |
|---|---|
| users | ユーザー管理 |
| tasks | 共通タスク管理 |
| task_info | AI情報収集結果 |
| collect_log | 情報収集の実行間隔管理 |
| task_plans | AI行動計画 |
| task_steps | 行動ステップ |
| notifications | 通知管理 |
| progress_history | 進捗履歴 |
| learning_contents | 学習コンテンツ |
| learning_history | 学習履歴 |

全10テーブルを実装済みとする。
③④⑤⑥の各担当機能との接続は後続の作業で対応する。

## データ管理方針

- IDは原則INTEGERを使用する。notifications.idのみTEXTとする。
- 日時は秒単位のUnixタイムスタンプで保存する。
- 日時の表示にはAsia/Tokyoを使用する。
- 締切日は指定日の日本時間午前0時として保存する。
- タスクの削除にはdeleted_atによる論理削除を使用する。
- 通常のタスク取得時は削除済みデータを除外する。
- SQLの実行にはプリペアドステートメントを使用する。
- データの取得・更新・削除時には所有者を確認する。

共通匿名セッションによるユーザー識別と、
②ToDoでの所有者確認は実装済みである。

Version 3では以下の整合性制約を追加する。

- 通知と関連タスクの所有者を一致させる。
- 進捗履歴のステップと対象タスクの所属関係を確認する。
- 個人教材の学習履歴は関連タスクの所有者に限定する。
- ステップに紐づかない教材は暫定的に共通教材として扱う。
- タスク・計画・ステップの所属変更を禁止する。
- 学習履歴が存在する教材の所属変更を禁止する。
- 関連データが存在するレコードの物理削除を制限する。

所属変更の制限と共通教材の扱いは暫定仕様であり、
担当者との確認後に正式な仕様を確定する。

DBの整合性制約は、PHP側のアクセス権限確認を代替しない。
各画面・APIでサーバー側のユーザー識別、所有者確認、
入力値検証、必要なCSRF対策を行う。

③④向けJSON配列の構造はDB側でも検証するが、
配列要素の形式や内容の検証はPHP側で行う。

## DBファイルの管理

DBファイルやSQLiteの補助ファイルはGitにコミットしない。

.envなどの機密情報を含む設定ファイルもコミットしない。

既存の各担当のDBや保存データは、担当者の了承なく削除・移行しない。

## 実装範囲

共通DB基盤では、接続・初期化・スキーマ更新処理および10テーブルを実装済みとする。

共通匿名セッション基盤および②ToDoとの連携は実装済みである。
その他の担当機能との接続と既存データの移行は、
担当者との確認後に別のIssue・PRで対応する。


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
| test_init.php | 初期化・再実行・既存データの保持 | 31 |
| test_schema.php | テーブル構成・外部キー・各種制約 | 35 |
| test_transaction.php | コミット・ロールバック・データの整合性 | 18 |
| test_init_failure.php | 初期化失敗時のファイル削除・既存ファイルの保護 | 8 |
| test_web_security.php | Web経由の初期化・更新拒否・DB保存先の制限 | 10 |
| test_migration.php | スキーマ更新・データ保持・ロールバック | 27 |
| test_ai_schema.php | AI向けテーブルの制約・整合性 | 52 |
| test_migration_v3.php | Version 2から3への更新・データ保持・ロールバック | 23 |
| test_learning_notify_schema.php | ⑤⑥向けテーブルの制約・整合性 | 52 |
| test_relationships.php | 所有者・所属関係の整合性 | 28 |
| 合計 | | 303 |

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
php database/tests/test_migration.php
php database/tests/test_ai_schema.php
php database/tests/test_migration_v3.php
php database/tests/test_learning_notify_schema.php
php database/tests/test_relationships.php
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
    test_web_security.php \
    test_migration.php \
    test_ai_schema.php \
    test_migration_v3.php \
    test_learning_notify_schema.php \
    test_relationships.php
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

更新テスト用の固定スキーマは以下に保存する。

- database/tests/fixtures/schema_v1.sql
- database/tests/fixtures/schema_v2.sql

### テスト結果

2026年12月13日時点のVersion 3回帰テスト結果：

| 検証対象 | ファイル数 | 成功 | 失敗 |
|---|---:|---:|---:|
| 共通DB基盤 | 11 | 303 | 0 |
| 共通匿名セッション基盤 | 4 | 116 | 0 |
| ②ToDoリスト | 5 | 112 | 0 |
| ④AI行動提案 | 5 | 63 | 0 |
| ⑤学習コンテンツ | 1 | 19 | 0 |
| 合計 | 26 | 613 | 0 |

Version 1から3、Version 2から3への更新、
既存データ・採番情報の保持、更新失敗時のロールバック、
新規DBとのスキーマ一致を確認した。

追加4テーブルの制約、所有者・所属関係の整合性、
既存機能の回帰テストを確認した。

通常の開発用DBのマイグレーションは実施していない。

test_relationships.phpは305行となっているが、
関連する検証を一つのテストとして維持している。

### 過去のテスト結果

Version 2のDB関連テストは全8ファイル、194件成功・失敗0件を確認した。

更新時の既存データ保持、異常終了時のロールバック、
新規DBとのスキーマ一致を確認済みとする。

マイグレーションの同時実行に関する実負荷検証は未実施。

2026年12月13日時点のVersion 2回帰テスト結果：

| 検証対象 | 成功 | 失敗 |
|---|---:|---:|
| 共通DB基盤 | 194 | 0 |
| 共通匿名セッション基盤 | 116 | 0 |
| ②ToDoリスト | 112 | 0 |
| ④AI行動提案 | 63 | 0 |
| ⑤学習コンテンツ | 19 | 0 |
| 合計 | 504 | 0 |

全23テストファイルが正常終了した。
テストには専用の一時DB・セッション保存先を使用し、
通常の開発用DBのマイグレーションは実施していない。

③④の共通DBへの接続、実際のAI API通信、
同時実行時の実負荷検証は今回の検証範囲外とする。

以下はIssue #22実装時の過去の回帰テスト記録である。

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

今回のテストは共通DB基盤と既存のテスト対象機能を
確認するものであり、全担当機能の統合テストではない。

共通匿名セッション基盤と②ToDoの接続、
ユーザー間のデータ分離は自動テストで確認済みである。

以下は今後の検証対象とする。

- 複数プロセスによる同時初期化・更新
- ③④⑤⑥からの共通DBへの実接続
- 各担当画面・APIのアクセス権限とCSRF対策
- 実際のAI API通信
- 実際のHTTPS環境と同時アクセス
- 既存の担当別データの移行
- 通知URLの安全性
- 学習結果・教材データの内部形式

公開運用前のセキュリティ検証はIssue #25で管理する。
