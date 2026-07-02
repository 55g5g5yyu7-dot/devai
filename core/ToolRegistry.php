<?php
declare(strict_types=1);

namespace DevAI;

use DevAI\Tools\ToolInterface;
use DevAI\Tools\ReadFile;
use DevAI\Tools\WriteFile;
use DevAI\Tools\CreateFile;
use DevAI\Tools\ListFiles;
use DevAI\Tools\CheckSyntax;
use DevAI\Tools\GetContext;
use DevAI\Tools\SandboxTool;

class ToolRegistry
{
    private string $projectsDir;
    private ?array $config;
    private array $tools = [];
    
    public function __construct(string $projectsDir, ?array $config = null)
    {
        $this->projectsDir = rtrim($projectsDir, "/") . "/";
        $this->config = $config;
        $this->registerTools();
    }
    
    private function registerTools(): void
    {
        $rootDir = dirname($this->projectsDir) . "/";
        
        $this->tools = [
            "read_file" => new ReadFile($rootDir, $this->config),
            "write_file" => new WriteFile($rootDir, $this->config),
            "create_file" => new CreateFile($rootDir, $this->config),
            "list_files" => new ListFiles($rootDir, $this->config),
            "check_syntax" => new CheckSyntax($rootDir, $this->config),
            "get_context" => new GetContext($rootDir, $this->config),
            "sandbox" => new SandboxTool($rootDir, $this->config),
        ];
    }
    
    public function execute(string $toolName, array $params): array
    {
        if (!isset($this->tools[$toolName])) {
            return ["ok" => false, "error" => "Tool not found: {$toolName}"];
        }
        
        try {
            return $this->tools[$toolName]->execute($params);
        } catch (\Throwable $e) {
            return [
                "ok" => false, 
                "error" => $e->getMessage(),
                "tool" => $toolName
            ];
        }
    }
    
    public function listTools(): array
    {
        $list = [];
        foreach ($this->tools as $name => $tool) {
            $list[$name] = $tool->getDescription();
        }
        return $list;
    }
    
    public function getPrompts(): array
    {
        $promptsFile = $this->projectsDir . "default/prompts.json";
        
        if (file_exists($promptsFile)) {
            return json_decode(file_get_contents($promptsFile), true) ?: [];
        }
        
        return [];
    }
    
    public function getProjectsDir(): string
    {
        return $this->projectsDir;
    }
}
