<div class="page-container">
<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:24px">
  <h4 style="margin:0">Projects</h4>
  <button class="btn-purple" onclick="createProject()">+ New Project</button>
</div>

<?php if (empty($projects)): ?>
  <div class="empty-state"><p>No projects yet</p></div>
<?php else: ?>
  <?php foreach ($projects as $p): ?>
  <div class="card">
    <div class="card-header" onclick="this.parentElement.querySelector('.card-body').classList.toggle('d-none')" style="cursor:pointer">
      <div>
        <strong><?php echo htmlspecialchars($p["name"]); ?></strong>
        <small style="color:#94a3b8;margin-left:12px"><?php echo htmlspecialchars($p["description"] ?? ""); ?></small>
      </div>
      <div style="display:flex;align-items:center;gap:12px;font-size:11px;color:#94a3b8">
        v<?php echo $p["version"]; ?> | <?php echo count($p["chats"] ?? []); ?> chats
        <?php if ($p["has_git"]): ?>| 🔗 Git<?php endif; ?>
        <i class="bi bi-chevron-down"></i>
      </div>
    </div>
    <div class="card-body" style="display:none">
      <h6 style="font-size:11px;text-transform:uppercase;color:#94a3b8;margin-bottom:12px">Chats</h6>
      <?php foreach (($p["chats"] ?? ["main" => "Основной чат"]) as $cn => $cd): ?>
      <div style="display:flex;align-items:center;justify-content:space-between;padding:8px 12px;margin:4px 0;background:#f8fafc;border-radius:8px;border:1px solid #e9ecef">
        <span>💬 <?php echo htmlspecialchars($cd ?: $cn); ?></span>
        <a href="/devai/chat/<?php echo $p["name"]; ?>/<?php echo $cn; ?>" class="btn-purple" style="font-size:12px;text-decoration:none">Open</a>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endforeach; ?>
<?php endif; ?>
</div>

<script>
function createProject(){var n=prompt("Project name:");if(!n)return;$.post("/devai/api",{cmd:"project create "+n+" "+n},null,"json").then(function(r){if(r.ok)location.reload();else alert(r.error||"Failed")})}
</script>