<?php
declare(strict_types=1);

require_once __DIR__ . '/common/user.php';

try {
    getCurrentUserId();
} catch (RuntimeException $exception) {
    http_response_code(500);
    exit('アプリを起動できませんでした。');
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>FirstStep AI</title>
  <link rel="stylesheet" href="./common/ui.css">
  <style>
    body.firststep-front {
      margin: 0;
      font-family: -apple-system, BlinkMacSystemFont,
                   "Hiragino Sans", sans-serif;
    }

    .firststep-front .app-container {
      display: flex;
      flex-direction: column;
      background: #ffffff;
      color: #0f172a;
      padding: 32px 28px;
    }

    .welcome-content {
      flex: 1;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      text-align: center;
    }

    .welcome-logo {
      width: 80px;
      height: 80px;
      display: grid;
      place-items: center;
      border-radius: 22px;
      background: #2563eb;
      color: #ffffff;
      font-size: 32px;
      font-weight: 800;
      letter-spacing: -1px;
      margin-bottom: 24px;
    }

    .welcome-content h1 {
      font-size: 28px;
      font-weight: 750;
      letter-spacing: -.8px;
      margin: 0 0 12px;
    }

    .welcome-content p {
      color: #64748b;
      font-size: 14px;
      line-height: 1.8;
      margin: 0;
    }

    .welcome-start {
      display: block;
      padding: 15px;
      border-radius: 12px;
      background: #2563eb;
      color: #ffffff;
      font-size: 16px;
      font-weight: 700;
      text-decoration: none;
      text-align: center;
      margin-bottom: 12px;
    }
  </style>
</head>
<body class="firststep-ui firststep-front">
  <div class="app-container">
    <div class="welcome-content">
      <div class="welcome-logo">1st</div>
      <h1>FirstStep AI</h1>
      <p>空き時間を、最初の一歩に。</p>
    </div>

    <a class="welcome-start" href="home.php">はじめる</a>
  </div>
</body>
</html>
