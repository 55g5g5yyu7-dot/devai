<?php
declare(strict_types=1);

namespace DevAI\Tools;

class ListFiles implements ToolInterface
{
    private string $rootDir;
    
    public function __construct(string $rootDir, ?array $config = null)
    {
        $this->rootDir = $rootDir;
    }
    
    public function execute(array $params): array
    {
        $path = $params["path"] ?? "";
        $dir = $this->rootDir . $path;
        
        if (!is_dir($dir)) {
            return ["ok" => false, "error" => "Directory not found: {$path}"];
        }
        
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[] = [
                    "path" => str_replace($this->rootDir, "", $file->getPathname()),
                    "size" => $file->getSize()
                ];
            }
        }
        
        return [
            "ok" => true,
            "files" => $files,
            "count" => count($files)
        ];
    }
    
    public function getDescription(): string
    {
        return "List files in directory. Params: {path}. Returns: files[], count.";
    }
}
