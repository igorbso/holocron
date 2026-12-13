<?php
declare(strict_types=1);

function start_holocron_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.gc_maxlifetime', (string)(60 * 60 * 24 * 14));
    session_name('HOLOCRON_SESS');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 14,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token(): string {
    start_holocron_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool {
    start_holocron_session();
    if (!$token || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function current_user_id(): ?int {
    start_holocron_session();
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

function current_user(bool $refresh = false): ?array {
    static $cached = null;
    $uid = current_user_id();
    if (!$uid) {
        return null;
    }
    if ($cached === null || $refresh) {
        $stmt = db()->prepare('SELECT id, username, display_name, avatar_path, widgets_json, quick_notes, created_at FROM users WHERE id = ?');
        $stmt->execute([$uid]);
        $row = $stmt->fetch();
        if (!$row) {
            unset($_SESSION['user_id']);
            return null;
        }
        $row['widgets'] = $row['widgets_json'] ? json_decode($row['widgets_json'], true) : [];
        if (!is_array($row['widgets'])) {
            $row['widgets'] = [];
        }
        $cached = $row;
    }
    return $cached;
}

function require_login(bool $isApi = false): array {
    $user = current_user();
    if (!$user) {
        if ($isApi) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Não autenticado']);
            exit;
        }
        header('Location: /?page=login');
        exit;
    }
    return $user;
}

function attempt_login(string $username, string $password): bool {
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $pdo = db();
    $pdo->prepare('DELETE FROM login_attempts WHERE created_at < (NOW() - INTERVAL 1 DAY)')->execute();
    $cnt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at > (NOW() - INTERVAL 15 MINUTE)');
    $cnt->execute([$ip]);
    if ((int)$cnt->fetchColumn() >= 5) {
        return false; // bloqueado: muitas tentativas
    }
    $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([trim($username)]);
    $user = $stmt->fetch();
    if (!$user || !password_verify($password, $user['password_hash'])) {
        $pdo->prepare('INSERT INTO login_attempts (ip) VALUES (?)')->execute([$ip]);
        return false;
    }
    $pdo->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$ip]);
    start_holocron_session();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    return true;
}

function logout_user(): void {
    start_holocron_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool)$params['secure'], (bool)$params['httponly']);
    }
    session_destroy();
}
