<?php
declare(strict_types=1);

require __DIR__ . '/db.php';
session_start();

header('Content-Type: application/json; charset=utf-8');

function respond(int $code, $data): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function require_csrf(): void {
    $h = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($h) || $h === '' || !hash_equals($_SESSION['csrf'] ?? '', $h)) {
        respond(403, ['error' => 'Invalid CSRF token']);
    }
}

// Helpers
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
// Method override via _method for clients that can only POST
if ($method === 'POST' && isset($_POST['_method'])) {
    $method = strtoupper((string)$_POST['_method']);
}

// Parse JSON body if provided
$raw = file_get_contents('php://input') ?: '';
$json = null;
if ($raw !== '' && strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === 0) {
    $json = json_decode($raw, true);
}

// Query parameters
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$q = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = max(1, min(100, (int)($_GET['per_page'] ?? 10)));

try {
    if ($method === 'GET') {
        if ($id > 0) {
            $stmt = db()->prepare('SELECT id, title, body, created_at FROM notes WHERE id = ?');
            $stmt->execute([$id]);
            $note = $stmt->fetch();
            if (!$note) respond(404, ['error' => 'Not found']);
            respond(200, ['data' => $note]);
        }

        $where = '';
        $args = [];
        if ($q !== '') { $where = 'WHERE title LIKE ? OR body LIKE ?'; $like = "%$q%"; $args = [$like, $like]; }

        $stmt = db()->prepare("SELECT COUNT(*) FROM notes $where");
        $stmt->execute($args);
        $total = (int)$stmt->fetchColumn();
        $pages = max(1, (int)ceil($total / $perPage));
        if ($page > $pages) { $page = $pages; }
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT id, title, body, created_at FROM notes $where ORDER BY id DESC LIMIT ? OFFSET ?";
        $stmt = db()->prepare($sql);
        $bind = 1;
        foreach ($args as $a) { $stmt->bindValue($bind++, $a, PDO::PARAM_STR); }
        $stmt->bindValue($bind++, $perPage, PDO::PARAM_INT);
        $stmt->bindValue($bind++, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();
        respond(200, [
            'data' => $rows,
            'meta' => [
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'pages' => $pages,
                'q' => $q,
            ]
        ]);
    }

    if ($method === 'POST') {
        require_csrf();
        $payload = is_array($json) ? $json : $_POST;
        $title = trim((string)($payload['title'] ?? ''));
        $body  = trim((string)($payload['body'] ?? ''));
        if ($title === '' || $body === '') respond(422, ['error' => 'title and body are required']);
        $stmt = db()->prepare('INSERT INTO notes (title, body) VALUES (?, ?)');
        $stmt->execute([$title, $body]);
        $id = (int)db()->lastInsertId();
        respond(201, ['data' => ['id' => $id, 'title' => $title, 'body' => $body]]);
    }

    if ($method === 'PUT' || $method === 'PATCH') {
        require_csrf();
        if ($id <= 0) respond(400, ['error' => 'id required']);
        $payload = is_array($json) ? $json : [];
        $title = trim((string)($payload['title'] ?? ''));
        $body  = trim((string)($payload['body'] ?? ''));
        if ($title === '' || $body === '') respond(422, ['error' => 'title and body are required']);
        $stmt = db()->prepare('UPDATE notes SET title = ?, body = ? WHERE id = ?');
        $stmt->execute([$title, $body, $id]);
        respond(200, ['data' => ['id' => $id, 'title' => $title, 'body' => $body]]);
    }

    if ($method === 'DELETE') {
        require_csrf();
        if ($id <= 0) respond(400, ['error' => 'id required']);
        $stmt = db()->prepare('DELETE FROM notes WHERE id = ?');
        $stmt->execute([$id]);
        respond(204, null);
    }

    respond(405, ['error' => 'Method not allowed']);
} catch (Throwable $e) {
    respond(500, ['error' => 'Server error', 'detail' => $e->getMessage()]);
}

