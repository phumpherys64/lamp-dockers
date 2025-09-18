<?php
declare(strict_types=1);

session_start();
if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode(['csrf' => $_SESSION['csrf']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

