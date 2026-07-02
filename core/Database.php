<?php
declare(strict_types=1);

namespace DevAI;

class Database
{
    private static ?Database $instance = null;
    private \PDO $pdo;
    
    private function __construct()
    {
        $host = 'localhost';
        $dbname = 'a0461924_app_modx_0';
        $user = 'a0461924_app_modx_0';
        $pass = 'oPOZQZ630W';
        $charset = 'utf8';
        $prefix = 'devai_';
        
        $this->pdo = new \PDO(
            "mysql:host={$host};dbname={$dbname};charset={$charset}",
            $user,
            $pass,
            [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                \PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        
        $this->initTables($prefix);
    }
    
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getPdo(): \PDO
    {
        return $this->pdo;
    }
    
    private function initTables(string $prefix): void
    {
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `{$prefix}projects` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(100) NOT NULL UNIQUE,
                `description` TEXT,
                `version` VARCHAR(20) DEFAULT '1.0.0',
                `git_url` VARCHAR(500) DEFAULT '',
                `git_branch` VARCHAR(100) DEFAULT 'main',
                `git_auto_commit` TINYINT(1) DEFAULT 0,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `{$prefix}chats` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `project_id` INT NOT NULL,
                `name` VARCHAR(100) NOT NULL,
                `display_name` VARCHAR(255) DEFAULT '',
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `project_chat` (`project_id`, `name`),
                FOREIGN KEY (`project_id`) REFERENCES `{$prefix}projects`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `{$prefix}messages` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `chat_id` INT NOT NULL,
                `author` ENUM('user', 'ai', 'system') NOT NULL,
                `text` LONGTEXT,
                `calls` JSON DEFAULT NULL,
                `result` JSON DEFAULT NULL,
                `tokens_used` INT DEFAULT 0,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (`chat_id`) REFERENCES `{$prefix}chats`(`id`) ON DELETE CASCADE,
                INDEX `idx_chat_created` (`chat_id`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `{$prefix}settings` (
                `key` VARCHAR(100) PRIMARY KEY,
                `value` TEXT,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS `{$prefix}users` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `username` VARCHAR(50) NOT NULL UNIQUE,
                `password_hash` VARCHAR(255) NOT NULL,
                `role` ENUM('admin', 'user') DEFAULT 'user',
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        // Create default admin if not exists
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `{$prefix}users` WHERE `username` = 'admin'");
        $stmt->execute();
        if ($stmt->fetchColumn() == 0) {
            $hash = password_hash('admin123', PASSWORD_BCRYPT);
            $this->pdo->prepare("INSERT INTO `{$prefix}users` (`username`, `password_hash`, `role`) VALUES ('admin', ?, 'admin')")
                ->execute([$hash]);
        }
    }
    
    // ====== PROJECTS ======
    
    public function createProject(string $name, string $description = ''): array
    {
        $stmt = $this->pdo->prepare("INSERT INTO `devai_projects` (`name`, `description`) VALUES (?, ?)");
        $stmt->execute([$name, $description]);
        $projectId = (int)$this->pdo->lastInsertId();
        
        // Create default chat
        $this->pdo->prepare("INSERT INTO `devai_chats` (`project_id`, `name`, `display_name`) VALUES (?, 'main', 'Основной чат')")
            ->execute([$projectId]);
        
        return ['ok' => true, 'project_id' => $projectId, 'name' => $name];
    }
    
    public function getProjects(): array
    {
        return $this->pdo->query("
            SELECT p.*, 
                   COUNT(DISTINCT c.id) as chat_count,
                   (SELECT COUNT(*) FROM `devai_messages` m JOIN `devai_chats` cc ON m.chat_id = cc.id WHERE cc.project_id = p.id) as message_count
            FROM `devai_projects` p
            LEFT JOIN `devai_chats` c ON p.id = c.project_id
            GROUP BY p.id
            ORDER BY p.updated_at DESC
        ")->fetchAll();
    }
    
    public function getProjectByName(string $name): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM `devai_projects` WHERE `name` = ?");
        $stmt->execute([$name]);
        return $stmt->fetch() ?: null;
    }
    
    public function deleteProject(string $name): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM `devai_projects` WHERE `name` = ?");
        $stmt->execute([$name]);
        return $stmt->rowCount() > 0;
    }
    
    // ====== CHATS ======
    
    public function getChats(int $projectId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT c.*, 
                   (SELECT COUNT(*) FROM `devai_messages` WHERE chat_id = c.id) as message_count,
                   (SELECT created_at FROM `devai_messages` WHERE chat_id = c.id ORDER BY created_at DESC LIMIT 1) as last_message
            FROM `devai_chats` c
            WHERE c.project_id = ?
            ORDER BY c.name
        ");
        $stmt->execute([$projectId]);
        return $stmt->fetchAll();
    }
    
    public function addChat(int $projectId, string $name, string $displayName = ''): array
    {
        $stmt = $this->pdo->prepare("INSERT INTO `devai_chats` (`project_id`, `name`, `display_name`) VALUES (?, ?, ?)");
        $stmt->execute([$projectId, $name, $displayName ?: $name]);
        return ['ok' => true, 'chat_id' => (int)$this->pdo->lastInsertId()];
    }
    
    public function getChatId(int $projectId, string $chatName): ?int
    {
        $stmt = $this->pdo->prepare("SELECT id FROM `devai_chats` WHERE `project_id` = ? AND `name` = ?");
        $stmt->execute([$projectId, $chatName]);
        $row = $stmt->fetch();
        return $row ? (int)$row['id'] : null;
    }
    
    // ====== MESSAGES ======
    
    public function saveMessage(int $chatId, string $author, string $text, ?array $calls = null, ?array $result = null): void
    {
        $stmt = $this->pdo->prepare("INSERT INTO `devai_messages` (`chat_id`, `author`, `text`, `calls`, `result`) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([
            $chatId,
            $author,
            $text,
            $calls ? json_encode($calls, JSON_UNESCAPED_UNICODE) : null,
            $result ? json_encode($result, JSON_UNESCAPED_UNICODE) : null
        ]);
    }
    
    public function getMessages(int $chatId, int $limit = 100): array
    {
        $stmt = $this->pdo->prepare("
            SELECT * FROM `devai_messages`
            WHERE `chat_id` = ?
            ORDER BY `created_at` ASC
            LIMIT ?
        ");
        $stmt->execute([$chatId, $limit]);
        $messages = $stmt->fetchAll();
        
        // Format for frontend
        return array_map(function($m) {
            return [
                'author' => $m['author'],
                'text' => $m['text'],
                'calls' => $m['calls'] ? json_decode($m['calls'], true) : [],
                'result' => $m['result'] ? json_decode($m['result'], true) : [],
                'time' => $m['created_at']
            ];
        }, $messages);
    }
    
    // ====== SETTINGS ======
    
    public function getSetting(string $key, $default = null): ?string
    {
        $stmt = $this->pdo->prepare("SELECT `value` FROM `devai_settings` WHERE `key` = ?");
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        return $row ? $row['value'] : $default;
    }
    
    public function setSetting(string $key, string $value): void
    {
        $this->pdo->prepare("INSERT INTO `devai_settings` (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = ?")
            ->execute([$key, $value, $value]);
    }
    
    // ====== USERS ======
    
    public function verifyUser(string $username, string $password): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM `devai_users` WHERE `username` = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password_hash'])) {
            return $user;
        }
        return null;
    }
}