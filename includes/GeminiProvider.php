<?php

namespace AIConnector;

class GeminiProvider implements AIProviderInterface {
    private $apiKey;
    private $model;

    public function __construct($apiKey, $model = 'gemini-2.5-flash') {
        $this->apiKey = $apiKey;
        $this->model = $model;
    }

    public function getName() {
        return 'Google Gemini';
    }

    public function isConfigured() {
        return !empty($this->apiKey);
    }

    public function generate($prompt, $options = []) {
        $model = $options['model'] ?? $this->model;
        
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent?key=' . $this->apiKey;
        
        $data = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature' => $options['temperature'] ?? 0.7,
                'maxOutputTokens' => $options['max_tokens'] ?? 2048,
            ]
        ];
        
        $headers = [
            'Content-Type: application/json'
        ];
        
        $result = HttpHelper::postJson($url, $data, $headers);
        
        if ($result['error']) {
            throw new \Exception("Gemini API Error: " . $result['error']);
        }
        
        $body = json_decode($result['body'], true);
        
        if ($result['http_code'] !== 200) {
            $errorMessage = $body['error']['message'] ?? 'Unknown error';
            throw new \Exception("Gemini API Error (HTTP {$result['http_code']}): " . $errorMessage);
        }
        
        return $body['candidates'][0]['content']['parts'][0]['text'] ?? '';
    }

    public function generateStream($prompt, $options = [], callable $onToken = null) {
        $model = $options['model'] ?? $this->model;

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':streamGenerateContent?alt=sse&key=' . $this->apiKey;

        $data = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature' => $options['temperature'] ?? 0.7,
                'maxOutputTokens' => $options['max_tokens'] ?? 2048,
            ]
        ];

        $headers = [
            'Content-Type: application/json',
        ];

        $buffer = '';
        $result = HttpHelper::postJsonStream($url, $data, $headers, function($chunk) use ($onToken, &$buffer) {
            $buffer .= $chunk;
            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);
                if ($line === '') continue;
                if (strpos($line, 'data: ') === 0) {
                    $json = json_decode(substr($line, 6), true);
                    $token = $json['candidates'][0]['content']['parts'][0]['text'] ?? '';
                    if ($token !== '' && $onToken) {
                        $onToken($token);
                    }
                }
            }
        });

        if ($result['error']) {
            throw new \Exception("Gemini API Error: " . $result['error']);
        }
    }

    public function listModels() {
        if (!$this->isConfigured()) {
            return [];
        }

        $url = 'https://generativelanguage.googleapis.com/v1beta/models?key=' . $this->apiKey . '&pageSize=100';
        $headers = [];

        $result = HttpHelper::getJson($url, $headers);

        if ($result['error'] || $result['http_code'] !== 200) {
            return [];
        }

        $body = json_decode($result['body'], true);
        $models = [];

        $excludePatterns = ['image', 'imagen', 'tts', 'embedding', 'aqa', 'banana', 'robotics', 'gemma'];
        foreach ($body['models'] ?? [] as $model) {
            $methods = $model['supportedGenerationMethods'] ?? [];
            if (!in_array('generateContent', $methods)) {
                continue;
            }
            $id = str_replace('models/', '', $model['name'] ?? '');
            $skip = false;
            foreach ($excludePatterns as $pattern) {
                if (stripos($id, $pattern) !== false) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) {
                continue;
            }
            $displayName = $model['displayName'] ?? $id;
            $models[] = ['id' => $id, 'name' => $displayName];
        }

        usort($models, fn($a, $b) => strcmp($a['id'], $b['id']));
        return $models;
    }
}
