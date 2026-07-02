<?php
declare(strict_types=1);

namespace DevAI\Tools;

class WriteFile implements ToolInterface
{
    private string $rootDir;
    
    public function __construct(string $rootDir, ?array $config = null)
    {
        $this->rootDir = $rootDir;
    }
    
    public function execute(array $params): array
    {
        $file = $params["file"] ?? "";
        $content = $params["content"] ?? "";
        
        if (empty($file)) {
            return ["ok" => false, "error" => "No file specified"];
        }
        
        $path = $this->rootDir . $file;
        $dir = dirname($path);
        
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        
        // Backup if exists
        if (file_exists($path)) {
            copy($path, $path . ".bak." . time());
        }
        
        file_put_contents($path, $content);
        
        return [
            "ok" => true,
            "file" => $file,
            "size" => strlen($content)
        ];
    }
    
    public function getDescription(): string
    {
        return "Write content to a file. Params: {file, content}. Returns: ok, size.";
    }
}
