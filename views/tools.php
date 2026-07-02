<div class="page-container">
<div class="card">
  <div class="card-header">Available Tools</div>
  <div class="card-body">
 if (empty($toolsList)): ?>
      <p style="color:#94a3b8">No tools available</p>
 else: ?>
 foreach ($toolsList as $name => $desc): ?>
      <div style="padding:10px 0;border-bottom:1px solid #f0f0f0">
        <strong style="font-family:monospace"><?= htmlspecialchars($name) ?></strong><br>
        <small style="color:#64748b"><?= htmlspecialchars($desc) ?></small>
      </div>
 endforeach ?>
 endif ?>
  </div>
</div>
</div>