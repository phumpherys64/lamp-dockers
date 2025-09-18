<?php
declare(strict_types=1);

require __DIR__ . '/db.php';

// Sessions + CSRF
session_start();
if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf'];

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function verify_csrf(?string $token): bool { return is_string($token) && hash_equals($_SESSION['csrf'] ?? '', $token); }

$error = null;
$info  = null;

// Query params
$q = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : null;

// Handle POST actions (create/update/delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf'] ?? null)) {
        http_response_code(403);
        $error = 'Invalid CSRF token.';
    } else {
        $action = $_POST['action'] ?? 'create';
        try {
            if ($action === 'create') {
                $title = trim((string)($_POST['title'] ?? ''));
                $body  = trim((string)($_POST['body'] ?? ''));
                if ($title === '' || $body === '') {
                    $error = 'Both title and body are required.';
                } else {
                    $stmt = db()->prepare('INSERT INTO notes (title, body) VALUES (?, ?)');
                    $stmt->execute([$title, $body]);
                    $info = 'Note created.';
                }
            } elseif ($action === 'update') {
                $id = (int)($_POST['id'] ?? 0);
                $title = trim((string)($_POST['title'] ?? ''));
                $body  = trim((string)($_POST['body'] ?? ''));
                if ($id <= 0 || $title === '' || $body === '') {
                    $error = 'Valid id, title and body are required.';
                } else {
                    $stmt = db()->prepare('UPDATE notes SET title = ?, body = ? WHERE id = ?');
                    $stmt->execute([$title, $body, $id]);
                    $info = 'Note updated.';
                }
            } elseif ($action === 'delete') {
                $id = (int)($_POST['id'] ?? 0);
                if ($id <= 0) {
                    $error = 'Valid id is required.';
                } else {
                    $stmt = db()->prepare('DELETE FROM notes WHERE id = ?');
                    $stmt->execute([$id]);
                    $info = 'Note deleted.';
                }
            }

            // Redirect to avoid form resubmission; preserve q/page
            $loc = '/?';
            $params = [];
            if ($q !== '') $params['q'] = $q;
            if ($page > 1) $params['page'] = (string)$page;
            if (!empty($params)) { $loc .= http_build_query($params); }
            header('Location: ' . $loc);
            exit;
        } catch (Throwable $e) {
            $error = 'Database error: ' . h($e->getMessage());
        }
    }
}

// Fetch list (with search + pagination)
$total = 0;
$notes = [];
try {
    $where = '';
    $args = [];
    if ($q !== '') {
        $where = 'WHERE title LIKE ? OR body LIKE ?';
        $like = '%' . $q . '%';
        $args[] = $like; $args[] = $like;
    }

    $stmt = db()->prepare("SELECT COUNT(*) FROM notes $where");
    $stmt->execute($args);
    $total = (int)$stmt->fetchColumn();

    $pages = max(1, (int)ceil($total / $perPage));
    if ($page > $pages) { $page = $pages; }
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT id, title, body, created_at FROM notes $where ORDER BY id DESC LIMIT ? OFFSET ?";
    $stmt = db()->prepare($sql);
    $bindIndex = 1;
    foreach ($args as $a) { $stmt->bindValue($bindIndex++, $a, PDO::PARAM_STR); }
    $stmt->bindValue($bindIndex++, $perPage, PDO::PARAM_INT);
    $stmt->bindValue($bindIndex++, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $notes = $stmt->fetchAll();
} catch (Throwable $e) {
    $error = 'Database error: ' . h($e->getMessage());
}

// If editing, fetch that note
$editNote = null;
if ($editId) {
    try {
        $stmt = db()->prepare('SELECT id, title, body FROM notes WHERE id = ?');
        $stmt->execute([$editId]);
        $editNote = $stmt->fetch();
        if (!$editNote) { $editId = null; }
    } catch (Throwable $e) {
        $error = 'Database error: ' . h($e->getMessage());
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>LAMP Docker Notes</title>
  <meta name="csrf-token" content="<?= h($csrf) ?>">
  <style>
    body { font-family: system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif; margin: 2rem; }
    header { display: flex; align-items: baseline; gap: 1rem; }
    h1 { margin: 0; }
    form { margin: 1rem 0; display: grid; gap: .5rem; max-width: 480px; }
    input, textarea { padding: .5rem; font: inherit; }
    button { padding: .5rem .75rem; font: inherit; cursor: pointer; }
    .error { color: #b00020; margin: .5rem 0; }
    .info { color: #0b6; margin: .5rem 0; }
    .note { border: 1px solid #ddd; padding: .75rem; margin-bottom: .75rem; border-radius: .5rem; }
    .meta { color: #666; font-size: .9rem; }
    .empty { color: #666; }
    footer { margin-top: 2rem; color: #666; font-size: .9rem; }
    code { background: #f6f8fa; padding: 0 .25rem; }
    nav.pager { display:flex; gap:.5rem; margin: 1rem 0; }
    nav.pager a, nav.pager span { padding:.25rem .5rem; border:1px solid #ddd; border-radius:.25rem; text-decoration:none; color:#333; }
    nav.pager .current { background:#eee; font-weight:600; }
    form.inline { display:inline; }
  </style>
  </head>
<body>
  <header>
    <h1>Notes</h1>
    <small class="meta">LAMP app running in Docker</small>
  </header>

  <?php if ($error): ?>
    <div class="error"><?= $error ?></div>
  <?php endif; ?>
  <?php if ($info): ?>
    <div class="info"><?= h($info) ?></div>
  <?php endif; ?>

  <section>
    <form method="get" style="margin-bottom:1rem; display:flex; gap:.5rem; align-items:center;">
      <input name="q" value="<?= h($q) ?>" placeholder="Search notes">
      <button type="submit">Search</button>
      <?php if ($q !== ''): ?>
        <a href="/" style="margin-left:.5rem;">Clear</a>
      <?php endif; ?>
    </form>
    <div class="meta">
      <?php if ($q !== ''): ?>
        Showing results for “<?= h($q) ?>”.
      <?php endif; ?>
      Total: <?= (int)($total) ?>
    </div>
  </section>

  <section>
    <h2>Add a note</h2>
    <form method="post">
      <input name="title" placeholder="Title" required>
      <textarea name="body" rows="4" placeholder="Body" required></textarea>
      <input type="hidden" name="action" value="create">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <button type="submit">Save</button>
    </form>
  </section>

  <?php if ($editId && $editNote): ?>
  <section>
    <h2>Edit note #<?= (int)$editNote['id'] ?></h2>
    <form method="post">
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="id" value="<?= (int)$editNote['id'] ?>">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input name="title" value="<?= h((string)$editNote['title']) ?>" required>
      <textarea name="body" rows="4" required><?= h((string)$editNote['body']) ?></textarea>
      <button type="submit">Update</button>
      <?php
        $qs = [];
        if ($q !== '') $qs['q'] = $q;
        if ($page > 1) $qs['page'] = (string)$page;
        $back = '/' . (!empty($qs) ? '?' . http_build_query($qs) : '');
      ?>
      <a href="<?= h($back) ?>" style="margin-left:.5rem;">Cancel</a>
    </form>
  </section>
  <?php endif; ?>

  <section>
    <h2>All notes</h2>
    <?php if (!$notes): ?>
      <p class="empty">No notes yet.</p>
    <?php else: ?>
      <?php foreach ($notes as $n): ?>
        <?php
          $qs = ['page'=>(string)$page];
          if ($q !== '') $qs['q'] = $q;
        ?>
        <div class="note">
          <div class="meta">#<?= (int)$n['id'] ?> · <?= h((string)$n['created_at']) ?></div>
          <h3><?= h((string)$n['title']) ?></h3>
          <p><?= nl2br(h((string)$n['body'])) ?></p>
          <div>
            <a href="/?<?= http_build_query($qs + ['edit' => (int)$n['id']]) ?>">Edit</a>
            <form method="post" class="inline" onsubmit="return confirm('Delete this note?');">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
              <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
              <button type="submit" style="margin-left:.5rem;">Delete</button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>

  <section>
    <h2>API demo</h2>
    <div style="display:flex; gap:.5rem; align-items:center; margin-bottom:.5rem;">
      <button id="btn-load">Load notes (API)</button>
      <span id="load-status" class="meta"></span>
    </div>
    <form id="api-create" style="display:grid; gap:.5rem; max-width:480px;">
      <input name="title" placeholder="Title via API">
      <textarea name="body" rows="3" placeholder="Body via API"></textarea>
      <button type="submit">Create via API</button>
      <span id="create-status" class="meta"></span>
    </form>
    <div id="api-list" style="margin-top:1rem;"></div>
    <pre id="api-output" style="background:#f6f8fa; padding:.5rem; border-radius:.25rem; overflow:auto; max-height:240px;"></pre>
  </section>

  <?php if ($total > $perPage): ?>
    <?php
      $pages = max(1, (int)ceil($total / $perPage));
      $qsBase = [];
      if ($q !== '') $qsBase['q'] = $q;
    ?>
    <nav class="pager">
      <?php for ($p = 1; $p <= $pages; $p++): ?>
        <?php $link = '/?' . http_build_query($qsBase + ['page' => $p]); ?>
        <?php if ($p === $page): ?>
          <span class="current"><?= $p ?></span>
        <?php else: ?>
          <a href="<?= h($link) ?>"><?= $p ?></a>
        <?php endif; ?>
      <?php endfor; ?>
    </nav>
  <?php endif; ?>

  <footer>
    Visit phpMyAdmin at <code>http://localhost:8081</code> (server: <code>mysql</code>). ·
    API: <a href="/api.php">/api.php</a> · CSRF: <a href="/csrf.php">/csrf.php</a>
  </footer>
  <script>
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const out = document.getElementById('api-output');
    const loadBtn = document.getElementById('btn-load');
    const loadStatus = document.getElementById('load-status');
    const createForm = document.getElementById('api-create');
    const createStatus = document.getElementById('create-status');
    const apiList = document.getElementById('api-list');

    function show(obj) {
      out.textContent = JSON.stringify(obj, null, 2);
    }

    async function renderList() {
      loadStatus.textContent = 'Loading...';
      apiList.innerHTML = '';
      try {
        const res = await fetch('/api.php?q=&page=1&per_page=10', { credentials: 'same-origin' });
        const data = await res.json();
        show(data);
        const arr = Array.isArray(data?.data) ? data.data : [];
        if (arr.length === 0) {
          apiList.textContent = 'No notes via API.';
        } else {
          for (const n of arr) {
            const row = document.createElement('div');
            row.className = 'note';
            row.innerHTML = `
              <div class="meta">#${n.id} · ${n.created_at || ''}</div>
              <div class="view">
                <strong>${(n.title||'').toString().replace(/</g,'&lt;')}</strong>
                <div>${(n.body||'').toString().replace(/</g,'&lt;')}</div>
                <button data-id="${n.id}" class="btn-edit" style="margin-top:.25rem;">Edit (API)</button>
                <button data-id="${n.id}" class="btn-del" style="margin-top:.25rem; margin-left:.5rem;">Delete (API)</button>
              </div>
              <form class="edit" style="display:none; margin-top:.5rem;">
                <input name="title" value="${(n.title||'').toString().replace(/"/g,'&quot;').replace(/</g,'&lt;')}" />
                <textarea name="body" rows="3">${(n.body||'').toString().replace(/</g,'&lt;')}</textarea>
                <div style="margin-top:.25rem;">
                  <button data-id="${n.id}" class="btn-save" type="button">Save</button>
                  <button type="button" class="btn-cancel" style="margin-left:.5rem;">Cancel</button>
                </div>
              </form>
            `;
            apiList.appendChild(row);
          }
          apiList.addEventListener('click', async (e) => {
            const t = e.target;
            if (!t || !t.classList) return;
            if (t.classList.contains('btn-del')) {
              const id = t.getAttribute('data-id');
              if (id && confirm('Delete via API?')) {
                await fetch(`/api.php?id=${encodeURIComponent(id)}`, {
                  method: 'DELETE',
                  credentials: 'same-origin',
                  headers: { 'X-CSRF-Token': csrf }
                });
                renderList();
              }
            } else if (t.classList.contains('btn-edit')) {
              const card = t.closest('.note');
              if (!card) return;
              card.querySelector('.view').style.display = 'none';
              card.querySelector('form.edit').style.display = '';
            } else if (t.classList.contains('btn-cancel')) {
              const card = t.closest('.note');
              if (!card) return;
              card.querySelector('.view').style.display = '';
              card.querySelector('form.edit').style.display = 'none';
            } else if (t.classList.contains('btn-save')) {
              const id = t.getAttribute('data-id');
              const card = t.closest('.note');
              const form = card.querySelector('form.edit');
              const fd = new FormData(form);
              const title = (fd.get('title')||'').toString();
              const body = (fd.get('body')||'').toString();
              await fetch(`/api.php?id=${encodeURIComponent(id)}`, {
                method: 'PUT',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify({ title, body })
              });
              renderList();
            }
          }, { once: true });
        }
        loadStatus.textContent = `Loaded ${data?.meta?.total ?? 0} total`;
      } catch (e) {
        loadStatus.textContent = 'Error loading';
      }
    }

    loadBtn?.addEventListener('click', renderList);

    createForm?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(createForm);
      const title = (fd.get('title')||'').toString();
      const body = (fd.get('body')||'').toString();
      if (!title || !body) { createStatus.textContent = 'Title and body required'; return; }
      createStatus.textContent = 'Creating...';
      try {
        const res = await fetch('/api.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
          body: JSON.stringify({ title, body })
        });
        const data = await res.json();
        show(data);
        if (res.ok) {
          createStatus.textContent = 'Created.';
          createForm.reset();
          renderList();
        }
        else { createStatus.textContent = 'Error creating'; }
      } catch (e) {
        createStatus.textContent = 'Error creating';
      }
    });

    // Auto-load on first visit
    renderList();
  </script>
</body>
</html>
