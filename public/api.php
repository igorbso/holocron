<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/auth.php';
require_once dirname(__DIR__) . '/app/helpers.php';

$user = require_login(true);
$uid = (int)$user['id'];
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = (string)($_GET['action'] ?? $_POST['action'] ?? '');

if ($method !== 'GET') {
    $csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? null);
    if (!$csrf) {
        $body = json_input();
        $csrf = $body['csrf_token'] ?? null;
    }
    if (!verify_csrf($csrf)) {
        json_response(['ok' => false, 'error' => 'Token CSRF inválido. Recarregue a página.'], 403);
    }
}

function check_refs(PDO $pdo, int $uid, ?int &$projId, ?int &$subId): void {
    if ($projId !== null && $projId > 0) {
        $st = $pdo->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ?');
        $st->execute([$projId, $uid]);
        if (!$st->fetch()) {
            json_response(['ok' => false, 'error' => 'Projeto inválido.'], 422);
        }
    } else {
        $projId = null;
    }
    if ($subId !== null && $subId > 0) {
        $st = $pdo->prepare('SELECT project_id FROM subprojects WHERE id = ? AND user_id = ?');
        $st->execute([$subId, $uid]);
        $row = $st->fetch();
        if (!$row || ($projId !== null && (int)$row['project_id'] !== $projId)) {
            json_response(['ok' => false, 'error' => 'Subprojeto inválido.'], 422);
        }
    } else {
        $subId = null;
    }
}

function get_subprojects_map(PDO $pdo, int $uid): array {
    $st = $pdo->prepare('SELECT id, project_id, title FROM subprojects WHERE user_id = ? ORDER BY title');
    $st->execute([$uid]);
    return $st->fetchAll();
}

function build_calendar_range(PDO $pdo, int $uid, string $start, string $end): array {
    $itemsByDate = [];
    $push = function (string $date, array $item) use (&$itemsByDate) {
        $itemsByDate[$date][] = $item;
    };

    // 1. Events & Blocks
    $st = $pdo->prepare('SELECT e.*, p.title AS project_title, p.color AS project_color, sp.title AS subproject_title
                         FROM events e
                         LEFT JOIN projects p ON p.id = e.project_id
                         LEFT JOIN subprojects sp ON sp.id = e.subproject_id
                         WHERE e.user_id = ? AND e.event_date <= ?');
    $st->execute([$uid, $end]);
    foreach ($st->fetchAll() as $ev) {
        $dates = expand_dates_in_range(
            $ev['event_date'],
            $ev['recurrence_type'],
            $ev['recurrence_days'],
            $ev['recurrence_until'],
            $start,
            $end
        );
        foreach ($dates as $d) {
            $push($d, [
                'kind' => $ev['item_kind'], // event | block
                'id' => (int)$ev['id'],
                'title' => $ev['title'],
                'description' => $ev['description'],
                'date' => $d,
                'base_date' => $ev['event_date'],
                'time' => $ev['start_time'] ? substr($ev['start_time'], 0, 5) : '',
                'end_time' => $ev['end_time'] ? substr($ev['end_time'], 0, 5) : '',
                'project_id' => $ev['project_id'] ? (int)$ev['project_id'] : null,
                'project_title' => $ev['project_title'],
                'project_color' => $ev['project_color'],
                'subproject_title' => $ev['subproject_title'],
                'recurrence_type' => $ev['recurrence_type'],
                'recurrence_days' => $ev['recurrence_days'],
                'recurrence_until' => $ev['recurrence_until'],
                'item_kind' => $ev['item_kind'],
                'event_date' => $ev['event_date'],
                'start_time' => $ev['start_time'],
                'subproject_id' => $ev['subproject_id'] ? (int)$ev['subproject_id'] : null,
            ]);
        }
    }

    // 2. Tasks flagged show_on_calendar = 1
    $st = $pdo->prepare('SELECT t.*, p.title AS project_title, p.color AS project_color, sp.title AS subproject_title
                         FROM tasks t
                         LEFT JOIN projects p ON p.id = t.project_id
                         LEFT JOIN subprojects sp ON sp.id = t.subproject_id
                         WHERE t.user_id = ? AND t.show_on_calendar = 1 AND t.due_date IS NOT NULL');
    $st->execute([$uid]);
    foreach ($st->fetchAll() as $tk) {
        $dates = expand_dates_in_range(
            $tk['due_date'],
            $tk['recurrence_type'],
            $tk['recurrence_days'],
            null,
            $start,
            $end
        );
        foreach ($dates as $d) {
            $push($d, [
                'kind' => 'task',
                'id' => (int)$tk['id'],
                'title' => $tk['title'],
                'description' => $tk['description'],
                'date' => $d,
                'time' => $tk['due_time'] ? substr($tk['due_time'], 0, 5) : '',
                'importance' => $tk['importance'],
                'status' => $tk['status'],
                'due_date' => $tk['due_date'],
                'due_time' => $tk['due_time'],
                'show_on_calendar' => (int)$tk['show_on_calendar'],
                'recurrence_type' => $tk['recurrence_type'],
                'recurrence_days' => $tk['recurrence_days'],
                'project_id' => $tk['project_id'] ? (int)$tk['project_id'] : null,
                'subproject_id' => $tk['subproject_id'] ? (int)$tk['subproject_id'] : null,
                'project_title' => $tk['project_title'],
                'project_color' => $tk['project_color'],
                'subproject_title' => $tk['subproject_title'],
            ]);
        }
    }

    // 3. Habits scheduled on calendar
    $st = $pdo->prepare('SELECT h.*, p.title AS project_title FROM habits h LEFT JOIN projects p ON p.id = h.project_id WHERE h.user_id = ? AND h.is_active = 1 AND h.show_on_calendar = 1');
    $st->execute([$uid]);
    $habits = $st->fetchAll();

    // Load habit logs in range
    $logsStmt = $pdo->prepare('SELECT habit_id, log_date FROM habit_logs WHERE user_id = ? AND log_date BETWEEN ? AND ?');
    $logsStmt->execute([$uid, $start, $end]);
    $logSet = [];
    foreach ($logsStmt->fetchAll() as $lg) {
        $logSet[$lg['habit_id'] . ':' . $lg['log_date']] = true;
    }

    foreach ($habits as $hb) {
        $days = array_filter(array_map('intval', explode(',', (string)$hb['recurrence_days'])), fn($x) => $x >= 1 && $x <= 7);
        if (empty($days)) {
            continue;
        }
        $cur = new DateTimeImmutable($start);
        $endDt = new DateTimeImmutable($end);
        while ($cur <= $endDt) {
            $dStr = $cur->format('Y-m-d');
            if ($dStr >= substr($hb['created_at'], 0, 10) && in_array((int)$cur->format('N'), $days, true)) {
                $push($dStr, [
                    'kind' => 'habit',
                    'id' => (int)$hb['id'],
                    'title' => $hb['title'],
                    'date' => $dStr,
                    'time' => $hb['scheduled_time'] ? substr($hb['scheduled_time'], 0, 5) : '',
                    'done' => isset($logSet[$hb['id'] . ':' . $dStr]),
                    'project_title' => $hb['project_title'],
                ]);
            }
            $cur = $cur->modify('+1 day');
        }
    }

    // Sort each day's items by time
    foreach ($itemsByDate as &$list) {
        usort($list, fn($a, $b) => strcmp($a['time'] ?: '99:99', $b['time'] ?: '99:99'));
    }
    return $itemsByDate;
}

try {
    switch ($action) {
        case 'bootstrap': {
            $today = today_str();
            $st = $pdo->prepare('SELECT t.*, p.title AS project_title, p.color AS project_color
                                 FROM tasks t
                                 LEFT JOIN projects p ON p.id = t.project_id
                                 WHERE t.user_id = ? AND t.status = "pending"
                                 ORDER BY (t.due_date IS NOT NULL AND t.due_date < ?) DESC, t.due_date ASC, FIELD(t.importance,"alta","media","baixa")
                                 LIMIT 12');
            $st->execute([$uid, $today]);
            $pending = $st->fetchAll();

            $month = (string)($_GET['month'] ?? date('Y-m'));
            if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
                $month = date('Y-m');
            }
            $start = $month . '-01';
            $end = (new DateTimeImmutable($start))->format('Y-m-t');
            $calendar = build_calendar_range($pdo, $uid, $start, $end);
            json_response([
                'ok' => true,
                'today' => $today,
                'pending_tasks' => $pending,
                'calendar' => $calendar,
                'subprojects' => get_subprojects_map($pdo, $uid),
            ]);
        }

        case 'calendar_month': {
            $month = (string)($_GET['month'] ?? date('Y-m'));
            if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
                $month = date('Y-m');
            }
            $first = new DateTimeImmutable($month . '-01');
            $start = $first->modify('-7 days')->format('Y-m-d');
            $end = $first->modify('last day of this month')->modify('+7 days')->format('Y-m-d');
            json_response([
                'ok' => true,
                'month' => $month,
                'items' => build_calendar_range($pdo, $uid, $start, $end),
            ]);
        }

        case 'save_event': {
            $d = json_input();
            $id = (int)($d['id'] ?? 0);
            $title = trim((string)($d['title'] ?? ''));
            $date = valid_date($d['event_date'] ?? null);
            if ($title === '' || !$date) {
                json_response(['ok' => false, 'error' => 'Título e data válidos são obrigatórios.'], 422);
            }
            $kind = in_array(($d['item_kind'] ?? 'event'), ['event', 'block'], true) ? ($d['item_kind'] ?? 'event') : 'event';
            $recType = in_array(($d['recurrence_type'] ?? 'none'), ['none', 'weekly', 'monthly'], true) ? ($d['recurrence_type'] ?? 'none') : 'none';
            $recDays = trim((string)($d['recurrence_days'] ?? '')) ?: null;
            $recUntil = valid_date($d['recurrence_until'] ?? null);
            $projId = !empty($d['project_id']) ? (int)$d['project_id'] : null;
            $subId = !empty($d['subproject_id']) ? (int)$d['subproject_id'] : null;
            check_refs($pdo, $uid, $projId, $subId);

            if ($id > 0) {
                $st = $pdo->prepare('UPDATE events SET title=?, description=?, item_kind=?, event_date=?, start_time=?, end_time=?, project_id=?, subproject_id=?, recurrence_type=?, recurrence_days=?, recurrence_until=? WHERE id=? AND user_id=?');
                $st->execute([$title, trim((string)($d['description'] ?? '')), $kind, $date, valid_time($d['start_time'] ?? null), valid_time($d['end_time'] ?? null), $projId, $subId, $recType, $recDays, $recUntil, $id, $uid]);
            } else {
                $st = $pdo->prepare('INSERT INTO events (user_id, project_id, subproject_id, title, description, item_kind, event_date, start_time, end_time, recurrence_type, recurrence_days, recurrence_until) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
                $st->execute([$uid, $projId, $subId, $title, trim((string)($d['description'] ?? '')), $kind, $date, valid_time($d['start_time'] ?? null), valid_time($d['end_time'] ?? null), $recType, $recDays, $recUntil]);
                $id = (int)$pdo->lastInsertId();
            }
            json_response(['ok' => true, 'id' => $id]);
        }

        case 'delete_event': {
            $d = json_input();
            $st = $pdo->prepare('DELETE FROM events WHERE id = ? AND user_id = ?');
            $st->execute([(int)($d['id'] ?? 0), $uid]);
            json_response(['ok' => true]);
        }

        case 'save_task': {
            $d = json_input();
            $id = (int)($d['id'] ?? 0);
            $title = trim((string)($d['title'] ?? ''));
            if ($title === '') {
                json_response(['ok' => false, 'error' => 'Título da tarefa é obrigatório.'], 422);
            }
            $imp = in_array(($d['importance'] ?? 'media'), ['alta', 'media', 'baixa'], true) ? ($d['importance'] ?? 'media') : 'media';
            $dueDate = valid_date($d['due_date'] ?? null);
            $dueTime = valid_time($d['due_time'] ?? null);
            $showCal = !empty($d['show_on_calendar']) ? 1 : 0;
            $recType = in_array(($d['recurrence_type'] ?? 'none'), ['none', 'weekly', 'monthly'], true) ? ($d['recurrence_type'] ?? 'none') : 'none';
            $recDays = trim((string)($d['recurrence_days'] ?? '')) ?: null;
            $projId = !empty($d['project_id']) ? (int)$d['project_id'] : null;
            $subId = !empty($d['subproject_id']) ? (int)$d['subproject_id'] : null;
            check_refs($pdo, $uid, $projId, $subId);

            if ($id > 0) {
                $st = $pdo->prepare('UPDATE tasks SET title=?, description=?, due_date=?, due_time=?, importance=?, show_on_calendar=?, recurrence_type=?, recurrence_days=?, project_id=?, subproject_id=? WHERE id=? AND user_id=?');
                $st->execute([$title, trim((string)($d['description'] ?? '')), $dueDate, $dueTime, $imp, $showCal, $recType, $recDays, $projId, $subId, $id, $uid]);
            } else {
                $st = $pdo->prepare('INSERT INTO tasks (user_id, project_id, subproject_id, title, description, due_date, due_time, importance, show_on_calendar, recurrence_type, recurrence_days) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                $st->execute([$uid, $projId, $subId, $title, trim((string)($d['description'] ?? '')), $dueDate, $dueTime, $imp, $showCal, $recType, $recDays]);
                $id = (int)$pdo->lastInsertId();
            }
            json_response(['ok' => true, 'id' => $id]);
        }

        case 'toggle_task': {
            $d = json_input();
            $id = (int)($d['id'] ?? 0);
            $st = $pdo->prepare('SELECT status FROM tasks WHERE id = ? AND user_id = ?');
            $st->execute([$id, $uid]);
            $row = $st->fetch();
            if (!$row) {
                json_response(['ok' => false, 'error' => 'Tarefa não encontrada.'], 404);
            }
            if ($row['status'] === 'pending') {
                $up = $pdo->prepare('UPDATE tasks SET status = "done", completed_at = NOW() WHERE id = ? AND user_id = ?');
                $up->execute([$id, $uid]);
                json_response(['ok' => true, 'status' => 'done']);
            } else {
                $up = $pdo->prepare('UPDATE tasks SET status = "pending", completed_at = NULL WHERE id = ? AND user_id = ?');
                $up->execute([$id, $uid]);
                json_response(['ok' => true, 'status' => 'pending']);
            }
        }

        case 'delete_task': {
            $d = json_input();
            $st = $pdo->prepare('DELETE FROM tasks WHERE id = ? AND user_id = ?');
            $st->execute([(int)($d['id'] ?? 0), $uid]);
            json_response(['ok' => true]);
        }

        case 'tasks_chart': {
            $period = (string)($_GET['period'] ?? 'week');
            $today = new DateTimeImmutable(today_str());
            $labels = [];
            $counts = [];

            if ($period === 'year') {
                $start = $today->modify('-11 months')->modify('first day of this month')->format('Y-m-d');
                $st = $pdo->prepare("SELECT DATE_FORMAT(completed_at, '%Y-%m') AS bucket, COUNT(*) AS total
                                     FROM tasks WHERE user_id = ? AND status = 'done' AND completed_at >= ?
                                     GROUP BY bucket");
                $st->execute([$uid, $start . ' 00:00:00']);
                $map = [];
                foreach ($st->fetchAll() as $r) {
                    $map[$r['bucket']] = (int)$r['total'];
                }
                for ($i = 11; $i >= 0; $i--) {
                    $m = $today->modify("-{$i} months");
                    $k = $m->format('Y-m');
                    $labels[] = $m->format('m/Y');
                    $counts[] = $map[$k] ?? 0;
                }
            } else {
                $daysCount = $period === 'month' ? 29 : 6;
                $start = $today->modify("-{$daysCount} days")->format('Y-m-d');
                $st = $pdo->prepare("SELECT DATE(completed_at) AS bucket, COUNT(*) AS total
                                     FROM tasks WHERE user_id = ? AND status = 'done' AND completed_at >= ?
                                     GROUP BY bucket");
                $st->execute([$uid, $start . ' 00:00:00']);
                $map = [];
                foreach ($st->fetchAll() as $r) {
                    $map[$r['bucket']] = (int)$r['total'];
                }
                for ($i = $daysCount; $i >= 0; $i--) {
                    $d = $today->modify("-{$i} days");
                    $k = $d->format('Y-m-d');
                    $labels[] = $d->format('d/m');
                    $counts[] = $map[$k] ?? 0;
                }
            }
            json_response(['ok' => true, 'labels' => $labels, 'counts' => $counts]);
        }

        case 'save_project': {
            $d = json_input();
            $id = (int)($d['id'] ?? 0);
            $title = trim((string)($d['title'] ?? ''));
            if ($title === '') {
                json_response(['ok' => false, 'error' => 'Título do projeto é obrigatório.'], 422);
            }
            $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($d['color'] ?? '')) ? $d['color'] : '#4B6A88';
            if ($id > 0) {
                $st = $pdo->prepare('UPDATE projects SET title=?, description=?, color=? WHERE id=? AND user_id=?');
                $st->execute([$title, trim((string)($d['description'] ?? '')), $color, $id, $uid]);
            } else {
                $st = $pdo->prepare('INSERT INTO projects (user_id, title, description, color) VALUES (?,?,?,?)');
                $st->execute([$uid, $title, trim((string)($d['description'] ?? '')), $color]);
                $id = (int)$pdo->lastInsertId();
            }
            json_response(['ok' => true, 'id' => $id]);
        }

        case 'delete_project': {
            $d = json_input();
            $st = $pdo->prepare('DELETE FROM projects WHERE id = ? AND user_id = ?');
            $st->execute([(int)($d['id'] ?? 0), $uid]);
            json_response(['ok' => true]);
        }

        case 'save_subproject': {
            $d = json_input();
            $id = (int)($d['id'] ?? 0);
            $title = trim((string)($d['title'] ?? ''));
            if ($title === '') {
                json_response(['ok' => false, 'error' => 'Título é obrigatório.'], 422);
            }
            $desc = trim((string)($d['description'] ?? ''));
            if ($id > 0) {
                $st = $pdo->prepare('UPDATE subprojects SET title=?, description=? WHERE id=? AND user_id=?');
                $st->execute([$title, $desc, $id, $uid]);
                json_response(['ok' => true, 'id' => $id]);
            }
            $projId = (int)($d['project_id'] ?? 0);
            if ($projId <= 0) {
                json_response(['ok' => false, 'error' => 'Projeto e título são obrigatórios.'], 422);
            }
            $own = $pdo->prepare('SELECT id FROM projects WHERE id = ? AND user_id = ?');
            $own->execute([$projId, $uid]);
            if (!$own->fetch()) {
                json_response(['ok' => false, 'error' => 'Projeto não encontrado.'], 404);
            }
            $st = $pdo->prepare('INSERT INTO subprojects (user_id, project_id, title, description) VALUES (?,?,?,?)');
            $st->execute([$uid, $projId, $title, $desc]);
            json_response(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
        }

        case 'delete_subproject': {
            $d = json_input();
            $st = $pdo->prepare('DELETE FROM subprojects WHERE id = ? AND user_id = ?');
            $st->execute([(int)($d['id'] ?? 0), $uid]);
            json_response(['ok' => true]);
        }

        case 'save_note': {
            $d = json_input();
            $id = (int)($d['id'] ?? 0);
            $projId = (int)($d['project_id'] ?? 0);
            $subId = !empty($d['subproject_id']) ? (int)$d['subproject_id'] : null;
            check_refs($pdo, $uid, $projId, $subId);
            $title = trim((string)($d['title'] ?? ''));
            $content = trim((string)($d['content'] ?? ''));
            if ($projId <= 0 || $title === '' || $content === '') {
                json_response(['ok' => false, 'error' => 'Título e conteúdo da nota são obrigatórios.'], 422);
            }
            if ($id > 0) {
                $st = $pdo->prepare('UPDATE project_notes SET title=?, content=?, subproject_id=? WHERE id=? AND user_id=?');
                $st->execute([$title, $content, $subId, $id, $uid]);
            } else {
                $st = $pdo->prepare('INSERT INTO project_notes (user_id, project_id, subproject_id, title, content) VALUES (?,?,?,?,?)');
                $st->execute([$uid, $projId, $subId, $title, $content]);
                $id = (int)$pdo->lastInsertId();
            }
            json_response(['ok' => true, 'id' => $id]);
        }

        case 'delete_note': {
            $d = json_input();
            $st = $pdo->prepare('DELETE FROM project_notes WHERE id = ? AND user_id = ?');
            $st->execute([(int)($d['id'] ?? 0), $uid]);
            json_response(['ok' => true]);
        }

        case 'save_list': {
            $d = json_input();
            $id = (int)($d['id'] ?? 0);
            $title = trim((string)($d['title'] ?? ''));
            if ($title === '') {
                json_response(['ok' => false, 'error' => 'Título da lista é obrigatório.'], 422);
            }
            $projId = !empty($d['project_id']) ? (int)$d['project_id'] : null;
            $subId = !empty($d['subproject_id']) ? (int)$d['subproject_id'] : null;
            check_refs($pdo, $uid, $projId, $subId);
            if ($id > 0) {
                $st = $pdo->prepare('UPDATE lists SET title=?, description=?, project_id=?, subproject_id=? WHERE id=? AND user_id=?');
                $st->execute([$title, trim((string)($d['description'] ?? '')), $projId, $subId, $id, $uid]);
            } else {
                $st = $pdo->prepare('INSERT INTO lists (user_id, project_id, subproject_id, title, description) VALUES (?,?,?,?,?)');
                $st->execute([$uid, $projId, $subId, $title, trim((string)($d['description'] ?? ''))]);
                $id = (int)$pdo->lastInsertId();
            }
            json_response(['ok' => true, 'id' => $id]);
        }

        case 'delete_list': {
            $d = json_input();
            $st = $pdo->prepare('DELETE FROM lists WHERE id = ? AND user_id = ?');
            $st->execute([(int)($d['id'] ?? 0), $uid]);
            json_response(['ok' => true]);
        }

        case 'add_list_item': {
            $d = json_input();
            $listId = (int)($d['list_id'] ?? 0);
            $content = trim((string)($d['content'] ?? ''));
            if ($listId <= 0 || $content === '') {
                json_response(['ok' => false, 'error' => 'Texto do item é obrigatório.'], 422);
            }
            $own = $pdo->prepare('SELECT id FROM lists WHERE id = ? AND user_id = ?');
            $own->execute([$listId, $uid]);
            if (!$own->fetch()) {
                json_response(['ok' => false, 'error' => 'Lista não encontrada.'], 404);
            }
            $st = $pdo->prepare('INSERT INTO list_items (list_id, content) VALUES (?, ?)');
            $st->execute([$listId, $content]);
            json_response(['ok' => true, 'id' => (int)$pdo->lastInsertId(), 'content' => $content]);
        }

        case 'delete_list_item': {
            $d = json_input();
            $st = $pdo->prepare('DELETE li FROM list_items li INNER JOIN lists l ON l.id = li.list_id WHERE li.id = ? AND l.user_id = ?');
            $st->execute([(int)($d['id'] ?? 0), $uid]);
            json_response(['ok' => true]);
        }

        case 'update_list_item': {
            $d = json_input();
            $content = trim((string)($d['content'] ?? ''));
            if ($content === '') {
                json_response(['ok' => false, 'error' => 'Texto do item é obrigatório.'], 422);
            }
            $st = $pdo->prepare('UPDATE list_items li INNER JOIN lists l ON l.id = li.list_id SET li.content = ? WHERE li.id = ? AND l.user_id = ?');
            $st->execute([$content, (int)($d['id'] ?? 0), $uid]);
            json_response(['ok' => true]);
        }

        case 'toggle_list_item': {
            $d = json_input();
            $st = $pdo->prepare('UPDATE list_items li INNER JOIN lists l ON l.id = li.list_id SET li.is_done = 1 - li.is_done WHERE li.id = ? AND l.user_id = ?');
            $st->execute([(int)($d['id'] ?? 0), $uid]);
            json_response(['ok' => true]);
        }

        case 'save_goal': {
            $id = (int)($_POST['id'] ?? 0);
            $title = trim((string)($_POST['title'] ?? ''));
            if ($title === '') {
                json_response(['ok' => false, 'error' => 'Título do objetivo é obrigatório.'], 422);
            }
            $desc = trim((string)($_POST['description'] ?? ''));
            $projId = !empty($_POST['project_id']) ? (int)$_POST['project_id'] : null;
            $noSub = null;
            check_refs($pdo, $uid, $projId, $noSub);

            $oldImage = null;
            if ($id > 0) {
                $st = $pdo->prepare('SELECT image_path FROM goals WHERE id = ? AND user_id = ?');
                $st->execute([$id, $uid]);
                $row = $st->fetch();
                if (!$row) {
                    json_response(['ok' => false, 'error' => 'Objetivo não encontrado.'], 404);
                }
                $oldImage = $row['image_path'];
            }
            $image = $oldImage;
            if (!empty($_FILES['image']['tmp_name'])) {
                $new = save_uploaded_image($_FILES['image'], 'vision');
                if ($new) {
                    delete_uploaded_image($oldImage);
                    $image = $new;
                }
            } elseif (!empty($_POST['remove_image'])) {
                delete_uploaded_image($oldImage);
                $image = null;
            }
            if ($id > 0) {
                $st = $pdo->prepare('UPDATE goals SET title=?, description=?, project_id=?, image_path=? WHERE id=? AND user_id=?');
                $st->execute([$title, $desc, $projId, $image, $id, $uid]);
            } else {
                $st = $pdo->prepare('INSERT INTO goals (user_id, project_id, title, description, image_path) VALUES (?,?,?,?,?)');
                $st->execute([$uid, $projId, $title, $desc, $image]);
                $id = (int)$pdo->lastInsertId();
            }
            json_response(['ok' => true, 'id' => $id]);
        }

        case 'delete_goal': {
            $d = json_input();
            $id = (int)($d['id'] ?? 0);
            $st = $pdo->prepare('SELECT image_path FROM goals WHERE id = ? AND user_id = ?');
            $st->execute([$id, $uid]);
            $row = $st->fetch();
            if ($row) {
                delete_uploaded_image($row['image_path']);
                $pdo->prepare('DELETE FROM goals WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
            }
            json_response(['ok' => true]);
        }

        case 'save_goal_item': {
            $d = json_input();
            $content = trim((string)($d['content'] ?? ''));
            if ($content === '') {
                json_response(['ok' => false, 'error' => 'Texto da meta é obrigatório.'], 422);
            }
            $id = (int)($d['id'] ?? 0);
            if ($id > 0) {
                $st = $pdo->prepare('UPDATE goal_items gi INNER JOIN goals g ON g.id = gi.goal_id SET gi.content = ? WHERE gi.id = ? AND g.user_id = ?');
                $st->execute([$content, $id, $uid]);
                json_response(['ok' => true, 'id' => $id]);
            }
            $goalId = (int)($d['goal_id'] ?? 0);
            $own = $pdo->prepare('SELECT id FROM goals WHERE id = ? AND user_id = ?');
            $own->execute([$goalId, $uid]);
            if (!$own->fetch()) {
                json_response(['ok' => false, 'error' => 'Objetivo não encontrado.'], 404);
            }
            $st = $pdo->prepare('INSERT INTO goal_items (goal_id, content) VALUES (?, ?)');
            $st->execute([$goalId, $content]);
            json_response(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
        }

        case 'toggle_goal_item': {
            $d = json_input();
            $st = $pdo->prepare('UPDATE goal_items gi INNER JOIN goals g ON g.id = gi.goal_id SET gi.is_done = 1 - gi.is_done WHERE gi.id = ? AND g.user_id = ?');
            $st->execute([(int)($d['id'] ?? 0), $uid]);
            json_response(['ok' => true]);
        }

        case 'delete_goal_item': {
            $d = json_input();
            $st = $pdo->prepare('DELETE gi FROM goal_items gi INNER JOIN goals g ON g.id = gi.goal_id WHERE gi.id = ? AND g.user_id = ?');
            $st->execute([(int)($d['id'] ?? 0), $uid]);
            json_response(['ok' => true]);
        }

        case 'save_goal_note': {
            $d = json_input();
            $content = trim((string)($d['content'] ?? ''));
            if ($content === '') {
                json_response(['ok' => false, 'error' => 'A nota não pode ficar vazia.'], 422);
            }
            $id = (int)($d['id'] ?? 0);
            if ($id > 0) {
                $st = $pdo->prepare('UPDATE goal_notes n INNER JOIN goals g ON g.id = n.goal_id SET n.content = ? WHERE n.id = ? AND g.user_id = ?');
                $st->execute([$content, $id, $uid]);
                json_response(['ok' => true, 'id' => $id]);
            }
            $goalId = (int)($d['goal_id'] ?? 0);
            $own = $pdo->prepare('SELECT id FROM goals WHERE id = ? AND user_id = ?');
            $own->execute([$goalId, $uid]);
            if (!$own->fetch()) {
                json_response(['ok' => false, 'error' => 'Objetivo não encontrado.'], 404);
            }
            $st = $pdo->prepare('INSERT INTO goal_notes (goal_id, content) VALUES (?, ?)');
            $st->execute([$goalId, $content]);
            json_response(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
        }

        case 'delete_goal_note': {
            $d = json_input();
            $st = $pdo->prepare('DELETE n FROM goal_notes n INNER JOIN goals g ON g.id = n.goal_id WHERE n.id = ? AND g.user_id = ?');
            $st->execute([(int)($d['id'] ?? 0), $uid]);
            json_response(['ok' => true]);
        }

        case 'save_habit': {
            $d = json_input();
            $id = (int)($d['id'] ?? 0);
            $title = trim((string)($d['title'] ?? ''));
            $goal = max(1, min(7, (int)($d['weekly_goal'] ?? 3)));
            if ($title === '') {
                json_response(['ok' => false, 'error' => 'Nome do hábito é obrigatório.'], 422);
            }
            $projId = !empty($d['project_id']) ? (int)$d['project_id'] : null;
            $noSub = null;
            check_refs($pdo, $uid, $projId, $noSub);
            $recDays = trim((string)($d['recurrence_days'] ?? '')) ?: null;
            $schedTime = valid_time($d['scheduled_time'] ?? null);
            $showCal = !empty($d['show_on_calendar']) ? 1 : 0;

            if ($id > 0) {
                $st = $pdo->prepare('UPDATE habits SET title=?, weekly_goal=?, project_id=?, recurrence_days=?, scheduled_time=?, show_on_calendar=? WHERE id=? AND user_id=?');
                $st->execute([$title, $goal, $projId, $recDays, $schedTime, $showCal, $id, $uid]);
            } else {
                $st = $pdo->prepare('INSERT INTO habits (user_id, project_id, title, weekly_goal, recurrence_days, scheduled_time, show_on_calendar) VALUES (?,?,?,?,?,?,?)');
                $st->execute([$uid, $projId, $title, $goal, $recDays, $schedTime, $showCal]);
                $id = (int)$pdo->lastInsertId();
            }
            json_response(['ok' => true, 'id' => $id]);
        }

        case 'toggle_habit_log': {
            $d = json_input();
            $habitId = (int)($d['habit_id'] ?? 0);
            $date = valid_date($d['log_date'] ?? null) ?? today_str();
            $own = $pdo->prepare('SELECT id FROM habits WHERE id = ? AND user_id = ?');
            $own->execute([$habitId, $uid]);
            if (!$own->fetch()) {
                json_response(['ok' => false, 'error' => 'Hábito não encontrado.'], 404);
            }
            $chk = $pdo->prepare('SELECT id FROM habit_logs WHERE habit_id = ? AND log_date = ?');
            $chk->execute([$habitId, $date]);
            if ($chk->fetch()) {
                $del = $pdo->prepare('DELETE FROM habit_logs WHERE habit_id = ? AND log_date = ?');
                $del->execute([$habitId, $date]);
                json_response(['ok' => true, 'checked' => false]);
            } else {
                $ins = $pdo->prepare('INSERT INTO habit_logs (habit_id, user_id, log_date) VALUES (?,?,?)');
                $ins->execute([$habitId, $uid, $date]);
                json_response(['ok' => true, 'checked' => true]);
            }
        }

        case 'delete_habit': {
            $d = json_input();
            $st = $pdo->prepare('DELETE FROM habits WHERE id = ? AND user_id = ?');
            $st->execute([(int)($d['id'] ?? 0), $uid]);
            json_response(['ok' => true]);
        }

        case 'save_weight_goal': {
            $d = json_input();
            $target = (float)str_replace(',', '.', (string)($d['target_weight'] ?? '0'));
            $startW = isset($d['start_weight']) && $d['start_weight'] !== '' ? (float)str_replace(',', '.', (string)$d['start_weight']) : null;
            $targetDate = valid_date($d['target_date'] ?? null);
            if ($target <= 0 || !$targetDate) {
                json_response(['ok' => false, 'error' => 'Informe peso meta válido e data alvo.'], 422);
            }
            $pdo->prepare('UPDATE weight_goals SET is_active = 0 WHERE user_id = ?')->execute([$uid]);
            $st = $pdo->prepare('INSERT INTO weight_goals (user_id, start_weight, target_weight, target_date, notes, is_active) VALUES (?,?,?,?,?,1)');
            $st->execute([$uid, $startW, $target, $targetDate, trim((string)($d['notes'] ?? ''))]);
            json_response(['ok' => true]);
        }

        case 'save_weight_log': {
            $d = json_input();
            $weight = (float)str_replace(',', '.', (string)($d['weight'] ?? '0'));
            $date = valid_date($d['log_date'] ?? null) ?? today_str();
            if ($weight <= 0 || $weight > 500) {
                json_response(['ok' => false, 'error' => 'Peso inválido.'], 422);
            }
            $st = $pdo->prepare('INSERT INTO weight_logs (user_id, weight, log_date, note) VALUES (?,?,?,?)
                                 ON DUPLICATE KEY UPDATE weight = VALUES(weight), note = VALUES(note)');
            $st->execute([$uid, $weight, $date, trim((string)($d['note'] ?? ''))]);
            json_response(['ok' => true]);
        }

        case 'delete_weight_log': {
            $d = json_input();
            $st = $pdo->prepare('DELETE FROM weight_logs WHERE id = ? AND user_id = ?');
            $st->execute([(int)($d['id'] ?? 0), $uid]);
            json_response(['ok' => true]);
        }

        case 'save_widgets': {
            $d = json_input();
            $catalog = available_widgets_catalog();
            $incoming = is_array($d['widgets'] ?? null) ? $d['widgets'] : [];
            $clean = [];
            foreach ($incoming as $w) {
                if (is_string($w) && isset($catalog[$w]) && !in_array($w, $clean, true)) {
                    $clean[] = $w;
                }
            }
            $st = $pdo->prepare('UPDATE users SET widgets_json = ? WHERE id = ?');
            $st->execute([json_encode($clean), $uid]);
            json_response(['ok' => true, 'widgets' => $clean]);
        }

        case 'save_quick_notes': {
            $d = json_input();
            $st = $pdo->prepare('UPDATE users SET quick_notes = ? WHERE id = ?');
            $st->execute([(string)($d['quick_notes'] ?? ''), $uid]);
            json_response(['ok' => true]);
        }

        default:
            json_response(['ok' => false, 'error' => 'Ação desconhecida.'], 400);
    }
} catch (Throwable $e) {
    if ($e instanceof PDOException || !($e instanceof RuntimeException)) {
        error_log('Holocron API error [' . $action . ']: ' . $e->getMessage());
        json_response(['ok' => false, 'error' => 'Erro interno. Tente novamente.'], 500);
    }
    json_response(['ok' => false, 'error' => $e->getMessage()], 500);
}
