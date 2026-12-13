<?php
/** @var PDO $pdo */
/** @var array $user */
/** @var int $uid */
/** @var array $sidebarProjects */

$today = today_str();
$widgets = $user['widgets'];
if (empty($widgets)) {
    $widgets = ['tasks_summary', 'tasks_chart', 'habits_week', 'weight_goal', 'vision_board'];
}
$catalog = available_widgets_catalog();
?>
<div id="widgetsGrid" class="widgets-grid">
<?php foreach ($widgets as $wKey):
    if (!isset($catalog[$wKey])) continue;
    ob_start();
    switch ($wKey):
        case 'tasks_summary':
            $stTodo = $pdo->prepare("SELECT id, title, due_date, importance, status FROM tasks WHERE user_id = ? AND ((status = 'pending' AND (due_date IS NULL OR due_date >= ?)) OR (status = 'done' AND DATE(completed_at) = ?)) ORDER BY status ASC, due_date IS NULL, due_date ASC LIMIT 6");
            $stTodo->execute([$uid, $today, $today]);
            $wTodo = $stTodo->fetchAll();

            $stPend = $pdo->prepare("SELECT id, title, due_date, importance FROM tasks WHERE user_id = ? AND status = 'pending' AND due_date IS NOT NULL AND due_date < ? ORDER BY due_date ASC LIMIT 6");
            $stPend->execute([$uid, $today]);
            $wPend = $stPend->fetchAll();
        ?>
        <div class="card">
          <div class="card-header">
            <h2 class="card-title">✅ Tarefas</h2>
            <div style="display:flex; gap:6px;">
              <button type="button" class="btn btn-sm" onclick="openTaskModal()">+ Tarefa</button>
              <a class="btn btn-sm" href="/?page=tasks">Abrir</a>
            </div>
          </div>
          <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
            <div>
              <div class="muted" style="font-size:11px; font-weight:700; margin-bottom:6px;">A CUMPRIR</div>
              <?php if (empty($wTodo)): ?><div class="muted" style="font-size:12px;">Tudo em dia!</div><?php endif; ?>
              <ul class="checklist">
                <?php foreach ($wTodo as $tk): ?>
                  <li class="check-item <?= $tk['status'] === 'done' ? 'done' : '' ?>" style="padding:7px 9px;">
                    <input class="check-box" type="checkbox" <?= $tk['status'] === 'done' ? 'checked' : '' ?> onchange="toggleTask(<?= (int)$tk['id'] ?>)">
                    <div class="check-body">
                      <div class="check-title" style="font-size:12px;"><?= e($tk['title']) ?></div>
                      <?php if ($tk['due_date']): ?><small class="muted"><?= e(format_date_br($tk['due_date'])) ?></small><?php endif; ?>
                    </div>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
            <div>
              <div style="font-size:11px; font-weight:700; margin-bottom:6px; color:var(--danger);">PENDENTES</div>
              <?php if (empty($wPend)): ?><div class="muted" style="font-size:12px;">Nenhuma vencida</div><?php endif; ?>
              <ul class="checklist">
                <?php foreach ($wPend as $tk): ?>
                  <li class="check-item" style="padding:7px 9px;">
                    <input class="check-box" type="checkbox" onchange="toggleTask(<?= (int)$tk['id'] ?>)">
                    <div class="check-body">
                      <div class="check-title" style="font-size:12px;"><?= e($tk['title']) ?></div>
                      <small style="color:var(--danger);"><?= e(format_date_br($tk['due_date'])) ?></small>
                    </div>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
          </div>
        </div>
        <?php break;

        case 'tasks_chart': ?>
        <div class="card">
          <div class="card-header">
            <h2 class="card-title">📊 Tarefas realizadas</h2>
            <div style="display:flex; gap:4px;">
              <button type="button" class="btn btn-sm active" onclick="loadDashboardChart('week', this)">Sem</button>
              <button type="button" class="btn btn-sm" onclick="loadDashboardChart('month', this)">Mês</button>
              <button type="button" class="btn btn-sm" onclick="loadDashboardChart('year', this)">Ano</button>
            </div>
          </div>
          <div style="height:190px;"><canvas id="dashTasksChart"></canvas></div>
        </div>
        <?php break;

        case 'habits_week':
            $dt = new DateTimeImmutable($today);
            $dow = (int)$dt->format('N');
            $mon = $dt->modify('-' . ($dow - 1) . ' days')->format('Y-m-d');
            $sun = $dt->modify('+' . (7 - $dow) . ' days')->format('Y-m-d');
            $stH = $pdo->prepare('SELECT h.id, h.title, h.weekly_goal,
                (SELECT COUNT(*) FROM habit_logs hl WHERE hl.habit_id = h.id AND hl.log_date BETWEEN ? AND ?) AS done_week,
                (SELECT COUNT(*) FROM habit_logs hl2 WHERE hl2.habit_id = h.id AND hl2.log_date = ?) AS done_today
                FROM habits h WHERE h.user_id = ? AND h.is_active = 1 ORDER BY h.created_at ASC LIMIT 6');
            $stH->execute([$mon, $sun, $today, $uid]);
            $wHabits = $stH->fetchAll();
        ?>
        <div class="card">
          <div class="card-header">
            <h2 class="card-title">🌿 Hábitos da semana</h2>
            <a class="btn btn-sm" href="/?page=lifestyle&sub=habits">Gerenciar</a>
          </div>
          <?php if (empty($wHabits)): ?>
            <div class="empty-state">Nenhum hábito cadastrado.</div>
          <?php else: ?>
            <div style="display:flex; flex-direction:column; gap:10px;">
              <?php foreach ($wHabits as $hb):
                  $pct = min(100, (int)round(((int)$hb['done_week'] / max(1, (int)$hb['weekly_goal'])) * 100));
                  $met = (int)$hb['done_week'] >= (int)$hb['weekly_goal'];
              ?>
                <div>
                  <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                    <label class="checkbox-inline">
                      <input type="checkbox" class="check-box" <?= $hb['done_today'] ? 'checked' : '' ?> onchange="toggleHabitLog(<?= (int)$hb['id'] ?>, '<?= e($today) ?>')">
                      <span><?= e($hb['title']) ?></span>
                    </label>
                    <small style="font-weight:700; color:<?= $met ? 'var(--ok)' : 'var(--text-muted)' ?>;"><?= (int)$hb['done_week'] ?>/<?= (int)$hb['weekly_goal'] ?></small>
                  </div>
                  <div class="progress-bar"><div class="progress-fill <?= $met ? 'goal-met' : '' ?>" style="width:<?= $pct ?>%;"></div></div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
        <?php break;

        case 'weight_goal':
            $stWG = $pdo->prepare('SELECT * FROM weight_goals WHERE user_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1');
            $stWG->execute([$uid]);
            $wg = $stWG->fetch();
            $stWL = $pdo->prepare('SELECT weight, log_date FROM weight_logs WHERE user_id = ? ORDER BY log_date DESC LIMIT 1');
            $stWL->execute([$uid]);
            $wl = $stWL->fetch();
        ?>
        <div class="card">
          <div class="card-header">
            <h2 class="card-title">⚖️ Meta de Peso</h2>
            <a class="btn btn-sm" href="/?page=lifestyle&sub=weight">Detalhes</a>
          </div>
          <div style="display:flex; gap:12px; align-items:center; justify-content:space-between; flex-wrap:wrap;">
            <div>
              <div class="muted" style="font-size:12px;">Último peso</div>
              <strong style="font-size:20px;"><?= $wl ? number_format((float)$wl['weight'], 1, ',', '.') . ' kg' : '—' ?></strong>
            </div>
            <div>
              <div class="muted" style="font-size:12px;">Meta temporal</div>
              <strong style="font-size:20px; color:var(--accent-text);"><?= $wg ? number_format((float)$wg['target_weight'], 1, ',', '.') . ' kg' : 'Sem meta' ?></strong>
              <?php if ($wg): ?><div class="muted" style="font-size:11px;">até <?= e(format_date_br($wg['target_date'])) ?></div><?php endif; ?>
            </div>
          </div>
        </div>
        <?php break;

        case 'vision_board':
            $stV = $pdo->prepare('SELECT id, title, description, image_path FROM goals WHERE user_id = ? AND image_path IS NOT NULL ORDER BY created_at DESC LIMIT 6');
            $stV->execute([$uid]);
            $wVis = $stV->fetchAll();
        ?>
        <div class="card">
          <div class="card-header">
            <h2 class="card-title">🖼️ Vision Board</h2>
            <a class="btn btn-sm" href="/?page=lifestyle&sub=goals&view=vision">Abrir mosaico</a>
          </div>
          <?php if (empty($wVis)): ?>
            <div class="empty-state">Adicione uma imagem a um objetivo para vê-la aqui!</div>
          <?php else: ?>
            <div class="mini-mosaic">
              <?php foreach ($wVis as $vb): ?>
                <img src="/media.php?file=<?= e($vb['image_path']) ?>" alt="<?= e($vb['title']) ?>" title="<?= e($vb['title']) ?>" onclick="openImageLightbox('/media.php?file=<?= e($vb['image_path']) ?>', <?= e(json_encode($vb['title'])) ?>)">
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
        <?php break;

        case 'projects_box': ?>
        <div class="card">
          <div class="card-header">
            <h2 class="card-title">📁 Projetos Ativos</h2>
            <a class="btn btn-sm" href="/?page=projects">Ver todos</a>
          </div>
          <?php if (empty($sidebarProjects)): ?>
            <div class="empty-state">Nenhum projeto criado.</div>
          <?php else: ?>
            <div style="display:flex; flex-wrap:wrap; gap:8px;">
              <?php foreach ($sidebarProjects as $sp): ?>
                <a class="btn btn-sm" href="/?page=projects&id=<?= (int)$sp['id'] ?>" style="border-left:4px solid <?= e($sp['color']) ?>;"><?= e($sp['title']) ?></a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
        <?php break;

    endswitch;
    $wHtml = ob_get_clean();
    echo '<div class="widget" data-w="' . e($wKey) . '"><span class="widget-handle" title="Arraste para reposicionar">⠿</span>' . $wHtml . '</div>';
endforeach; ?>
</div>

<script>
window.HOLOCRON_WIDGETS = <?= json_encode(array_values($widgets)) ?>;
window.HOLOCRON_WIDGET_CATALOG = <?= json_encode($catalog, JSON_UNESCAPED_UNICODE) ?>;
</script>
