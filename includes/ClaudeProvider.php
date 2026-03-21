<?php

namespace AIConnector;

class ClaudeProvider implements AIProviderInterface {
    private $apiKey;
    private $model;

    public function __construct($apiKey, $model = 'claude-sonnet-4-20250514') {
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

    public function generateStream($prompt, $options = [], callable $onToken = null) {
        $model = $options['model'] ?? $this->model;

        $url = 'https://api.anthropic.com/v1/messages';

        $data = [
            'model' => $model,
            'messages' => [
                ['role' => 'user', 'content' => $prompt]
            ],
            'temperature' => $options['temperature'] ?? 0.7,
            'max_tokens' => $options['max_tokens'] ?? 2048,
            'stream' => true,
        ];

        $headers = [
            'Content-Type: application/json',
            'x-api-key: ' . $this->apiKey,
            'anthropic-version: 2023-06-01',
        ];

        $buffer = '';
        $result = HttpHelper::postJsonStream($url, $data, $headers, function($chunk) use ($onToken, &$buffer) {
            $buffer .= $chunk;
            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);
                if ($line === '' || strpos($line, 'event:') === 0) continue;
                if (strpos($line, 'data: ') === 0) {
                    $json = json_decode(substr($line, 6), true);
                    if (($json['type'] ?? '') === 'content_block_delta') {
                        $token = $json['delta']['text'] ?? '';
                        if ($token !== '' && $onToken) {
                            $onToken($token);
                        }
                    }
                }
            }
        });

        if ($result['error']) {
            throw new \Exception("Claude API Error: " . $result['error']);
        }
    }

    public function listModels() {
        if (!$this->isConfigured()) {
            return [];
        }

        $url = 'https://api.anthropic.com/v1/models?limit=100';
        $headers = [
            'x-api-key: ' . $this->apiKey,
            'anthropic-version: 2023-06-01',
        ];

        $result = HttpHelper::getJson($url, $headers);

        if ($result['error'] || $result['http_code'] !== 200) {
            return [];
        }

        $body = json_decode($result['body'], true);
        $models = [];

        foreach ($body['data'] ?? [] as $model) {
            $id = $model['id'] ?? '';
            $displayName = $model['display_name'] ?? $id;
            $models[] = ['id' => $id, 'name' => $displayName];
        }

        usort($models, fn($a, $b) => strcmp($a['id'], $b['id']));
        return $models;
    }
}
