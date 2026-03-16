<?php

namespace AIConnector;

class OpenAIProvider implements AIProviderInterface {
    private $apiKey;
    private $model;

    public function __construct($apiKey, $model = 'gpt-4o') {
        $this->apiKey = $apiKey;
        $this->model = $model;
    }

    public function getName() {
        return 'OpenAI (ChatGPT)';
    }

    public function isConfigured() {
        return !empty($this->apiKey);
    }

    public function generate($prompt, $options = []) {
        $model = $options['model'] ?? $this->model;
        
        $url = 'https://api.openai.com/v1/chat/completions';
        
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
            'Authorization: Bearer ' . $this->apiKey,
        ];
        
        $result = HttpHelper::postJson($url, $data, $headers);
        
        if ($result['error']) {
            throw new \Exception("OpenAI API Error: " . $result['error']);
        }
        
        $body = json_decode($result['body'], true);
        
        if ($result['http_code'] !== 200) {
            $errorMessage = $body['error']['message'] ?? 'Unknown error';
            throw new \Exception("OpenAI API Error (HTTP {$result['http_code']}): " . $errorMessage);
        }
        
        return $body['choices'][0]['message']['content'] ?? '';
    }

    public function listModels() {
        if (!$this->isConfigured()) {
            return [];
        }

        $url = 'https://api.openai.com/v1/models';
        $headers = [
            'Authorization: Bearer ' . $this->apiKey,
        ];

        $result = HttpHelper::getJson($url, $headers);

        if ($result['error'] || $result['http_code'] !== 200) {
            return [];
        }

        $body = json_decode($result['body'], true);
        $models = [];

        foreach ($body['data'] ?? [] as $model) {
            $id = $model['id'] ?? '';
            if (strpos($id, 'gpt') === 0 || strpos($id, 'o1') === 0 || strpos($id, 'o3') === 0 || strpos($id, 'o4') === 0) {
                $models[] = ['id' => $id, 'name' => $id];
            }
        }

        usort($models, fn($a, $b) => strcmp($a['id'], $b['id']));
        return $models;
    }
}
