<?php
/** @var PDO $pdo */
/** @var int $uid */
/** @var string $sub */
/** @var array $sidebarProjects */

$today = today_str();
if ($sub === 'events'):
    $groupBy = ($_GET['group'] ?? 'date') === 'project' ? 'project' : 'date';
    $q = trim((string)($_GET['q'] ?? ''));
    $filterDate = valid_date($_GET['date'] ?? null);

    $sql = 'SELECT e.*, p.title AS project_title, p.color AS project_color, sp.title AS subproject_title
            FROM events e
            LEFT JOIN projects p ON p.id = e.project_id
            LEFT JOIN subprojects sp ON sp.id = e.subproject_id
            WHERE e.user_id = ?';
    $params = [$uid];

    if ($q !== '') {
        $sql .= ' AND (e.title LIKE ? OR e.description LIKE ? OR p.title LIKE ?)';
        $like = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    if ($filterDate) {
        $sql .= ' AND e.event_date = ?';
        $params[] = $filterDate;
    }
    $sql .= $groupBy === 'project'
        ? ' ORDER BY COALESCE(p.title, "Sem projeto") ASC, e.event_date DESC, e.start_time ASC'
        : ' ORDER BY e.event_date DESC, e.start_time ASC';

    $st = $pdo->prepare($sql);
    $st->execute($params);
    $events = $st->fetchAll();

    if ($filterDate && $q === '') {
        $stRec = $pdo->prepare('SELECT e.*, p.title AS project_title, p.color AS project_color, sp.title AS subproject_title
                                FROM events e
                                LEFT JOIN projects p ON p.id = e.project_id
                                LEFT JOIN subprojects sp ON sp.id = e.subproject_id
                                WHERE e.user_id = ? AND e.recurrence_type <> "none" AND e.event_date <> ?');
        $stRec->execute([$uid, $filterDate]);
        foreach ($stRec->fetchAll() as $recEv) {
            $hits = expand_dates_in_range($recEv['event_date'], $recEv['recurrence_type'], $recEv['recurrence_days'], $recEv['recurrence_until'], $filterDate, $filterDate);
            if (!empty($hits)) {
                $recEv['matched_occurrence'] = $filterDate;
                $events[] = $recEv;
            }
        }
    }
?>
<div class="tabs">
  <a class="tab-btn" href="/?page=agenda&sub=calendar">📅 Calendário mensal</a>
  <a class="tab-btn active" href="/?page=agenda&sub=events">📌 Eventos</a>
</div>

<div class="card" style="margin-bottom:16px;">
  <form method="GET" action="/" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
    <input type="hidden" name="page" value="agenda">
    <input type="hidden" name="sub" value="events">
    <div style="flex:1; min-width:200px;">
      <label class="muted" style="font-size:12px; display:block; margin-bottom:4px;">Pesquisar evento por palavra-chave (para achar o dia)</label>
      <input class="form-control" type="text" name="q" value="<?= e($q) ?>" placeholder="Ex.: consulta, reunião, viagem...">
    </div>
    <div>
      <label class="muted" style="font-size:12px; display:block; margin-bottom:4px;">Pesquisar por dia específico</label>
      <input class="form-control" type="date" name="date" value="<?= e($filterDate ?? '') ?>">
    </div>
    <div>
      <label class="muted" style="font-size:12px; display:block; margin-bottom:4px;">Listar por</label>
      <select class="form-control" name="group">
        <option value="date" <?= $groupBy === 'date' ? 'selected' : '' ?>>Data</option>
        <option value="project" <?= $groupBy === 'project' ? 'selected' : '' ?>>Projeto</option>
      </select>
    </div>
    <button class="btn btn-primary" type="submit">Buscar</button>
    <a class="btn" href="/?page=agenda&sub=events">Limpar</a>
    <button type="button" class="btn btn-primary" onclick="openDayItemModal('<?= e($today) ?>', 'event')">+ Novo evento</button>
  </form>
</div>

<?php
$upcoming = [];
$past = [];
$horizon = (new DateTimeImmutable($today))->modify('+1 year')->format('Y-m-d');
foreach ($events as $ev) {
    if (isset($ev['matched_occurrence'])) {
        $disp = $ev['matched_occurrence'];
    } elseif ($filterDate) {
        $disp = $filterDate;
    } elseif ($ev['recurrence_type'] !== 'none') {
        $next = expand_dates_in_range($ev['event_date'], $ev['recurrence_type'], $ev['recurrence_days'], $ev['recurrence_until'], max($today, $ev['event_date']), $horizon);
        $disp = $next[0] ?? $ev['event_date'];
    } else {
        $disp = $ev['event_date'];
    }
    $ev['display_date'] = $disp;
    if ($disp >= $today) {
        $upcoming[] = $ev;
    } else {
        $past[] = $ev;
    }
}
$byProject = $groupBy === 'project';
usort($upcoming, fn($a, $b) => $byProject
    ? strcmp(($a['project_title'] ?? 'Sem projeto') . $a['display_date'] . ($a['start_time'] ?? ''), ($b['project_title'] ?? 'Sem projeto') . $b['display_date'] . ($b['start_time'] ?? ''))
    : strcmp($a['display_date'] . ($a['start_time'] ?? ''), $b['display_date'] . ($b['start_time'] ?? '')));
usort($past, fn($a, $b) => $byProject
    ? strcmp(($a['project_title'] ?? 'Sem projeto') . $b['display_date'], ($b['project_title'] ?? 'Sem projeto') . $a['display_date'])
    : strcmp($b['display_date'] . ($b['start_time'] ?? ''), $a['display_date'] . ($a['start_time'] ?? '')));

$renderEvents = function (array $list, string $emptyMsg) {
    if (empty($list)) {
        echo '<div class="empty-state">' . e($emptyMsg) . '</div>';
        return;
    }
    echo '<ul class="checklist">';
    foreach ($list as $ev) { ?>
      <li class="check-item">
        <div class="check-body">
          <div class="check-title">
            <?= e($ev['title']) ?>
            <?php if ($ev['item_kind'] === 'block'): ?><span class="badge">Bloco</span><?php endif; ?>
          </div>
          <?php if (!empty($ev['description'])): ?>
            <div class="muted" style="font-size:13px; margin-top:2px;"><?= nl2br(e($ev['description'])) ?></div>
          <?php endif; ?>
          <div class="check-meta">
            <span>📅 <strong><?= e(format_date_br($ev['display_date'])) ?></strong></span>
            <?php if ($ev['start_time']): ?><span>🕒 <?= e(substr($ev['start_time'], 0, 5)) ?><?= $ev['end_time'] ? ' – ' . e(substr($ev['end_time'], 0, 5)) : '' ?></span><?php endif; ?>
            <?php if ($ev['project_title']): ?>
              <span class="badge" style="background:<?= e($ev['project_color'] ?: '#dbe7f2') ?>22; color:<?= e($ev['project_color'] ?: '#3a566f') ?>;"><?= e($ev['project_title']) ?><?= $ev['subproject_title'] ? ' / ' . e($ev['subproject_title']) : '' ?></span>
            <?php endif; ?>
            <?php if ($ev['recurrence_type'] !== 'none'): ?><span class="badge">🔁 <?= $ev['recurrence_type'] === 'weekly' ? 'Semanal' : 'Mensal' ?></span><?php endif; ?>
          </div>
        </div>
        <div style="display:flex; gap:4px; flex-shrink:0;">
          <button type="button" class="btn btn-sm" onclick="openDayItemModal(null, null, null, null, <?= e(json_encode($ev)) ?>)">Editar</button>
          <button type="button" class="btn btn-sm btn-danger" onclick="deleteEvent(<?= (int)$ev['id'] ?>)">Excluir</button>
        </div>
      </li>
    <?php }
    echo '</ul>';
};
?>
<div class="card" style="margin-bottom:16px;">
  <div class="card-header">
    <h2 class="card-title">📌 Próximos eventos (<?= count($upcoming) ?>)</h2>
  </div>
  <?php $renderEvents($upcoming, 'Nenhum evento futuro encontrado para este filtro.'); ?>
</div>

<div class="card">
  <div class="card-header">
    <h2 class="card-title">🕘 Eventos passados (<?= count($past) ?>)</h2>
  </div>
  <?php $renderEvents($past, 'Nenhum evento passado encontrado para este filtro.'); ?>
</div>

<?php else: ?>
<div class="tabs">
  <a class="tab-btn active" href="/?page=agenda&sub=calendar">📅 Calendário mensal</a>
  <a class="tab-btn" href="/?page=agenda&sub=events">📌 Eventos</a>
</div>

<div class="card">
  <div class="cal-toolbar">
    <div style="display:flex; align-items:center; gap:8px;">
      <button type="button" class="btn btn-sm" onclick="shiftMainCal(-1)">◀</button>
      <h2 id="mainCalTitle" style="margin:0; font-size:18px; min-width:170px; text-align:center;"></h2>
      <button type="button" class="btn btn-sm" onclick="shiftMainCal(1)">▶</button>
      <button type="button" class="btn btn-sm" onclick="goTodayMainCal()">Hoje</button>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap; align-items:center;">
      <span class="cal-chip">Evento</span>
      <span class="cal-chip kind-block">Bloco</span>
      <span class="cal-chip kind-task">Tarefa</span>
      <span class="cal-chip kind-habit">Hábito</span>
      <button type="button" class="btn btn-primary btn-sm" onclick="openDayItemModal('<?= e($today) ?>')">+ Agendar item</button>
    </div>
  </div>
  <div id="mainCalendarMount"></div>
</div>
<?php endif; ?>
