<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Заявка отправлена — Александр Полтавский</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Golos+Text:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
  * { box-sizing: border-box; }
  body {
    margin: 0;
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    font-family: 'Golos Text', sans-serif;
    background: linear-gradient(135deg, #1a3fd4 0%, #0D47D9 50%, #1a5aff 100%);
    padding: 24px;
  }
  .card {
    background: white;
    border-radius: 24px;
    padding: 48px 36px;
    max-width: 420px;
    width: 100%;
    text-align: center;
    box-shadow: 0 24px 60px rgba(0,0,0,0.25);
  }
  .check {
    width: 72px;
    height: 72px;
    border-radius: 50%;
    background: #EBF0FF;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 20px;
  }
  h1 {
    font-size: 24px;
    font-weight: 800;
    color: #111827;
    margin: 0 0 12px;
    letter-spacing: -0.3px;
  }
  p {
    font-size: 15px;
    color: #6B7280;
    line-height: 1.5;
    margin: 0 0 28px;
  }
  a.btn {
    display: inline-block;
    background: #0D47D9;
    color: white;
    text-decoration: none;
    font-weight: 600;
    font-size: 15px;
    padding: 14px 28px;
    border-radius: 12px;
    transition: opacity 0.2s;
  }
  a.btn:hover { opacity: 0.9; }
</style>
</head>
<body>
  <div class="card">
    <div class="check">
      <svg width="34" height="34" viewBox="0 0 24 24" fill="none"><path d="M5 13l4 4L19 7" stroke="#0D47D9" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </div>
    <h1>Заявка успешно отправлена</h1>
    <p>Спасибо! Скоро свяжусь с вами. Обычно я отвечаю в течение 15 минут, если я сейчас не на занятии</p>
    <a href="{{ route('main.rep') }}" class="btn">Вернуться на сайт</a>
  </div>
</body>
</html>
