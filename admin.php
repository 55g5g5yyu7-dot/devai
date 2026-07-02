<?php
declare(strict_types=1);

// Simple auth
session_start();

require_once __DIR__ . '/core/Database.php';

$db = DevAI\Database::getInstance();
$pdo = $db->getPdo();

// Auth check
$isLoggedIn = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

// Handle login
if (!$isLoggedIn && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $user = $db->verifyUser($_POST['username'] ?? '', $_POST['password'] ?? '');
    if ($user) {
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_user'] = $user['username'];
        $_SESSION['admin_role'] = $user['role'];
        $isLoggedIn = true;
        header('Location: admin.php');
        exit;
    } else {
        $error = 'Invalid credentials';
    }
}

// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: admin.php');
    exit;
}

// Handle actions
if ($isLoggedIn && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'create_project') {
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        if ($name) {
            $db->createProject($name, $desc);
            header('Location: admin.php?msg=project_created');
            exit;
        }
    }
    elseif ($action === 'delete_project') {
        $db->deleteProject($_POST['project_name'] ?? '');
        header('Location: admin.php?msg=project_deleted');
        exit;
    }
    elseif ($action === 'add_chat') {
        $projectId = (int)$_POST['project_id'];
        $name = trim($_POST['chat_name'] ?? '');
        $display = trim($_POST['chat_display'] ?? '');
        if ($name) {
            $db->addChat($projectId, $name, $display);
            header('Location: admin.php?msg=chat_added');
            exit;
        }
    }
}

// If not logged in, show login form
if (!$isLoggedIn) {
    ?>
    <!DOCTYPE html>
    <html lang="ru">
    <head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DevAI Admin - Login</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
    body{background:#f4f6f9;display:flex;align-items:center;justify-content:center;min-height:100vh}
    .login-card{width:380px;padding:32px;background:#fff;border-radius:12px;box-shadow:0 4px 24px rgba(0,0,0,.08)}
    .login-card h3{margin-bottom:24px;text-align:center;color:#1e293b}
    </style>
    </head>
    <body>
    <div class="login-card">
      <h3>DevAI Admin</h3>
      <?php if (isset($error)): ?>
        <div class="alert alert-danger"><?= $error ?></div>
      <?php endif ?>
      <form method="post">
        <div class="mb-3">
          <label class="form-label">Username</label>
          <input type="text" name="username" class="form-control" required autofocus>
        </div>
        <div class="mb-3">
          <label class="form-label">Password</label>
          <input type="password" name="password" class="form-control" required>
        </div>
        <button type="submit" name="login" class="btn btn-primary w-100">Login</button>
      </form>
      <p class="text-muted text-center mt-3" style="font-size:12px">Default: admin / admin123</p>
    </div>
    </body>
    </html>
    <?php
    exit;
}

// Logged in - show admin panel
$projects = $db->getProjects();
$msg = $_GET['msg'] ?? '';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>DevAI Admin Panel</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
<style>
body{background:#f4f6f9;font-family:system-ui,sans-serif}
.navbar{background:#1e293b;color:#fff;padding:12px 24px;display:flex;justify-content:space-between;align-items:center}
.navbar h5{margin:0;color:#fff}
.navbar .user-info{font-size:13px;color:#94a3b8}
.container-main{max-width:1200px;margin:24px auto;padding:0 24px}
.stat-card{background:#fff;border-radius:10px;padding:20px;border:1px solid #e9ecef;text-align:center}
.stat-card .number{font-size:28px;font-weight:700;color:#6f42c1}
.stat-card .label{font-size:12px;color:#94a3b8;text-transform:uppercase;margin-top:4px}
.project-card{background:#fff;border-radius:10px;border:1px solid #e9ecef;margin-bottom:16px;overflow:hidden}
.project-card .header{padding:16px 20px;display:flex;justify-content:space-between;align-items:center;cursor:pointer;transition:background .1s}
.project-card .header:hover{background:#f8fafc}
.project-card .body{display:none;padding:0 20px 20px;border-top:1px solid #e9ecef;background:#fafbfc}
.project-card.open .body{display:block}
.project-card.open .header{background:#f8fafc;border-bottom:1px solid #e9ecef}
.chat-item{display:flex;align-items:center;justify-content:space-between;padding:10px 14px;margin:4px 0;background:#fff;border-radius:8px;border:1px solid #e9ecef;font-size:13px}
.message-preview{max-height:300px;overflow-y:auto;font-size:12px;background:#f8fafc;border-radius:8px;padding:10px}
.message-preview .msg{padding:4px 0;border-bottom:1px solid #f0f0f0}
.message-preview .msg .author{font-weight:600;color:#6f42c1}
.btn-purple{background:#6f42c1;color:#fff;border:none}
.btn-purple:hover{background:#5a32a3;color:#fff}
</style>
</head>
<body>
<div class="navbar">
  <h5>⚡ DevAI Admin Panel</h5>
  <div class="user-info">
    Logged in as <strong><?= htmlspecialchars($_SESSION['admin_user']) ?></strong> (<?= $_SESSION['admin_role'] ?>)
    <a href="?logout" class="btn btn-sm btn-outline-light ms-3">Logout</a>
  </div>
</div>

<div class="container-main">
  <?php if ($msg === 'project_created'): ?>
    <div class="alert alert-success">Project created successfully!</div>
  <?php elseif ($msg === 'project_deleted'): ?>
    <div class="alert alert-info">Project deleted.</div>
  <?php elseif ($msg === 'chat_added'): ?>
    <div class="alert alert-success">Chat added!</div>
  <?php endif ?>

  <!-- Stats -->
  <div class="row mb-4">
    <div class="col-md-3"><div class="stat-card"><div class="number"><?= count($projects) ?></div><div class="label">Projects</div></div></div>
    <div class="col-md-3">
      <div class="stat-card">
        <div class="number">
          <?php
            $totalChats = $pdo->query("SELECT COUNT(*) FROM `devai_chats`")->fetchColumn();
            echo $totalChats;
          ?>
        </div>
        <div class="label">Chats</div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="stat-card">
        <div class="number">
          <?php
            $totalMessages = $pdo->query("SELECT COUNT(*) FROM `devai_messages`")->fetchColumn();
            echo $totalMessages;
          ?>
        </div>
        <div class="label">Messages</div>
      </div>
    </div>
    <div class="col-md-3">
      <div class="stat-card">
        <div class="number"><?= round(memory_get_usage(true) / 1024 / 1024, 1) ?> MB</div>
        <div class="label">Memory</div>
      </div>
    </div>
  </div>

  <!-- Create Project -->
  <div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
      <strong>Create New Project</strong>
    </div>
    <div class="card-body">
      <form method="post" class="row g-3">
        <input type="hidden" name="action" value="create_project">
        <div class="col-md-4">
          <input type="text" name="name" class="form-control" placeholder="Project name" required>
        </div>
        <div class="col-md-6">
          <input type="text" name="description" class="form-control" placeholder="Description">
        </div>
        <div class="col-md-2">
          <button type="submit" class="btn btn-purple w-100">Create</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Projects List -->
  <h5 class="mb-3">Projects</h5>
  <?php foreach ($projects as $project): ?>
    <?php
      $chats = $db->getChats((int)$project['id']);
      $projectName = $project['name'];
    ?>
    <div class="project-card" id="proj-<?= htmlspecialchars($projectName) ?>">
      <div class="header" onclick="document.getElementById('proj-<?= htmlspecialchars($projectName) ?>').classList.toggle('open')">
        <div>
          <strong><?= htmlspecialchars($projectName) ?></strong>
          <span style="font-size:12px;color:#94a3b8;margin-left:12px"><?= htmlspecialchars($project['description'] ?? '') ?></span>
        </div>
        <div style="display:flex;align-items:center;gap:12px">
          <span style="font-size:11px;color:#94a3b8">v<?= $project['version'] ?> | <?= $project['chat_count'] ?> chats | <?= $project['message_count'] ?> msgs</span>
          <i class="bi bi-chevron-down" style="transition:transform .2s"></i>
        </div>
      </div>
      <div class="body">
        <div class="row mt-3">
          <div class="col-md-6">
            <h6 style="font-size:12px;text-transform:uppercase;color:#94a3b8">Chats</h6>
            <?php foreach ($chats as $chat): ?>
              <div class="chat-item">
                <span>💬 <?= htmlspecialchars($chat['display_name'] ?: $chat['name']) ?></span>
                <span style="font-size:11px;color:#94a3b8"><?= $chat['message_count'] ?> msgs | Last: <?= $chat['last_message'] ? date('H:i', strtotime($chat['last_message'])) : 'never' ?></span>
              </div>
            <?php endforeach ?>
            <form method="post" class="mt-2 row g-2">
              <input type="hidden" name="action" value="add_chat">
              <input type="hidden" name="project_id" value="<?= $project['id'] ?>">
              <div class="col-5"><input type="text" name="chat_name" class="form-control form-control-sm" placeholder="Chat ID" required></div>
              <div class="col-5"><input type="text" name="chat_display" class="form-control form-control-sm" placeholder="Display name"></div>
              <div class="col-2"><button type="submit" class="btn btn-sm btn-outline-primary w-100">+</button></div>
            </form>
          </div>
          <div class="col-md-6">
            <h6 style="font-size:12px;text-transform:uppercase;color:#94a3b8">Recent Messages</h6>
            <div class="message-preview">
              <?php
                if ($chats) {
                    $firstChatId = (int)$chats[0]['id'];
                    $msgs = $db->getMessages($firstChatId, 20);
                    if ($msgs) {
                        foreach ($msgs as $msg) {
                            $text = mb_substr($msg['text'] ?? '', 0, 80);
                            echo "<div class='msg'><span class='author'>{$msg['author']}</span>: " . htmlspecialchars($text) . "</div>";
                        }
                    } else {
                        echo '<p style="color:#94a3b8;text-align:center;padding:20px">No messages yet</p>';
                    }
                } else {
                    echo '<p style="color:#94a3b8;text-align:center;padding:20px">No chats</p>';
                }
              ?>
            </div>
          </div>
        </div>
        <div class="mt-3">
          <form method="post" onsubmit="return confirm('Delete project \'<?= htmlspecialchars($projectName) ?>\'?')" style="display:inline">
            <input type="hidden" name="action" value="delete_project">
            <input type="hidden" name="project_name" value="<?= htmlspecialchars($projectName) ?>">
            <button type="submit" class="btn btn-sm btn-outline-danger">Delete Project</button>
          </form>
        </div>
      </div>
    </div>
  <?php endforeach ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>