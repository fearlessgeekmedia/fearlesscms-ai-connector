<?php

namespace AIConnector;

interface AIProviderInterface {
    /**
     * Generate content based on a prompt.
     * 
     * @param string $prompt The prompt for content generation.
     * @param array $options Additional options like model, temperature, etc.
     * @return string Generated content.
     */
    public function generate($prompt, $options = []);

    /**
     * Get the provider's name.
     * 
     * @return string
     */
    public function getName();

    /**
     * Check if the provider is configured.
     * 
     * @return bool
     */
    public function isConfigured();

    /**
     * List available models from the provider's API.
     * 
     * @return array Array of ['id' => string, 'name' => string]
     */
    public function listModels();
}
