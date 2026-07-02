<?php
declare(strict_types=1);

error_reporting(0);
ini_set("display_errors", "0");

header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit;
}

// Autoloader
spl_autoload_register(function(string $class): void {
    $prefix = "DevAI";
    $baseDir = __DIR__ . "/core/";
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) return;
    $relativeClass = substr($class, $len + 1);
    $file = $baseDir . str_replace("\\", "/", $relativeClass) . ".php";
    if (file_exists($file)) require_once $file;
});

// Load .env
if (file_exists(__DIR__ . '/.env')) {
    $lines = file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) {
            list($key, $value) = explode('=', $line, 2);
            $_ENV[trim($key)] = trim($value);
        }
    }
}

// Use database if available
$useDatabase = class_exists('DevAI\\Database');
if ($useDatabase) {
    try {
        $db = DevAI\Database::getInstance();
    } catch (\Throwable $e) {
        $useDatabase = false;
    }
}

// Get input
$rawInput = file_get_contents("php://input");
$cmd = $_POST["cmd"] ?? $_GET["cmd"] ?? "";

// Parse JSON
$jsonData = null;
if (!empty($rawInput)) {
    $jsonData = json_decode($rawInput, true);
}
if (!$jsonData && !empty($cmd)) {
    $jsonData = json_decode($cmd, true);
}

// Load config
$config = file_exists(__DIR__ . "/config.php") ? require __DIR__ . "/config.php" : null;
$projectsDir = __DIR__ . "/projects/";

// ========== JSON MESSAGE (from frontend) ==========
if ($jsonData && isset($jsonData["author"])) {
    $author = $jsonData["author"] ?? "";
    $text = $jsonData["text"] ?? "";
    $calls = $jsonData["calls"] ?? [];
    $room = $jsonData["room"] ?? "default";
    $chat = $jsonData["chat"] ?? "main";
    
    // System result -> send back to AI for final response
    if ($author === "system") {
        $result = $jsonData["result"] ?? [];
        $rulesText = getRulesForRoom($room);
        
        $history = loadChatHistory($room, $chat, 20);
        
        $messages = [];
        if (!empty($rulesText)) $messages[] = ["role" => "system", "content" => $rulesText];
        
        foreach ($history as $h) {
            $role = ($h["author"] === "user") ? "user" : "assistant";
            $messages[] = ["role" => $role, "content" => $h["text"] ?? ""];
        }
        
        $messages[] = ["role" => "user", "content" => "Результат выполнения инструмента: " . json_encode($result, JSON_UNESCAPED_UNICODE) . "\n\nПродолжи диалог с пользователем. Дай ответ на основе этих данных. Отвечай обычным текстом, не вызывай инструменты."];
        
        $aiResult = callDeepSeek($config, $messages, false);
        
        $answer = "";
        $dialog = [];
        if ($aiResult["ok"]) {
            $answer = $aiResult["data"]["answer"] ?? "";
            saveChatHistory($room, $chat, "ai", $answer);
            $dialog = [["author" => "ai", "text" => $answer, "calls" => [], "result" => []]];
        }
        
        echo json_encode([
            "ok" => $aiResult["ok"],
            "data" => [
                "answer" => $answer,
                "tool_calls" => [],
                "dialog" => $dialog
            ]
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    
    // AI tool calls
    if ($author === "ai" && !empty($calls)) {
        $app = new DevAI\App(projectsDir: $projectsDir, config: $config);
        $dialogItems = [];
        foreach ($calls as $call) {
            $toolName = $call["tool"] ?? "";
            $params = $call["params"] ?? [];
            $result = executeTool($app, $toolName, $params);
            $sysText = formatToolResult($toolName, $result);
            $dialogItems[] = ["author" => "system", "text" => $sysText, "result" => $result, "calls" => []];
            saveChatHistory($room, $chat, "system", $sysText);
        }
        echo json_encode(["ok" => true, "data" => ["answer" => "", "tool_calls" => [], "dialog" => $dialogItems, "room" => $room]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    
    // User message -> AI with rules
    if ($author === "user") {
        $rulesText = getRulesForRoom($room);
        $messages = [];
        if (!empty($rulesText)) $messages[] = ["role" => "system", "content" => $rulesText];
        $messages[] = ["role" => "user", "content" => $text];
        
        $result = callDeepSeek($config, $messages, true);
        if (!$result["ok"]) { echo json_encode($result); exit; }
        
        $answer = $result["data"]["answer"] ?? "";
        $formattedCalls = $result["data"]["tool_calls"] ?? [];
        
        saveChatHistory($room, $chat, "user", $text);
        saveChatHistory($room, $chat, "ai", $answer);
        
        $dialog = [
            ["author" => "user", "text" => $text, "rules" => $rulesText, "result" => [], "calls" => [], "room" => $room],
            ["author" => "ai", "text" => $answer, "calls" => $formattedCalls, "result" => [], "room" => $room]
        ];
        
        echo json_encode(["ok" => true, "data" => ["answer" => $answer, "tool_calls" => $formattedCalls, "dialog" => $dialog, "room" => $room, "rules_applied" => !empty($rulesText)]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    
    echo json_encode(["ok" => true, "data" => ["answer" => "", "dialog" => [], "room" => $room]]);
    exit;
}

// ========== PLAIN TEXT COMMAND ==========
if (empty($cmd)) {
    echo json_encode(["ok" => false, "error" => "No command"]);
    exit;
}

// Chat history command
if (str_starts_with($cmd, "chat history")) {
    $parts = explode(" ", $cmd);
    $limit = (int)($parts[2] ?? 100);
    $room = $parts[3] ?? "default";
    $chat = $parts[4] ?? "main";
    
    $dialog = loadChatHistory($room, $chat, $limit);
    echo json_encode(["ok" => true, "data" => ["dialog" => $dialog, "room" => $room, "chat" => $chat]], JSON_UNESCAPED_UNICODE);
    exit;
}

// Git commands
if (str_starts_with($cmd, "git ")) {
    $gitManager = new DevAI\GitManager($projectsDir);
    $parts = explode(" ", $cmd);
    $action = $parts[1] ?? "";
    $projectName = $parts[2] ?? "";
    
    $result = match ($action) {
        "create-repo" => $gitManager->createRepo($projectName, $parts[3] ?? ''),
        "clone" => $gitManager->cloneRepo($parts[3] ?? '', $projectName),
        "init" => $gitManager->initRepo($projectName),
        "commit" => $gitManager->commitAndPush($projectName, $parts[3] ?? 'Update from DevAI'),
        "status" => $gitManager->getStatus($projectName),
        "list-repos" => $gitManager->listRepos(),
        default => ['ok' => false, 'error' => "Unknown git command: {$action}"]
    };
    
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    exit;
}

// Project management commands
if (str_starts_with($cmd, "project ")) {
    $parts = explode(" ", $cmd);
    $action = $parts[1] ?? "";
    $name = $parts[2] ?? "";
    
    $result = match ($action) {
        "create" => createProject($name, $parts[3] ?? '', $projectsDir),
        "list" => listProjects($projectsDir),
        "delete" => deleteProject($name, $projectsDir),
        "info" => getProjectInfo($name, $projectsDir),
        "add-chat" => addChat($name, $parts[3] ?? '', $projectsDir),
        default => ['ok' => false, 'error' => "Unknown project command: {$action}"]
    };
    
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $app = new DevAI\App(projectsDir: $projectsDir, config: $config);
    $result = $app->handle($cmd);
} catch (\Throwable $e) {
    $result = ["ok" => false, "error" => $e->getMessage()];
}

echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

// ========== FUNCTIONS ==========

function getRulesForRoom(string $room): string {
    $rulesFile = __DIR__ . "/projects/{$room}/prompts.json";
    if (file_exists($rulesFile)) {
        $prompts = json_decode(file_get_contents($rulesFile), true);
        return $prompts["rules"] ?? "";
    }
    $sysRules = __DIR__ . "/system/rules.txt";
    return file_exists($sysRules) ? file_get_contents($sysRules) : "";
}

function saveChatHistory(string $room, string $chat, string $author, string $text): void {
    global $useDatabase, $db;
    
    if ($useDatabase && isset($db)) {
        try {
            $project = $db->getProjectByName($room);
            if ($project) {
                $chatId = $db->getChatId((int)$project['id'], $chat);
                if (!$chatId) {
                    $db->addChat((int)$project['id'], $chat, $chat);
                    $chatId = $db->getChatId((int)$project['id'], $chat);
                }
                if ($chatId) {
                    $db->saveMessage($chatId, $author, $text);
                    return;
                }
            }
        } catch (\Throwable $e) {}
    }
    
    $dir = __DIR__ . "/projects/{$room}/chats/";
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $file = $dir . "{$chat}.jsonl";
    $entry = json_encode(["author" => $author, "text" => $text, "time" => date("Y-m-d H:i:s")], JSON_UNESCAPED_UNICODE);
    file_put_contents($file, $entry . "\n", FILE_APPEND);
}

function loadChatHistory(string $room, string $chat = "main", int $limit = 50): array {
    global $useDatabase, $db;
    
    if ($useDatabase && isset($db)) {
        try {
            $project = $db->getProjectByName($room);
            if ($project) {
                $chatId = $db->getChatId((int)$project['id'], $chat);
                if ($chatId) {
                    $messages = $db->getMessages($chatId, $limit);
                    if (!empty($messages)) return $messages;
                }
            }
        } catch (\Throwable $e) {}
    }
    
    $chatFile = __DIR__ . "/projects/{$room}/chats/{$chat}.jsonl";
    if (!file_exists($chatFile)) {
        $chatFile = __DIR__ . "/projects/{$room}/chat.jsonl";
    }
    $dialog = [];
    if (file_exists($chatFile)) {
        $lines = file($chatFile);
        $lines = array_slice($lines, -$limit);
        foreach ($lines as $line) {
            $data = json_decode(trim($line), true);
            if ($data) $dialog[] = $data;
        }
    }
    return $dialog;
}

function callDeepSeek(?array $config, array $messages, bool $withTools): array {
    $apiConfig = $config["ai"]["deepseek"] ?? $config["deepseek"] ?? [];
    
    $body = [
        "model" => $apiConfig["model"] ?? "deepseek-chat",
        "messages" => $messages,
        "max_tokens" => $apiConfig["max_tokens"] ?? 8192,
    ];
    
    if ($withTools) {
        $toolRegistry = new DevAI\ToolRegistry(__DIR__ . "/projects/", $config);
        $allTools = $toolRegistry->listTools();
        $toolDefs = [];
        foreach ($allTools as $name => $desc) {
            $toolDefs[] = [
                "type" => "function",
                "function" => [
                    "name" => $name,
                    "description" => $desc,
                    "parameters" => ["type" => "object", "properties" => (object)[], "required" => []]
                ]
            ];
        }
        if (!empty($toolDefs)) $body["tools"] = $toolDefs;
    }
    
    $ch = curl_init(($apiConfig["base_url"] ?? "https://api.deepseek.com/v1") . "/chat/completions");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body),
        CURLOPT_HTTPHEADER => [
            "Content-Type: application/json",
            "Authorization: Bearer " . ($apiConfig["api_key"] ?? ""),
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $apiConfig["timeout"] ?? 120,
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    
    if ($httpCode !== 200) {
        return ["ok" => false, "error" => "API error: HTTP {$httpCode}"];
    }
    
    $data = json_decode($response, true);
    $msg = $data["choices"][0]["message"] ?? [];
    $answer = $msg["content"] ?? "";
    $toolCalls = $msg["tool_calls"] ?? [];
    
    $formattedCalls = [];
    foreach ($toolCalls as $call) {
        $func = $call["function"] ?? [];
        $formattedCalls[] = [
            "tool" => $func["name"] ?? "",
            "params" => json_decode($func["arguments"] ?? "{}", true) ?: []
        ];
    }
    
    $jsonAnswer = json_decode($answer, true);
    if ($jsonAnswer && isset($jsonAnswer["text"])) $answer = $jsonAnswer["text"];
    
    return ["ok" => true, "data" => ["answer" => $answer, "tool_calls" => $formattedCalls]];
}

function executeTool($app, string $toolName, array $params): array {
    return match ($toolName) {
        "read_file" => $app->handle("read_file " . ($params["file"] ?? "")),
        "list_files" => $app->handle("list_files " . ($params["path"] ?? ".")),
        "get_context" => $app->handle("get_context " . ($params["project"] ?? "default")),
        "write_file" => $app->handle("write_file " . ($params["file"] ?? "") . " " . ($params["content"] ?? "")),
        "create_file" => $app->handle("create_file " . ($params["file"] ?? "") . " " . ($params["content"] ?? "")),
        "check_syntax" => $app->handle("check_syntax " . ($params["file"] ?? "")),
        "sandbox" => $app->handle("sandbox " . ($params["code"] ?? "")),
        default => ["ok" => false, "error" => "Unknown tool: {$toolName}"]
    };
}

function formatToolResult(string $toolName, array $result): string {
    if ($result["ok"]) {
        if (isset($result["files"])) return "Found " . $result["count"] . " files";
        if (isset($result["file"])) return $result["file"] . " (" . ($result["lines"] ?? $result["size"] ?? "?") . ")";
        return "Tool {$toolName} executed";
    }
    return $result["error"] ?? "Error";
}

// ========== PROJECT FUNCTIONS ==========

function createProject(string $name, string $description, string $projectsDir): array {
    if (empty($name)) return ['ok' => false, 'error' => 'Project name required'];
    
    global $useDatabase, $db;
    
    if ($useDatabase && isset($db)) {
        try {
            $existing = $db->getProjectByName($name);
            if ($existing) return ['ok' => false, 'error' => 'Project already exists'];
            return $db->createProject($name, $description);
        } catch (\Throwable $e) {}
    }
    
    $dir = $projectsDir . $name;
    if (is_dir($dir)) return ['ok' => false, 'error' => 'Project already exists'];
    
    mkdir($dir, 0755, true);
    mkdir($dir . '/chats', 0755, true);
    
    $context = [
        'description' => $description ?: "Project: {$name}",
        'version' => '1.0.0',
        'created' => date('Y-m-d H:i:s'),
        'git' => ['url' => '', 'branch' => 'main', 'auto_commit' => false],
        'chats' => ['main' => 'Основной чат']
    ];
    
    file_put_contents($dir . '/context.json', json_encode($context, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    file_put_contents($dir . '/prompts.json', json_encode(['default' => 'You are DevAI assistant.'], JSON_PRETTY_PRINT));
    file_put_contents($dir . '/chats/main.jsonl', '');
    
    return ['ok' => true, 'project' => $name];
}

function listProjects(string $projectsDir): array {
    global $useDatabase, $db;
    
    if ($useDatabase && isset($db)) {
        try {
            $dbProjects = $db->getProjects();
            if (!empty($dbProjects)) {
                return ['ok' => true, 'data' => array_map(function($p) {
                    return [
                        'name' => $p['name'], 'description' => $p['description'] ?? '', 'version' => $p['version'] ?? '1.0.0',
                        'has_git' => !empty($p['git_url']), 'git_url' => $p['git_url'] ?? '',
                        'chats' => ['main' => 'Основной чат'], 'message_count' => $p['message_count'] ?? 0, 'chat_count' => $p['chat_count'] ?? 0
                    ];
                }, $dbProjects)];
            }
        } catch (\Throwable $e) {}
    }
    
    $projects = [];
    foreach (glob($projectsDir . '*', GLOB_ONLYDIR) as $dir) {
        $name = basename($dir);
        $context = [];
        if (file_exists($dir . '/context.json')) {
            $context = json_decode(file_get_contents($dir . '/context.json'), true) ?: [];
        }
        $projects[] = [
            'name' => $name, 'description' => $context['description'] ?? '', 'version' => $context['version'] ?? '1.0.0',
            'has_git' => is_dir($dir . '/.git'), 'git_url' => $context['git']['url'] ?? '',
            'chats' => $context['chats'] ?? ['main' => 'Основной чат']
        ];
    }
    return ['ok' => true, 'data' => $projects];
}

function getProjectInfo(string $name, string $projectsDir): array {
    $dir = $projectsDir . $name;
    if (!is_dir($dir)) return ['ok' => false, 'error' => 'Project not found'];
    $context = json_decode(file_get_contents($dir . '/context.json'), true) ?: [];
    return ['ok' => true, 'data' => ['name' => $name, 'context' => $context, 'has_git' => is_dir($dir . '/.git'), 'chats' => array_keys($context['chats'] ?? ['main' => 'Основной чат'])]];
}

function deleteProject(string $name, string $projectsDir): array {
    if ($name === 'default' || $name === 'devai-self') return ['ok' => false, 'error' => 'Cannot delete system project'];
    
    global $useDatabase, $db;
    if ($useDatabase && isset($db)) { try { $db->deleteProject($name); } catch (\Throwable $e) {} }
    
    $dir = $projectsDir . $name;
    if (is_dir($dir)) {
        function rrmdir($dir) { foreach (glob($dir . '/*') as $file) { is_dir($file) ? rrmdir($file) : unlink($file); } rmdir($dir); }
        rrmdir($dir);
    }
    return ['ok' => true, 'message' => 'Project deleted'];
}

function addChat(string $projectName, string $chatName, string $projectsDir): array {
    if (empty($chatName)) return ['ok' => false, 'error' => 'Chat name required'];
    
    global $useDatabase, $db;
    if ($useDatabase && isset($db)) {
        try { $project = $db->getProjectByName($projectName); if ($project) return $db->addChat((int)$project['id'], $chatName, $chatName); } catch (\Throwable $e) {}
    }
    
    $dir = $projectsDir . $projectName;
    if (!is_dir($dir)) return ['ok' => false, 'error' => 'Project not found'];
    
    $contextFile = $dir . '/context.json';
    $context = json_decode(file_get_contents($contextFile), true) ?: [];
    if (isset($context['chats'][$chatName])) return ['ok' => false, 'error' => 'Chat already exists'];
    
    $context['chats'][$chatName] = $chatName;
    file_put_contents($contextFile, json_encode($context, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    file_put_contents($dir . '/chats/' . $chatName . '.jsonl', '');
    
    return ['ok' => true, 'message' => 'Chat added'];
}