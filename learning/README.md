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
