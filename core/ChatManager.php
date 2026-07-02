<?php
class ChatManager {
  private AiClient $ai;
  private ToolRegistry $tools;
  private Project $project;
  
  function __construct(AiClient $ai, ToolRegistry $tools, Project $project) {
    $this->ai = $ai; $this->tools = $tools; $this->project = $project;
  }
  
  function chat(string $userMsg): array {
    $this->project->addChatMessage("user", $userMsg);
    $nativeTools = $this->buildNativeTools();
    
    $messages = [];
    $system = $this->project->formatForAi();
    if ($system) $messages[] = ["role"=>"system","content"=>$system];
    $messages[] = ["role"=>"user","content"=>$userMsg];
    
    $answer = "";
    
    for ($loop = 0; $loop < 3; $loop++) {
      $resp = $this->ai->chat($messages, $nativeTools, ["timeout"=>30]);
      $msg = $resp["choices"][0]["message"] ?? [];
      $finish = $resp["choices"][0]["finish_reason"] ?? "stop";
      
      // If AI called tools
      if ($finish === "tool_calls" && !empty($msg["tool_calls"])) {
        $this->project->addChatMessage("assistant", "(tool calls)");
        $messages[] = $msg;
        
        foreach ($msg["tool_calls"] as $tc) {
          $fn = $tc["function"];
          $params = json_decode($fn["arguments"], true) ?: [];
          $result = $this->execute($fn["name"], $params);
          $this->project->addChatMessage("tool", json_encode($result, JSON_UNESCAPED_UNICODE));
          $messages[] = [
            "role" => "tool",
            "tool_call_id" => $tc["id"],
            "content" => json_encode($result, JSON_UNESCAPED_UNICODE)
          ];
        }
        continue;
      }
      
      // Final answer
      $answer = $msg["content"] ?? "";
      if ($answer) {
        $this->project->addChatMessage("assistant", $answer);
      }
      break;
    }
    
    if (!$answer) $answer = "AI did not return a final answer.";
    
    return ["ok"=>true,"data"=>["answer"=>$answer,"history"=>$this->project->getChatHistory(10)]];
  }
  
  private function buildNativeTools(): array {
    $tools = [];
    foreach ($this->tools->getAll() as $tool) {
      $props = []; $required = [];
      foreach ($tool->params() as $name => $desc) {
        $props[$name] = ["type"=>"string","description"=>$desc];
        $required[] = $name;
      }
      $tools[] = [
        "type" => "function",
        "function" => [
          "name" => $tool->name(),
          "description" => $tool->description(),
          "parameters" => ["type"=>"object","properties"=>$props,"required"=>$required]
        ]
      ];
    }
    return $tools;
  }
  
  private function execute(string $name, array $params): array {
    $tool = $this->tools->get($name);
    if (!$tool) return ["ok"=>false,"error"=>"Unknown: {$name}"];
    try { return $tool->execute($params, $this->project); }
    catch (\Throwable $e) { return ["ok"=>false,"error"=>$e->getMessage()]; }
  }
}
