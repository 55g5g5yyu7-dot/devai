<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set("display_errors", "0");

session_start();

spl_autoload_register(function(string $class): void {
    $prefix = "DevAI";
    $baseDir = __DIR__ . "/core/";
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    $relativeClass = substr($class, $len + 1);
    $file = $baseDir . str_replace("\\", "/", $relativeClass) . ".php";
    if (file_exists($file)) {
        require_once $file;
    }
});

if (file_exists(__DIR__ . "/.env")) {
    $lines = file(__DIR__ . "/.env", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), "#")) continue;
        if (str_contains($line, "=")) {
            list($key, $value) = explode("=", $line, 2);
            $_ENV[trim($key)] = trim($value);
        }
    }
}

$config = file_exists(__DIR__ . "/config.php") ? require __DIR__ . "/config.php" : null;

try { $db = DevAI\Database::getInstance(); $useDb = true; } catch (\Throwable $e) { $useDb = false; }

$requestUri = $_SERVER["REQUEST_URI"] ?? "/";
$basePath = "/devai";
$path = str_replace($basePath, "", parse_url($requestUri, PHP_URL_PATH));
$path = "/" . trim($path, "/");
$routes = explode("/", trim($path, "/"));
$page = $routes[0] ?? "";

if ($page === "api" || $path === "/api.php") { require __DIR__ . "/api.php"; exit; }
if ($page === "admin") { require __DIR__ . "/admin.php"; exit; }
if (preg_match("/\.(css|js|svg|png|jpg|ico|woff|woff2|ttf|map)$/", $path)) { return false; }

function getAllProjects($useDb, $db): array {
    if ($useDb && isset($db)) {
        try { $p = $db->getProjects(); if (!empty($p)) return $p; } catch (\Throwable $e) {}
    }
    $projects = [];
    foreach (glob(__DIR__ . "/projects/*", GLOB_ONLYDIR) as $dir) {
        $name = basename($dir);
        $ctx = file_exists($dir . "/context.json") ? json_decode(file_get_contents($dir . "/context.json"), true) : [];
        $projects[] = [
            "name" => $name, "description" => $ctx["description"] ?? "", "version" => $ctx["version"] ?? "1.0.0",
            "has_git" => is_dir($dir . "/.git"), "git_url" => $ctx["git"]["url"] ?? "",
            "chats" => $ctx["chats"] ?? ["main" => "Основной чат"]
        ];
    }
    return $projects;
}

// Git page
if ($page === "git") {
    $projectName = $routes[1] ?? '';
    if (empty($projectName)) { header('Location: /devai/projects'); exit; }
    showGitPage($projectName, $config);
    exit;
}

// Other pages
if ($page === "projects") { showProjects($useDb, $db); exit; }
if ($page === "rules") { showRules(); exit; }
if ($page === "tools") { showTools($config); exit; }

// Default: Chat page
$currentProject = $routes[1] ?? "default";
$currentChat = $routes[2] ?? "main";
$allProjects = getAllProjects($useDb, $db);

?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>DevAI Platform - <?php echo htmlspecialchars($currentProject); ?></title>
<link rel="icon" type="image/svg+xml" href="/devai/favicon.svg">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
<style>
:root{--sidebar-width:280px;--json-width:380px}
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:system-ui,sans-serif;background:#f4f6f9;height:100vh;overflow:hidden}
.app-layout{display:flex;height:100vh}
.app-sidebar{width:var(--sidebar-width);min-width:var(--sidebar-width);background:#fff;border-right:1px solid #e9ecef;overflow-y:auto;flex-shrink:0;display:flex;flex-direction:column}
.app-sidebar .brand{display:block;padding:14px 20px;font-size:20px;font-weight:800;color:#1e293b;border-bottom:1px solid #e9ecef;text-decoration:none;flex-shrink:0}
.app-sidebar .brand span{color:#6f42c1}
.sidebar-content{flex:1;overflow-y:auto;padding:8px 0}
.sidebar-section-title{font-size:10px;text-transform:uppercase;letter-spacing:1.5px;color:#94a3b8;padding:12px 20px 4px;font-weight:600}
.sidebar-item{display:flex;align-items:center;padding:8px 20px;color:#475569;text-decoration:none;font-size:13px;font-weight:500;cursor:pointer;transition:all .1s}
.sidebar-item:hover{color:#1e293b;background:#f8fafc}
.sidebar-item .icon{width:18px;margin-right:10px;text-align:center;font-size:15px;flex-shrink:0}
.sidebar-project{margin:2px 0}
.sidebar-project-header{display:flex;align-items:center;padding:7px 20px 7px 24px;color:#475569;font-size:13px;cursor:pointer;font-weight:500}
.sidebar-project-header:hover{color:#1e293b;background:#f8fafc}
.sidebar-project-header .chevron{font-size:10px;margin-right:6px;transition:transform .2s;width:12px;text-align:center}
.sidebar-project.open .sidebar-project-header .chevron{transform:rotate(90deg)}
.sidebar-project-header .project-dot{width:7px;height:7px;border-radius:50%;background:#cbd5e1;margin-right:8px;flex-shrink:0}
.sidebar-project-header .project-name{flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.sidebar-project-chats{display:none;padding:0}
.sidebar-project.open .sidebar-project-chats{display:block}
.sidebar-chat-item{display:flex;align-items:center;padding:5px 20px 5px 48px;color:#64748b;font-size:12px;text-decoration:none;transition:all .1s}
.sidebar-chat-item:hover{color:#1e293b;background:#f8fafc}
.sidebar-chat-item.active{color:#6f42c1;font-weight:500}
.sidebar-chat-item .chat-dot{width:5px;height:5px;border-radius:50%;background:#cbd5e1;margin-right:8px;flex-shrink:0}
.sidebar-chat-item.active .chat-dot{background:#6f42c1}
.add-project-btn{display:flex;align-items:center;gap:6px;padding:6px 20px 6px 24px;font-size:12px;color:#6f42c1;cursor:pointer;border:none;background:none;width:100%;text-align:left}
.add-project-btn:hover{background:#f8fafc}
.app-main{flex:1;display:flex;flex-direction:column;overflow:hidden;min-width:0}
.app-header{background:#fff;border-bottom:1px solid #e9ecef;padding:10px 20px;display:flex;align-items:center;justify-content:space-between;flex-shrink:0}
.app-header .room-title{font-size:15px;font-weight:600;color:#1e293b}
.app-header .room-id{font-size:10px;color:#94a3b8;font-family:monospace;background:#f1f5f9;padding:2px 8px;border-radius:4px;margin-left:8px}
.app-header .badge{background:#6f42c1;color:#fff;padding:4px 10px;border-radius:16px;font-size:11px}
.app-content{flex:1;display:flex;overflow:hidden;min-height:0}
.chat-area{flex:1;display:flex;flex-direction:column;min-width:0;border-right:1px solid #e9ecef}
.chat-messages{flex:1;overflow-y:auto;padding:16px;background:#fafbfc}
.chat-input{border-top:1px solid #e9ecef;padding:10px 14px;background:#fff;flex-shrink:0}
.chat-input-row{display:flex;gap:8px;align-items:flex-end}
.chat-input-row textarea{flex:1;resize:none;border-radius:8px;padding:10px 14px;font-size:14px;border:1px solid #d1d5db;outline:none;min-height:42px;max-height:180px;transition:border-color .15s}
.chat-input-row textarea:focus{border-color:#6f42c1;box-shadow:0 0 0 2px rgba(111,66,193,.15)}
.chat-input-row .btn-send{height:42px;border-radius:8px;padding:0 20px;background:#6f42c1;color:#fff;border:none;font-weight:600;cursor:pointer;flex-shrink:0}
.chat-input-row .btn-send:hover{background:#5a32a3}
.json-panel{width:var(--json-width);min-width:var(--json-width);background:#1a1a2e;color:#cdd6f4;display:flex;flex-direction:column;overflow:hidden;flex-shrink:0;transition:all .3s}
.json-panel.collapsed{width:36px;min-width:36px}
.json-panel.collapsed .json-panel-body,.json-panel.collapsed .json-panel-actions{display:none}
.json-panel-header{padding:8px 12px;border-bottom:1px solid #313244;font-size:10px;font-weight:600;color:#6c7086;text-transform:uppercase;letter-spacing:1px;display:flex;justify-content:space-between;align-items:center;flex-shrink:0}
.json-panel-actions{display:flex;gap:4px}
.json-panel-actions button{font-size:10px;padding:1px 6px;background:#313244;border:1px solid #45475a;color:#cdd6f4;border-radius:3px;cursor:pointer}
.json-panel-actions button:hover{background:#45475a}
.json-panel-body{flex:1;overflow-y:auto;padding:6px}
.json-entry{margin-bottom:6px;border:1px solid #313244;border-radius:4px;overflow:hidden}
.json-entry-header{padding:5px 8px;background:#1e1e30;font-size:10px;cursor:pointer;display:flex;justify-content:space-between;align-items:center}
.json-entry-header:hover{background:#252540}
.json-entry-header .role{font-weight:600}.json-entry-header .role.user{color:#89b4fa}.json-entry-header .role.ai{color:#a6e3a1}.json-entry-header .role.system{color:#f9e2af}
.json-entry-body{padding:6px 8px;display:none}
.json-entry.open .json-entry-body{display:block}
.json-entry-body pre{font-size:10px;line-height:1.3;color:#cdd6f4;white-space:pre-wrap;word-break:break-all;margin:0}
.chat-msg-row{display:flex;margin-bottom:14px}
.chat-msg-row.user{justify-content:flex-end}
.chat-msg-row.ai{justify-content:flex-start}
.chat-msg-avatar{width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:15px;flex-shrink:0;background:#6f42c1;color:#fff;margin-right:8px}
.chat-msg-bubble{max-width:80%;padding:9px 12px;border-radius:14px;font-size:13.5px;line-height:1.55;word-break:break-word}
.chat-msg-bubble.user{background:#6f42c1;color:#fff;border-bottom-right-radius:4px}
.chat-msg-bubble.ai{background:#fff;color:#1e293b;border:1px solid #e9ecef;border-bottom-left-radius:4px;box-shadow:0 1px 2px rgba(0,0,0,.03)}
.chat-system-result{text-align:center;margin:6px 0}
.chat-system-result span{display:inline-block;font-size:11px;padding:4px 8px;border-radius:5px}
.chat-system-result.ok span{background:#f0fdf4;border:1px solid #bbf7d0;color:#166534}
.chat-system-result.err span{background:#fef2f2;border:1px solid #fecaca;color:#991b1b}
.chat-tool-call{text-align:center;margin:6px 0}
.chat-tool-call span{display:inline-block;font-size:11px;padding:4px 8px;border-radius:5px;background:#fff3e0;border:1px solid #fed7aa;color:#92400e;font-family:monospace}
.ds-markdown{color:#1e293b}.ds-markdown p{margin:0 0 6px 0}.ds-markdown strong{font-weight:600}
.ds-markdown code:not(pre code){background:#f1f5f9;padding:1px 5px;border-radius:3px;font-size:12.5px;font-family:monospace;color:#e11d48}
.md-code-block{margin:8px 0;border-radius:6px;overflow:hidden;border:1px solid #e2e8f0}
.md-code-block-banner{display:flex;align-items:center;justify-content:space-between;padding:5px 10px;background:#f8fafc;border-bottom:1px solid #e2e8f0;font-size:11px;color:#64748b}
.md-code-block-banner .lang-label{font-weight:600;color:#475569;text-transform:uppercase;font-size:10px}
.code-btn{display:inline-flex;align-items:center;gap:3px;padding:2px 8px;border-radius:12px;border:none;background:transparent;color:#64748b;font-size:10px;cursor:pointer}
.code-btn:hover{background:#e2e8f0;color:#1e293b}.code-btn svg{width:12px;height:12px}
.md-code-block pre{margin:0;padding:10px 14px;background:#f8fafc;overflow-x:auto;font-size:12.5px;line-height:1.5;color:#1e293b;font-family:monospace}
.md-code-block pre code{background:none;padding:0;color:inherit;font-size:inherit}
.chat-msg-bubble.user .ds-markdown{color:#fff}
.chat-msg-bubble.user .ds-markdown code:not(pre code){background:rgba(255,255,255,.2);color:#fff}
.empty-state{text-align:center;padding:40px;color:#94a3b8}.empty-state i{font-size:40px;display:block;margin-bottom:12px;opacity:.5}
</style>
</head>
<body>
<div class="app-layout">
  <aside class="app-sidebar">
    <a href="/devai/" class="brand">Dev<span>AI</span></a>
    <div class="sidebar-content">
      <div class="sidebar-section-title">PROJECTS</div>
      <div id="sidebar-projects">
        <?php foreach ($allProjects as $p): ?>
        <div class="sidebar-project<?php echo $p['name'] === $currentProject ? ' open' : ''; ?>">
          <div class="sidebar-project-header" onclick="this.parentElement.classList.toggle('open')">
            <i class="bi bi-chevron-right chevron"></i>
            <span class="project-dot"></span>
            <span class="project-name"><?php echo htmlspecialchars($p['name']); ?></span>
          </div>
          <div class="sidebar-project-chats">
            <?php foreach (($p['chats'] ?? ['main' => 'Основной чат']) as $cn => $cd): ?>
            <a href="/devai/chat/<?php echo $p['name']; ?>/<?php echo $cn; ?>" class="sidebar-chat-item<?php echo ($p['name'] === $currentProject && $cn === $currentChat) ? ' active' : ''; ?>">
              <span class="chat-dot"></span>
              <span><?php echo htmlspecialchars($cd ?: $cn); ?></span>
            </a>
            <?php endforeach; ?>
            <a href="/devai/git/<?php echo $p['name']; ?>" class="sidebar-chat-item" style="color:#6f42c1">
              <span class="chat-dot" style="background:#6f42c1"></span>
              <span>🔗 GitHub</span>
            </a>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
      <button class="add-project-btn" onclick="createProject()"><i class="bi bi-plus-circle"></i> New Project</button>
      
      <div class="sidebar-section-title">PAGES</div>
      <a href="/devai/projects" class="sidebar-item"><i class="icon bi bi-folder"></i> Projects</a>
      <a href="/devai/admin" class="sidebar-item"><i class="icon bi bi-shield-lock"></i> Admin</a>
      
      <div class="sidebar-section-title">SYSTEM</div>
      <a href="/devai/rules" class="sidebar-item"><i class="icon bi bi-journal-text"></i> Rules</a>
      <a href="/devai/tools" class="sidebar-item"><i class="icon bi bi-tools"></i> Tools</a>
    </div>
  </aside>
  <div class="app-main">
    <header class="app-header">
      <div>
        <span class="room-title"><?php echo htmlspecialchars(ucfirst($currentProject)); ?> Room</span>
        <span class="room-id">room:<?php echo $currentProject; ?>/<?php echo $currentChat; ?></span>
      </div>
      <span class="badge"><?php echo htmlspecialchars($currentProject); ?></span>
    </header>
    <div class="app-content">
      <div class="chat-area">
        <div class="chat-messages" id="chat-msgs"><div class="empty-state"><i class="bi bi-chat-square-text"></i><p>Start a conversation</p></div></div>
        <div class="chat-input">
          <div class="chat-input-row">
            <textarea id="ai-input" placeholder="Message... (Enter to send)" onkeydown="if(event.key==='Enter'&&!event.shiftKey){event.preventDefault();sendMessage()}"></textarea>
            <button class="btn-send" onclick="sendMessage()"><i class="bi bi-send-fill"></i></button>
          </div>
        </div>
      </div>
      <div class="json-panel" id="json-panel">
        <div class="json-panel-header">
          <span>JSON LOG</span>
          <div class="json-panel-actions">
            <button onclick="expandAll()">📖 All</button>
            <button onclick="collapseAll()">📕</button>
            <button onclick="document.getElementById('json-log').innerHTML=''">🗑️</button>
            <button onclick="document.getElementById('json-panel').classList.toggle('collapsed')">◀</button>
          </div>
        </div>
        <div class="json-panel-body" id="json-log"><p style="color:#6c7086;padding:20px;text-align:center;font-size:11px">JSON messages</p></div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script>
var room="<?php echo $currentProject; ?>";
var chat="<?php echo $currentChat; ?>";

function esc(s){return s.replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;")}
function scrollDown(){var el=document.getElementById("chat-msgs");el.scrollTop=el.scrollHeight}

function mdToHtml(text){
  if(!text)return"";
  var html=text,codeBlocks=[];
  html=html.replace(/```(\w*)\n([\s\S]*?)```/g,function(m,lang,code){var i=codeBlocks.length;codeBlocks.push({lang:lang||"text",code:code});return"%%CB"+i+"%%"});
  html=esc(html);
  html=html.replace(/`([^`]+)`/g,"<code>$1</code>");
  html=html.replace(/\*\*(.+?)\*\*/g,"<strong>$1</strong>");
  html=html.replace(/\n/g,"<br>");
  html=html.replace(/%%CB(\d+)%%/g,function(m,i){var cb=codeBlocks[parseInt(i)];return'<div class="md-code-block"><div class="md-code-block-banner"><span class="lang-label">'+esc(cb.lang)+'</span><button class="code-btn" onclick="navigator.clipboard.writeText(this.getAttribute(\'data-code\'))" data-code="'+cb.code.replace(/&/g,"&amp;").replace(/"/g,"&quot;")+'">📋 Copy</button></div><pre><code>'+esc(cb.code)+'</code></pre></div>'});
  return'<div class="ds-markdown">'+html+'</div>';
}

function addJsonEntry(role,data){
  var id="j"+Date.now(),s="";
  if(data.text)s=esc(data.text).substring(0,40);
  if(data.calls&&data.calls.length)s="Calls: "+data.calls.map(function(c){return c.tool}).join(",");
  document.getElementById("json-log").innerHTML+='<div class="json-entry" id="'+id+'"><div class="json-entry-header" onclick="this.parentElement.classList.toggle(\'open\')"><span class="role '+role+'">'+role.toUpperCase()+'</span><span style="font-size:10px;color:#6c7086">'+s+'</span></div><div class="json-entry-body"><pre>'+esc(JSON.stringify(data,null,2))+'</pre></div></div>';
}

function expandAll(){document.querySelectorAll(".json-entry").forEach(function(e){e.classList.add("open")})}
function collapseAll(){document.querySelectorAll(".json-entry").forEach(function(e){e.classList.remove("open")})}

function sendMessage(){
  var q=document.getElementById("ai-input").value.trim();if(!q)return;
  document.getElementById("chat-msgs").innerHTML+='<div class="chat-msg-row user"><div class="chat-msg-bubble user">'+esc(q).replace(/\n/g,"<br>")+'</div></div>';
  document.getElementById("ai-input").value="";
  var tid="think-"+Date.now();
  document.getElementById("chat-msgs").innerHTML+='<div class="chat-msg-row ai" id="'+tid+'"><div class="chat-msg-avatar">🤖</div><div class="chat-msg-bubble ai"><em>thinking...</em></div></div>';
  scrollDown();
  
  $.post("/devai/api",{cmd:JSON.stringify({author:"user",text:q,result:{},calls:[],promts:{},room:room,chat:chat})},null,"json").then(function(r){
    var el=document.getElementById(tid);if(el)el.remove();
    var data=r.data||{},dialog=data.dialog||[];
    for(var i=0;i<dialog.length;i++){var d=dialog[i],a=d.author||"unknown";addJsonEntry(a,d);
      if(a==="system"){var ok=(d.result&&!d.result.ok)?"err":"ok";document.getElementById("chat-msgs").innerHTML+='<div class="chat-system-result '+ok+'"><span>'+(ok==="ok"?"✅":"❌")+' <strong>System:</strong> '+esc(d.text||"")+'</span></div>'}
      else if(a==="ai"){if(d.text)document.getElementById("chat-msgs").innerHTML+='<div class="chat-msg-row ai"><div class="chat-msg-avatar">🤖</div><div class="chat-msg-bubble ai">'+mdToHtml(d.text)+'</div></div>';if(d.calls&&d.calls.length)document.getElementById("chat-msgs").innerHTML+='<div class="chat-tool-call"><span>📞 Calls: '+d.calls.map(function(c){return c.tool}).join(", ")+'</span></div>'}
    }
    scrollDown();
    if(data.tool_calls&&data.tool_calls.length)executeTools(data.tool_calls);
  });
}

function executeTools(toolCalls){
  setTimeout(function(){
    document.getElementById("chat-msgs").innerHTML+='<div class="chat-system-result ok"><span>⚙️ executing tools...</span></div>';scrollDown();
    $.post("/devai/api",{cmd:JSON.stringify({author:"ai",text:"",result:{},calls:toolCalls,promts:{},room:room,chat:chat})},null,"json").then(function(r2){
      var data2=r2.data||{},dialog2=data2.dialog||[],lastRes=null;
      for(var j=0;j<dialog2.length;j++){var d2=dialog2[j];addJsonEntry(d2.author,d2);
        if(d2.author==="system"){var ok2=(d2.result&&!d2.result.ok)?"err":"ok";document.getElementById("chat-msgs").innerHTML+='<div class="chat-system-result '+ok2+'"><span>'+(ok2==="ok"?"✅":"❌")+' '+esc(d2.text||"")+'</span></div>';if(d2.result&&d2.result.ok)lastRes=d2.result}
        else if(d2.author==="ai"&&d2.text)document.getElementById("chat-msgs").innerHTML+='<div class="chat-msg-row ai"><div class="chat-msg-avatar">🤖</div><div class="chat-msg-bubble ai">'+mdToHtml(d2.text)+'</div></div>';
      }
      scrollDown();
      if(lastRes){setTimeout(function(){sendSystemResult(lastRes)},300)}
    });
  },300);
}

function sendSystemResult(result){
  var tid3="final-"+Date.now();
  document.getElementById("chat-msgs").innerHTML+='<div class="chat-msg-row ai" id="'+tid3+'"><div class="chat-msg-avatar">🤖</div><div class="chat-msg-bubble ai"><em>thinking...</em></div></div>';scrollDown();
  $.post("/devai/api",{cmd:JSON.stringify({author:"system",text:"",result:result,calls:[],promts:{},room:room,chat:chat})},null,"json").then(function(r3){
    var el3=document.getElementById(tid3);if(el3)el3.remove();
    var data3=r3.data||{},answer3=data3.answer||"";
    if(answer3){addJsonEntry("ai",{author:"ai",text:answer3,calls:[],result:{}});document.getElementById("chat-msgs").innerHTML+='<div class="chat-msg-row ai"><div class="chat-msg-avatar">🤖</div><div class="chat-msg-bubble ai">'+mdToHtml(answer3)+'</div></div>'}
    scrollDown();
  });
}

function createProject(){
  var name=prompt("Project name:");
  if(!name)return;
  $.post("/devai/api",{cmd:"project create "+name+" "+name},null,"json").then(function(r){
    if(r.ok)location.href="/devai/chat/"+name+"/main";
    else alert(r.error||"Failed");
  });
}

// Load history
$.get("/devai/api",{cmd:"chat history 100 "+room+" "+chat},null,"json").then(function(r){
  if(!r.ok||!r.data)return;
  var dialog=r.data.dialog||[];
  if(!dialog.length)return;
  var h="";
  for(var i=0;i<dialog.length;i++){var d=dialog[i],a=d.author||"unknown";
    if(a==="user")h+='<div class="chat-msg-row user"><div class="chat-msg-bubble user">'+esc(d.text||"").replace(/\n/g,"<br>")+'</div></div>';
    else if(a==="ai"){if(d.calls&&d.calls.length){if(d.text)h+='<div class="chat-msg-row ai"><div class="chat-msg-avatar">🤖</div><div class="chat-msg-bubble ai">'+mdToHtml(d.text)+'</div></div>';h+='<div class="chat-tool-call"><span>📞 Calls: '+d.calls.map(function(c){return c.tool}).join(", ")+'</span></div>'}else h+='<div class="chat-msg-row ai"><div class="chat-msg-avatar">🤖</div><div class="chat-msg-bubble ai">'+mdToHtml(d.text)+'</div></div>'}
    else if(a==="system"){var cls=(d.result&&!d.result.ok)?"err":"ok";h+='<div class="chat-system-result '+cls+'"><span>'+(cls==="ok"?"✅":"❌")+' <strong>System:</strong> '+esc(d.text||"")+'</span></div>'}
  }
  document.getElementById("chat-msgs").innerHTML=h;scrollDown();
});
</script>
</body>
</html>
<?php

// ========== PAGES ==========

function showGitPage(string $projectName, $config): void {
    $gitStatus = ['initialized' => false];
    try {
        $gitManager = new DevAI\GitManager(__DIR__ . '/projects/');
        $statusResult = $gitManager->getStatus($projectName);
        if ($statusResult['ok']) $gitStatus = $statusResult['data'];
    } catch (\Throwable $e) {}
    
    $repos = [];
    try {
        $gitManager = new DevAI\GitManager(__DIR__ . '/projects/');
        $reposResult = $gitManager->listRepos();
        if ($reposResult['ok']) $repos = $reposResult['data'];
    } catch (\Throwable $e) {}
    
    ?>
    <!DOCTYPE html>
    <html lang="ru">
    <head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DevAI - Git: <?php echo htmlspecialchars($projectName); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
    body{background:#f4f6f9;font-family:system-ui}
    .container{max-width:900px;margin:24px auto;padding:0 20px}
    .card{background:#fff;border-radius:12px;border:1px solid #e9ecef;padding:24px;margin-bottom:20px}
    .card h5{margin:0 0 16px 0}
    .btn-purple{background:#6f42c1;color:#fff;border:none;padding:8px 16px;border-radius:6px;cursor:pointer;font-size:13px;text-decoration:none;display:inline-block}
    .btn-purple:hover{background:#5a32a3;color:#fff}
    .btn-outline-purple{border:1px solid #6f42c1;color:#6f42c1;background:transparent;padding:8px 16px;border-radius:6px;cursor:pointer;font-size:13px}
    .status-row{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid #f0f0f0;font-size:14px}
    .status-row .label{color:#94a3b8}
    .status-row .value{font-family:monospace;font-weight:500}
    .repo-item{display:flex;align-items:center;justify-content:space-between;padding:12px 16px;margin:8px 0;background:#f8fafc;border-radius:8px;border:1px solid #e9ecef}
    .repo-item:hover{background:#f0f4ff}
    .repo-item .repo-name{font-weight:600;font-size:14px}
    .repo-item .repo-desc{font-size:12px;color:#64748b}
    .log-entry{font-family:monospace;font-size:12px;padding:4px 0;color:#475569}
    .tabs{display:flex;gap:0;margin-bottom:20px}
    .tab{padding:10px 20px;cursor:pointer;border-bottom:2px solid transparent;font-size:14px;font-weight:500;color:#94a3b8}
    .tab.active{border-bottom-color:#6f42c1;color:#6f42c1}
    .tab-content{display:none}
    .tab-content.active{display:block}
    </style>
    </head>
    <body>
    <div class="container">
      <div style="display:flex;align-items:center;gap:16px;margin:20px 0">
        <a href="/devai/chat/<?php echo $projectName; ?>/main" style="color:#6f42c1;text-decoration:none">← Back to Chat</a>
        <h4 style="margin:0">🔗 <?php echo htmlspecialchars($projectName); ?> — GitHub</h4>
      </div>

      <div class="tabs">
        <div class="tab active" onclick="switchTab('status', event)">Status</div>
        <div class="tab" onclick="switchTab('create', event)">Create Repo</div>
        <div class="tab" onclick="switchTab('import', event)">Import</div>
      </div>

      <div class="tab-content active" id="tab-status">
        <div class="card">
          <h5>Git Status</h5>
          <?php if (!$gitStatus['initialized']): ?>
            <p style="color:#94a3b8">Git not initialized for this project.</p>
            <button class="btn-purple" onclick="initGit('<?php echo $projectName; ?>')">Initialize Git</button>
          <?php else: ?>
            <div class="status-row"><span class="label">Branch</span><span class="value"><?php echo htmlspecialchars($gitStatus['branch'] ?? '?'); ?></span></div>
            <div class="status-row"><span class="label">Status</span><span class="value" style="color:<?php echo ($gitStatus['has_changes'] ?? false) ? '#f59e0b' : '#22c55e'; ?>"><?php echo ($gitStatus['has_changes'] ?? false) ? 'Uncommitted changes' : 'Clean'; ?></span></div>
            <?php if (!empty($gitStatus['remote'])): ?>
            <div class="status-row"><span class="label">Remote</span><span class="value"><?php echo htmlspecialchars(substr($gitStatus['remote'], 0, 50)); ?></span></div>
            <?php endif; ?>
            <?php if (!empty($gitStatus['recent_commits'])): ?>
            <div style="margin-top:12px"><strong style="font-size:13px">Recent Commits:</strong>
            <?php foreach (explode("\n", $gitStatus['recent_commits']) as $log): ?>
            <div class="log-entry"><?php echo htmlspecialchars($log); ?></div>
            <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div style="margin-top:16px;display:flex;gap:8px">
              <button class="btn-purple" onclick="commitPush('<?php echo $projectName; ?>')">Commit & Push</button>
              <button class="btn-outline-purple" onclick="location.reload()">Refresh</button>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="tab-content" id="tab-create">
        <div class="card">
          <h5>Create GitHub Repository</h5>
          <p style="color:#64748b;font-size:14px">Create a new repository on GitHub and link it to this project.</p>
          <div style="margin:12px 0">
            <label style="font-size:13px;font-weight:500">Repository Name</label>
            <input type="text" class="form-control" id="repo-name" value="<?php echo htmlspecialchars($projectName); ?>">
          </div>
          <div style="margin:12px 0">
            <label style="font-size:13px;font-weight:500">Description</label>
            <input type="text" class="form-control" id="repo-desc" placeholder="Project description">
          </div>
          <div style="margin:12px 0">
            <label><input type="checkbox" id="repo-private"> Private repository</label>
          </div>
          <button class="btn-purple" onclick="createRepo('<?php echo $projectName; ?>')">Create Repository</button>
          <div id="create-result" style="margin-top:12px"></div>
        </div>
      </div>

      <div class="tab-content" id="tab-import">
        <div class="card">
          <h5>Import from GitHub</h5>
          <p style="color:#64748b;font-size:14px">Import an existing repository from your GitHub account.</p>
          <button class="btn-purple mb-3" onclick="loadRepos()">Load My Repositories</button>
          <div id="repos-list">
            <?php if (!empty($repos)): ?>
              <?php foreach ($repos as $repo): ?>
              <div class="repo-item">
                <div>
                  <div class="repo-name"><?php echo htmlspecialchars($repo['name']); ?></div>
                  <div class="repo-desc"><?php echo htmlspecialchars($repo['description'] ?? ''); ?> · <?php echo htmlspecialchars($repo['language'] ?? ''); ?></div>
                </div>
                <button class="btn-purple" onclick="importRepo('<?php echo htmlspecialchars($repo['clone_url']); ?>', '<?php echo htmlspecialchars($repo['name']); ?>')">Import</button>
              </div>
              <?php endforeach; ?>
            <?php else: ?>
              <p style="color:#94a3b8">Click "Load My Repositories" to see your GitHub repos.</p>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
    <script>
    function switchTab(tab, event) {
      document.querySelectorAll('.tab').forEach(function(t) { t.classList.remove('active'); });
      document.querySelectorAll('.tab-content').forEach(function(t) { t.classList.remove('active'); });
      event.target.classList.add('active');
      document.getElementById('tab-'+tab).classList.add('active');
    }
    
    function initGit(name) {
      $.post("/devai/api", {cmd:"git init "+name}, null, "json").then(function(r) {
        if (r.ok) location.reload();
        else alert(r.error || "Failed");
      });
    }
    
    function commitPush(name) {
      var msg = prompt("Commit message:", "Update from DevAI");
      if (!msg) return;
      $.post("/devai/api", {cmd:"git commit "+name+" "+msg}, null, "json").then(function(r) {
        if (r.ok) { alert("Done!"); location.reload(); }
        else alert(r.error || "Failed");
      });
    }
    
    function createRepo(name) {
      var desc = document.getElementById("repo-desc").value || name;
      var fullName = document.getElementById("repo-name").value || name;
      
      $("#create-result").html('<p style="color:#f59e0b">Creating repository...</p>');
      
      $.post("/devai/api", {cmd:"git create-repo "+fullName+" "+desc}, null, "json").then(function(r) {
        if (r.ok) {
          $("#create-result").html('<p style="color:#22c55e">✅ Repository created: <a href="'+r.repo.url+'" target="_blank">'+r.repo.url+'</a></p>');
          if (r.repo.clone_url) {
            $.post("/devai/api", {cmd:"git clone "+name+" "+r.repo.clone_url}, null, "json").then(function(r2) {
              if (r2.ok) location.reload();
            });
          }
        } else {
          $("#create-result").html('<p style="color:#ef4444">❌ '+(r.error||"Failed")+'</p>');
        }
      });
    }
    
    function loadRepos() {
      $("#repos-list").html('<p style="color:#94a3b8">Loading...</p>');
      $.post("/devai/api", {cmd:"git list-repos"}, null, "json").then(function(r) {
        if (r.ok && r.data) {
          var h = "";
          for (var i=0; i<r.data.length; i++) {
            var repo = r.data[i];
            h += '<div class="repo-item"><div><div class="repo-name">'+esc(repo.name)+'</div><div class="repo-desc">'+(repo.description||'')+' · '+(repo.language||'')+'</div></div><button class="btn-purple" onclick="importRepo(\''+esc(repo.clone_url)+'\', \''+esc(repo.name)+'\')">Import</button></div>';
          }
          $("#repos-list").html(h);
        } else {
          $("#repos-list").html('<p style="color:#ef4444">Failed to load repos</p>');
        }
      });
    }
    
    function importRepo(url, name) {
      if (!confirm("Import '"+name+"' from GitHub? This will clone the repository.")) return;
      $.post("/devai/api", {cmd:"git clone <?php echo $projectName; ?> "+url}, null, "json").then(function(r) {
        if (r.ok) { alert("Repository imported!"); location.reload(); }
        else alert(r.error || "Failed");
      });
    }
    
    function esc(s) { return s.replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;"); }
    </script>
    </body>
    </html>
    <?php
}

function showProjects($useDb, $db): void {
    $projects = getAllProjects($useDb, $db);
    ?>
    <!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8"><title>DevAI - Projects</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>body{background:#f4f6f9;font-family:system-ui}.container{max-width:900px;margin:24px auto;padding:24px;background:#fff;border-radius:12px}</style></head>
    <body>
    <div class="container">
      <div style="display:flex;justify-content:space-between;margin-bottom:20px">
        <h4>Projects</h4>
        <a href="/devai/" style="color:#6f42c1">← Back to Chat</a>
      </div>
      <?php foreach ($projects as $p): ?>
      <div style="padding:16px;margin-bottom:12px;border:1px solid #e9ecef;border-radius:8px">
        <strong><?php echo htmlspecialchars($p['name']); ?></strong>
        <p style="color:#64748b;margin:4px 0"><?php echo htmlspecialchars($p['description'] ?? ''); ?></p>
        <div style="display:flex;gap:8px;margin-top:8px">
          <?php foreach (($p['chats'] ?? ['main' => 'Основной чат']) as $cn => $cd): ?>
          <a href="/devai/chat/<?php echo $p['name']; ?>/<?php echo $cn; ?>" style="padding:6px 12px;background:#6f42c1;color:#fff;border-radius:6px;text-decoration:none;font-size:13px">💬 <?php echo htmlspecialchars($cd ?: $cn); ?></a>
          <?php endforeach; ?>
          <a href="/devai/git/<?php echo $p['name']; ?>" style="padding:6px 12px;border:1px solid #6f42c1;color:#6f42c1;border-radius:6px;text-decoration:none;font-size:13px">🔗 GitHub</a>
        </div>
      </div>
      <?php endforeach; ?>
    </div></body></html>
    <?php
}

function showRules(): void {
    $rules = file_exists(__DIR__ . "/system/rules.txt") ? file_get_contents(__DIR__ . "/system/rules.txt") : "";
    ?>
    <!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8"><title>DevAI - Rules</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>body{background:#f4f6f9;font-family:system-ui}.container{max-width:900px;margin:24px auto;padding:24px;background:#fff;border-radius:12px}</style></head>
    <body>
    <div class="container">
      <div style="display:flex;justify-content:space-between;margin-bottom:20px"><h4>System Rules</h4><a href="/devai/">← Back</a></div>
      <pre style="background:#f8fafc;padding:16px;border-radius:8px;white-space:pre-wrap;font-size:13px"><?php echo htmlspecialchars($rules); ?></pre>
    </div></body></html>
    <?php
}

function showTools($config): void {
    try { $app = new DevAI\App(projectsDir: __DIR__ . "/projects/", config: $config); $tools = $app->handle("tools")["data"] ?? []; } catch (\Throwable $e) { $tools = []; }
    ?>
    <!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8"><title>DevAI - Tools</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>body{background:#f4f6f9;font-family:system-ui}.container{max-width:900px;margin:24px auto;padding:24px;background:#fff;border-radius:12px}</style></head>
    <body>
    <div class="container">
      <div style="display:flex;justify-content:space-between;margin-bottom:20px"><h4>Tools</h4><a href="/devai/">← Back</a></div>
      <?php foreach ($tools as $name => $desc): ?>
      <div style="padding:10px 0;border-bottom:1px solid #f0f0f0"><strong style="font-family:monospace"><?php echo htmlspecialchars($name); ?></strong><br><small><?php echo htmlspecialchars($desc); ?></small></div>
      <?php endforeach; ?>
    </div></body></html>
    <?php
}