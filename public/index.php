<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/auth.php';
require_once dirname(__DIR__) . '/app/helpers.php';

start_holocron_session();

$page = (string)($_GET['page'] ?? 'dashboard');
$sub = (string)($_GET['sub'] ?? '');

// Logout
if ($page === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (verify_csrf($_POST['csrf_token'] ?? null)) {
        logout_user();
    }
    header('Location: /?page=login');
    exit;
}

// Login
if ($page === 'login') {
    if (current_user()) {
        header('Location: /?page=dashboard');
        exit;
    }
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verify_csrf($_POST['csrf_token'] ?? null)) {
            $error = 'Sessão expirada. Tente novamente.';
        } else {
            $u = (string)($_POST['username'] ?? '');
            $p = (string)($_POST['password'] ?? '');
            if (attempt_login($u, $p)) {
                header('Location: /?page=dashboard');
                exit;
            }
            $error = 'Usuário ou senha inválidos.';
        }
    }
    require HOLOCRON_ROOT . '/views/login.php';
    exit;
}

$user = require_login(false);
$uid = (int)$user['id'];
$pdo = db();

// Settings POST handling
$flashOk = null;
$flashErr = null;
if ($page === 'settings' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $flashErr = 'Token de segurança inválido.';
    } else {
        $act = (string)($_POST['action'] ?? '');
        try {
            if ($act === 'update_profile') {
                $displayName = trim((string)($_POST['display_name'] ?? ''));
                if ($displayName === '') {
                    throw new RuntimeException('O nome exibido não pode ficar vazio.');
                }
                $avatarPath = $user['avatar_path'];
                if (!empty($_POST['remove_avatar'])) {
                    delete_uploaded_image($avatarPath);
                    $avatarPath = null;
                } elseif (!empty($_FILES['avatar']['tmp_name'])) {
                    $newPath = save_uploaded_image($_FILES['avatar'], 'avatars');
                    if ($newPath) {
                        delete_uploaded_image($avatarPath);
                        $avatarPath = $newPath;
                    }
                }
                $st = $pdo->prepare('UPDATE users SET display_name = ?, avatar_path = ? WHERE id = ?');
                $st->execute([$displayName, $avatarPath, $uid]);
                $user = current_user(true);
                $flashOk = 'Perfil atualizado com sucesso!';
            } elseif ($act === 'change_password') {
                $cur = (string)($_POST['current_password'] ?? '');
                $new = (string)($_POST['new_password'] ?? '');
                $conf = (string)($_POST['confirm_password'] ?? '');
                $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
                $st->execute([$uid]);
                $row = $st->fetch();
                if (!$row || !password_verify($cur, $row['password_hash'])) {
                    throw new RuntimeException('Senha atual incorreta.');
                }
                if (strlen($new) < 6) {
                    throw new RuntimeException('A nova senha deve ter pelo menos 6 caracteres.');
                }
                if ($new !== $conf) {
                    throw new RuntimeException('A confirmação da nova senha não confere.');
                }
                $hash = password_hash($new, PASSWORD_DEFAULT);
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $uid]);
                $flashOk = 'Senha atualizada com sucesso!';
            }
        } catch (Throwable $ex) {
            $flashErr = $ex->getMessage();
        }
    }
}

$stProj = $pdo->prepare('SELECT id, title, color FROM projects WHERE user_id = ? AND status = "active" ORDER BY title ASC');
$stProj->execute([$uid]);
$sidebarProjects = $stProj->fetchAll();

if ($page === 'vision') {
    header('Location: /?page=lifestyle&sub=goals&view=vision');
    exit;
}

$allowedPages = [
    'dashboard' => ['Painel', 'views/dashboard.php', true],
    'agenda'    => ['Agenda', 'views/agenda.php', false],
    'projects'  => ['Projetos', 'views/projects.php', false],
    'tasks'     => ['Tarefas', 'views/tasks.php', false],
    'lists'     => ['Listas', 'views/lists.php', false],
    'lifestyle' => ['Lifestyle', 'views/lifestyle.php', false],
    'settings'  => ['Configurações', 'views/settings.php', false],
];

if (!isset($allowedPages[$page])) {
    $page = 'dashboard';
}
[$pageTitle, $viewFile, $showRightPanel] = $allowedPages[$page];

if ($page === 'agenda' && $sub === '') $sub = 'calendar';
if ($page === 'tasks' && $sub === '') $sub = 'checklist';
if ($page === 'lifestyle' && $sub === '') $sub = 'habits';

ob_start();
require HOLOCRON_ROOT . '/' . $viewFile;
$contentHtml = ob_get_clean();

require HOLOCRON_ROOT . '/views/layout.php';
