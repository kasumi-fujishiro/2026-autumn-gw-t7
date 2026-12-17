# ToDoリスト

## 概要

担当②：ToDoリスト

ユーザーがやるべきことを登録・整理し、最初の一歩につなげるための機能です。

## 実装済みの機能

- タスクの新規登録・編集・削除
- タスクの完了・未完了の切り替え
- 進捗集計・進捗履歴との連携
- ホームのおすすめ行動への完了状態の反映
- 完了済みタスクの計画有無に応じた表示・画面遷移
- タスク名・詳細（目的）の入力
- 締切の設定・変更・解除
- 優先度の設定（高・中・低）
- タスクの一覧表示
- 入力値の検証
- 削除時の確認
- スマートフォン向けのレスポンシブデザイン
- ホーム・AI行動提案画面に合わせた配色・カードデザイン
- ホーム画面とToDo画面の相互遷移
- 共通SQLiteデータベースへの永続化
- 共通匿名セッションによるユーザー識別
- ユーザーごとのタスクの分離
- タスクの論理削除

## 動作環境

- PHP 8.0以上
- mbstring拡張機能
- PDO・PDO_SQLite拡張機能
- SQLite
- Webブラウザ

フレームワークは使用していません。

## 起動方法

リポジトリのルートディレクトリで以下を実行します。

```bash
mkdir -p -m 700 "$HOME/Desktop/2026-autumn-gw-t7-data"
mkdir -p -m 700 "$HOME/Desktop/2026-autumn-gw-t7-data/sessions"

export DB_PATH="$HOME/Desktop/2026-autumn-gw-t7-data/app.sqlite"
export SESSION_SAVE_PATH="$HOME/Desktop/2026-autumn-gw-t7-data/sessions"

# 新規DBまたはVersion 3のDBの場合のみ実行
# Version 1・2の既存DBの場合は実行せず、下記の更新手順へ進む
php database/init.php
```

既存のVersion 1またはVersion 2の共通DBを使用する場合は、
アプリケーションを停止し、バックアップを取得してから、
同じDB_PATHを指定して以下を実行する。

```bash
php database/migrate.php
```

新規DBはVersion 3として初期化されるため、
マイグレーションは不要。

DBの準備が完了してからサーバーを起動する。

```bash
php -S localhost:8000
```

DBとセッションの保存先は、リポジトリおよびWeb公開範囲の外に配置してください。

詳細は以下を参照してください。

- [共通DBの利用方法](../database/README.md)
- [共通セッションの利用方法](../common/README.md)

ブラウザで以下のURLにアクセスします。

- ホーム画面：http://localhost:8000/home.php
- ToDo画面：http://localhost:8000/todo/

ホーム画面の「ToDo追加」ボタンからToDo画面へ移動できます。
ToDo画面のヘッダーにある「ホーム」リンクからホーム画面へ戻ることができます。

## ファイル構成

```text
todo/
├── README.md
├── index.php
├── functions.php
├── repository.php
├── style.css
└── tests/
    ├── test_helpers.php
    ├── test_todo.php
    ├── test_validation.php
    ├── test_input.php
    ├── test_repository.php
    ├── test_persistence.php
    ├── test_preview.php
    └── test_completion.php
```

- index.php：画面表示・入力フォーム
- functions.php：リクエスト処理・入力値検証・表示用データ変換
- repository.php：共通DBを利用したタスクの取得・登録・編集・論理削除
- style.css：ToDo画面のスタイル
- test_helpers.php：HTTPテスト用の共通処理
- test_todo.php：基本機能のテスト
- test_validation.php：入力値・セキュリティのテスト
- test_input.php：入力形式・改行処理のテスト
- test_repository.php：DB操作・所有者確認のテスト
- test_persistence.php：HTTP経由の永続化・サーバー再起動のテスト

## 入力仕様

| 項目 | 必須 | 仕様 |
| --- | --- | --- |
| タスク名 | 必須 | 最大200 UTF-16コード単位 |
| 詳細・目的 | 任意 | 最大2000 UTF-16コード単位 |
| 締切 | 任意 | YYYY-MM-DD形式 |
| 優先度 | 必須 | 高・中・低（初期値：中） |

締切は日本時間（Asia/Tokyo）の午前0時を基準としたUNIXタイムスタンプとしてDBに保存します。
未設定の場合はNULLとして保存します。

## データベースとの連携

共通DBのusersテーブルとtasksテーブルを使用します。

- タスクID：DBが発行する正の整数
- ユーザーID：共通匿名セッションから取得
- タスク名：title
- 詳細・目的：memo
- 締切：deadline
- 優先度：priority
- 進捗状態：status
- 登録日時：created_at
- 更新日時：updated_at
- 削除日時：deleted_at

新規タスクの進捗状態はpendingとします。
タスク編集時は既存の進捗状態を維持します。

削除時はレコードを物理的に削除せず、deleted_atを設定します。
削除済みタスクは一覧表示・取得・編集・再削除の対象外とします。

## セキュリティ対策

- サーバー側での入力値検証
- CSRFトークンによるリクエストの検証
- HTMLエスケープによるXSS対策
- 共通匿名セッションによるユーザー識別
- ユーザーIDとタスクIDによる所有者確認
- プリペアドステートメントによるSQL操作
- 不正な入力データ型の拒否
- 不正なUTF-8文字列の拒否
- 不正なタスクIDの拒否
- POST処理後のリダイレクトによる二重登録防止

公開運用前の追加セキュリティ検証はIssue #25で管理します。

## テスト方法

### HTTP基本テスト

通常の開発用DBにテストデータを登録しないよう、専用の一時環境を使用してください。

ポート8000で別のサーバーが起動している場合は、先に停止してください。

ターミナル1で以下を実行します。

```bash
(
    set -e

    TEST_DIR="$(mktemp -d)"
    chmod 700 "$TEST_DIR"
    mkdir -m 700 "$TEST_DIR/sessions"

    export DB_PATH="$TEST_DIR/app.sqlite"
    export SESSION_SAVE_PATH="$TEST_DIR/sessions"

    php database/init.php
    php -S localhost:8000
)
```

別のターミナルで以下を実行します。

```bash
php todo/tests/test_todo.php
php todo/tests/test_validation.php
php todo/tests/test_input.php
```

テスト終了後はサーバーを停止してください。
この手順で作成した一時環境は自動削除されません。

### DB・永続化テスト

以下のテストは専用の一時DBを自動作成し、終了時に後片付けを行います。
事前にPHPサーバーを起動する必要はありません。

```bash
php todo/tests/test_repository.php
php todo/tests/test_persistence.php
```

### 基本機能のテスト結果（2026年12月13日時点）

| テスト | 成功 | 失敗 |
| --- | ---: | ---: |
| 基本機能 | 18 | 0 |
| 入力値・セキュリティ | 26 | 0 |
| 入力形式・改行処理 | 14 | 0 |
| DB操作・所有者確認 | 35 | 0 |
| HTTP永続化 | 19 | 0 |
| 合計 | 112 | 0 |

## 現在の実装について

- タスクは共通SQLiteデータベースに保存する
- 共通匿名セッションによってユーザーを識別する
- PHPサーバーの再起動後も保存データを利用できる
- 匿名セッションの有効期限は最終利用から30日
- 旧セッションに保存されたタスクの移行・削除は行わない
- 旧セッションのタスクは新しいToDo画面には表示されない
- ホーム画面との画面遷移は実装済み
- 共通DBを通じて各担当機能と連携する
- 完了済みタスクはホームのおすすめ行動から除外する

## 今後の対応

- AIステップ・学習結果とタスク完了状態の自動連動
- 本番環境での動作確認
- アプリ全体の運用・監視方針への対応
- 公開運用前のセキュリティ検証

## ホーム画面向けタスク取得

ホーム画面では、登録済みの未完了タスクを最大3件取得できる。

リポジトリ直下のhome.phpから利用する場合：

```php
require_once __DIR__ . '/common/user.php';
require_once __DIR__ . '/todo/repository.php';

$userId = getCurrentUserId();
$previewTasks = todoGetPreviewTasks($userId);
```

ユーザーIDはサーバー側の共通セッションから取得する。
共通セッションの初期化はHTML出力前に行い、
既存のセッション処理との統合は①担当者と確認する。

URLやフォームから取得したユーザーIDは使用しない。

取得項目：

| 項目 | 内容 |
|---|---|
| id | タスクID |
| title | タスク名 |
| deadline | 締切のUnixタイムスタンプ（未設定はNULL） |
| priority | high / medium / low |
| status | pending / in_progress |

取得条件：

- 現在のユーザー本人のタスクのみ
- 完了済み・論理削除済みのタスクを除外
- 優先度の高い順
- 同じ優先度では締切の早い順
- 締切未設定は同じ優先度の最後
- 条件が同じ場合は登録順
- 最大3件、該当なしの場合は空配列

画面出力時はhtmlspecialcharsによるエスケープを行う。
締切の表示にはAsia/Tokyoを使用する。

ホーム画面への組み込みや表示順の最終決定は
①担当者と確認した上で行う。
既存のToDo一覧取得処理には影響しない。

専用テスト：

```bash
php todo/tests/test_preview.php
```


## タスク完了・進捗連携

- 完了時はcompleted、未完了に戻す場合はpendingを設定する。
- 完了済みタスクもToDo一覧に保持する。
- 状態変更と進捗履歴を同一トランザクションで保存する。
- 保存失敗時は両方をロールバックする。
- 同一状態への操作では履歴を追加しない。
- 完了済みタスクはホームのおすすめ行動から除外する。
- AIステップ自体の状態は変更しない。
- 完了・未完了の切り替えによって既存の行動計画や学習履歴を削除しない。
- 未完了タスクには「行動提案」を表示する。
- 完了済みで計画がある場合は「計画を確認」を表示する。
- 完了済みで計画がない場合は「計画なし」を表示し、操作不可とする。
- 計画の有無はToDo一覧の取得SQL内でEXISTSを使用して判定する。
- POST限定、CSRF検証、所有者確認を行う。

### 追加テスト

    php todo/tests/test_completion.php
    php database/tests/test_notify_repository.php

### 検証結果（2026年12月17日）

| 検証項目 | 成功 | 失敗 |
| --- | ---: | ---: |
| タスク完了・進捗・計画連携 | 46 | 0 |
| 通知・進捗管理 | 60 | 0 |
| ブラウザ動作確認 | 11 | 0 |
| HTTPセキュリティ検証 | 13 | 0 |
| 合計 | 130 | 0 |

独立した一時DBとセッションで検証した。
ホーム連携は手動登録した計画を使用した。
実際のGemini通信と本番環境での検証は未実施。


## 最新の統合テスト結果（2026年12月17日）

| テスト | 成功 | 失敗 |
|---|---:|---:|
| 基本機能 | 18 | 0 |
| 入力値・セキュリティ | 37 | 0 |
| 入力形式・改行処理 | 14 | 0 |
| DB操作・所有者確認 | 35 | 0 |
| HTTP永続化 | 19 | 0 |
| ホーム向けタスク取得 | 16 | 0 |
| タスク完了・進捗・計画連携 | 46 | 0 |
| 合計 | 185 | 0 |

上記はToDoの自動テスト7ファイルの検証件数。
通知リポジトリやブラウザでの確認件数は含めない。
実際のGemini API通信および本番環境での動作は未検証。
