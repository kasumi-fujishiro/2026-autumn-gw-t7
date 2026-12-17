# ⑤学習コンテンツ（learning）

今はAIにつながず、仮の問題（`data/dummy_quiz.php`）でクイズを表示する。

## 動かし方

リポジトリのルート（`home.php` がある場所）で実行する。

```bash
php -S localhost:8000
```

ブラウザで http://localhost:8000/learning/index.php?time=5 を開く。

| 空き時間（`time`） | 問題数 |
|---|---|
| 1〜5分 | 3問 |
| 6〜15分 | 8問 |
| 16〜120分 | 12問 |

## テスト

```bash
php learning/tests/quiz_test.php
```

## 他の担当のファイルの利用

`ai-suggest/` の `lib/html.php`、`assets/style.css`、`tests/test_helper.php` を読み込んでいる。

## まだ無いもの

- `step_id` の受け取り（①④と相談）
- 結果の保存と進捗の更新（DB設計の確定後、⑥と相談）
- AIでの問題生成、英単語、ニュース要約

## AIでのクイズ生成

クイズ用のステップ（`type=quiz`）に教材が無いとき、学習画面に「AIでクイズを作る」ボタンが出る。
押すとGeminiで問題を作り、共通DBの `learning_contents` に保存する（`lib/quiz_generator.php`）。

- 問題数は空き時間で 3 / 8 / 12 問
- 設定は④と同じ。リポジトリ直下の `.env` に `GEMINI_API_KEY` を書く
- ボタンを押したときだけGeminiを呼ぶ（CSRFトークン付きのPOST）
- キーが無い・失敗したときは、画面にエラーを出して保存しない

ホーム（`home.php`）と④の詳細画面（`ai-suggest/suggest.php`）は、教材が無くてもクイズ用ステップから学習画面へ移動できるようにしている。

```bash
php learning/tests/quiz_generator_test.php
```
