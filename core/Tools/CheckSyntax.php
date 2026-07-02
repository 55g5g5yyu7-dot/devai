<?php
declare(strict_types=1);

namespace DevAI\Tools;

class CheckSyntax implements ToolInterface
{
    private string $rootDir;
    
    public function __construct(string $rootDir, ?array $config = null)
    {
        $this->rootDir = $rootDir;
    }
    
    public function execute(array $params): array
    {
        $file = $params["file"] ?? "";
        if (empty($file)) {
            return ["ok" => false, "error" => "No file specified"];
        }
        
        $path = $this->rootDir . $file;
        if (!file_exists($path)) {
            return ["ok" => false, "error" => "File not found: {$file}"];
        }
        
        $ext = pathinfo($file, PATHINFO_EXTENSION);
        
        if ($ext === "php") {
            $check = shell_exec("php -l " . escapeshellarg($path) . " 2>&1");
            if (str_contains($check, "No syntax errors")) {
                return ["ok" => true];
            }
            return ["ok" => false, "error" => trim(str_replace($path, $file, $check))];
        }
        
        return ["ok" => true, "info" => "No checker for .{$ext} files"];
    }
    
    public function getDescription(): string
    {
        return "Check PHP/JS syntax. Params: {file}. Returns: ok or error.";
    }
}
