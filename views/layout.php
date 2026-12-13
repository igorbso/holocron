<?php
/**
 * @var array $user
 * @var string $page
 * @var string $sub
 * @var array $sidebarProjects
 * @var bool $showRightPanel
 * @var string $contentHtml
 * @var string $pageTitle
 */
$hour = (int)date('G');
$greetWord = $hour < 12 ? 'Bom dia' : ($hour < 18 ? 'Boa tarde' : 'Boa noite');
$initial = mb_strtoupper(mb_substr($user['display_name'] ?: $user['username'], 0, 1));
$isGroupOpen = fn(string $name) => $page === $name ? 'open' : '';
$isActive = fn(string $p, ?string $s = null) => ($page === $p && ($s === null || $sub === $s)) ? 'active' : '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title><?= e($pageTitle) ?> — Holocron</title>
  <script>document.documentElement.dataset.theme = localStorage.getItem('holocron_theme') || 'dark';</script>
  <link rel="icon" type="image/png" href="/assets/img/favicon.png">
  <link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png">
  <link rel="stylesheet" href="/assets/css/app.css?v=<?= filemtime(HOLOCRON_ROOT . '/public/assets/css/app.css') ?>">
  <script src="/assets/js/chart.umd.min.js"></script>
</head>
<body>
<div id="appShell" class="app-shell <?= $showRightPanel ? 'with-right' : '' ?>">
  <aside id="sidebar" class="sidebar">
    <div class="sidebar-header">
      <div class="brand-wrap">
        <div class="brand-icon"><img src="/assets/img/logo.png" alt="Holocron"></div>
        <div class="brand-title">Holocron</div>
      </div>
      <button type="button" class="collapse-btn" onclick="toggleSidebar()" title="Recolher menu">☰</button>
    </div>

    <ul class="nav-list">
      <li>
        <a href="/?page=dashboard" class="nav-item-btn <?= $isActive('dashboard') ?>">
          <span class="nav-item-left"><span class="nav-ico">🏠</span><span class="nav-label">Painel</span></span>
        </a>
      </li>

      <li class="nav-group <?= $isGroupOpen('agenda') ?>">
        <button type="button" class="nav-item-btn <?= $isActive('agenda') ?>" onclick="toggleNavGroup(this)">
          <span class="nav-item-left"><span class="nav-ico">📅</span><span class="nav-label">Agenda</span></span>
          <span class="nav-caret">▶</span>
        </button>
        <ul class="subnav">
          <li><a href="/?page=agenda&sub=calendar" class="<?= $isActive('agenda', 'calendar') ?>">Calendário mensal</a></li>
          <li><a href="/?page=agenda&sub=events" class="<?= $isActive('agenda', 'events') ?>">Eventos</a></li>
        </ul>
      </li>

      <li class="nav-group <?= $isGroupOpen('projects') ?>">
        <button type="button" class="nav-item-btn <?= $isActive('projects') ?>" onclick="toggleNavGroup(this)">
          <span class="nav-item-left"><span class="nav-ico">📁</span><span class="nav-label">Projetos</span></span>
          <span class="nav-caret">▶</span>
        </button>
        <ul class="subnav">
          <li><a href="/?page=projects" class="<?= ($page === 'projects' && empty($_GET['id'])) ? 'active' : '' ?>">Todos os projetos</a></li>
          <?php foreach ($sidebarProjects as $sp): ?>
            <li><a href="/?page=projects&id=<?= (int)$sp['id'] ?>" class="<?= ($page === 'projects' && (int)($_GET['id'] ?? 0) === (int)$sp['id']) ? 'active' : '' ?>"><?= e($sp['title']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </li>

      <li class="nav-group <?= $isGroupOpen('tasks') ?>">
        <button type="button" class="nav-item-btn <?= $isActive('tasks') ?>" onclick="toggleNavGroup(this)">
          <span class="nav-item-left"><span class="nav-ico">✅</span><span class="nav-label">Tarefas</span></span>
          <span class="nav-caret">▶</span>
        </button>
        <ul class="subnav">
          <li><a href="/?page=tasks&sub=checklist" class="<?= $isActive('tasks', 'checklist') ?>">Checklist</a></li>
          <li><a href="/?page=tasks&sub=history" class="<?= $isActive('tasks', 'history') ?>">Histórico & Gráfico</a></li>
        </ul>
      </li>

      <li>
        <a href="/?page=lists" class="nav-item-btn <?= $isActive('lists') ?>">
          <span class="nav-item-left"><span class="nav-ico">📝</span><span class="nav-label">Listas</span></span>
        </a>
      </li>

      <li class="nav-group <?= $isGroupOpen('lifestyle') ?>">
        <button type="button" class="nav-item-btn <?= $isActive('lifestyle') ?>" onclick="toggleNavGroup(this)">
          <span class="nav-item-left"><span class="nav-ico">🌿</span><span class="nav-label">Lifestyle</span></span>
          <span class="nav-caret">▶</span>
        </button>
        <ul class="subnav">
          <li><a href="/?page=lifestyle&sub=habits" class="<?= $isActive('lifestyle', 'habits') ?>">Hábitos & Metas</a></li>
          <li><a href="/?page=lifestyle&sub=weight" class="<?= $isActive('lifestyle', 'weight') ?>">Peso & Meta</a></li>
          <li><a href="/?page=lifestyle&sub=goals" class="<?= $isActive('lifestyle', 'goals') ?>">Objetivos</a></li>
        </ul>
      </li>

      <li>
        <a href="/?page=settings" class="nav-item-btn <?= $isActive('settings') ?>">
          <span class="nav-item-left"><span class="nav-ico">⚙️</span><span class="nav-label">Configurações</span></span>
        </a>
      </li>
    </ul>

    <div class="sidebar-footer">
      <form method="POST" action="/?page=logout" style="margin:0;">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <button type="submit" class="nav-item-btn">
          <span class="nav-item-left"><span class="nav-ico">🚪</span><span class="nav-label">Sair</span></span>
        </button>
      </form>
    </div>
  </aside>

  <main class="main-area">
    <header class="topbar">
      <div class="greeting-wrap">
        <button type="button" class="mobile-menu-btn" onclick="toggleMobileMenu()">☰</button>
        <div class="avatar">
          <?php if (!empty($user['avatar_path'])): ?>
            <img src="/media.php?file=<?= e($user['avatar_path']) ?>" alt="Avatar">
          <?php else: ?>
            <?= e($initial) ?>
          <?php endif; ?>
        </div>
        <div>
          <h1 class="greeting-title">Olá, <?= e($user['display_name']) ?>!</h1>
          <p class="greeting-sub"><?= e($greetWord) ?> — <?= e(format_date_br(today_str())) ?></p>
        </div>
      </div>

      <div class="topbar-actions">
        <button type="button" class="btn btn-sm theme-toggle" onclick="toggleTheme()" title="Alternar modo claro/escuro" id="themeBtn">🌙</button>
        <button type="button" class="btn btn-primary btn-sm" onclick="openQuickCreateModal()">+ Novo item</button>
        <?php if ($page === 'dashboard'): ?>
          <button type="button" class="btn btn-sm" onclick="openWidgetsModal()">🧩 Personalizar widgets</button>
        <?php endif; ?>
      </div>
    </header>

    <?= $contentHtml ?>
  </main>

  <?php if ($showRightPanel): ?>
  <aside class="right-panel">
    <div>
      <div class="right-section-title">
        <span>Calendário</span>
        <a href="/?page=agenda" style="font-size:12px;">Abrir agenda →</a>
      </div>
      <div id="miniCalendarMount"></div>
    </div>

    <div>
      <div class="right-section-title">
        <span>Agenda do dia <span id="miniSelectedLabel"></span></span>
        <button type="button" class="btn btn-sm btn-icon" onclick="openDayItemModal(window.selectedMiniDate || '<?= e(today_str()) ?>')">+</button>
      </div>
      <div id="miniDayAgenda" class="muted" style="font-size:13px;">Carregando...</div>
    </div>

    <div>
      <div class="right-section-title">
        <span>🗒️ Bloco de notas</span>
        <small id="quickNotesStatus" class="muted"></small>
      </div>
      <textarea id="quickNotesInput" class="form-control" rows="8" placeholder="Escreva algo para lembrar..."><?= e($user['quick_notes'] ?? '') ?></textarea>
    </div>
  </aside>
  <?php endif; ?>
</div>

<!-- Generic Modal -->
<div id="holocronModal" class="modal-backdrop" onclick="if(event.target===this) closeModal()">
  <div class="modal-box">
    <div class="modal-header">
      <h3 id="modalTitle">Modal</h3>
      <button type="button" class="modal-close" onclick="closeModal()">✕</button>
    </div>
    <div id="modalBody"></div>
  </div>
</div>

<script>
window.HOLOCRON = {
  csrf: <?= json_encode(csrf_token()) ?>,
  today: <?= json_encode(today_str()) ?>,
  page: <?= json_encode($page) ?>,
  sub: <?= json_encode($sub) ?>,
  projects: <?= json_encode($sidebarProjects, JSON_UNESCAPED_UNICODE) ?>
};
</script>
<script src="/assets/js/app.js?v=<?= filemtime(HOLOCRON_ROOT . '/public/assets/js/app.js') ?>"></script>
</body>
</html>
