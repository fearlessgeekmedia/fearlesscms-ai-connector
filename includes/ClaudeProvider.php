<?php

namespace AIConnector;

class ClaudeProvider implements AIProviderInterface {
    private $apiKey;
    private $model;

    public function __construct($apiKey, $model = 'claude-3-5-sonnet-20240620') {
        $this->apiKey = $apiKey;
        $this->model = $model;
    }

    public function getName() {
        return 'Anthropic Claude';
    }

    public function isConfigured() {
        return !empty($this->apiKey);
    }

    public function generate($prompt, $options = []) {
        $model = $options['model'] ?? $this->model;
        
        $url = 'https://api.anthropic.com/v1/messages';
        
        $data = [
            'model' => $model,
            'messages' => [
                ['role' => 'user', 'content' => $prompt]
            ],
            'temperature' => $options['temperature'] ?? 0.7,
            'max_tokens' => $options['max_tokens'] ?? 2048,
        ];
        
        $headers = [
            'Content-Type: application/json',
            'x-api-key: ' . $this->apiKey,
            'anthropic-version: 2023-06-01'
        ];
        
        $result = HttpHelper::postJson($url, $data, $headers);
        
        if ($result['error']) {
            throw new \Exception("Claude API Error: " . $result['error']);
        }
        
        $body = json_decode($result['body'], true);
        
        if ($result['http_code'] !== 200) {
            $errorMessage = $body['error']['message'] ?? 'Unknown error';
            throw new \Exception("Claude API Error (HTTP {$result['http_code']}): " . $errorMessage);
        }
        
        return $body['content'][0]['text'] ?? '';
    }
}
