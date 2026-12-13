<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/config.php';
require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/auth.php';

require_login(false);

$file = (string)($_GET['file'] ?? '');
$clean = str_replace(['..', '\\', "\0"], '', ltrim($file, '/'));
if (!preg_match('#^(avatars|vision)/[a-f0-9]{32}\.(jpg|png|webp|gif)$#', $clean)) {
    http_response_code(404);
    exit;
}
$full = HOLOCRON_STORAGE . '/' . $clean;
if (!is_file($full)) {
    http_response_code(404);
    exit;
}

$ext = pathinfo($full, PATHINFO_EXTENSION);
$mimes = [
    'jpg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
    'gif' => 'image/gif',
];
header('Content-Type: ' . ($mimes[$ext] ?? 'application/octet-stream'));
header('Cache-Control: private, max-age=86400');
header('Content-Length: ' . filesize($full));
readfile($full);
