<?php

namespace AIConnector;

class QwenProvider implements AIProviderInterface {
    private $apiKey;
    private $model;

    public function __construct($apiKey, $model = 'qwen-plus') {
        $this->apiKey = $apiKey;
        $this->model = $model;
    }

    public function getName() {
        return 'Alibaba Qwen';
    }

    public function isConfigured() {
        return !empty($this->apiKey);
    }

    public function generate($prompt, $options = []) {
        $model = $options['model'] ?? $this->model;
        
        $url = 'https://dashscope.aliyuncs.com/api/v1/services/aigc/text-generation/generation';
        
        $data = [
            'model' => $model,
            'input' => [
                'messages' => [
                    ['role' => 'user', 'content' => $prompt]
                ]
            ],
            'parameters' => [
                'result_format' => 'message',
                'temperature' => $options['temperature'] ?? 0.7,
                'max_tokens' => $options['max_tokens'] ?? 2048,
            ]
        ];
        
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey,
        ];
        
        $result = HttpHelper::postJson($url, $data, $headers);
        
        if ($result['error']) {
            throw new \Exception("Qwen API Error: " . $result['error']);
        }
        
        $body = json_decode($result['body'], true);
        
        if ($result['http_code'] !== 200) {
            $errorMessage = $body['message'] ?? ($body['code'] ?? 'Unknown error');
            throw new \Exception("Qwen API Error (HTTP {$result['http_code']}): " . $errorMessage);
        }
        
        return $body['output']['choices'][0]['message']['content'] ?? '';
    }

    public function listModels() {
        if (!$this->isConfigured()) {
            return [];
        }

        $url = 'https://dashscope.aliyuncs.com/compatible-mode/v1/models';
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
            if (strpos($id, 'qwen') === 0 || strpos($id, 'qwq') === 0) {
                $models[] = ['id' => $id, 'name' => $id];
            }
        }

        usort($models, fn($a, $b) => strcmp($a['id'], $b['id']));
        return $models;
    }
}
