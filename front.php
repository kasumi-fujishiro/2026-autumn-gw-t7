<?php
// index.php : タイトルページ（アプリの入り口）
?>
<!DOCTYPE html>
<html lang="ja">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
  <title>FirstStep AI - 最初の一歩を、AIが準備する</title>
  <style>
    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Hiragino Sans", "Noto Sans JP", sans-serif;
      -webkit-tap-highlight-color: transparent;
    }

    body {
      background-color: #cbd5e1;
      display: flex;
      justify-content: center;
      min-height: 100vh;
    }

    .app-container {
      width: 100%;
      max-width: 414px;
      min-height: 100vh;
      background: linear-gradient(160deg, #0f172a 0%, #1e3a8a 60%, #2563eb 100%);
      color: #ffffff;
      padding: 40px 24px 36px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      box-shadow: 0 12px 30px rgba(0, 0, 0, 0.15);
    }

    .title-top-badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: rgba(255, 255, 255, 0.15);
      backdrop-filter: blur(6px);
      padding: 6px 14px;
      border-radius: 999px;
      font-size: 12px;
      font-weight: 700;
      width: fit-content;
    }

    .hero-section {
      margin-top: 24px;
    }

    .app-logo-mark {
      width: 64px;
      height: 64px;
      background: #ffffff;
      color: #2563eb;
      border-radius: 18px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 30px;
      font-weight: 900;
      margin-bottom: 24px;
      box-shadow: 0 10px 25px rgba(0, 0, 0, 0.25);
    }

    .hero-title {
      font-size: 30px;
      font-weight: 800;
      line-height: 1.3;
      letter-spacing: -0.02em;
      margin-bottom: 14px;
    }

    .hero-subtitle {
      font-size: 14.5px;
      line-height: 1.65;
      color: #cbd5e1;
    }

    .feature-highlights {
      display: flex;
      flex-direction: column;
      gap: 12px;
      margin: 28px 0;
    }

    .feature-item {
      background: rgba(255, 255, 255, 0.1);
      border: 1px solid rgba(255, 255, 255, 0.15);
      border-radius: 14px;
      padding: 12px 14px;
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .feature-icon {
      font-size: 22px;
      background: rgba(255, 255, 255, 0.15);
      width: 40px;
      height: 40px;
      border-radius: 10px;
      display: flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
    }

    .feature-text-title {
      font-size: 13.5px;
      font-weight: 700;
      margin-bottom: 2px;
    }

    .feature-text-desc {
      font-size: 11.5px;
      color: #cbd5e1;
    }

    .title-cta-area {
      display: flex;
      flex-direction: column;
      gap: 12px;
    }

    .primary-start-btn {
      display: block;
      text-align: center;
      text-decoration: none;
      width: 100%;
      padding: 16px;
      background-color: #ffffff;
      color: #1e3a8a;
      border-radius: 14px;
      font-size: 16px;
      font-weight: 800;
      box-shadow: 0 8px 20px rgba(0, 0, 0, 0.25);
      transition: transform 0.15s;
    }

    .primary-start-btn:active {
      transform: scale(0.98);
    }

    .secondary-note {
      text-align: center;
      font-size: 11.5px;
      color: #93c5fd;
    }
  </style>
</head>
<body>

<div class="app-container">
  <div>
    <div class="title-top-badge">🚃 通勤時間特化型 AIタスクアシスタント</div>

    <div class="hero-section">
      <div class="app-logo-mark">1st</div>
      <h1 class="hero-title">最初の一歩を、<br>AIが準備する。</h1>
      <p class="hero-subtitle">
        「何から始めればいいか分からない」をゼロに。<br>
        ToDoを登録するだけで、AIが情報を先回りして収集し、今の電車時間ぴったりに行動を提案します。
      </p>
    </div>

    <div class="feature-highlights">
      <div class="feature-item">
        <div class="feature-icon">🔍</div>
        <div>
          <div class="feature-text-title">AIが自動で下調べ・要約</div>
          <div class="feature-text-desc">乗る前に最新情報や構成案を準備済み</div>
        </div>
      </div>
      <div class="feature-item">
        <div class="feature-icon">⏱️</div>
        <div>
          <div class="feature-text-title">空き時間に合わせて細分化</div>
          <div class="feature-text-desc">5分〜45分、片手で完結する一歩を提示</div>
        </div>
      </div>
      <div class="feature-item">
        <div class="feature-icon">🚀</div>
        <div>
          <div class="feature-text-title">迷わずすぐスタート</div>
          <div class="feature-text-desc">開いた瞬間に行動できる状態でお出迎え</div>
        </div>
      </div>
    </div>
  </div>

  <div class="title-cta-area">
    <!-- 中身（home.php）へ遷移 -->
    <a href="home.php" class="primary-start-btn">
      通勤ダッシュボードを開く →
    </a>
    <div class="secondary-note">※ 登録不要・すぐに体験できます</div>
  </div>
</div>

</body>
</html>