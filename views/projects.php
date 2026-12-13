<?php
/** @var PDO $pdo */
/** @var int $uid */
/** @var array $sidebarProjects */

$projectId = (int)($_GET['id'] ?? 0);
$subId = (int)($_GET['sub_id'] ?? 0);
$today = today_str();

if ($projectId > 0):
    $st = $pdo->prepare('SELECT * FROM projects WHERE id = ? AND user_id = ?');
    $st->execute([$projectId, $uid]);
    $project = $st->fetch();
    if (!$project) {
        echo '<div class="alert alert-err">Projeto não encontrado.</div>';
        return;
    }

    $stSub = $pdo->prepare('SELECT * FROM subprojects WHERE project_id = ? AND user_id = ? ORDER BY title');
    $stSub->execute([$projectId, $uid]);
    $subprojects = $stSub->fetchAll();

    $activeSub = null;
    if ($subId > 0) {
        foreach ($subprojects as $sp) {
            if ((int)$sp['id'] === $subId) {
                $activeSub = $sp;
                break;
            }
        }
    }

    $subFilterSql = $activeSub ? ' AND subproject_id = ?' : '';
    $baseParams = $activeSub ? [$uid, $projectId, $subId] : [$uid, $projectId];

    $stTasks = $pdo->prepare("SELECT * FROM tasks WHERE user_id = ? AND project_id = ? {$subFilterSql} AND (status = 'pending' OR DATE(completed_at) = ?) ORDER BY status ASC, due_date ASC");
    $stTasks->execute(array_merge($baseParams, [$today]));
    $projTasks = $stTasks->fetchAll();

    $stEvents = $pdo->prepare("SELECT * FROM events WHERE user_id = ? AND project_id = ? {$subFilterSql} ORDER BY event_date DESC, start_time ASC");
    $stEvents->execute($baseParams);
    $allProjEvents = $stEvents->fetchAll();

    $evView = (($_GET['ev'] ?? 'upcoming') === 'past') ? 'past' : 'upcoming';
    $evHorizon = (new DateTimeImmutable($today))->modify('+1 year')->format('Y-m-d');
    $evUpcoming = [];
    $evPast = [];
    foreach ($allProjEvents as $pe) {
        if ($pe['recurrence_type'] !== 'none') {
            $nx = expand_dates_in_range($pe['event_date'], $pe['recurrence_type'], $pe['recurrence_days'], $pe['recurrence_until'], max($today, $pe['event_date']), $evHorizon);
            $pe['display_date'] = $nx[0] ?? $pe['event_date'];
        } else {
            $pe['display_date'] = $pe['event_date'];
        }
        if ($pe['display_date'] >= $today) {
            $evUpcoming[] = $pe;
        } else {
            $evPast[] = $pe;
        }
    }
    usort($evUpcoming, fn($a, $b) => strcmp($a['display_date'] . ($a['start_time'] ?? ''), $b['display_date'] . ($b['start_time'] ?? '')));
    usort($evPast, fn($a, $b) => strcmp($b['display_date'] . ($b['start_time'] ?? ''), $a['display_date'] . ($a['start_time'] ?? '')));
    $projEvents = $evView === 'past' ? $evPast : $evUpcoming;
    $evBase = '/?page=projects&id=' . (int)$projectId . ($subId > 0 ? '&sub_id=' . (int)$subId : '');

    $stNotes = $pdo->prepare("SELECT * FROM project_notes WHERE user_id = ? AND project_id = ? {$subFilterSql} ORDER BY updated_at DESC");
    $stNotes->execute($baseParams);
    $projNotes = $stNotes->fetchAll();

    $stVision = $pdo->prepare('SELECT g.*, ? AS project_title FROM goals g WHERE g.user_id = ? AND g.project_id = ? AND g.image_path IS NOT NULL ORDER BY g.created_at DESC LIMIT 9');
    $stVision->execute([$project['title'], $uid, $projectId]);
    $projVision = $stVision->fetchAll();
?>
<div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:14px;">
  <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
    <a class="btn btn-sm" href="/?page=projects">← Projetos</a>
    <?php if ($activeSub): ?>
      <a class="btn btn-sm" href="/?page=projects&id=<?= (int)$project['id'] ?>">📁 <?= e($project['title']) ?></a>
      <span class="badge" style="font-size:13px; padding:5px 12px;">Subprojeto: <?= e($activeSub['title']) ?></span>
    <?php else: ?>
      <h2 style="margin:0; display:flex; align-items:center; gap:8px;">
        <span style="width:14px; height:14px; border-radius:50%; background:<?= e($project['color']) ?>; display:inline-block;"></span>
        <?= e($project['title']) ?>
      </h2>
    <?php endif; ?>
  </div>
  <div style="display:flex; gap:8px; flex-wrap:wrap;">
    <button type="button" class="btn btn-sm btn-primary" onclick="openTaskModal(<?= (int)$project['id'] ?>, <?= (int)$subId ?>)">+ Tarefa</button>
    <button type="button" class="btn btn-sm btn-primary" onclick="openDayItemModal('<?= e($today) ?>', 'event', <?= (int)$project['id'] ?>, <?= (int)$subId ?>)">+ Evento</button>
    <button type="button" class="btn btn-sm btn-primary" onclick="openNoteModal(<?= (int)$project['id'] ?>, <?= (int)$subId ?>)">+ Nota</button>
    <?php if (!$activeSub): ?>
      <button type="button" class="btn btn-sm" onclick="openSubprojectModal(<?= (int)$project['id'] ?>)">+ Subprojeto</button>
      <button type="button" class="btn btn-sm" onclick="openProjectModal(<?= e(json_encode($project)) ?>)">✎ Editar projeto</button>
      <button type="button" class="btn btn-sm btn-danger" onclick="deleteProject(<?= (int)$project['id'] ?>)">Excluir projeto</button>
    <?php else: ?>
      <button type="button" class="btn btn-sm" onclick="openSubprojectModal(<?= (int)$project['id'] ?>, <?= e(json_encode($activeSub)) ?>)">✎ Editar subprojeto</button>
      <button type="button" class="btn btn-sm btn-danger" onclick="deleteSubproject(<?= (int)$activeSub['id'] ?>, <?= (int)$project['id'] ?>)">Excluir subprojeto</button>
    <?php endif; ?>
  </div>
</div>

<?php if (!empty($activeSub ? $activeSub['description'] : $project['description'])): ?>
  <div class="card" style="margin-bottom:16px;">
    <div class="muted"><?= nl2br(e($activeSub ? $activeSub['description'] : $project['description'])) ?></div>
  </div>
<?php endif; ?>

<?php if (!$activeSub): ?>
<div class="card" style="margin-bottom:16px;">
  <div class="card-header">
    <h3 class="card-title">📂 Subprojetos (<?= count($subprojects) ?>)</h3>
    <button type="button" class="btn btn-sm" onclick="openSubprojectModal(<?= (int)$project['id'] ?>)">+ Novo subprojeto</button>
  </div>
  <?php if (empty($subprojects)): ?>
    <div class="muted">Nenhum subprojeto criado ainda.</div>
  <?php else: ?>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <?php foreach ($subprojects as $sp): ?>
        <a class="btn btn-sm" href="/?page=projects&id=<?= (int)$project['id'] ?>&sub_id=<?= (int)$sp['id'] ?>">📂 <?= e($sp['title']) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="widgets-grid">
  <div class="card">
    <div class="card-header">
      <h3 class="card-title">✅ Tarefas</h3>
      <button type="button" class="btn btn-sm" onclick="openTaskModal(<?= (int)$project['id'] ?>, <?= (int)$subId ?>)">+ Nova</button>
    </div>
    <?php if (empty($projTasks)): ?>
      <div class="empty-state">Sem tarefas abertas aqui.</div>
    <?php else: ?>
      <ul class="checklist">
        <?php foreach ($projTasks as $tk): ?>
          <li class="check-item <?= $tk['status'] === 'done' ? 'done' : '' ?>">
            <input class="check-box" type="checkbox" <?= $tk['status'] === 'done' ? 'checked' : '' ?> onchange="toggleTask(<?= (int)$tk['id'] ?>)">
            <div class="check-body">
              <div class="check-title"><?= e($tk['title']) ?></div>
              <div class="check-meta">
                <span class="badge badge-<?= e($tk['importance']) ?>"><?= e(ucfirst($tk['importance'])) ?></span>
                <?php if ($tk['due_date']): ?><span>Prazo: <?= e(format_date_br($tk['due_date'])) ?></span><?php endif; ?>
                <?php if ($tk['show_on_calendar']): ?><span class="badge">📅 Na agenda</span><?php endif; ?>
              </div>
            </div>
            <div style="display:flex; gap:4px; flex-shrink:0;"><button type="button" class="btn btn-sm" onclick="openTaskModal(null, null, <?= e(json_encode($tk)) ?>)">Editar</button><button type="button" class="btn btn-sm btn-danger" onclick="deleteTask(<?= (int)$tk['id'] ?>)">✕</button></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-header">
      <h3 class="card-title">📌 Eventos</h3>
      <div style="display:flex; gap:4px;">
        <a class="btn btn-sm <?= $evView === 'upcoming' ? 'btn-primary' : '' ?>" href="<?= e($evBase) ?>&ev=upcoming">Futuros (<?= count($evUpcoming) ?>)</a>
        <a class="btn btn-sm <?= $evView === 'past' ? 'btn-primary' : '' ?>" href="<?= e($evBase) ?>&ev=past">Passados (<?= count($evPast) ?>)</a>
      </div>
      <button type="button" class="btn btn-sm" onclick="openDayItemModal('<?= e($today) ?>', 'event', <?= (int)$project['id'] ?>, <?= (int)$subId ?>)">+ Novo</button>
    </div>
    <?php if (empty($projEvents)): ?>
      <div class="empty-state"><?= $evView === 'past' ? 'Nenhum evento passado.' : 'Nenhum evento futuro.' ?></div>
    <?php else: ?>
      <ul class="checklist">
        <?php foreach ($projEvents as $ev): ?>
          <li class="check-item">
            <div class="check-body">
              <div class="check-title"><?= e($ev['title']) ?></div>
              <div class="check-meta">
                <span>📅 <?= e(format_date_br($ev['display_date'])) ?></span>
                <?php if ($ev['start_time']): ?><span>🕒 <?= e(substr($ev['start_time'], 0, 5)) ?></span><?php endif; ?>
              </div>
            </div>
            <div style="display:flex; gap:4px; flex-shrink:0;"><button type="button" class="btn btn-sm" onclick="openDayItemModal(null, null, null, null, <?= e(json_encode($ev)) ?>)">Editar</button><button type="button" class="btn btn-sm btn-danger" onclick="deleteEvent(<?= (int)$ev['id'] ?>)">✕</button></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div class="card <?= $activeSub ? 'widget-full' : '' ?>">
    <div class="card-header">
      <h3 class="card-title">🗒️ Notas</h3>
      <button type="button" class="btn btn-sm" onclick="openNoteModal(<?= (int)$project['id'] ?>, <?= (int)$subId ?>)">+ Nova nota</button>
    </div>
    <?php if (empty($projNotes)): ?>
      <div class="empty-state">Nenhuma nota registrada.</div>
    <?php else: ?>
      <div style="display:flex; flex-direction:column; gap:10px;">
        <?php foreach ($projNotes as $nt): ?>
          <div style="padding:10px 12px; border:1px solid var(--border); border-radius:10px; background:var(--surface-soft);">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
              <strong><?= e($nt['title']) ?></strong>
              <span style="display:flex;gap:6px;">
                <button type="button" class="btn btn-sm" onclick="openNoteModal(<?= (int)$project['id'] ?>, <?= (int)($nt['subproject_id'] ?? 0) ?>, <?= e(json_encode(['id' => (int)$nt['id'], 'title' => $nt['title'], 'content' => $nt['content']])) ?>)">Editar</button>
                <button type="button" class="btn btn-sm btn-danger" onclick="deleteNote(<?= (int)$nt['id'] ?>)">✕</button>
              </span>
            </div>
            <div style="margin-top:6px; white-space:pre-wrap; font-size:13px;"><?= e($nt['content']) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <?php if (!$activeSub): ?>
  <div class="card">
    <div class="card-header">
      <h3 class="card-title">🖼️ Vision Board do Projeto</h3>
      <a class="btn btn-sm" href="/?page=lifestyle&sub=goals&project_id=<?= (int)$project['id'] ?>&view=vision">Abrir Vision Board</a>
    </div>
    <?php if (empty($projVision)): ?>
      <div class="empty-state">Nenhum objetivo com imagem vinculado a este projeto ainda.</div>
    <?php else: ?>
      <div class="mini-mosaic">
        <?php foreach ($projVision as $vb): ?>
          <img src="/media.php?file=<?= e($vb['image_path']) ?>" alt="Vision" title="<?= e($vb['title']) ?>" onclick="openVisionDetailModal('/media.php?file=<?= e($vb['image_path']) ?>', <?= e(json_encode($vb['title'])) ?>, <?= e(json_encode($vb['description'] ?? '')) ?>, <?= e(json_encode($project['title'])) ?>)">
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<?php else:
    $st = $pdo->prepare('SELECT p.*,
        (SELECT COUNT(*) FROM subprojects s WHERE s.project_id = p.id) AS sub_count,
        (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id AND t.status = "pending") AS open_tasks
        FROM projects p WHERE p.user_id = ? ORDER BY p.created_at DESC');
    $st->execute([$uid]);
    $projects = $st->fetchAll();
?>
<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
  <h2 style="margin:0;">📁 Seus Projetos</h2>
  <button type="button" class="btn btn-primary" onclick="openProjectModal()">+ Novo projeto</button>
</div>

<?php if (empty($projects)): ?>
  <div class="card empty-state">Você ainda não criou nenhum projeto. Clique em "+ Novo projeto" para começar!</div>
<?php else: ?>
  <div class="projects-grid">
    <?php foreach ($projects as $p): ?>
      <a class="card project-card" style="border-top-color:<?= e($p['color']) ?>; text-decoration:none; color:inherit;" href="/?page=projects&id=<?= (int)$p['id'] ?>">
        <div class="card-title" style="margin-bottom:6px;"><?= e($p['title']) ?></div>
        <div class="muted" style="font-size:13px; margin-bottom:10px;"><?= e($p['description'] ?: 'Sem descrição') ?></div>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
          <span class="badge"><?= (int)$p['sub_count'] ?> subprojetos</span>
          <span class="badge badge-muted"><?= (int)$p['open_tasks'] ?> tarefas abertas</span>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php endif; ?>
