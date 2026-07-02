<?php
return [
  "ai" => [
    "provider" => "deepseek",
    "deepseek" => [
      "api_key" => "YOUR_DEEPSEEK_API_KEY_HERE",
      "base_url" => "https://api.deepseek.com/v1",
      "model" => "deepseek-chat",
      "max_tokens" => 32768,
      "temperature" => 0.3,
      "timeout" => 120,
    ],
  ],
  "sandbox" => [
    "temp_dir" => __DIR__ . "/storage/sandbox/",
    "max_execution_time" => 10,
    "memory_limit" => "64M",
  ],
  "projects_dir" => __DIR__ . "/projects/",
];
