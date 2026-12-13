<?php /** @var string $error */ ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Entrar — Holocron</title>
  <script>document.documentElement.dataset.theme = localStorage.getItem('holocron_theme') || 'dark';</script>
  <link rel="icon" type="image/png" href="/assets/img/favicon.png">
  <link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png">
  <link rel="stylesheet" href="/assets/css/app.css?v=<?= filemtime(HOLOCRON_ROOT . '/public/assets/css/app.css') ?>">
</head>
<body class="login-page">
  <button type="button" class="login-theme" id="themeBtn" onclick="var t=document.documentElement.dataset.theme==='dark'?'light':'dark';localStorage.setItem('holocron_theme',t);document.documentElement.dataset.theme=t;this.textContent=t==='dark'?'☀️':'🌙';" title="Alternar modo claro/escuro"></button>
  <script>document.getElementById('themeBtn').textContent = document.documentElement.dataset.theme === 'dark' ? '☀️' : '🌙';</script>
  <div class="login-card">
    <div class="login-brand">
      <div class="brand-badge"><img src="/assets/img/logo.png" alt="Holocron"></div>
      <div>
        <h1>Holocron</h1>
        <small>Seu planner e agenda pessoal</small>
      </div>
    </div>

    <?php if (!empty($error)): ?>
      <div class="alert alert-err"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" action="/?page=login">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <div class="form-group">
        <label for="username">Usuário</label>
        <input class="form-control" id="username" name="username" type="text" required autofocus autocomplete="username">
      </div>
      <div class="form-group">
        <label for="password">Senha</label>
        <input class="form-control" id="password" name="password" type="password" required autocomplete="current-password">
      </div>
      <button class="btn btn-primary" style="width:100%; margin-top:6px;" type="submit">Entrar no Holocron</button>
    </form>
  </div>
</body>
</html>
