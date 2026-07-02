<?php
declare(strict_types=1);

namespace DevAI\Tools;

class GetContext implements ToolInterface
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
        // Get project name from params or use default
        $projectName = $params["project"] ?? "default";
        
        // If called from API, project might be in the file path
        if (empty($projectName) || $projectName === "default") {
            $projectName = "default";
        }
        
        $projectDir = $this->rootDir . "projects/{$projectName}/";
        
        if (!is_dir($projectDir)) {
            return ["ok" => false, "error" => "Project not found: {$projectName}"];
        }
        
        $contextFile = $projectDir . "context.json";
        if (!file_exists($contextFile)) {
            return ["ok" => false, "error" => "No context file in {$projectName}"];
        }
        
        $context = json_decode(file_get_contents($contextFile), true);
        if ($context === null) {
            return ["ok" => false, "error" => "Invalid context JSON"];
        }
        
        return [
            "ok" => true,
            "project" => $projectName,
            "context" => $context
        ];
    }
    
    public function getDescription(): string
    {
        return "Get project context. Params: {project}. Returns: context object.";
    }
}
