<?php

namespace AIConnector;

class AIConnector {
    private $providers = [];
    private $config = [];
    private $configPath;

    public function __construct($configPath) {
        $this->configPath = $configPath;
        $this->loadConfig();
    }

    public function loadConfig() {
        if (file_exists($this->configPath)) {
            $this->config = json_decode(file_get_contents($this->configPath), true) ?: [];
        } else {
            $this->config = [
                'default_provider' => 'openai',
                'providers' => [
                    'openai' => ['api_key' => '', 'model' => 'gpt-4o'],
                    'gemini' => ['api_key' => '', 'model' => 'gemini-2.5-flash'],
                    'claude' => ['api_key' => '', 'model' => 'claude-sonnet-4-20250514'],
                    'qwen' => ['api_key' => '', 'model' => 'qwen-plus'],
                    'openrouter' => ['api_key' => '', 'model' => 'openrouter/auto']
                ]
            ];
            $this->saveConfig();
        }
    }

    public function saveConfig() {
        if (!is_dir(dirname($this->configPath))) {
            mkdir(dirname($this->configPath), 0755, true);
        }
        return file_put_contents($this->configPath, json_encode($this->config, JSON_PRETTY_PRINT));
    }

    public function registerProvider($id, AIProviderInterface $provider) {
        $this->providers[$id] = $provider;
    }

    public function getProvider($id = null) {
        if ($id === null) {
            $id = $this->config['default_provider'] ?? 'openai';
        }
        
        if (isset($this->providers[$id])) {
            return $this->providers[$id];
        }
        
        return null;
    }

    public function generate($prompt, $options = []) {
        $providerId = $options['provider'] ?? $this->config['default_provider'];
        $provider = $this->getProvider($providerId);
        
        if (!$provider) {
            throw new \Exception("AI Provider '$providerId' not found.");
        }
        
        if (!$provider->isConfigured()) {
            throw new \Exception("AI Provider '$providerId' is not configured. Please check your API keys in the settings.");
        }
        
        return $provider->generate($prompt, $options);
    }

    public function generateStream($prompt, $options = [], callable $onToken = null) {
        $providerId = $options['provider'] ?? $this->config['default_provider'];
        $provider = $this->getProvider($providerId);

        if (!$provider) {
            throw new \Exception("AI Provider '$providerId' not found.");
        }

        if (!$provider->isConfigured()) {
            throw new \Exception("AI Provider '$providerId' is not configured. Please check your API keys in the settings.");
        }

        $provider->generateStream($prompt, $options, $onToken);
    }

    public function getConfig() {
        return $this->config;
    }

    public function updateConfig($newConfig) {
        $this->config = array_replace_recursive($this->config, $newConfig);
        return $this->saveConfig();
    }

    public function getAvailableProviders() {
        return array_keys($this->providers);
    }
}
