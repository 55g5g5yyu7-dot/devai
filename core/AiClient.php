<?php
declare(strict_types=1);

namespace DevAI;

class AiClient
{
    private array $config;
    
    public function __construct(array $config)
    {
        $this->config = $config["deepseek"] ?? $config["ai"]["deepseek"] ?? $config;
    }
    
    public function chat(string $message, ToolRegistry $tools): array
    {
        $messages = [
            ["role" => "system", "content" => "You are DevAI assistant. Answer in Russian. Use tools when needed."],
            ["role" => "user", "content" => $message]
        ];
        
        // Convert tools to DeepSeek format
        $toolDefs = $this->getToolDefinitions($tools);
        
        $body = [
            "model" => $this->config["model"] ?? "deepseek-chat",
            "messages" => $messages,
            "max_tokens" => $this->config["max_tokens"] ?? 8192,
        ];
        
        if (!empty($toolDefs)) {
            $body["tools"] = $toolDefs;
        }
        
        if (isset($this->config["temperature"])) {
            $body["temperature"] = $this->config["temperature"];
        }
        
        $ch = @curl_init(($this->config["base_url"] ?? "https://api.deepseek.com/v1") . "/chat/completions");
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body),
            CURLOPT_HTTPHEADER => [
                "Content-Type: application/json",
                "Authorization: Bearer " . ($this->config["api_key"] ?? ""),
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->config["timeout"] ?? 120,
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        // curl_close deprecated in PHP 8.5, using unset instead
        unset($ch);
        
        if ($httpCode !== 200) {
            return [
                "ok" => false,
                "error" => "API error: HTTP {$httpCode}",
                "response" => $response
            ];
        }
        
        $data = json_decode($response, true);
        
        if (!$data || !isset($data["choices"][0])) {
            return [
                "ok" => false,
                "error" => "Invalid API response",
                "raw" => $response
            ];
        }
        
        $choice = $data["choices"][0];
        $message = $choice["message"];
        
        return [
            "ok" => true,
            "data" => [
                "answer" => $message["content"] ?? "",
                "tool_calls" => $message["tool_calls"] ?? [],
                "usage" => $data["usage"] ?? [],
                "model" => $data["model"] ?? ""
            ]
        ];
    }
    
    private function getToolDefinitions(ToolRegistry $tools): array
    {
        $defs = [];
        $allTools = $tools->listTools();
        
        foreach ($allTools as $name => $description) {
            $defs[] = [
                "type" => "function",
                "function" => [
                    "name" => $name,
                    "description" => $description,
                    "parameters" => [
                        "type" => "object",
                        "properties" => $this->getToolParams($name),
                        "required" => $this->getRequiredParams($name)
                    ]
                ]
            ];
        }
        
        return $defs;
    }
    
    private function getToolParams(string $name): array
    {
        $params = [
            "read_file" => [
                "file" => ["type" => "string", "description" => "Path to file"]
            ],
            "write_file" => [
                "file" => ["type" => "string", "description" => "Path to file"],
                "content" => ["type" => "string", "description" => "New content"]
            ],
            "create_file" => [
                "file" => ["type" => "string", "description" => "Path for new file"],
                "content" => ["type" => "string", "description" => "File content"]
            ],
            "list_files" => [
                "path" => ["type" => "string", "description" => "Directory path"]
            ],
            "check_syntax" => [
                "file" => ["type" => "string", "description" => "Path to file"]
            ],
            "get_context" => [
                "project" => ["type" => "string", "description" => "Project name"]
            ],
            "sandbox" => [
                "code" => ["type" => "string", "description" => "PHP code to execute"]
            ]
        ];
        
        return $params[$name] ?? [];
    }
    
    private function getRequiredParams(string $name): array
    {
        $required = [
            "read_file" => ["file"],
            "write_file" => ["file", "content"],
            "create_file" => ["file", "content"],
            "check_syntax" => ["file"],
            "sandbox" => ["code"]
        ];
        
        return $required[$name] ?? [];
    }
}
