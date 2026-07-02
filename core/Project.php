<?php
class Project {
  public string $name;
  private string $dir;
  
  function __construct(string $projectsDir, string $name) {
    $this->name = $name;
    $this->dir = rtrim($projectsDir,"/")."/".$name."/";
    if(!is_dir($this->dir)) mkdir($this->dir,0755,true);
  }
  
  function getDir(): string { return $this->dir; }
  
  function getJson(string $f): array {
    $p=$this->dir.$f;
    return (file_exists($p)&&($d=json_decode(file_get_contents($p),true)))?$d:[];
  }
  function setJson(string $f, array $d): void {
    file_put_contents($this->dir.$f, json_encode($d,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
  }
  
  function context(): array { return $this->getJson("context.json"); }
  function setContext(array $d): void { $this->setJson("context.json",$d); }
  function prompts(): array { return $this->getJson("prompts.json"); }
  function setPrompt(string $n, string $t): void { $p=$this->prompts(); $p[$n]=$t; $this->setJson("prompts.json",$p); }
  function structure(): array { return $this->getJson("structure.json"); }
  function setStructure(array $d): void { $this->setJson("structure.json",$d); }
  function tools(): array { return $this->getJson("tools.json"); }
  function setTools(array $d): void { $this->setJson("tools.json",$d); }
  function getFile(string $n): string { $p=$this->dir.$n; return file_exists($p)?file_get_contents($p):""; }
  function setFile(string $n, string $c): void { $d=dirname($this->dir.$n); if(!is_dir($d))mkdir($d,0755,true); file_put_contents($this->dir.$n,$c); }
  
  // Chat
  function getChatHistory(int $limit=20): array {
    $f=$this->dir."chat.jsonl";
    if(!file_exists($f)) return [];
    $lines=file($f,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES);
    $lines=array_slice($lines,-$limit);
    return array_values(array_filter(array_map(function($l){return json_decode($l,true)?:null;},$lines)));
  }
  function addChatMessage(string $role, string $content): void {
    file_put_contents($this->dir."chat.jsonl", json_encode(["role"=>$role,"content"=>$content,"time"=>date("Y-m-d H:i:s")],JSON_UNESCAPED_UNICODE)."\n", FILE_APPEND);
  }
  function clearChat(): void { @unlink($this->dir."chat.jsonl"); }
  
  function formatForAi(): string {
    $ctx=$this->context(); $prompts=$this->prompts(); $struct=$this->structure(); $tools=$this->tools();
    $out="# PROJECT: {$this->name}\n\n";
    if(!empty($ctx["description"])) $out.="## Description\n{$ctx["description"]}\n\n";
    $out.="Version: ".($ctx["version"]??"1.0")."\n\n";
    if(!empty($struct)){ $out.="## File Structure\n"; foreach($struct as$f=>$d) $out.="- `{$f}` — {$d}\n"; $out.="\n"; }
    if(!empty($ctx["constraints"])){ $out.="## Constraints\n"; foreach($ctx["constraints"] as$c) $out.="- {$c}\n"; $out.="\n"; }
    if(!empty($tools)){ $out.="## Available Tools\n"; foreach($tools as$n=>$d) $out.="- **{$n}**: {$d}\n"; $out.="\n"; }
    if(!empty($prompts)){ $out.="## Prompts\n"; foreach($prompts as$n=>$t) $out.="- **{$n}**: ".mb_substr($t,0,100)."...\n"; $out.="\n"; }
    if(!empty($ctx["memory"])){ $out.="## Memory\n"; foreach($ctx["memory"] as$k=>$v){ if(is_array($v)){ $out.="- **{$k}**:\n"; foreach($v as$kk=>$vv) $out.="  - {$kk}: {$vv}\n"; }else $out.="- **{$k}**: {$v}\n"; } }
    return $out;
  }
}
