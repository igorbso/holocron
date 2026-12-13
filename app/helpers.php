<?php
declare(strict_types=1);

function e(?string $val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_response(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_input(): array {
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $_POST;
}

function today_str(): string {
    return (new DateTimeImmutable('now'))->format('Y-m-d');
}

function format_date_br(?string $dateStr): string {
    if (!$dateStr) {
        return '';
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', substr($dateStr, 0, 10));
    return $dt ? $dt->format('d/m/Y') : $dateStr;
}

function valid_date(?string $dateStr): ?string {
    if (!$dateStr) {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $dateStr);
    if (!$dt || $dt->format('Y-m-d') !== $dateStr) {
        return null;
    }
    return $dateStr;
}

function valid_time(?string $timeStr): ?string {
    if (!$timeStr) {
        return null;
    }
    if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $timeStr)) {
        return strlen($timeStr) === 5 ? $timeStr . ':00' : $timeStr;
    }
    return null;
}

function save_uploaded_image(array $file, string $subdir): ?string {
    if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    if (($file['size'] ?? 0) > 12 * 1024 * 1024) {
        throw new RuntimeException('Imagem excede o limite de 12MB.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Formato inválido. Use JPG, PNG, WEBP ou GIF.');
    }
    $subdir = trim($subdir, '/');
    $targetDir = HOLOCRON_STORAGE . '/' . $subdir;
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0770, true);
    }
    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $dest = $targetDir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        throw new RuntimeException('Falha ao salvar o arquivo enviado.');
    }
    chmod($dest, 0660);
    return $subdir . '/' . $filename;
}

function delete_uploaded_image(?string $relPath): void {
    if (!$relPath) {
        return;
    }
    $clean = str_replace(['..', '\\'], '', $relPath);
    $full = HOLOCRON_STORAGE . '/' . ltrim($clean, '/');
    if (is_file($full)) {
        @unlink($full);
    }
}

/**
 * Expands a single item with recurrence rules across [rangeStart, rangeEnd] (Y-m-d).
 * recurrence_type: none | weekly | monthly
 * recurrence_days:
 *   - weekly: comma-separated ISO weekday numbers 1(Mon)..7(Sun), e.g. "1,3,5"
 *   - monthly: comma-separated day numbers 1..31, e.g. "5,20" OR "times:N" (falls back to base day)
 */
function expand_dates_in_range(string $baseDate, string $recType, ?string $recDays, ?string $recUntil, string $rangeStart, string $rangeEnd): array {
    $dates = [];
    if ($recType === 'none' || !$recType) {
        if ($baseDate >= $rangeStart && $baseDate <= $rangeEnd) {
            $dates[] = $baseDate;
        }
        return $dates;
    }

    $effectiveStart = max($baseDate, $rangeStart);
    $effectiveEnd = $recUntil ? min($recUntil, $rangeEnd) : $rangeEnd;
    if ($effectiveStart > $effectiveEnd) {
        return $dates;
    }

    $cur = new DateTimeImmutable($effectiveStart);
    $end = new DateTimeImmutable($effectiveEnd);
    $baseDt = new DateTimeImmutable($baseDate);

    if ($recType === 'weekly') {
        $days = array_filter(array_map('intval', explode(',', (string)$recDays)), fn($d) => $d >= 1 && $d <= 7);
        if (empty($days)) {
            $days = [(int)$baseDt->format('N')];
        }
        while ($cur <= $end) {
            if (in_array((int)$cur->format('N'), $days, true)) {
                $dates[] = $cur->format('Y-m-d');
            }
            $cur = $cur->modify('+1 day');
        }
        return $dates;
    }

    if ($recType === 'monthly') {
        $days = array_filter(array_map('intval', explode(',', (string)$recDays)), fn($d) => $d >= 1 && $d <= 31);
        if (empty($days)) {
            $days = [(int)$baseDt->format('j')];
        }
        while ($cur <= $end) {
            $dayNum = (int)$cur->format('j');
            $lastDay = (int)$cur->format('t');
            // Dias 29-31 caem no último dia dos meses mais curtos.
            if (in_array($dayNum, $days, true) || ($dayNum === $lastDay && max($days) > $lastDay)) {
                $dates[] = $cur->format('Y-m-d');
            }
            $cur = $cur->modify('+1 day');
        }
        return $dates;
    }

    return $dates;
}

function available_widgets_catalog(): array {
    return [
        'tasks_summary' => ['title' => 'Tarefas a Cumprir & Pendentes', 'desc' => 'Checklist rápido das suas tarefas atuais e atrasadas'],
        'tasks_chart'   => ['title' => 'Produtividade (Tarefas Realizadas)', 'desc' => 'Gráfico de tarefas concluídas por semana, mês ou ano'],
        'habits_week'   => ['title' => 'Hábitos da Semana', 'desc' => 'Progresso semanal frente às suas metas'],
        'weight_goal'   => ['title' => 'Meta de Peso', 'desc' => 'Peso atual, meta temporal e variação'],
        'vision_board'  => ['title' => 'Vision Board', 'desc' => 'Miniatura em mosaico das imagens dos seus objetivos'],
        'projects_box'  => ['title' => 'Projetos Ativos', 'desc' => 'Acesso rápido aos seus projetos'],
    ];
}
