<?php
/** @var PDO $pdo */
/** @var int $uid */
/** @var string $sub */
/** @var array $sidebarProjects */

$today = today_str();
if (!in_array($sub, ['habits', 'weight', 'goals'], true)) {
    $sub = 'habits';
}
?>
<div class="tabs">
  <a class="tab-btn <?= $sub === 'habits' ? 'active' : '' ?>" href="/?page=lifestyle&sub=habits">🌿 Hábitos & Metas Semanais</a>
  <a class="tab-btn <?= $sub === 'weight' ? 'active' : '' ?>" href="/?page=lifestyle&sub=weight">⚖️ Peso & Meta Temporal</a>
  <a class="tab-btn <?= $sub === 'goals' ? 'active' : '' ?>" href="/?page=lifestyle&sub=goals">🎯 Objetivos</a>
</div>

<?php if ($sub === 'habits'):
    $weekOffset = (int)($_GET['w'] ?? 0);
    $todayDt = new DateTimeImmutable($today);
    // Monday of selected week
    $dow = (int)$todayDt->format('N'); // 1..7
    $monday = $todayDt->modify('-' . ($dow - 1) . ' days')->modify(($weekOffset * 7) . ' days');
    $weekDays = [];
    $dowLabels = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];
    for ($i = 0; $i < 7; $i++) {
        $d = $monday->modify("+{$i} days");
        $weekDays[] = ['date' => $d->format('Y-m-d'), 'label' => $dowLabels[$i], 'short' => $d->format('d/m')];
    }
    $weekStart = $weekDays[0]['date'];
    $weekEnd = $weekDays[6]['date'];

    $stH = $pdo->prepare('SELECT h.*, p.title AS project_title FROM habits h LEFT JOIN projects p ON p.id = h.project_id WHERE h.user_id = ? AND h.is_active = 1 ORDER BY h.created_at ASC');
    $stH->execute([$uid]);
    $habits = $stH->fetchAll();

    $stLogs = $pdo->prepare('SELECT habit_id, log_date FROM habit_logs WHERE user_id = ? AND log_date BETWEEN ? AND ?');
    $stLogs->execute([$uid, $weekStart, $weekEnd]);
    $checked = [];
    foreach ($stLogs->fetchAll() as $lg) {
        $checked[(int)$lg['habit_id']][$lg['log_date']] = true;
    }
?>
<div class="card">
  <div class="card-header" style="flex-wrap:wrap;">
    <div>
      <h2 class="card-title">🌿 Checklist semanal de hábitos</h2>
      <div class="muted" style="font-size:12px;">Semana: <?= e(format_date_br($weekStart)) ?> a <?= e(format_date_br($weekEnd)) ?></div>
    </div>
    <div style="display:flex; gap:6px; flex-wrap:wrap;">
      <a class="btn btn-sm" href="/?page=lifestyle&sub=habits&w=<?= $weekOffset - 1 ?>">◀ Semana anterior</a>
      <a class="btn btn-sm" href="/?page=lifestyle&sub=habits&w=0">Atual</a>
      <a class="btn btn-sm" href="/?page=lifestyle&sub=habits&w=<?= $weekOffset + 1 ?>">Próxima ▶</a>
      <button type="button" class="btn btn-primary btn-sm" onclick="openHabitModal()">+ Novo hábito</button>
    </div>
  </div>

  <?php if (empty($habits)): ?>
    <div class="empty-state">Nenhum hábito cadastrado ainda. Crie seu primeiro hábito e defina sua meta semanal!</div>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table class="habit-table">
        <thead>
          <tr>
            <th>Hábito & Meta semanal</th>
            <?php foreach ($weekDays as $wd): ?>
              <th>
                <div><?= e($wd['label']) ?></div>
                <small class="muted"><?= e($wd['short']) ?></small>
              </th>
            <?php endforeach; ?>
            <th>Progresso</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($habits as $hb):
              $hid = (int)$hb['id'];
              $doneCount = count($checked[$hid] ?? []);
              $goal = max(1, (int)$hb['weekly_goal']);
              $pct = min(100, (int)round(($doneCount / $goal) * 100));
              $met = $doneCount >= $goal;
          ?>
            <tr>
              <td>
                <strong><?= e($hb['title']) ?></strong>
                <div class="muted" style="font-size:11px;">
                  Meta: <?= $goal ?>x/semana
                  <?php if ($hb['project_title']): ?> • <?= e($hb['project_title']) ?><?php endif; ?>
                </div>
              </td>
              <?php foreach ($weekDays as $wd):
                  $isDone = !empty($checked[$hid][$wd['date']]);
              ?>
                <td>
                  <button type="button" class="habit-day-btn <?= $isDone ? 'checked' : '' ?>" onclick="toggleHabitLog(<?= $hid ?>, '<?= e($wd['date']) ?>', this)">
                    <?= $isDone ? '✓' : '' ?>
                  </button>
                </td>
              <?php endforeach; ?>
              <td style="min-width:130px;">
                <div style="font-size:12px; font-weight:700; margin-bottom:4px; color:<?= $met ? 'var(--ok)' : 'var(--text)' ?>;">
                  <?= $doneCount ?> / <?= $goal ?> <?= $met ? '🎉' : '' ?>
                </div>
                <div class="progress-bar"><div class="progress-fill <?= $met ? 'goal-met' : '' ?>" style="width:<?= $pct ?>%;"></div></div>
              </td>
              <td style="white-space:nowrap;">
                <button type="button" class="btn btn-sm" onclick="openHabitModal(<?= e(json_encode($hb)) ?>)">Editar</button>
                <button type="button" class="btn btn-sm btn-danger" onclick="deleteHabit(<?= $hid ?>)">✕</button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php elseif ($sub === 'weight'):
    $stGoal = $pdo->prepare('SELECT * FROM weight_goals WHERE user_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1');
    $stGoal->execute([$uid]);
    $goal = $stGoal->fetch();

    $stLogs = $pdo->prepare('SELECT * FROM weight_logs WHERE user_id = ? ORDER BY log_date ASC');
    $stLogs->execute([$uid]);
    $logs = $stLogs->fetchAll();

    $latest = !empty($logs) ? $logs[count($logs) - 1] : null;
    $daysLeft = null;
    $diffKg = null;
    if ($goal) {
        $d1 = new DateTimeImmutable($today);
        $d2 = new DateTimeImmutable($goal['target_date']);
        $daysLeft = (int)$d1->diff($d2)->format('%r%a');
        if ($latest) {
            $diffKg = round((float)$latest['weight'] - (float)$goal['target_weight'], 2);
        }
    }
?>
<div class="widgets-grid" style="margin-bottom:16px;">
  <div class="card">
    <div class="card-header">
      <h2 class="card-title">🎯 Meta Temporal de Peso</h2>
      <button type="button" class="btn btn-sm btn-primary" onclick="openWeightGoalModal(<?= e(json_encode($goal ?: null)) ?>)">
        <?= $goal ? 'Editar meta' : '+ Definir meta' ?>
      </button>
    </div>
    <?php if (!$goal): ?>
      <div class="empty-state">Nenhuma meta temporal definida ainda. Clique em "+ Definir meta" para escolher seu peso alvo e a data desejada!</div>
    <?php else: ?>
      <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:10px; text-align:center;">
        <div style="background:var(--surface-soft); padding:10px; border-radius:10px;">
          <div class="muted" style="font-size:11px;">Peso atual</div>
          <strong style="font-size:18px;"><?= $latest ? number_format((float)$latest['weight'], 1, ',', '.') . ' kg' : '—' ?></strong>
        </div>
        <div style="background:var(--accent-soft); padding:10px; border-radius:10px;">
          <div class="muted" style="font-size:11px;">Meta</div>
          <strong style="font-size:18px; color:var(--accent-text);"><?= number_format((float)$goal['target_weight'], 1, ',', '.') ?> kg</strong>
        </div>
        <div style="background:var(--surface-soft); padding:10px; border-radius:10px;">
          <div class="muted" style="font-size:11px;">Prazo (<?= e(format_date_br($goal['target_date'])) ?>)</div>
          <strong style="font-size:18px;"><?= $daysLeft >= 0 ? $daysLeft . ' dias' : 'Encerrado' ?></strong>
        </div>
      </div>
      <?php if ($diffKg !== null): ?>
        <p style="margin:12px 0 0; font-size:13px;">
          Diferença atual até a meta: <strong><?= ($diffKg > 0 ? '+' : '') . number_format($diffKg, 1, ',', '.') ?> kg</strong>
          <?php if ($daysLeft > 7 && abs($diffKg) > 0): ?>
            (ritmo estimado: <?= number_format(abs($diffKg) / ($daysLeft / 7), 2, ',', '.') ?> kg/semana)
          <?php endif; ?>
        </p>
      <?php endif; ?>
      <?php if (!empty($goal['notes'])): ?><p class="muted" style="margin:6px 0 0; font-size:12px;"><?= e($goal['notes']) ?></p><?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-header">
      <h2 class="card-title">⚖️ Registrar Peso</h2>
    </div>
    <form onsubmit="return saveWeightLog(event)">
      <div class="form-row">
        <div class="form-group">
          <label>Peso (kg)</label>
          <input class="form-control" type="number" step="0.1" min="20" max="400" name="weight" required placeholder="Ex.: 74.5">
        </div>
        <div class="form-group">
          <label>Data</label>
          <input class="form-control" type="date" name="log_date" value="<?= e($today) ?>" required>
        </div>
      </div>
      <div class="form-group">
        <label>Observação (opcional)</label>
        <input class="form-control" type="text" name="note" placeholder="Ex.: em jejum, pós-treino...">
      </div>
      <button class="btn btn-primary" type="submit">Salvar pesagem</button>
    </form>
  </div>
</div>

<div class="card" style="margin-bottom:16px;">
  <div class="card-header"><h3 class="card-title">📈 Evolução do peso</h3></div>
  <?php if (empty($logs)): ?>
    <div class="empty-state">Registre pelo menos uma pesagem para visualizar o gráfico.</div>
  <?php else: ?>
    <div style="height:260px;"><canvas id="weightChart" data-logs='<?= e(json_encode($logs)) ?>' data-target="<?= $goal ? e((string)$goal['target_weight']) : '' ?>"></canvas></div>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card-header"><h3 class="card-title">🗂️ Histórico de pesagens (<?= count($logs) ?>)</h3></div>
  <?php if (empty($logs)): ?>
    <div class="empty-state">Nenhum registro ainda.</div>
  <?php else: ?>
    <ul class="checklist">
      <?php foreach (array_reverse($logs) as $lg): ?>
        <li class="check-item">
          <div class="check-body">
            <div class="check-title"><?= number_format((float)$lg['weight'], 1, ',', '.') ?> kg</div>
            <div class="check-meta">
              <span>📅 <?= e(format_date_br($lg['log_date'])) ?></span>
              <?php if (!empty($lg['note'])): ?><span>• <?= e($lg['note']) ?></span><?php endif; ?>
            </div>
          </div>
          <button type="button" class="btn btn-sm btn-danger" onclick="deleteWeightLog(<?= (int)$lg['id'] ?>)">✕</button>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>

<?php else:
    $view = (($_GET['view'] ?? 'list') === 'vision') ? 'vision' : 'list';
    $filterProj = (int)($_GET['project_id'] ?? 0);

    $sql = 'SELECT g.*, p.title AS project_title, p.color AS project_color
            FROM goals g LEFT JOIN projects p ON p.id = g.project_id
            WHERE g.user_id = ?';
    $params = [$uid];
    if ($filterProj > 0) {
        $sql .= ' AND g.project_id = ?';
        $params[] = $filterProj;
    }
    if ($view === 'vision') {
        $sql .= ' AND g.image_path IS NOT NULL';
    }
    $sql .= ' ORDER BY g.created_at DESC';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $goalsList = $st->fetchAll();

    $itemsByGoal = [];
    $notesByGoal = [];
    if (!empty($goalsList) && $view === 'list') {
        $ids = array_map(fn($x) => (int)$x['id'], $goalsList);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stI = $pdo->prepare("SELECT * FROM goal_items WHERE goal_id IN ({$ph}) ORDER BY sort_order ASC, id ASC");
        $stI->execute($ids);
        foreach ($stI->fetchAll() as $it) {
            $itemsByGoal[(int)$it['goal_id']][] = $it;
        }
        $stN = $pdo->prepare("SELECT * FROM goal_notes WHERE goal_id IN ({$ph}) ORDER BY created_at DESC, id DESC");
        $stN->execute($ids);
        foreach ($stN->fetchAll() as $nt) {
            $notesByGoal[(int)$nt['goal_id']][] = $nt;
        }
    }
    $qs = $filterProj > 0 ? '&project_id=' . $filterProj : '';
?>
<div class="card" style="margin-bottom:16px;">
  <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
    <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
      <a class="tab-btn <?= $view === 'list' ? 'active' : '' ?>" href="/?page=lifestyle&sub=goals&view=list<?= $qs ?>">🎯 Objetivos</a>
      <a class="tab-btn <?= $view === 'vision' ? 'active' : '' ?>" href="/?page=lifestyle&sub=goals&view=vision<?= $qs ?>">🖼️ Vision board</a>
      <form method="GET" action="/" style="display:inline-flex; gap:6px; align-items:center;">
        <input type="hidden" name="page" value="lifestyle">
        <input type="hidden" name="sub" value="goals">
        <input type="hidden" name="view" value="<?= e($view) ?>">
        <select class="form-control" name="project_id" onchange="this.form.submit()">
          <option value="0">Todos os projetos</option>
          <?php foreach ($sidebarProjects as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= $filterProj === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
    </div>
    <button type="button" class="btn btn-primary" onclick="openGoalModal()">+ Novo objetivo</button>
  </div>
</div>

<?php if (empty($goalsList)): ?>
  <div class="card empty-state">
    <?= $view === 'vision' ? 'Nenhum objetivo com imagem ainda. Edite um objetivo e adicione uma imagem para montar seu vision board!' : 'Nenhum objetivo cadastrado. Clique em "+ Novo objetivo" para começar!' ?>
  </div>
<?php elseif ($view === 'vision'): ?>
  <div class="mosaic-grid">
    <?php foreach ($goalsList as $g): ?>
      <div class="mosaic-item" onclick="openVisionDetailModal(<?= e(json_encode('/media.php?file=' . $g['image_path'])) ?>, <?= e(json_encode($g['title'])) ?>, <?= e(json_encode($g['description'] ?? '')) ?>, <?= e(json_encode($g['project_title'] ?? '')) ?>)">
        <img src="/media.php?file=<?= e($g['image_path']) ?>" alt="<?= e($g['title']) ?>" loading="lazy">
        <div class="mosaic-caption"><strong style="color:var(--text);"><?= e($g['title']) ?></strong></div>
      </div>
    <?php endforeach; ?>
  </div>
<?php else: ?>
  <div class="lists-grid">
    <?php foreach ($goalsList as $g):
        $gid = (int)$g['id'];
        $gItems = $itemsByGoal[$gid] ?? [];
        $gNotes = $notesByGoal[$gid] ?? [];
        $doneN = count(array_filter($gItems, fn($i) => !empty($i['is_done'])));
        $totN = count($gItems);
        $pct = $totN ? (int)round($doneN / $totN * 100) : 0;
    ?>
      <div class="card">
        <div class="card-header">
          <div>
            <h3 class="card-title">🎯 <?= e($g['title']) ?></h3>
            <?php if ($g['project_title']): ?><span class="badge" style="margin-top:4px; background:<?= e($g['project_color'] ?: '#dbe7f2') ?>22; color:<?= e($g['project_color'] ?: '#3a566f') ?>;"><?= e($g['project_title']) ?></span><?php endif; ?>
          </div>
          <div style="display:flex; gap:4px;">
            <button type="button" class="btn btn-sm" onclick="openGoalModal(<?= e(json_encode($g)) ?>)">Editar</button>
            <button type="button" class="btn btn-sm btn-danger" onclick="deleteGoal(<?= $gid ?>)">✕</button>
          </div>
        </div>
        <?php if ($g['image_path']): ?>
          <img src="/media.php?file=<?= e($g['image_path']) ?>" alt="<?= e($g['title']) ?>" style="width:100%; max-height:180px; object-fit:cover; border-radius:10px; margin-bottom:10px; cursor:pointer;" onclick="openImageLightbox('/media.php?file=<?= e($g['image_path']) ?>', <?= e(json_encode($g['title'])) ?>)">
        <?php endif; ?>
        <?php if (!empty($g['description'])): ?><p class="muted" style="margin:0 0 10px; font-size:13px; white-space:pre-wrap;"><?= e($g['description']) ?></p><?php endif; ?>

        <div style="font-size:12px; font-weight:700; margin-bottom:4px;">Metas (<?= $doneN ?>/<?= $totN ?>)</div>
        <div class="progress-bar" style="margin-bottom:8px;"><div class="progress-fill <?= ($totN && $doneN === $totN) ? 'goal-met' : '' ?>" style="width:<?= $pct ?>%;"></div></div>
        <ul class="bullet-list" style="list-style:none; padding-left:0;">
          <?php foreach ($gItems as $it): ?>
            <li>
              <div class="bullet-row">
                <label style="display:flex; gap:8px; align-items:center; flex:1; cursor:pointer;">
                  <input type="checkbox" class="check-box" <?= !empty($it['is_done']) ? 'checked' : '' ?> onchange="toggleGoalItem(<?= (int)$it['id'] ?>)">
                  <span style="<?= !empty($it['is_done']) ? 'text-decoration:line-through; opacity:.6;' : '' ?>"><?= e($it['content']) ?></span>
                </label>
                <span style="display:flex; gap:2px;">
                  <button type="button" class="btn btn-sm btn-icon" style="border:none;" onclick="editGoalItem(<?= (int)$it['id'] ?>, <?= e(json_encode($it['content'])) ?>)" title="Editar">✎</button>
                  <button type="button" class="btn btn-sm btn-icon" style="border:none;" onclick="deleteGoalItem(<?= (int)$it['id'] ?>)" title="Remover">✕</button>
                </span>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
        <form onsubmit="return addGoalItem(event, <?= $gid ?>)" style="display:flex; gap:6px; margin-top:8px;">
          <input class="form-control" type="text" placeholder="Adicionar meta..." required>
          <button class="btn btn-primary btn-sm" type="submit">+</button>
        </form>

        <div style="display:flex; justify-content:space-between; align-items:center; margin:14px 0 6px;">
          <div style="font-size:12px; font-weight:700;">Notas (<?= count($gNotes) ?>)</div>
          <button type="button" class="btn btn-sm" onclick="addGoalNote(<?= $gid ?>)">+ Nota</button>
        </div>
        <?php foreach ($gNotes as $nt): ?>
          <div style="padding:8px 10px; border:1px solid var(--border); border-radius:10px; background:var(--surface-soft); margin-bottom:6px;">
            <div style="white-space:pre-wrap; font-size:13px;"><?= e($nt['content']) ?></div>
            <div style="display:flex; justify-content:space-between; align-items:center; margin-top:4px;">
              <small class="muted"><?= e(format_date_br(substr((string)$nt['created_at'], 0, 10))) ?></small>
              <span>
                <button type="button" class="btn btn-sm btn-icon" style="border:none;" onclick="editGoalNote(<?= (int)$nt['id'] ?>, <?= e(json_encode($nt['content'])) ?>)" title="Editar">✎</button>
                <button type="button" class="btn btn-sm btn-icon" style="border:none;" onclick="deleteGoalNote(<?= (int)$nt['id'] ?>)" title="Excluir">✕</button>
              </span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php endif; ?>
