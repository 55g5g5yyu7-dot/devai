<div style="display:flex;height:calc(100vh - 48px)">
<div style="width:280px;min-width:280px;background:#fff;border-right:1px solid #e9ecef;overflow-y:auto;display:flex;flex-direction:column">
  <div style="padding:12px 16px;border-bottom:1px solid #e9ecef">
    <button class="btn-purple" style="width:100%" onclick="createProject()">+ New Project</button>
  </div>
  <div style="flex:1;overflow-y:auto">
    <div style="font-size:10px;text-transform:uppercase;color:#94a3b8;padding:12px 16px 4px;font-weight:600">PROJECTS</div>
 foreach ($allProjects as $p): ?>
    <div style="margin:2px 0">
      <div onclick="this.parentElement.classList.toggle('open')" style="display:flex;align-items:center;padding:7px 16px;color:#475569;font-size:13px;cursor:pointer;font-weight:500">
        <span style="width:7px;height:7px;border-radius:50%;background:#cbd5e1;margin-right:8px;flex-shrink:0"></span>
        <span style="flex:1;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($p["name"]) ?></span>
      </div>
      <div style="display:none">
 foreach (($p["chats"] ?? ["main" => "Основной чат"]) as $cn => $cd): ?>
        <a href="/devai/chat/<?= $p["name"] ?>/<?= $cn ?>" style="display:flex;align-items:center;padding:5px 16px 5px 36px;color:#64748b;font-size:12px;text-decoration:none">💬 <?= htmlspecialchars($cd ?: $cn) ?></a>
 endforeach ?>
      </div>
    </div>
 endforeach ?>
  </div>
</div>

<div style="flex:1;display:flex;flex-direction:column;min-width:0">
  <header style="background:#fff;border-bottom:1px solid #e9ecef;padding:10px 20px;display:flex;align-items:center;justify-content:space-between">
    <div>
      <span style="font-size:15px;font-weight:600"><?= htmlspecialchars(ucfirst($currentProject)) ?> Room</span>
      <span style="font-size:10px;color:#94a3b8;font-family:monospace;background:#f1f5f9;padding:2px 6px;border-radius:4px;margin-left:8px"><?= $currentProject ?>/<?= $currentChat ?></span>
    </div>
    <span style="background:#6f42c1;color:#fff;padding:4px 10px;border-radius:16px;font-size:11px"><?= $currentProject ?></span>
  </header>
  
  <div style="flex:1;display:flex;overflow:hidden">
    <div style="flex:1;display:flex;flex-direction:column;min-width:0">
      <div id="chat-msgs" style="flex:1;overflow-y:auto;padding:16px;background:#fafbfc">
        <div style="text-align:center;padding:40px;color:#94a3b8"><p>Loading...</p></div>
      </div>
      <div style="border-top:1px solid #e9ecef;padding:10px 14px;background:#fff">
        <div style="display:flex;gap:8px">
          <textarea id="ai-input" placeholder="Message... (Enter to send)" onkeydown="if(event.key==='Enter'&&!event.shiftKey){event.preventDefault();sendMessage()}" style="flex:1;resize:none;border-radius:8px;padding:10px 14px;font-size:14px;border:1px solid #d1d5db;outline:none;min-height:42px;max-height:180px"></textarea>
          <button onclick="sendMessage()" style="height:42px;border-radius:8px;padding:0 20px;background:#6f42c1;color:#fff;border:none;font-weight:600;cursor:pointer">Send</button>
        </div>
      </div>
    </div>
    
    <div id="json-panel" style="width:380px;min-width:380px;background:#1a1a2e;color:#cdd6f4;display:flex;flex-direction:column;overflow:hidden">
      <div style="padding:8px 12px;border-bottom:1px solid #313244;display:flex;justify-content:space-between;align-items:center">
        <span style="font-size:10px;font-weight:600;color:#6c7086">JSON LOG</span>
        <div style="display:flex;gap:4px">
          <button onclick="expandAll()" style="font-size:10px;padding:2px 6px;background:#313244;border:1px solid #45475a;color:#cdd6f4;border-radius:3px;cursor:pointer">📖</button>
          <button onclick="collapseAll()" style="font-size:10px;padding:2px 6px;background:#313244;border:1px solid #45475a;color:#cdd6f4;border-radius:3px;cursor:pointer">📕</button>
          <button onclick="document.getElementById('json-log').innerHTML=''" style="font-size:10px;padding:2px 6px;background:#313244;border:1px solid #45475a;color:#cdd6f4;border-radius:3px;cursor:pointer">🗑️</button>
        </div>
      </div>
      <div id="json-log" style="flex:1;overflow-y:auto;padding:6px"><p style="color:#6c7086;padding:20px;text-align:center;font-size:11px">JSON messages</p></div>
    </div>
  </div>
</div>
</div>

<style>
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
.json-entry{margin-bottom:6px;border:1px solid #313244;border-radius:4px;overflow:hidden}
.json-entry-header{padding:5px 8px;background:#1e1e30;font-size:10px;cursor:pointer}.json-entry.open .json-entry-body{display:block}
.json-entry-header .role.user{color:#89b4fa}.json-entry-header .role.ai{color:#a6e3a1}.json-entry-header .role.system{color:#f9e2af}
.json-entry-body{padding:6px 8px;display:none}
.json-entry-body pre{font-size:10px;line-height:1.3;color:#cdd6f4;white-space:pre-wrap;word-break:break-all;margin:0}
.ds-markdown p{margin:0 0 6px 0}.ds-markdown strong{font-weight:600}
.ds-markdown code{background:#f1f5f9;padding:1px 5px;border-radius:3px;font-size:12.5px;font-family:monospace;color:#e11d48}
.md-code-block{margin:8px 0;border-radius:6px;overflow:hidden;border:1px solid #e2e8f0}
.md-code-block-banner{display:flex;align-items:center;justify-content:space-between;padding:5px 10px;background:#f8fafc;border-bottom:1px solid #e2e8f0;font-size:11px;color:#64748b}
.md-code-block pre{margin:0;padding:10px 14px;background:#f8fafc;overflow-x:auto;font-size:12.5px;line-height:1.5;font-family:monospace}
.md-code-block pre code{background:none;padding:0;font-size:inherit}
</style>

<script>
var room="<?= $currentProject ?>";
var chat="<?= $currentChat ?>";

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
  html=html.replace(/%%CB(\d+)%%/g,function(m,i){var cb=codeBlocks[parseInt(i)];return'<div class="md-code-block"><div class="md-code-block-banner"><span>'+esc(cb.lang)+'</span><button class="code-btn" onclick="navigator.clipboard.writeText(this.getAttribute('data-code'))" data-code="'+cb.code.replace(/&/g,"&amp;").replace(/"/g,"&quot;")+'">Copy</button></div><pre><code>'+esc(cb.code)+'</code></pre></div>'});
  return'<div class="ds-markdown">'+html+'</div>';
}

function addJsonEntry(role,data){
  var id="j"+Date.now(),s="";
  if(data.text)s=esc(data.text).substring(0,40);
  if(data.calls&&data.calls.length)s="Calls: "+data.calls.map(function(c){return c.tool}).join(",");
  document.getElementById("json-log").innerHTML+='<div class="json-entry" id="'+id+'"><div class="json-entry-header" onclick="this.parentElement.classList.toggle('open')"><span class="role '+role+'">'+role.toUpperCase()+'</span><span style="font-size:10px;color:#6c7086">'+s+'</span></div><div class="json-entry-body"><pre>'+esc(JSON.stringify(data,null,2))+'</pre></div></div>';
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