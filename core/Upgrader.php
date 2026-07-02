<?php
class Upgrader {
  private AiClient $ai;
  private Sandbox $sb;
  private Project $project;
  private string $baseDir;
  
  function __construct(AiClient $ai, Sandbox $sb, Project $project, string $baseDir) {
    $this->ai = $ai;
    $this->sb = $sb;
    $this->project = $project;
    $this->baseDir = rtrim($baseDir,"/")."/";
  }
  
  function upgradeFile(string $fileName, string $description, int $maxRetries = 5): array {
    $filePath = $this->resolvePath($fileName);
    if (!file_exists($filePath)) {
      return ["ok"=>false,"error"=>"File not found: {$fileName}"];
    }
    
    $original = file_get_contents($filePath);
    $backupPath = $filePath.".bak.".time();
    copy($filePath, $backupPath);
    
    $prompts = $this->project->prompts();
    $system = $prompts["upgrader"] ?? $this->defaultSystemPrompt($fileName);
    
    $lastError = null;
    
    for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
      $userPrompt = "TASK: {$description}\n\n";
      if ($lastError) {
        $userPrompt .= "PREVIOUS ATTEMPT FAILED: {$lastError}\nFix the error.\n\n";
      }
      $userPrompt .= "COMPLETE FILE ({$fileName}):\n```\n{$original}\n```\n\n";
      $userPrompt .= "Return COMPLETE file between ``` and ```.";
      
      try {
        $response = $this->ai->ask($userPrompt, $system);
      } catch (\Throwable $e) {
        return ["ok"=>false,"error"=>"AI: ".$e->getMessage()];
      }
      
      $newCode = $this->extractCode($response, strlen($original));
      if (!$newCode) {
        $lastError = "Could not extract code. Response: ".substr($response,0,150);
        continue;
      }
      
      $testResult = $this->testFile($fileName, $newCode, $original);
      if ($testResult["ok"]) {
        file_put_contents($filePath, $newCode);
        return ["ok"=>true,"file"=>$fileName,"attempts"=>$attempt,"backup"=>$backupPath];
      }
      
      $lastError = $testResult["error"];
    }
    
    return ["ok"=>false,"error"=>"Failed after {$maxRetries}: {$lastError}","backup"=>$backupPath];
  }
  
  private function defaultSystemPrompt(string $fileName): string {
    $ext = pathinfo($fileName, PATHINFO_EXTENSION);
    return "Modify the file. Return COMPLETE file between ``` and ```. DO NOT truncate. Make ONLY requested changes.";
  }
  
  private function extractCode(string $response, int $originalSize): ?string {
    if (preg_match("/```(?:php|html|javascript|js|css)?\s*\n(.*?)```/s", $response, $m)) {
      $code = $m[1];
      if (strlen($code) >= $originalSize * 0.7) return $code;
    }
    $t = trim($response);
    if (strlen($t) >= $originalSize * 0.7 && preg_match("/^(<\?php|<!DOCTYPE|<html|namespace |class |function )/", $t)) {
      return $t;
    }
    return null;
  }
  
  private function testFile(string $fileName, string $newCode, string $original): array {
    if (strlen($newCode) < strlen($original) * 0.6) {
      return ["ok"=>false,"error"=>"Truncated: ".strlen($newCode)." vs ".strlen($original)];
    }
    if (strlen($newCode) > strlen($original) * 3) {
      return ["ok"=>false,"error"=>"Too large: ".strlen($newCode)];
    }
    if (pathinfo($fileName, PATHINFO_EXTENSION) === "php") {
      $tmp = "/tmp/devai_test_".uniqid().".php";
      file_put_contents($tmp, $newCode);
      $check = shell_exec("php -l ".escapeshellarg($tmp)." 2>&1");
      unlink($tmp);
      if (strpos($check, "No syntax errors") === false) {
        return ["ok"=>false,"error"=>"PHP: ".trim(str_replace($tmp,$fileName,$check))];
      }
    }
    return ["ok"=>true];
  }
  
  private function resolvePath(string $fileName): string {
    $path = $this->project->getDir().$fileName;
    if (file_exists($path)) return $path;
    return $this->baseDir.$fileName;
  }
}
