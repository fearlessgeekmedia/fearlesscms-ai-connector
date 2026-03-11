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
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            throw new \Exception("Claude API Error (cURL): " . $error);
        }
        
        $result = json_decode($response, true);
        
        if ($httpCode !== 200) {
            $errorMessage = $result['error']['message'] ?? 'Unknown error';
            throw new \Exception("Claude API Error (HTTP $httpCode): " . $errorMessage);
        }
        
        return $result['content'][0]['text'] ?? '';
    }
}
