<?php
/**
 * StructureScanner — scans filesystem and updates system/structure.json
 */
class StructureScanner {
    private string $baseDir;
    private string $structureFile;
    
    function __construct(string $baseDir) {
        $this->baseDir = rtrim($baseDir, "/") . "/";
        $this->structureFile = $this->baseDir . "system/structure.json";
    }
    
    /**
     * Scan all files and update structure.json
     */
    function scan(): array {
        $files = [];
        $this->scanDir("", $files);
        
        $structure = [
            "description" => "Complete file structure of DevAI Platform — auto-generated",
            "updated" => date("Y-m-d H:i:s"),
            "total_files" => count($files),
            "files" => $files
        ];
        
        file_put_contents($this->structureFile, json_encode($structure, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        
        return $structure;
    }
    
    /**
     * Recursively scan directory
     */
    private function scanDir(string $subpath, array &$files): void {
        $dir = $this->baseDir . $subpath;
        if (!is_dir($dir)) return;
        
        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item === "." || $item === "..") continue;
            if ($item === ".git") continue;
            if (strpos($item, ".bak") !== false) continue;
            
            $path = $subpath . $item;
            $fullPath = $this->baseDir . $path;
            
            if (is_dir($fullPath)) {
                // Skip cache, temp, sandbox
                if (in_array($item, ["storage", ".git", "node_modules"])) continue;
                $this->scanDir($path . "/", $files);
            } else {
                $ext = pathinfo($item, PATHINFO_EXTENSION);
                $size = filesize($fullPath);
                $lines = 0;
                
                // Count lines for text files
                if (in_array($ext, ["php","js","html","css","json","txt","md","jsonl"])) {
                    $lines = count(file($fullPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
                }
                
                $files[$path] = [
                    "size" => $size,
                    "lines" => $lines,
                    "type" => $ext ?: "unknown"
                ];
            }
        }
    }
    
    /**
     * Get current structure
     */
    function get(): array {
        if (file_exists($this->structureFile)) {
            return json_decode(file_get_contents($this->structureFile), true) ?: [];
        }
        return $this->scan();
    }
}
