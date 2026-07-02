<?php
/**
 * DevAI Platform - Tool Interface
 * All tools must implement this interface
 */
declare(strict_types=1);

namespace DevAI\Tools;

interface ToolInterface
{
    /**
     * Execute the tool with given parameters
     */
    public function execute(array $params): array;
    
    /**
     * Get human-readable description of the tool
     */
    public function getDescription(): string;
}
