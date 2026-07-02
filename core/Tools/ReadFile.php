<?php
declare(strict_types=1);

namespace DevAI\Tools;

class ReadFile implements ToolInterface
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
        
        $content = file_get_contents($path);
        return [
            "ok" => true,
            "file" => $file,
            "content" => $content,
            "size" => strlen($content),
            "lines" => substr_count($content, "\n") + 1
        ];
    }
    
    public function getDescription(): string
    {
        return "Read a file from the project. Params: {file}. Returns: content, size, lines.";
    }
}
