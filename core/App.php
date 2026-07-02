<?php
/**
 * DevAI Platform - Application Router
 * Modernized version with ToolRegistry and AiClient
 */
declare(strict_types=1);

namespace DevAI;

class App
{
    private string $projectsDir;
    private ?array $config;
    private ToolRegistry $toolRegistry;
    
    public function __construct(string $projectsDir, ?array $config = null)
    {
        $this->projectsDir = rtrim($projectsDir, "/") . "/";
        $this->config = $config;
        $this->toolRegistry = new ToolRegistry($this->projectsDir, $config);
    }
    
    /**
     * Handle incoming command
     */
    public function handle(string $cmd): array
    {
        if (empty($cmd)) {
            return ["ok" => false, "error" => "No command specified"];
        }
        
        $parts = explode(" ", trim($cmd), 3);
        $action = $parts[0] ?? "";
        $subaction = $parts[1] ?? "";
        $rest = $parts[2] ?? "";
        
        return match ($action) {
            "projects" => $this->cmdProjects(),
            "project" => $this->cmdProject($subaction, $rest),
            "context" => $this->cmdContext($rest),
            "prompts", "prompt" => $this->cmdPrompts($subaction, $rest),
            "structure" => $this->cmdStructure($rest),
            "tools" => $this->cmdTools(),
            "methods" => $this->cmdMethods(),
            "ai" => $this->cmdAi($subaction, $rest),
            "status" => $this->cmdStatus(),
            "chat" => $this->cmdChat($subaction, $rest),
            "read_file" => $this->callTool("read_file", ["file" => $subaction ?: $rest]),
            "write_file" => $this->callTool("write_file", $this->parseFileArgs($subaction, $rest)),
            "create_file" => $this->callTool("create_file", $this->parseFileArgs($subaction, $rest)),
            "edit_file" => $this->callTool("write_file", $this->parseFileArgs($subaction, $rest)),
            "check_syntax" => $this->callTool("check_syntax", ["file" => $subaction ?: $rest]),
            "list_files" => $this->callTool("list_files", ["path" => $subaction ?: $rest ?: ""]),
            "get_context" => $this->callTool("get_context", ["project" => $subaction ?: "default"]),
            "sandbox" => $this->callTool("sandbox", ["code" => $rest]),
            default => ["ok" => false, "error" => "Unknown command: {$cmd}"]
        };
    }
    
    private function callTool(string $toolName, array $params): array
    {
        try {
            return $this->toolRegistry->execute($toolName, $params);
        } catch (\Throwable $e) {
            return ["ok" => false, "error" => $e->getMessage()];
        }
    }
    
    private function parseFileArgs(string $file, string $rest): array
    {
        if (str_starts_with($file, "{")) {
            $json = json_decode($file . " " . $rest, true);
            if ($json) return $json;
        }
        
        return [
            "file" => $file,
            "content" => $rest
        ];
    }
    
    // ========== PROJECT COMMANDS ==========
    
    private function cmdProjects(): array
    {
        $projects = [];
        foreach (glob($this->projectsDir . "*", GLOB_ONLYDIR) as $dir) {
            $name = basename($dir);
            $contextFile = $dir . "/context.json";
            $projects[] = [
                "name" => $name,
                "has_context" => file_exists($contextFile)
            ];
        }
        return ["ok" => true, "data" => $projects];
    }
    
    private function cmdProject(string $action, string $name): array
    {
        return match ($action) {
            "switch" => $this->switchProject($name),
            "create" => $this->createProject($name),
            default => ["ok" => false, "error" => "Unknown project action: {$action}"]
        };
    }
    
    private function switchProject(string $name): array
    {
        $dir = $this->projectsDir . $name;
        if (!is_dir($dir)) {
            return ["ok" => false, "error" => "Project not found: {$name}"];
        }
        return ["ok" => true, "data" => ["project" => $name, "switched" => true]];
    }
    
    private function createProject(string $name): array
    {
        $dir = $this->projectsDir . $name;
        if (is_dir($dir)) {
            return ["ok" => false, "error" => "Project already exists: {$name}"];
        }
        
        mkdir($dir, 0755, true);
        
        file_put_contents($dir . "/context.json", json_encode([
            "description" => "Project: {$name}",
            "version" => "1.0.0",
            "created" => date("Y-m-d H:i:s")
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        
        file_put_contents($dir . "/prompts.json", json_encode([
            "default" => "You are DevAI assistant. Be helpful."
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        
        return ["ok" => true, "data" => ["project" => $name, "created" => true]];
    }
    
    // ========== CONTEXT COMMANDS ==========
    
    private function cmdContext(string $json): array
    {
        if (empty($json)) {
            return $this->callTool("get_context", ["project" => "default"]);
        }
        $data = json_decode($json, true);
        if (!$data) {
            return ["ok" => false, "error" => "Invalid JSON"];
        }
        return ["ok" => true, "data" => $data];
    }
    
    // ========== PROMPTS COMMANDS ==========
    
    private function cmdPrompts(string $action, string $rest): array
    {
        return ["ok" => true, "data" => $this->toolRegistry->getPrompts()];
    }
    
    // ========== STRUCTURE COMMANDS ==========
    
    private function cmdStructure(string $json): array
    {
        if (empty($json)) {
            $structureFile = __DIR__ . "/../system/structure.json";
            if (file_exists($structureFile)) {
                $data = json_decode(file_get_contents($structureFile), true);
                return ["ok" => true, "data" => $data];
            }
            return ["ok" => false, "error" => "No structure file"];
        }
        return ["ok" => true, "data" => ["updated" => true]];
    }
    
    // ========== TOOLS & METHODS ==========
    
    private function cmdTools(): array
    {
        return ["ok" => true, "data" => $this->toolRegistry->listTools()];
    }
    
    private function cmdMethods(): array
    {
        return $this->cmdTools();
    }
    
    // ========== AI COMMANDS ==========
    
    private function cmdAi(string $action, string $rest): array
    {
        return match ($action) {
            "chat" => $this->aiChat($rest),
            "status" => $this->aiStatus(),
            "remind" => $this->aiRemind(),
            "clear" => $this->aiClear(),
            default => ["ok" => false, "error" => "Unknown AI command: {$action}"]
        };
    }
    
    private function cmdChat(string $action, string $rest): array
    {
        if ($action === "history") {
            return $this->chatHistory((int)$rest);
        }
        return $this->aiChat($rest);
    }
    
    private function aiChat(string $message): array
    {
        if (empty($message)) {
            return ["ok" => false, "error" => "No message provided"];
        }
        
        try {
            $aiConfig = $this->config["ai"] ?? $this->config;
            $aiClient = new AiClient($aiConfig);
            $result = $aiClient->chat($message, $this->toolRegistry);
            return $result;
        } catch (\Throwable $e) {
            return [
                "ok" => false,
                "error" => "AI Error: " . $e->getMessage(),
                "trace" => $e->getTraceAsString()
            ];
        }
    }
    
    private function aiStatus(): array
    {
        $provider = $this->config["ai"]["provider"] ?? "unknown";
        $model = $this->config["ai"]["deepseek"]["model"] ?? "unknown";
        $hasKey = !empty($this->config["ai"]["deepseek"]["api_key"] ?? "");
        
        return [
            "ok" => true,
            "data" => [
                "provider" => $provider,
                "model" => $model,
                "has_key" => $hasKey
            ]
        ];
    }
    
    private function aiRemind(): array
    {
        return ["ok" => true, "data" => ["reminded" => true, "message" => "Context refreshed"]];
    }
    
    private function aiClear(): array
    {
        return ["ok" => true, "data" => ["cleared" => true, "message" => "Chat history cleared"]];
    }
    
    private function chatHistory(int $limit = 100): array
    {
        $chatFile = $this->projectsDir . "default/chat.jsonl";
        $history = [];
        
        if (file_exists($chatFile)) {
            $lines = file($chatFile);
            $lines = array_slice($lines, -$limit);
            foreach ($lines as $line) {
                $data = json_decode(trim($line), true);
                if ($data) {
                    $history[] = $data;
                }
            }
        }
        
        return ["ok" => true, "data" => ["dialog" => $history, "count" => count($history)]];
    }
    
    // ========== STATUS ==========
    
    private function cmdStatus(): array
    {
        return [
            "ok" => true,
            "data" => [
                "php_version" => PHP_VERSION,
                "projects_dir" => $this->projectsDir,
                "tools_count" => count($this->toolRegistry->listTools()),
                "time" => date("Y-m-d H:i:s")
            ]
        ];
    }
}
