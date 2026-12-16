# 共通データベース設計書

- 作成日：2026-12-10
- 最終更新日：2026-12-13
- 関連Issue：#13、#1、#22、#24、#26、#27、#28
- 状態：共通DB Version 3・匿名セッション・②ToDo連携実装済み
- 関連ドキュメント：[チームで統一する事項](decisions.md)

共通DBの設計・実装を段階的に進める。
現在は共通接続・初期化・スキーマ更新処理、10テーブルおよび匿名セッションによるユーザー識別処理を実装している。
各担当間の連携仕様および一部のテーブル仕様には未確定事項を含む。

## 実装状況

| 対象 | 状態 |
|---|---|
| 共通DB接続処理 | 実装済み |
| CLI専用初期化処理 | 実装済み |
| CLI専用スキーマ更新処理 | 実装済み |
| users | 実装済み |
| tasks | 実装済み |
| task_info | 実装済み（各機能との接続前） |
| collect_log | 実装済み（各機能との接続前） |
| task_plans | 実装済み（各機能との接続前） |
| task_steps | 実装済み（各機能との接続前） |
| notifications | 実装済み（⑥との接続前） |
| progress_history | 実装済み（⑥との接続前） |
| learning_contents | 暫定仕様を実装済み（⑤との接続前） |
| learning_history | 暫定仕様を実装済み（⑤との接続前） |
| 匿名セッション基盤 | 実装済み |
| 各機能のセッション共通化 | ②ToDo実装済み・その他未実装 |
| 各機能とのDB連携 | ②ToDo実装済み・その他未実装 |
| 既存データの移行 | 未実施 |

実際のスキーマは [schema.sql](../database/schema.sql)、
利用方法は [database/README.md](../database/README.md) を参照する。

## 1. 基本方針

- データベースにはSQLiteを使用し、PHPのPDOで接続する。
- 各担当で個別にタスクを管理せず、共通のtasksテーブルを使用する。
- ③の既存SQLiteの構造および①④の連携仕様を可能な限り維持する。
- DB接続・初期化処理を共通化し、各担当の実装負担を減らす。
- 追加のフレームワークや外部ライブラリは使用しない。
- 各担当の既存コードは、担当者と相談した上で変更する。

## 2. 共通仕様

| 項目 | 提案内容 |
|---|---|
| DB | SQLite |
| 接続方法 | PDO（pdo_sqlite） |
| 文字コード | UTF-8 |
| テーブル・カラム名 | snake_case |
| タスク・ステップID | INTEGER |
| 日時 | Unixタイムスタンプ（INTEGER、秒単位） |
| 締切日 | 日本時間の日付として管理 |
| 日時の表示 | Asia/Tokyo |
| 真偽値 | INTEGER（0 / 1） |
| 外部キー制約 | 有効 |
| SQL実行 | プリペアドステートメント |

締切日は指定日の日本時間午前0時を表すUnixタイムスタンプとして保存する案とする。期限の判定は時刻ではなく日付単位で行う。

SQLiteの型特性を考慮し、必要な項目についてはCHECK制約およびPHP側の入力値検証を行う。

## 3. テーブル設計

以下はVersion 3で実装済みのテーブル設計であり、一部に暫定仕様を含む。

PKは主キー、FKは外部キーを表す。NOT NULLまたはPKの指定がない項目は、原則としてNULLを許容する案とする。

### 3.1 users（ユーザー管理）

匿名セッション方式によるユーザー識別に使用する。
テーブルおよび共通セッションとの連携処理は実装済みである。②ToDoとの接続は実装済みであり、その他の機能との接続は今後実装する。

| カラム | 型 | 制約・用途 |
|---|---|---|
| id | INTEGER | PK、AUTOINCREMENT |
| created_at | INTEGER | NOT NULL、作成日時 |

ログイン画面やパスワード管理は現時点では対象外とする。

### 3.2 tasks（共通タスク）

②のToDoと③のAI情報収集で共通利用する。既存の③のid、title、memoを維持する。

| カラム | 型 | 制約・用途 |
|---|---|---|
| id | INTEGER | PK、AUTOINCREMENT |
| user_id | INTEGER | FK → users.id、NOT NULL |
| title | TEXT | NOT NULL、タスク名 |
| memo | TEXT | タスクの詳細・目的 |
| deadline | INTEGER | NULL可、締切日 |
| priority | TEXT | NOT NULL、初期値medium |
| status | TEXT | NOT NULL、初期値pending |
| created_at | INTEGER | NOT NULL、登録日時 |
| updated_at | INTEGER | NOT NULL、更新日時 |
| deleted_at | INTEGER | NULL可、論理削除日時 |

priority：high / medium / low

status：pending / in_progress / completed（⑥との確認後に確定）

②の既存実装で使用しているdescriptionは、DB上ではmemoに対応させる。

titleは必須・最大200、memoは最大2000とし、既存の②のUTF-16コード単位による文字数検証を維持する。

user_idは匿名セッション方式によるユーザー識別に使用する。
deleted_atは論理削除に使用する。

実装済みのDB制約は以下のとおり。

- titleはSQLiteのlength(trim(title))で1〜200文字とする。その他の空白文字や文字数の検証はPHP側でも行う。
- memoはNULLまたはSQLiteのlength関数で2000文字以下とする。
- priorityおよびstatusは定義された値のみを許容する。
- 日時カラムは整数型で保存する。
- user_idには外部キー制約を設定する。
- タスクが存在するユーザーの物理削除はON DELETE RESTRICTで制限する。
- user_id、deleted_atに複合インデックスを設定する。

SQLiteのlength関数とPHP側のUTF-16コード単位による文字数検証は異なるため、各機能との連携時にもPHP側で入力値を検証する。

statusの許容値は現時点の実装に反映しているが、進捗管理との連携仕様は⑥と確認する。

### 3.3 task_info（AI情報収集結果）

③の既存テーブルを利用する。

| カラム | 型 | 制約・用途 |
|---|---|---|
| id | INTEGER | PK、AUTOINCREMENT |
| task_id | INTEGER | FK → tasks.id、NOT NULL |
| summary | TEXT | 収集結果の要約 |
| key_points | TEXT | 要点（JSON） |
| first_step | TEXT | 最初の一歩 |
| sources | TEXT | 情報源（JSON） |
| collected_at | INTEGER | NOT NULL、収集日時 |

既存のカラム名を維持する。collected_atは共通DBではINTEGERとして実装する。

同じタスクに対する複数回の収集結果を保持できる構造とする。

最新の収集結果を取得する際は、collected_atとidを使用して順序を確定する。

ホームに表示する最初の一歩は④のtask_stepsに一本化し、③のfirst_stepは④のAI生成時の参考情報として使用する案とする。③④間の確認後に確定する。

### 3.4 collect_log（AI情報収集の実行間隔管理）

③の既存テーブルを利用する。

| カラム | 型 | 制約・用途 |
|---|---|---|
| task_id | INTEGER | PK、FK → tasks.id |
| last_at | INTEGER | NOT NULL、最終実行記録日時 |

現在の実行間隔制限を維持する。

タスクの存在・所有者を確認した上で、実行間隔の判定と更新を一体として処理する。

定期収集への適用や失敗時の扱いは③と確認する。

### 3.5 task_plans（行動計画）

④の提案に基づき、タスクごとの行動計画を保存する。

| カラム | 型 | 制約・用途 |
|---|---|---|
| id | INTEGER | PK、AUTOINCREMENT |
| task_id | INTEGER | FK → tasks.id、NOT NULL |
| direction | TEXT | NOT NULL、今後の方針（1〜300文字） |
| created_at | INTEGER | NOT NULL、作成日時 |

再生成時は新しい計画とステップを登録し、旧計画と旧ステップを保持する。ホームでは最新計画のみを提案対象とする。最新計画の判定はcreated_at DESC, id DESCとする案とする。

### 3.6 task_steps（細分化された行動）

④が生成したステップを保存し、①⑤⑥との連携に使用する。

| カラム | 型 | 制約・用途 |
|---|---|---|
| id | INTEGER | PK、AUTOINCREMENT |
| plan_id | INTEGER | FK → task_plans.id、NOT NULL |
| title | TEXT | NOT NULL、ステップ名 |
| step_order | INTEGER | NOT NULL、実行順序 |
| minutes | INTEGER | NOT NULL、予定所要時間 |
| remaining_minutes | INTEGER | NULL可、残り時間 |
| type | TEXT | NOT NULL、行動の種類 |
| reason | TEXT | 提案理由 |
| status | TEXT | NOT NULL、初期値new |
| created_at | INTEGER | NOT NULL |
| updated_at | INTEGER | NOT NULL |

type：read / quiz / write / choose

status：new / in_progress / completed

step_orderは1以上、minutesは1〜120の整数、remaining_minutesはNULLまたは0以上かつminutes以下とする。type・status・数値範囲にはCHECK制約を設定し、UNIQUE(plan_id, step_order)で計画内の順序の重複を防止する。

①④の合意済み連携仕様に合わせ、idをstep_id、titleをstep_titleとして返す。reasonは返却時に文字列とする。

in_progressの場合はremaining_minutesをminutesとして返し、NULLの場合は予定所要時間のminutesを使用する。残り時間の更新方法は④⑤⑥と確認する。

completedのステップはホームのおすすめ行動の対象外とする。

directionはtask_plansに保存し、first_step_reasonはステップごとのreasonに置き換える。

現時点ではtask_idを直接保持せずtask_plans経由で取得する。正式な仕様は④に確認する。両方を保持する場合は所属タスクの一致を保証する。全ステップ完了時のタスクの状態更新は⑤⑥と確認する。

### 3.7 notifications（通知管理）

Version 3で実装済み。⑥との接続は未実装。

| カラム | 型 | 制約・用途 |
|---|---|---|
| id | TEXT | PK、NOT NULL、空文字不可 |
| user_id | INTEGER | FK → users.id、NOT NULL |
| task_id | INTEGER | FK → tasks.id、NULL可 |
| title | TEXT | NOT NULL、空文字不可 |
| summary | TEXT | NOT NULL、空文字不可 |
| source_type | TEXT | 通知元、NULL可 |
| target_url | TEXT | 遷移先、NULL可 |
| is_read | INTEGER | NOT NULL、0または1、初期値0 |
| created_at | INTEGER | NOT NULL、通知日時 |

task_idが存在する場合は、通知とタスクの所有者を一致させる。

APIでのboolean変換、日時の返却形式、
source_typeの値、target_urlの安全性検証は⑥と確認する。

### 3.8 progress_history（進捗履歴）

Version 3で実装済み。⑥との接続は未実装。

| カラム | 型 | 制約・用途 |
|---|---|---|
| id | INTEGER | PK、AUTOINCREMENT |
| task_id | INTEGER | FK → tasks.id、NOT NULL |
| step_id | INTEGER | FK → task_steps.id、NULL可 |
| title | TEXT | NOT NULL、空文字不可 |
| status | TEXT | NOT NULL、pending/in_progress/completed |
| source_type | TEXT | 記録対象の種類、NULL可 |
| note | TEXT | 補足情報、NULL可 |
| recorded_at | INTEGER | NOT NULL、記録日時 |

step_idが存在する場合は、対象タスクへの所属を確認する。

現在の状態はtasksまたはtask_stepsで管理し、
progress_historyは変更履歴として扱う。

task_stepsのnewを履歴上のpendingに対応させる案は暫定とする。
既存JSONのitem_idとAPIのtask_idの対応も⑥と確認する。

### 3.9 learning_contents（学習コンテンツ）

Version 3で暫定仕様を実装済み。⑤との接続は未実装。

| カラム | 型 | 制約・用途 |
|---|---|---|
| id | INTEGER | PK、AUTOINCREMENT |
| step_id | INTEGER | FK → task_steps.id、NULL可 |
| title | TEXT | NOT NULL、空文字不可 |
| content_type | TEXT | NOT NULL、空文字不可 |
| content | TEXT | NOT NULL、空文字不可 |
| created_at | INTEGER | NOT NULL、作成日時 |

step_idがNULLの場合は共通教材とする。
ステップに紐づく場合は、関連タスクの所有者の個人教材とする。

教材の種類と内部データ形式は⑤と確認する。

### 3.10 learning_history（学習履歴）

Version 3で暫定仕様を実装済み。⑤との接続は未実装。

| カラム | 型 | 制約・用途 |
|---|---|---|
| id | INTEGER | PK、AUTOINCREMENT |
| user_id | INTEGER | FK → users.id、NOT NULL |
| content_id | INTEGER | FK → learning_contents.id、NOT NULL |
| result | TEXT | 学習結果、NULL可 |
| elapsed_seconds | INTEGER | NULLまたは0以上の整数 |
| started_at | INTEGER | NOT NULL、開始日時 |
| completed_at | INTEGER | NULL可、開始日時以上 |

個人教材の学習履歴は関連タスクの所有者に限定する。
共通教材は複数ユーザーが利用できる。

学習結果の内部形式は固定せず、
progress_historyとの連携方法を含めて⑤⑥と確認する。

### 3.11 Version 3の整合性制約

追加4テーブルの外部キーはON DELETE RESTRICTとする。
日時は整数のUnixタイムスタンプで保存する。

文字列の必須項目はNOT NULLとlength(trim(...))で確認する。
厳密な文字列型やUnicode空白、内部形式の検証はPHP側で行う。

10個のトリガーで以下の整合性を維持する。

| 対象 | 制約 |
|---|---|
| notifications | 関連タスクと所有者の一致 |
| progress_history | ステップとタスクの所属関係 |
| learning_history | 個人教材と学習者の所有者関係 |
| tasks | user_idの変更禁止 |
| task_plans | task_idの変更禁止 |
| task_steps | plan_idの変更禁止 |
| learning_contents | 学習履歴がある場合のstep_id変更禁止 |

タスク・計画・ステップの所属変更は禁止する。
学習履歴のない教材については所属変更を許容する。

通常のタスク編集、計画更新、ステップ完了、
所属を変更しない教材編集、論理削除は許容する。

所属変更禁止と物理削除制限は暫定仕様とする。
DBのトリガーは読み取り時のアクセス権限やCSRFを保証しない。

## 4. ER図（暫定）

```mermaid
erDiagram
    users ||--o{ tasks : owns
    users ||--o{ notifications : receives
    users ||--o{ learning_history : records
    tasks ||--o{ task_info : has
    tasks ||--o| collect_log : tracks
    tasks ||--o{ task_plans : has
    task_plans ||--o{ task_steps : contains
    tasks o|--o{ notifications : relates
    tasks ||--o{ progress_history : records
    task_steps o|--o{ progress_history : relates
    task_steps o|--o{ learning_contents : provides
    learning_contents ||--o{ learning_history : records
```

users、notifications、progress_history、学習関連テーブルの詳細は担当者との確認後に確定する。

ER図ではtask_stepsの所属タスクをtask_plans経由で表す。task_idの直接保持については④と確認中とする。

## 5. ユーザー識別・データ分離

ログイン機能を新規実装せず、PHPセッションによる匿名ユーザー識別基盤を実装する（Issue #24）。

- サーバー側でユーザーIDを生成・管理する。
- 各担当で共通のセッション初期化処理を使用する。
- クライアントから渡されたユーザーIDを信用しない。
- データの取得・更新・削除時に所有者を確認する。
- 子テーブルについても関連タスクなどを通じて所有者を確認する。
- セッションIDそのものをアプリケーションのDBやログに保存しない。
- 状態を変更するブラウザからのリクエストにはCSRF対策を行う。
- 定期実行処理はCLI専用とし、ブラウザからの操作と区別する。

### 5.1 共通セッション基盤の実装仕様

| 項目 | 実装内容 |
|---|---|
| セッション名 | FIRSTSTEPSESSION |
| 保存方式 | PHPファイルセッション |
| 保存先 | 環境変数SESSION_SAVE_PATH |
| 保存先の配置 | リポジトリおよびWeb公開範囲外 |
| 保存先の権限 | 700 |
| 有効期限 | 最終利用から30日（2592000秒） |
| 期限更新 | 継続利用時に延長 |
| Cookie Path | / |
| Cookie Domain | 指定なし |
| HttpOnly | 有効 |
| SameSite | Lax |
| Secure | HTTPS判定時に有効 |
| Strict Mode | 有効 |
| 共通ユーザー識別関数 | getCurrentUserId() |

common/session.phpでセッションの設定・初期化・Cookie更新を行い、common/user.phpでユーザー登録・識別・有効期限判定を行う。

セッションにはuser_id、created_at、last_activity_atを整数型で保持する。

有効期限はGCの実行状況に依存せず、最終利用日時から判定する。

期限切れ、不正なセッション情報、DBに存在しないユーザーIDが検出された場合は、セッション情報を消去してIDを再発行し、新しい匿名ユーザーを登録する。

以前のユーザーや関連データは自動削除しない。

ユーザー識別処理は画面出力およびPDOトランザクションの開始前に実行する。

共通処理の外で開始されたセッションは使用せず、各機能で独自のセッション再開始やID変更を行わない。

共通処理ではconfig/env.phpを通じてリポジトリ直下の.envを読み込む。実行環境で設定済みの環境変数を優先する。

詳細な利用方法と制約は [common/README.md](../common/README.md) を参照する。

### 5.2 既存機能との統合・残課題

②ToDoは共通セッションに接続済みである。①およびその他の担当機能との統合方法は別途確認する。

各機能の所有者確認・CSRF対策は、共通セッション基盤とは別に実装する。

DBへのユーザー登録とセッションファイルへの保存は単一のトランザクションではない。

実際のHTTPS通信、リバースプロキシ環境でのHTTPS判定、同時アクセス時のセッションID再発行に関する競合は、今後の検証事項とする。

匿名セッション方式では、Cookieの削除、セッションの有効期限切れ、別端末からのアクセス時に、既存データにアクセスできなくなる場合がある。

セッション消失後のデータ保持期間や削除方法については別途検討する。

複数ユーザー向けの公開運用は、必要なアクセス制御が実装されてから行う。

## 6. データの整合性

### 6.1 外部キー・制約

- PDO接続時にPRAGMA foreign_keys = ONを設定する。
- 必須項目、列挙値、数値範囲などを検証する。
- タスク・計画・ステップの所属関係を確認し、進捗履歴のtask_idとstep_idの所属タスクが一致することを確認する。
- 通知と関連タスクの所有者が一致することを確認する。
- 学習コンテンツ・履歴へのアクセス権限を確認する。
- JSON形式で保存する項目については形式を検証する。

複数テーブル間の所属関係については、外部キーだけでは保証できない場合があるため、複合外部キーや共通処理による検証を検討する。

### 6.2 削除方法

履歴保持のため、tasks.deleted_atを使用した論理削除を採用する。

ToDo一覧、ホーム、AI情報収集、行動提案などの通常処理では、deleted_at IS NULLを条件として削除済みタスクを除外する。

②ToDoの論理削除処理および取得条件は実装済みであり、その他の機能はDB連携時に対応する。

関連通知・履歴の扱い、データの保持期間、完全削除方法はチームで確認する。

物理削除時の外部キーの動作（RESTRICT、CASCADE、SET NULLなど）についても、関連データの保持方針に合わせて決定する。

### 6.3 トランザクション

複数のデータを同時に更新する処理では、必要に応じてトランザクションを使用する。

対象例：

- 行動計画と複数ステップの一括登録・再生成
- 進捗状態と履歴の更新
- 学習結果と進捗の更新
- AI情報収集の実行間隔の判定・更新

外部AI APIの応答待ち中は、DBの書き込みトランザクションを保持しない。

AI情報収集の完了時にも、対象タスクが有効であることを確認する。

### 6.4 インデックス候補

| テーブル | 対象カラム |
|---|---|
| tasks | user_id, deleted_at |
| task_info | task_id, collected_at DESC, id DESC |
| task_plans | task_id, created_at DESC, id DESC |
| task_steps | plan_id, step_order（UNIQUE制約で対応） |
| notifications | user_id, is_read, created_at |
| progress_history | task_id, recorded_at |
| learning_history | user_id, started_at |

実際の検索条件や外部キーを考慮し、必要なインデックスを設定する。

### 6.5 Version 3の追加インデックス

| インデックス | 対象カラム |
|---|---|
| idx_notifications_user_read | user_id, is_read, created_at DESC |
| idx_notifications_task | task_id |
| idx_progress_history_task | task_id, recorded_at DESC, id DESC |
| idx_progress_history_step | step_id |
| idx_learning_contents_step | step_id |
| idx_learning_history_user | user_id, started_at DESC, id DESC |
| idx_learning_history_content | content_id |

上記7インデックスは実装済みである。

## 7. DBの配置・接続・初期化


### 7.1 ディレクトリ構成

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
- schema.sql：テーブル・制約・インデックスの定義
- init.php：CLI専用の初期化処理
- README.md：共通DBの設定・初期化・接続方法
- tests/：DB関連テスト

migrate.phpはCLI専用の更新処理とし、migrations/でバージョンごとの更新SQLを管理する。

既存の各担当のディレクトリ構成は維持する。



### 7.2 DBファイルの管理

実際のSQLiteファイルは、リポジトリおよびWeb公開範囲の外に配置する。

保存先は環境変数DB_PATHで指定する。
DB_PATHには絶対パスを使用し、特定の開発者の環境に依存しない構成とする。

DBの保存用ディレクトリは、必要な実行ユーザーのみがアクセスできるように管理する。

共通接続処理では、保存先の確認、リポジトリ内への配置拒否、Web実行時の公開範囲内への配置拒否、DBファイルのシンボリックリンクの拒否を行う。

.gitignoreでは*.sqlite、*.sqlite3、*.dbに加え、それぞれのjournal、wal、shmファイルを除外する。

DBファイルやバックアップ、実データを含むテストファイルはGit管理の対象外とする。

環境変数の設定例は.env.exampleに記載する。
共通DB接続処理では共通環境ローダーによる.envファイルの自動読み込みを行う。


### 7.3 共通接続処理

共通接続関数にはdatabase/connection.phpのgetCommonPdo()を使用する。

③の既存実装のgetPdo()との関数名の重複を避けるため、異なる関数名を採用する。

共通接続処理の仕様は以下のとおり。

| 項目 | 設定 |
|---|---|
| エラーモード | PDO::ERRMODE_EXCEPTION |
| 取得形式 | PDO::FETCH_ASSOC |
| 外部キー制約 | PRAGMA foreign_keys = ON |
| ロック待機時間 | 5000ms |
| DBのオープン方法 | 読み書き専用のオープンフラグを使用し、新規作成を許可しない |
| 接続の再利用 | 同一実行内でPDOインスタンスを再利用 |
| スキーマ確認 | user_versionおよび必須テーブルの存在を確認 |

DB_PATHは実行開始前に設定し、同一実行内では変更しない。

接続時に外部キー制約が有効になっていることを確認する。

接続エラー時にはDBの保存先や内部情報を利用者に表示しない。
各担当の画面やAPIで適切に例外処理を行う。

既存のproject/db.phpは今回変更せず、③との連携時に共通DBへの移行方法を確認する。


### 7.4 初期化・スキーマ更新

新規DBまたはVersion 3のDBの場合は、DB_PATHを設定した上で、リポジトリのルートから以下のコマンドを実行する。
Version 1・2の既存DBの場合は初期化を実行せず、下記の更新手順へ進む。

```bash
php database/init.php
```

初期化処理の仕様は以下のとおり。

- CLIからのみ実行可能とする。
- 新規DBファイルは排他的に作成する。
- 新規ファイルのアクセス権限を制限する。
- スキーマの作成とバージョンの設定はトランザクション内で行う。
- 初期化に失敗した場合はロールバックし、今回新規作成したDBファイルの削除を試みる。
- 初期化済みのDBは削除・上書きしない。
- ダミーデータの自動登録は行わない。
- 通常の接続処理ではDBの新規作成やスキーマ変更を行わない。

スキーマバージョンはPRAGMA user_versionで管理する。

現在のスキーマバージョンは3とし、実装済みの10テーブルを対象とする。

既存DBのスキーマバージョンが一致しない場合や必須テーブルが存在しない場合は、接続を拒否する。

既存のVersion 1またはVersion 2の共通DBを使用する場合は、
アプリケーションを停止し、バックアップを取得してから、
同じDB_PATHを指定して以下を実行する。

```bash
php database/migrate.php
```

新規DBはVersion 3として初期化されるため、
マイグレーションは不要。

更新処理はBEGIN IMMEDIATEによるトランザクション内で行う。
外部キーとDB整合性を確認してからコミットし、
失敗時はロールバックする。

未対応バージョンや必須テーブルが欠損したDBの更新は拒否する。
通常接続時の自動更新は行わない。
Version 1から3への更新では、2段階の更新を同一トランザクションで実行する。
自動バックアップは行わないため、更新前に実行者が取得する。

環境構築手順はdatabase/README.mdおよび.env.exampleを参照する。

## 8. 既存実装との連携・移行

| 担当 | 現在の保存方法・構造 | 対応方針 |
|---|---|---|
| ①ホーム | ダミーデータ・セッション | 共通DBおよび④の提案データを参照 |
| ②ToDo | 共通SQLite DB（tasks） | 共通匿名セッションとの連携・永続化実装済み |
| ③AI情報収集 | SQLite | 既存テーブルを共通DBへ統合 |
| ④AI行動提案 | PHPダミーデータ | task_plans・task_stepsから取得 |
| ⑤学習 | 詳細未確認 | 担当者の要件に合わせて設計 |
| ⑥通知・進捗 | JSON | 共通DBからの取得・保存に変更 |

### 8.1 データ移行

既存のSQLite、JSON、セッションデータについては、保持が必要なデータがあるか担当者に確認する。

移行が必要な場合は安全な方法でバックアップを取得し、既存ID・関連データ・日時形式などの整合性を確認する。

日時の変換時には、既存データがどのタイムゾーンで保存されているかを確認する。

動作確認用データのみの場合は、担当者の了承を得た上で新しい共通DBを初期化する方法も検討する。

既存データを無断で削除したり、所有者を確認せずに特定のユーザーへ割り当てたりしない。

### 8.2 既存連携仕様の維持

①④の返却形式は維持する方針とする。④からfind_recommended_steps(int $user_id, int $free_time_minutes, string $ride_style)への変更提案があり、user_idはサーバー側のセッションから取得する。関数仕様の正式な更新は④がdecisions.mdのAPI・連携の取り決めに反映する。

空き時間は現時点ではDBに保存せず、関数への入力値として扱う。

現在の①④の実装には、空き時間の範囲やステップの抽出方法に違いがあるため、必要に応じて担当者間で調整する。

⑥の既存実装で使用されているタスクのminutesについては、元のタスクの所要時間なのか、ステップの所要時間なのかを確認する。重複した時間管理は可能な限り避ける。

## 9. 実装・テスト方針

共通DBの設計・実装は以下の順序を基本として段階的に進める。

Issue #22では、共通DB接続・初期化処理およびusers・tasksテーブルを実装した。

Issue #24では、匿名セッションによるユーザー識別基盤を実装した。

Issue #26では、②ToDoリストを共通DBおよび匿名セッション基盤に接続した。

- タスクIDはDBが発行する正の整数とする。
- ユーザーIDはgetCurrentUserId()から取得する。
- タスクの取得・編集・削除では所有者と論理削除状態を確認する。
- 締切は日本時間の午前0時を基準としたUNIXタイムスタンプとして保存する。
- 詳細および締切の未設定値はNULLとして保存する。
- 新規登録時の進捗状態はpendingとし、編集時は既存の状態を維持する。
- 削除時はdeleted_atとupdated_atを更新する。
- 旧セッション内のタスクの移行・削除は行わない。
- ToDoの自動テスト112件が成功し、失敗0件を確認した。

他の担当機能との接続および所有者確認は後続のIssue・PRで対応する。公開運用前の追加セキュリティ検証はIssue #25で管理する。

1. 共通DB接続・初期化処理
2. ユーザー識別および共通タスク管理
3. ②③の共通DBへの接続
4. ④の行動提案データとの連携
5. ①⑤⑥との連携

各担当の進捗や要件に応じて実装順序を調整する。

設計、共通基盤、各担当の機能連携は原則として別のPRに分ける。

### テスト項目

- DB接続・初期化・再初期化
- 共通セッションの初期化・保存先・Cookie設定
- 匿名ユーザーの新規登録・継続利用・利用者分離
- セッションの有効期限・異常値・期限切れ後の再登録
- Web公開範囲内の保存先拒否・HTTPS想定時のSecure属性
- タスクの登録・取得・更新・削除
- 外部キー・入力制約
- ユーザー間のデータ分離
- 不正なタスクID・ステップIDの拒否
- 削除済みデータの扱い
- トランザクション・ロールバック
- 同時更新時の整合性
- 既存データの移行
- 計画の再生成・最新計画の取得・旧ステップと履歴の保持
- 計画内の順序重複・残り時間の範囲制約・NULL時の補完
- 既存機能の回帰テスト

テストには専用の一時DBを使用する。セッションのテストでは専用の一時保存先を使用する。

共通セッション基盤の自動テストは116件成功、失敗0件を確認済みである。

HTTPSの検証はサーバー変数による模擬検証であり、実際のTLS通信は未検証である。

### Issue #27の実装・検証結果

- Version 1から2へのマイグレーションを実装した。
- ③④向けの4テーブルを追加した。
- 追加テーブルの外部キー削除制約はRESTRICTとする。
- key_points・sourcesはJSON配列またはNULLとする。
- directionは1〜300文字、ステップのtitleは1〜100文字とする。
- reasonは200文字以下またはNULLとする。
- remaining_minutesはNULLまたは0〜minutesとする。
- 最新の収集結果・計画は日時とIDの降順で判定する。
- task_stepsの所属タスクは暫定的にplan_id経由で取得する。
- DB関連自動テスト194件成功、失敗0件を確認した。
- 各担当機能との接続および担当者による仕様確認は未完了。
- 他担当の既存DBや通常の開発用DBは更新していない。

### Issue #28の実装・検証結果

- ⑤⑥向け4テーブルを追加し、全10テーブル構成とした。
- Version 1から3、Version 2から3への更新を実装した。
- 連続更新は同一トランザクションで実行する。
- 7インデックスと10トリガーを追加した。
- DB関連自動テスト303件成功、失敗0件を確認した。
- 全26テストファイル、613件成功、失敗0件を確認した。
- 既存データ・採番情報の保持とロールバックを確認した。
- 新規DBと更新済みDBのスキーマ一致を確認した。
- 通常の開発用DBの更新は実施していない。
- ③④⑤⑥の実接続、API権限確認、同時アクセスは未検証。
- 共通教材と所属変更制限は担当者との確認が必要。

## 10. チームで確認する事項

| 確認事項 | 関連担当 |
|---|---|
| SQLite・PDOの利用方法の共有 | 全員 |
| 匿名セッション基盤の仕様共有・各機能との統合 | 全員 |
| DBの配置・環境設定の共有 | 全員 |
| 論理削除後の履歴保持・完全削除方法 | 全員 |
| 既存SQLiteの移行 | ③ |
| 情報収集の実行間隔・失敗時の扱い | ③ |
| task_steps.task_idの直接保持・最新計画の判定方法 | ④ |
| ③のfirst_stepと④のステップの役割分担 | ③④ |
| ステップの残り時間の更新方法・再生成時の進捗の扱い | ④⑤⑥ |
| 全ステップ完了時のタスク状態更新 | ④⑤⑥ |
| 学習コンテンツ・学習履歴の構造 | ⑤ |
| 進捗管理の単位・所要時間 | ⑤⑥ |
| 通知・履歴の既存データ形式 | ⑥ |
| ホームでの登録済みToDoの表示 | ①② |

未確定事項は各担当者の確認後に決定し、本ドキュメントに反映する。

## 11. 変更履歴

| 日付 | 内容 |
|---|---|
| 2026-12-10 | 共通データベース設計案を作成 |
| 2026-12-11 | ④のレビューを反映し、行動計画・再生成・ステップ制約の設計案を更新 |
| 2026-12-11 | 共通DB基盤の実装（#22）に伴い、users・tasksの制約、接続・初期化仕様、環境設定および実装状況を更新 |
| 2026-12-13 | 匿名セッション基盤の実装（#24）に伴い、ユーザー識別・有効期限・Cookie・保存先・テスト仕様および実装状況を更新 |
| 2026-12-13 | ②ToDoの共通DB・匿名セッション連携（#26）に伴い、永続化・所有者確認・論理削除および実装状況を更新 |
| 2026-12-13 | ③④向けテーブルとVersion 2へのマイグレーションを実装（#27） |
| 2026-12-13 | ⑤⑥向けテーブルとVersion 3へのマイグレーションを実装（#28） |
