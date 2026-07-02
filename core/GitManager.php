<?php
declare(strict_types=1);

namespace DevAI;

class GitManager
{
    private string $token;
    private string $username;
    private string $email;
    private string $projectsDir;
    
    public function __construct(string $projectsDir)
    {
        $this->projectsDir = rtrim($projectsDir, '/') . '/';
        $this->token = $_ENV['GITHUB_TOKEN'] ?? '';
        $this->username = $_ENV['GITHUB_USERNAME'] ?? 'dpai';
        $this->email = $_ENV['GITHUB_EMAIL'] ?? 'dpai@dpai.ru';
    }
    
    public function createRepo(string $name, string $description = '', bool $private = false): array
    {
        if (empty($this->token)) {
            return ['ok' => false, 'error' => 'GitHub token not configured. Add GITHUB_TOKEN to .env'];
        }
        
        $url = 'https://api.github.com/user/repos';
        
        $data = [
            'name' => $name,
            'description' => $description,
            'private' => $private,
            'auto_init' => true,
            'gitignore_template' => 'Node'
        ];
        
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->token,
                'Content-Type: application/json',
                'Accept: application/vnd.github+json',
                'User-Agent: DevAI-Platform',
                'X-GitHub-Api-Version: 2022-11-28'
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        
        if ($httpCode === 201) {
            $repo = json_decode($response, true);
            return [
                'ok' => true,
                'repo' => [
                    'name' => $repo['name'],
                    'url' => $repo['html_url'],
                    'clone_url' => $repo['clone_url'],
                    'ssh_url' => $repo['ssh_url']
                ]
            ];
        }
        
        $error = json_decode($response, true);
        $msg = $error['message'] ?? "HTTP {$httpCode}";
        if ($httpCode === 401) $msg = 'Invalid token. Check GITHUB_TOKEN in .env';
        if ($httpCode === 403 && str_contains($msg, 'SSO')) $msg = 'SSO required. Enable SSO for your token.';
        
        return ['ok' => false, 'error' => $msg, 'http_code' => $httpCode];
    }
    
    public function cloneRepo(string $repoUrl, string $projectName): array
    {
        $projectDir = $this->projectsDir . $projectName;
        
        if (is_dir($projectDir . '/.git')) {
            return ['ok' => false, 'error' => 'Git already exists in this project'];
        }
        
        if (!is_dir($projectDir)) {
            mkdir($projectDir, 0755, true);
        }
        
        $cloneUrl = str_replace(
            'https://',
            "https://" . $this->username . ":" . $this->token . "@",
            $repoUrl
        );
        
        $cmd = "cd " . escapeshellarg($this->projectsDir) . " && git clone " . escapeshellarg($cloneUrl) . " " . escapeshellarg($projectName) . " 2>&1";
        exec($cmd, $output, $code);
        
        if ($code !== 0) {
            return ['ok' => false, 'error' => 'Clone failed: ' . implode("\n", $output)];
        }
        
        $this->execGit($projectName, "config user.email " . escapeshellarg($this->email));
        $this->execGit($projectName, "config user.name " . escapeshellarg($this->username));
        
        return ['ok' => true, 'message' => 'Repository cloned successfully'];
    }
    
    public function initRepo(string $projectName): array
    {
        $projectDir = $this->projectsDir . $projectName;
        
        if (!is_dir($projectDir)) {
            mkdir($projectDir, 0755, true);
        }
        
        if (is_dir($projectDir . '/.git')) {
            return ['ok' => true, 'message' => 'Git already initialized'];
        }
        
        $this->execGit($projectName, 'init');
        $this->execGit($projectName, "config user.email " . escapeshellarg($this->email));
        $this->execGit($projectName, "config user.name " . escapeshellarg($this->username));
        
        file_put_contents($projectDir . '/README.md', "# {$projectName}\n\nCreated by DevAI Platform");
        
        return ['ok' => true, 'message' => 'Git initialized'];
    }
    
    public function commitAndPush(string $projectName, string $message = 'Update from DevAI'): array
    {
        $projectDir = $this->projectsDir . $projectName;
        
        if (!is_dir($projectDir . '/.git')) {
            return ['ok' => false, 'error' => 'Git not initialized. Click "Initialize Git" first.'];
        }
        
        $status = $this->execGit($projectName, 'status --porcelain');
        if (empty(trim($status))) {
            return ['ok' => true, 'message' => 'No changes to commit'];
        }
        
        $this->execGit($projectName, 'add .');
        $this->execGit($projectName, "commit -m " . escapeshellarg($message));
        
        $remote = trim($this->execGit($projectName, 'remote get-url origin 2>/dev/null'));
        if (!empty($remote) && !empty($this->token)) {
            $pushUrl = str_replace('https://', "https://" . $this->username . ":" . $this->token . "@", $remote);
            $this->execGit($projectName, "remote set-url origin " . escapeshellarg($pushUrl));
            $pushResult = $this->execGit($projectName, 'push -u origin main 2>&1');
            if (str_contains($pushResult, 'error') || str_contains($pushResult, 'fatal')) {
                // Try master
                $pushResult2 = $this->execGit($projectName, 'push -u origin master 2>&1');
            }
        }
        
        return ['ok' => true, 'message' => 'Changes committed' . (!empty($remote) ? ' and pushed' : '')];
    }
    
    public function getStatus(string $projectName): array
    {
        $projectDir = $this->projectsDir . $projectName;
        
        if (!is_dir($projectDir . '/.git')) {
            return ['ok' => true, 'data' => ['initialized' => false]];
        }
        
        // Используем rev-parse вместо --show-current для старых версий git
        $branch = trim($this->execGit($projectName, 'rev-parse --abbrev-ref HEAD'));
        $status = trim($this->execGit($projectName, 'status --porcelain'));
        $log = trim($this->execGit($projectName, 'log --oneline -5'));
        $remote = trim($this->execGit($projectName, 'remote get-url origin 2>/dev/null'));
        
        return [
            'ok' => true,
            'data' => [
                'initialized' => true,
                'branch' => $branch ?: 'main',
                'has_changes' => !empty($status),
                'changes' => $status,
                'recent_commits' => $log,
                'remote' => $remote ?: null
            ]
        ];
    }
    
    public function listRepos(): array
    {
        if (empty($this->token)) {
            return ['ok' => false, 'error' => 'GitHub token not configured'];
        }
        
        $url = 'https://api.github.com/user/repos?sort=updated&per_page=100';
        
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->token,
                'Accept: application/vnd.github+json',
                'User-Agent: DevAI-Platform',
                'X-GitHub-Api-Version: 2022-11-28'
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        
        if ($httpCode === 200) {
            $repos = json_decode($response, true);
            $list = [];
            foreach ($repos as $repo) {
                $list[] = [
                    'name' => $repo['name'],
                    'url' => $repo['html_url'],
                    'clone_url' => $repo['clone_url'],
                    'description' => $repo['description'],
                    'language' => $repo['language'],
                    'updated' => $repo['updated_at']
                ];
            }
            return ['ok' => true, 'data' => $list];
        }
        
        $error = json_decode($response, true);
        return ['ok' => false, 'error' => $error['message'] ?? "HTTP {$httpCode}"];
    }
    
    private function execGit(string $projectName, string $command): string
    {
        $dir = $this->projectsDir . $projectName;
        $cmd = "cd " . escapeshellarg($dir) . " && git {$command} 2>&1";
        return shell_exec($cmd) ?: '';
    }
}