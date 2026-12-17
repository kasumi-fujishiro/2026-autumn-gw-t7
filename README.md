# 2026-autumn-gw-t7

> **コンセプト：最初の一歩を、AIが準備する。**

ToDoリストにやりたいことややるべきことを登録すると、AIが関連情報を自動で収集し、今後の進め方や具体的な行動を提案・通知する。
ユーザーは空き時間を入力することで、その時間内にできることに取り組める。

## アプリの起動方法（macOS・Linux）

PHP 8.4以降を推奨する。

VS Codeでリポジトリを開き、ターミナルから以下を実行する。

```bash
mkdir -p -m 700 "$HOME/Desktop/2026-autumn-gw-t7-data/sessions"
chmod 700 "$HOME/Desktop/2026-autumn-gw-t7-data/sessions"

export DB_PATH="$HOME/Desktop/2026-autumn-gw-t7-data/app.sqlite"
export SESSION_SAVE_PATH="$HOME/Desktop/2026-autumn-gw-t7-data/sessions"
export GEMINI_API_KEY=""

php database/init.php && php -S localhost:8000 -t .
```

ブラウザのアドレスバーに以下のURLを入力する。

`http://localhost:8000/front.php`

終了する場合はターミナルで Control+C を押す。

### 各機能のURL

| 機能 | URL |
|---|---|
| タイトル | http://localhost:8000/front.php |
| ホーム | http://localhost:8000/home.php |
| ToDo | http://localhost:8000/todo/ |
| AI行動提案 | http://localhost:8000/ai-suggest/ |
| 進捗・通知 | http://localhost:8000/progress.php |

### 注意事項

- 既存DBは上書きしない。
- Version 1・2のDBは下記の更新手順を参照する。
- APIキーなしでも基本画面を確認できる。
- 新規DBでは行動計画や教材が未登録のため、一部の画面は空状態になる。
- AI行動計画の生成・保存処理は接続済みだが、実際のGemini API通信は未検証。
- ToDoの完了操作と進捗更新は接続済み。AI学習教材の生成やAIステップ・学習結果との自動連動は未接続。
- PHP開発用サーバーはローカル開発専用とする。
- 実際のAPIキーを含む.envをWeb公開範囲に配置しない。
- .gitignoreだけではWebからのアクセスを防止できない。

---

## 現在の統合実装

### 画面・操作仕様

- タイトル画面からホーム画面へ移動する。
- ホーム左上のアプリ名からタイトル画面に戻れる。
- ホーム・ToDo・AI提案・進捗と通知の共通ナビゲーションを使用する。
- ホームで設定した空き時間や行き帰りの表示モードを各画面で共有する。
- PCではスマートフォン風のプレビューを表示し、スマートフォンでは通常の画面表示とする。
- 対応済みの画面ではタブ切り替え時に作業途中の状態を保持する。
- 選択中のタブを再度押すと、そのタブのトップ画面に戻る。

### 実装済みの機能

- ToDoの登録・編集・削除と締切・優先度の管理
- ToDoの完了・未完了の切り替え
- 完了状態とホームのおすすめ行動・進捗集計・進捗履歴の連携
- 新規登録・締切変更時の過去日付指定の制限（既存の期限切れの締切は維持可能）
- 保存されたAI情報収集結果の表示
- AI情報収集APIと共通DBの接続
- 情報収集成功時の通知自動生成（収集結果と通知を同一トランザクションで保存）
- 保存された行動計画とおすすめステップの表示
- AI行動計画の生成・再生成と共通DBへの保存
- ToDoの計画未作成タスクからAI行動計画の作成画面への遷移
- 完了済みタスクの計画有無に応じたボタン表示と既存計画の閲覧
- 登録済みクイズ教材の学習と学習結果の保存
- 通知の表示・既読管理と関連画面への遷移
- タスクの進捗・履歴の表示

### 今後の対応事項

- AIによる学習教材の生成と画面接続
- 学習結果とタスク完了状態の自動連動
- AIステップ・学習結果に応じた通知・進捗の自動更新
- 複数クイズの途中状態の独立管理
- 画面状態保持の追加検証
- 実際のGemini API通信の検証
- 公開環境でのセキュリティ検証

### 最終テスト結果

2026年12月17日、PR #44までの最新mainを取り込んだ通知・進捗管理の追加統合ブランチにて確認。

| 分類 | 成功 | 失敗 |
|---|---:|---:|
| CLI自動テスト | 37 | 0 |
| HTTPテスト | 3 | 0 |
| 合計 | 40 | 0 |

件数は実行したPHPテストファイル単位で集計している。
一時DB・一時セッション環境を使用し、HTTPテスト用サーバーを起動して検証した。
最新mainの統合後、CLIテスト37ファイルとHTTPテスト3ファイルの実行成功を確認した。

追加の確認結果：

- Git管理下の全PHPファイルの構文チェック：エラーなし
- Git差分チェック：問題なし
- 計画未作成タスクの詳細画面とAPIキー未設定時のエラー表示：正常
- 不正なタスクID・別ユーザーのタスク・削除済みタスクへのアクセス拒否：正常
- 通知から関連画面への遷移と既読管理：正常
- 情報収集成功時の通知生成テスト：33件成功（模擬AI応答を使用）
- ToDo完了管理・計画連携テスト：46件成功
- 通知・進捗管理リポジトリテスト：60件成功
- ToDoの完了・未完了操作と進捗履歴の連携：正常
- 完了済みタスクの計画有無に応じた表示・遷移：確認済み

HTTPテストを実行する際は、PHPサーバーとテスト実行側のDB_PATH・SESSION_SAVE_PATHを同じテスト用環境に設定する。
デモ起動スクリプト内の環境変数は別のターミナルには引き継がれないため、通常の開発用DBを誤って参照しないよう注意する。

JavaScriptの全操作パターンや実際のGemini API通信を保証する結果ではない。

### 発表用デモ

発表時は通常の開発用DBとは独立したサンプルデータを使用する。

    bash demo/start.sh

詳細な起動方法と操作順序は [demo/README.md](demo/README.md) を参照する。
デモでは実際のGemini API通信を行わない。

---

## 提供価値

単なる隙間時間学習やタスク管理ではなく、「何から始めればいいか分からない」という課題を解消し、行動への最初の一歩をサポートする。

### 主な差別化要素

- ToDoリストに基づく自動情報収集
- 収集した情報の要約・通知
- 今後の方針や最初の一歩の提案
- 空き時間に応じたタスクの細分化
- 進捗に応じた次の行動の提案

### アプリを開くきっかけ

AIが自分に必要な情報を先回りして調べてくれるため、新しい情報や提案を確認する目的でアプリを開きたくなる。

---

## 役割分担（6人）

各担当者が担当機能の **UI設計と機能実装** を行う。デザイン・データベース・使用技術は全員で事前に統一する（[docs/decisions.md](docs/decisions.md)）。

| # | 担当 | 主な機能 | ラベル | 担当者 |
|---|------|----------|--------|--------|
| ① | ホーム画面・ダッシュボード | 空き時間の入力 / おすすめタスクの表示 / 各機能への画面遷移 | `role:1-home` | TBD |
| ② | ToDoリスト | タスクの登録・編集・削除 / 締切・優先度の設定 / タスクの一覧表示 | `role:2-todo` | TBD |
| ③ | AI自動情報収集 | ToDoに関連する情報の検索・収集 / 情報の要約 / 収集結果の表示画面 | `role:3-ai-research` | TBD |
| ④ | AI行動提案 | タスクの細分化 / 最初の一歩や今後の方針の提案 / 空き時間に応じた行動の提案 | `role:4-ai-suggest` | TBD |
| ⑤ | 学習コンテンツ | クイズ・英単語・ニュース要約の生成 / 空き時間に応じた学習量の調整 / 学習画面の作成 | `role:5-learning` | TBD |
| ⑥ | 通知・進捗管理 | AIが収集した情報の通知 / タスクの進捗・履歴管理 / 次の行動の提案・表示 | `role:6-notify` | TBD |

---

## 開発の始め方

1. リポジトリをクローンする

   ```bash
   git clone https://github.com/kasumi-fujishiro/2026-autumn-gw-t7.git
   cd 2026-autumn-gw-t7
   ```

2. [AGENTS.md](AGENTS.md)（AI利用時を含むチーム共通ルール）と [CONTRIBUTING.md](CONTRIBUTING.md)（ブランチ・PRの運用）を読む
3. 自分の担当の Issue を確認し、作業ブランチを切って開発する

アプリの起動方法は、本README上部の共通起動手順を参照する。

### 共通データベースの利用

共通データベースにはSQLiteを使用し、PHPのPDOで接続する。

共通DBを利用する機能の開発時には、以下の初期設定を行う。

```bash
mkdir -p -m 700 "$HOME/Desktop/2026-autumn-gw-t7-data"
export DB_PATH="$HOME/Desktop/2026-autumn-gw-t7-data/app.sqlite"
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

DBファイルはリポジトリおよびWeb公開範囲の外に配置する。
保存先は各自の環境に合わせて変更してよい。

DB_PATHはリポジトリ直下の `.env` に設定することもできる。
`.env` には展開済みの絶対パスを記載する。
実行環境で設定済みの環境変数は `.env` より優先される。
PHPの開発用サーバーを起動する前に、いずれかの方法で設定する。

詳細な動作環境・初期化・接続方法・テストの実行方法は [database/README.md](database/README.md) を参照する。

共通DB基盤および匿名セッション基盤を実装し、
ホーム・ToDo・AI情報収集・AI行動提案・学習・通知・進捗管理を
共通DBで利用できるように接続している。

AI行動計画の生成・保存処理は接続済みである。
AI学習教材の生成、学習結果とタスク完了状態の
自動連動などは未接続である。

### 共通セッション・ユーザー識別の利用

ログイン機能を使用せず、PHPセッションによって匿名ユーザーを識別する。

共通DBの初期設定に加え、以下を実行する。

```bash
mkdir -p -m 700 "$HOME/Desktop/2026-autumn-gw-t7-data/sessions"
export SESSION_SAVE_PATH="$HOME/Desktop/2026-autumn-gw-t7-data/sessions"
```

保存先はリポジトリおよびWeb公開範囲の外に配置し、権限を700に設定する。

共通DBとセッションの環境変数を設定したターミナルからPHPサーバーを起動する。

各機能では、画面出力およびDBトランザクションの開始前にcommon/user.phpのgetCurrentUserId()を呼び出す。

有効期限は最終利用から30日とし、継続利用時に延長する。

ホーム・ToDo・AI情報収集・AI行動提案・学習・通知・進捗管理の各機能を共通セッションに接続している。
各機能では匿名ユーザーの識別と、対象データの所有者確認を行う。

詳細は [common/README.md](common/README.md) を参照する。

共通セッションのテストはリポジトリのルートから実行する。

```bash
php common/tests/test_session.php
php common/tests/test_user.php
php common/tests/test_expiration.php
php common/tests/test_web_security.php
```

共通セッション基盤の自動テストは116件成功、失敗0件を確認済み。

共通DB・セッションの環境変数はリポジトリ直下の.envからも読み込める。実行環境で設定済みの環境変数を優先する。公開環境では設定ファイルへのアクセス制限を事前に検証する。


### ②ToDoリストの利用

共通DBとセッションの初期設定を行ったうえで、リポジトリのルートからPHPサーバーを起動する。

ブラウザで http://localhost:8000/todo/ にアクセスする。

タスクは共通DBに永続化され、匿名ユーザーごとに管理される。

起動方法・データ仕様・テスト手順は [todo/README.md](todo/README.md) を参照する。

ToDoの自動テストは185件成功、失敗0件を確認済み。

## ドキュメント

- [AGENTS.md](AGENTS.md) — AIエージェント利用時を含むチーム共通ルール（`CLAUDE.md` から読み込まれる）
- [CONTRIBUTING.md](CONTRIBUTING.md) — ブランチ運用・コミット規約・PRの流れ
- [docs/decisions.md](docs/decisions.md) — 全員で統一する事項（技術・デザイン・DB）の決定記録
- [docs/database-design.md](docs/database-design.md) — 共通データベースの設計書
- [database/README.md](database/README.md) — 共通DBの初期設定・接続方法・テスト手順
- [common/README.md](common/README.md) — 共通セッション・匿名ユーザー識別の設定・利用方法・テスト手順

## ④AI行動提案（ai-suggest）の動かし方

一覧・詳細画面およびおすすめステップの取得処理は、
共通DBと匿名セッションに接続済み。

共通DBとセッションの初期設定を行ったうえで、
リポジトリのルートからPHPサーバーを起動する。

    php -S localhost:8000

ブラウザで http://localhost:8000/ai-suggest/ を開く。

本人のタスクに保存された行動計画を表示する。
計画がまだないタスクは「計画がまだないタスク」欄に出し、「AIで計画を作る」ボタンで Gemini に計画を作らせて保存する。
ToDoから計画未作成タスクの行動提案を開いた場合も、詳細画面からAI行動計画を作成できる。
詳細画面の「AIで計画を作り直す」ボタンでは、新しい計画として保存する（古い計画は残る）。
ボタンの送り先は `ai-suggest/create_plan.php`（POST と CSRF トークンが必要）。

APIキーが未設定のときや Gemini の呼び出しに失敗したときは、何も保存せず「計画を作れませんでした」と表示する。

テストの実行（リポジトリのルートで実行）：

```bash
php ai-suggest/tests/free_time_test.php
php ai-suggest/tests/suggestion_repository_test.php
php ai-suggest/tests/recommended_steps_test.php
php ai-suggest/tests/generated_plan_parser_test.php
php ai-suggest/tests/step_generation_prompt_test.php
php ai-suggest/tests/plan_creation_test.php
```

### Gemini（AI）を使う準備

④のAIでの計画づくり（`ai-suggest/lib/plan_generator.php`）は Gemini を使う。
APIキーは環境変数または共通の.envから読み込む。
実際のAPIキーを設定する前に、設定ファイルへのWebアクセス制限を確認する。

```bash
cp -n .env.example .env
```

`-n` は、すでに `.env` があるときに上書きしないための指定。すでに `.env` がある場合は、`.env.example` を見て足りない項目だけを `.env` に書き足す。

`.env` の `GEMINI_API_KEY=` の後ろにAPIキーを書く。`.env` は絶対にコミットしない（`.gitignore` 済み）。

計画づくりのテスト（APIキーなし・通信なしで動く）：

```bash
php ai-suggest/tests/plan_generator_test.php
```

## 共通環境設定

共通DB・匿名セッション・③AI情報収集・④AI行動提案は、
リポジトリ直下の.envを共通で使用する。

設定項目は以下の4種類とする。

- DB_PATH：共通DBの絶対パス
- SESSION_SAVE_PATH：セッション保存先の絶対パス
- GEMINI_API_KEY：GeminiのAPIキー
- GEMINI_MODEL：使用するGeminiモデル

設定例は.env.exampleを参照する。
既存のexportによる設定方法も引き続き利用できる。

環境変数の読み込み処理はconfig/env.phpに統一する。
既存のproject/lib/env.phpは互換用の接続口として維持する。

- 実行環境で設定済みの環境変数を優先する。
- 同一ファイルは1リクエスト内で再読み込みしない。
- 設定形式は1行につきKEY=VALUEとする。
- 引用符の特殊処理や変数展開は行わない。
- 同一ファイル内の重複キーは最初の値を優先する。
- .envの内容をGitやログに出力しない。

従来project/.envを使用していた場合は、
必要な設定をリポジトリ直下の.envに移す。
既存の設定値は上書きせず、移行後に動作を確認する。

公開サーバーでは.envへのアクセス制限を確認する。
.gitignoreだけではWebからのアクセスを防止できない。
実際のAPIキーを配置する前に、
ダミー設定を使用してアクセス制限を検証する（Issue #25）。

共通ローダーのテスト：

    php config/tests/test_env.php
