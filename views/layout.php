<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>DevAI - <?= htmlspecialchars($title ?? "DevAI") ?></title>
<link rel="icon" type="image/svg+xml" href="/devai/favicon.svg">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:system-ui,-apple-system,sans-serif;background:#f4f6f9}
.navbar-top{background:#1e293b;color:#fff;padding:0 24px;display:flex;align-items:center;justify-content:space-between;height:48px}
.navbar-top a{color:#fff;text-decoration:none}
.navbar-top .brand{font-size:18px;font-weight:800}
.navbar-top .brand span{color:#6f42c1}
.navbar-top .nav-links{display:flex;gap:4px}
.navbar-top .nav-links a{color:#94a3b8;padding:6px 12px;border-radius:6px;font-size:13px;transition:all .15s}
.navbar-top .nav-links a:hover,.navbar-top .nav-links a.active{color:#fff;background:rgba(111,66,193,.3)}
.page-container{max-width:1200px;margin:0 auto;padding:24px}
.card{border:1px solid #e9ecef;border-radius:12px;background:#fff;margin-bottom:16px;overflow:hidden}
.card-header{padding:14px 20px;background:#fff;border-bottom:1px solid #e9ecef;font-weight:600;display:flex;align-items:center;justify-content:space-between}
.card-body{padding:20px}
.btn-purple{background:#6f42c1;color:#fff;border:none;padding:8px 16px;border-radius:6px;cursor:pointer;font-size:13px}
.btn-purple:hover{background:#5a32a3}
.empty-state{text-align:center;padding:40px;color:#94a3b8}
.empty-state i{font-size:40px;display:block;margin-bottom:12px;opacity:.5}
</style>
</head>
<body>
<div class="navbar-top">
  <a href="/devai/" class="brand">Dev<span>AI</span></a>
  <div class="nav-links">
    <a href="/devai/" class="<?= ($active ?? "") === "chat" ? "active" : "" ?>">💬 Chat</a>
    <a href="/devai/projects" class="<?= ($active ?? "") === "projects" ? "active" : "" ?>">📁 Projects</a>
    <a href="/devai/rules" class="<?= ($active ?? "") === "rules" ? "active" : "" ?>">📋 Rules</a>
    <a href="/devai/tools" class="<?= ($active ?? "") === "tools" ? "active" : "" ?>">🔧 Tools</a>
    <a href="/devai/admin" class="<?= ($active ?? "") === "admin" ? "active" : "" ?>">⚙️ Admin</a>
  </div>
  <div style="color:#94a3b8;font-size:13px">
 if (isset($_SESSION["admin_logged_in"])): ?>
= htmlspecialchars($_SESSION["admin_user"] ?? "") ?> | <a href="/devai/admin?logout" style="color:#94a3b8">Exit</a>
 endif ?>
  </div>
</div>
= $content ?? "" ?>
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>