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
            ]
        ];
        
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey,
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
            throw new \Exception("Qwen API Error (cURL): " . $error);
        }
        
        $result = json_decode($response, true);
        
        if ($httpCode !== 200) {
            $errorMessage = $result['message'] ?? ($result['code'] ?? 'Unknown error');
            throw new \Exception("Qwen API Error (HTTP $httpCode): " . $errorMessage);
        }
        
        return $result['output']['choices'][0]['message']['content'] ?? '';
    }
}
