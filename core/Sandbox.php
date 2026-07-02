<?php
class Sandbox {
  private string $d; private int $t; private string $m;
  
  function __construct(array $cfg) {
    $sb = $cfg["sandbox"] ?? [];
    $this->d = $sb["temp_dir"] ?? "/tmp/devai_sb/";
    $this->t = $sb["max_execution_time"] ?? 10;
    $this->m = $sb["memory_limit"] ?? "64M";
    if (!is_dir($this->d)) mkdir($this->d, 0755, true);
  }
  
  function run(string $code): array {
    $f = $this->d . uniqid("sb_", true) . ".php";
    $code = preg_replace("/^<\?php\s*/", "", $code);
    $wrap = "<?php\nset_error_handler(function(){});\ntry {\n{$code}\n} catch (\Throwable \$e) {\necho \"EXCEPTION:\" . \$e->getMessage();\n}";
    file_put_contents($f, $wrap);
    $cmd = sprintf("php -d memory_limit=%s -d max_execution_time=%d %s 2>&1", escapeshellarg($this->m), $this->t, escapeshellarg($f));
    $st = microtime(true); $out = shell_exec($cmd); $ms = round((microtime(true)-$st)*1000,2); unlink($f);
    $err = null;
    if (preg_match("/PHP Parse error:\s*(.+?) in .+? on line (\d+)/", $out, $m)) $err = ["type"=>"syntax","msg"=>$m[1],"line"=>(int)$m[2]];
    elseif (preg_match("/PHP Fatal error:\s*(.+?) in .+? on line (\d+)/", $out, $m)) $err = ["type"=>"fatal","msg"=>$m[1],"line"=>(int)$m[2]];
    elseif (preg_match("/EXCEPTION:\s*(.+)/", $out, $m)) $err = ["type"=>"exception","msg"=>$m[1]];
    return ["ok"=>!$err, "output"=>$out?:".", "time_ms"=>$ms, "error"=>$err];
  }
}
