<?php
declare(strict_types=1);

namespace DevAI\Tools;

class SandboxTool implements ToolInterface
{
    private string $rootDir;
    private ?array $config;
    
    public function __construct(string $rootDir, ?array $config = null)
    {
        $this->rootDir = $rootDir;
        $this->config = $config;
    }
    
    public function execute(array $params): array
    {
        $code = $params["code"] ?? "";
        if (empty($code)) {
            return ["ok" => false, "error" => "No code provided"];
        }
        
        $sandboxDir = $this->config["sandbox"]["temp_dir"] ?? $this->rootDir . "../storage/sandbox/";
        if (!is_dir($sandboxDir)) {
            mkdir($sandboxDir, 0755, true);
        }
        
        $file = $sandboxDir . uniqid("sb_", true) . ".php";
        $code = preg_replace("/^<\?php\s*/", "", $code);
        
        $wrap = "<?php\n"
              . "set_error_handler(function(){});\n"
              . "try {\n{$code}\n"
              . "} catch (\Throwable \$e) {\n"
              . "  echo \"EXCEPTION: \" . \$e->getMessage();\n"
              . "}";
        
        file_put_contents($file, $wrap);
        
        $memLimit = $this->config["sandbox"]["memory_limit"] ?? "64M";
        $maxTime = $this->config["sandbox"]["max_execution_time"] ?? 10;
        
        $cmd = "php -d memory_limit={$memLimit} -d max_execution_time={$maxTime} " . escapeshellarg($file) . " 2>&1";
        $start = microtime(true);
        $output = shell_exec($cmd);
        $time = round((microtime(true) - $start) * 1000, 2);
        unlink($file);
        
        $error = null;
        if (preg_match("/PHP Parse error:\s*(.+?) in .+? on line (\d+)/", $output, $m)) {
            $error = "Parse error: {$m[1]} on line {$m[2]}";
        } elseif (preg_match("/EXCEPTION:\s*(.+)/", $output, $m)) {
            $error = "Exception: {$m[1]}";
        }
        
        if ($error) {
            return ["ok" => false, "error" => $error, "output" => $output];
        }
        
        return [
            "ok" => true,
            "output" => $output ?: "(empty)",
            "time_ms" => $time
        ];
    }
    
    public function getDescription(): string
    {
        return "Execute PHP safely. Params: {code}. Returns: output, time_ms.";
    }
}
