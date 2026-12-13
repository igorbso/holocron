<?php
/** @var PDO $pdo */
/** @var int $uid */
/** @var string $sub */

$today = today_str();
if ($sub === 'history'):
    $q = trim((string)($_GET['q'] ?? ''));
    $doneDate = valid_date($_GET['date'] ?? null);

    $sql = 'SELECT t.*, p.title AS project_title, p.color AS project_color
            FROM tasks t
            LEFT JOIN projects p ON p.id = t.project_id
            WHERE t.user_id = ? AND t.status = "done"';
    $params = [$uid];
    if ($q !== '') {
        $sql .= ' AND (t.title LIKE ? OR t.description LIKE ?)';
        $like = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
    }
    if ($doneDate) {
        $sql .= ' AND DATE(t.completed_at) = ?';
        $params[] = $doneDate;
    }
    $sql .= ' ORDER BY t.completed_at DESC LIMIT 100';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $doneTasks = $st->fetchAll();
?>
<div class="tabs">
  <a class="tab-btn" href="/?page=tasks&sub=checklist">✅ Checklist</a>
  <a class="tab-btn active" href="/?page=tasks&sub=history">📊 Histórico & Gráfico</a>
</div>

<div class="card" style="margin-bottom:16px;">
  <div class="card-header">
    <h2 class="card-title">📊 Tarefas realizadas por dia</h2>
    <div style="display:flex; gap:6px;">
      <button type="button" class="btn btn-sm chart-period-btn active" data-period="week" onclick="loadTasksChart('week', this)">Semana</button>
      <button type="button" class="btn btn-sm chart-period-btn" data-period="month" onclick="loadTasksChart('month', this)">Mês</button>
      <button type="button" class="btn btn-sm chart-period-btn" data-period="year" onclick="loadTasksChart('year', this)">Ano</button>
    </div>
  </div>
  <div style="height:260px;"><canvas id="tasksHistoryChart"></canvas></div>
</div>

<div class="card" style="margin-bottom:16px;">
  <form method="GET" action="/" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
    <input type="hidden" name="page" value="tasks">
    <input type="hidden" name="sub" value="history">
    <div style="flex:1; min-width:200px;">
      <label class="muted" style="font-size:12px; display:block; margin-bottom:4px;">Pesquisar em que dia uma tarefa foi feita (palavra-chave)</label>
      <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="Ex.: relatório, compras...">
    </div>
    <div>
      <label class="muted" style="font-size:12px; display:block; margin-bottom:4px;">Tarefas feitas no dia</label>
      <input class="form-control" type="date" name="date" value="<?= e($doneDate ?? '') ?>">
    </div>
    <button class="btn btn-primary" type="submit">Pesquisar</button>
    <a class="btn" href="/?page=tasks&sub=history">Limpar</a>
  </form>
</div>

<div class="card">
  <div class="card-header">
    <h2 class="card-title">🗂️ Registro de tarefas finalizadas (<?= count($doneTasks) ?>)</h2>
  </div>
  <?php if (empty($doneTasks)): ?>
    <div class="empty-state">Nenhuma tarefa finalizada encontrada para este filtro.</div>
  <?php else: ?>
    <ul class="checklist">
      <?php foreach ($doneTasks as $tk): ?>
        <li class="check-item done">
          <input class="check-box" type="checkbox" checked onchange="toggleTask(<?= (int)$tk['id'] ?>)">
          <div class="check-body">
            <div class="check-title"><?= e($tk['title']) ?></div>
            <div class="check-meta">
              <span>Concluída em: <strong><?= e(format_date_br(substr((string)$tk['completed_at'], 0, 10))) ?></strong> às <?= e(substr((string)$tk['completed_at'], 11, 5)) ?></span>
              <span class="badge badge-<?= e($tk['importance']) ?>"><?= e(ucfirst($tk['importance'])) ?></span>
              <?php if ($tk['project_title']): ?><span class="badge"><?= e($tk['project_title']) ?></span><?php endif; ?>
            </div>
          </div>
          <div style="display:flex; gap:4px; flex-shrink:0;"><button type="button" class="btn btn-sm" onclick="openTaskModal(null, null, <?= e(json_encode($tk)) ?>)">Editar</button><button type="button" class="btn btn-sm btn-danger" onclick="deleteTask(<?= (int)$tk['id'] ?>)">✕</button></div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>

<?php else:
    $sort = (string)($_GET['sort'] ?? 'due_date');
    $orderSql = match ($sort) {
        'importance' => 'FIELD(t.importance, "alta", "media", "baixa"), t.due_date IS NULL, t.due_date ASC',
        'project'    => 'COALESCE(p.title, "zzzz") ASC, t.due_date IS NULL, t.due_date ASC',
        default      => 't.due_date IS NULL, t.due_date ASC, FIELD(t.importance, "alta", "media", "baixa")',
    };

    $stTodo = $pdo->prepare("SELECT t.*, p.title AS project_title, p.color AS project_color, sp.title AS subproject_title
                             FROM tasks t
                             LEFT JOIN projects p ON p.id = t.project_id
                             LEFT JOIN subprojects sp ON sp.id = t.subproject_id
                             WHERE t.user_id = ?
                               AND ((t.status = 'pending' AND (t.due_date IS NULL OR t.due_date >= ?))
                                    OR (t.status = 'done' AND DATE(t.completed_at) = ?))
                             ORDER BY t.status ASC, {$orderSql}");
    $stTodo->execute([$uid, $today, $today]);
    $todoTasks = $stTodo->fetchAll();

    $stOverdue = $pdo->prepare("SELECT t.*, p.title AS project_title, p.color AS project_color, sp.title AS subproject_title
                                FROM tasks t
                                LEFT JOIN projects p ON p.id = t.project_id
                                LEFT JOIN subprojects sp ON sp.id = t.subproject_id
                                WHERE t.user_id = ? AND t.status = 'pending' AND t.due_date IS NOT NULL AND t.due_date < ?
                                ORDER BY {$orderSql}");
    $stOverdue->execute([$uid, $today]);
    $overdueTasks = $stOverdue->fetchAll();
?>
<div class="tabs">
  <a class="tab-btn active" href="/?page=tasks&sub=checklist">✅ Checklist</a>
  <a class="tab-btn" href="/?page=tasks&sub=history">📊 Histórico & Gráfico</a>
</div>

<div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:14px;">
  <form method="GET" action="/" style="display:flex; align-items:center; gap:8px;">
    <input type="hidden" name="page" value="tasks">
    <input type="hidden" name="sub" value="checklist">
    <label class="muted" style="font-size:13px;">Ordenar por:</label>
    <select class="form-control" name="sort" onchange="this.form.submit()" style="width:auto;">
      <option value="due_date" <?= $sort === 'due_date' ? 'selected' : '' ?>>Prazo (data)</option>
      <option value="importance" <?= $sort === 'importance' ? 'selected' : '' ?>>Importância</option>
      <option value="project" <?= $sort === 'project' ? 'selected' : '' ?>>Projeto</option>
    </select>
  </form>
  <button type="button" class="btn btn-primary" onclick="openTaskModal()">+ Nova tarefa</button>
</div>

<div class="tasks-columns">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">📋 Tarefas a cumprir (<?= count($todoTasks) ?>)</h2>
    </div>
    <?php if (empty($todoTasks)): ?>
      <div class="empty-state">Nenhuma tarefa a cumprir no momento!</div>
    <?php else: ?>
      <ul class="checklist">
        <?php foreach ($todoTasks as $tk): ?>
          <li class="check-item <?= $tk['status'] === 'done' ? 'done' : '' ?>">
            <input class="check-box" type="checkbox" <?= $tk['status'] === 'done' ? 'checked' : '' ?> onchange="toggleTask(<?= (int)$tk['id'] ?>)">
            <div class="check-body">
              <div class="check-title"><?= e($tk['title']) ?></div>
              <?php if (!empty($tk['description'])): ?><div class="muted" style="font-size:12px;"><?= e($tk['description']) ?></div><?php endif; ?>
              <div class="check-meta">
                <span class="badge badge-<?= e($tk['importance']) ?>"><?= e(ucfirst($tk['importance'])) ?></span>
                <?php if ($tk['due_date']): ?><span>📅 Prazo: <?= e(format_date_br($tk['due_date'])) ?></span><?php endif; ?>
                <?php if ($tk['project_title']): ?><span class="badge"><?= e($tk['project_title']) ?><?= $tk['subproject_title'] ? ' / ' . e($tk['subproject_title']) : '' ?></span><?php endif; ?>
                <?php if ($tk['show_on_calendar']): ?><span class="badge">Na agenda</span><?php endif; ?>
              </div>
            </div>
            <div style="display:flex; gap:4px; flex-shrink:0;"><button type="button" class="btn btn-sm" onclick="openTaskModal(null, null, <?= e(json_encode($tk)) ?>)">Editar</button><button type="button" class="btn btn-sm btn-danger" onclick="deleteTask(<?= (int)$tk['id'] ?>)">✕</button></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <p class="muted" style="font-size:12px; margin:12px 0 0;">Tarefas concluídas hoje permanecem registradas e saem automaticamente desta lista ao final do dia.</p>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title" style="color:var(--danger);">⏳ Tarefas pendentes / vencidas (<?= count($overdueTasks) ?>)</h2>
    </div>
    <?php if (empty($overdueTasks)): ?>
      <div class="empty-state">Nenhuma tarefa vencida pendente. Parabéns!</div>
    <?php else: ?>
      <ul class="checklist">
        <?php foreach ($overdueTasks as $tk): ?>
          <li class="check-item">
            <input class="check-box" type="checkbox" onchange="toggleTask(<?= (int)$tk['id'] ?>)">
            <div class="check-body">
              <div class="check-title"><?= e($tk['title']) ?></div>
              <?php if (!empty($tk['description'])): ?><div class="muted" style="font-size:12px;"><?= e($tk['description']) ?></div><?php endif; ?>
              <div class="check-meta">
                <span class="badge badge-<?= e($tk['importance']) ?>"><?= e(ucfirst($tk['importance'])) ?></span>
                <span style="color:var(--danger); font-weight:600;">Venceu em <?= e(format_date_br($tk['due_date'])) ?></span>
                <?php if ($tk['project_title']): ?><span class="badge"><?= e($tk['project_title']) ?><?= $tk['subproject_title'] ? ' / ' . e($tk['subproject_title']) : '' ?></span><?php endif; ?>
              </div>
            </div>
            <div style="display:flex; gap:4px; flex-shrink:0;"><button type="button" class="btn btn-sm" onclick="openTaskModal(null, null, <?= e(json_encode($tk)) ?>)">Editar</button><button type="button" class="btn btn-sm btn-danger" onclick="deleteTask(<?= (int)$tk['id'] ?>)">✕</button></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
