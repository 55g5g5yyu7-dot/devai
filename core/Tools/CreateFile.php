<?php
declare(strict_types=1);

namespace DevAI\Tools;

class CreateFile implements ToolInterface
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
        
        if (file_exists($path)) {
            return ["ok" => false, "error" => "File already exists: {$file}"];
        }
        
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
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
        return "Create a new file. Params: {file, content}. Returns: ok, size.";
    }
}
