<?php
/*
Plugin Name: AI Connector
Description: Connects Fearless CMS to multiple AI providers (ChatGPT, Gemini, Claude, Qwen) for content generation and predicted completion.
Version: 1.0.0
Author: FearlessGeek
*/

// Define constants
define('AI_CONNECTOR_DIR', PLUGIN_DIR . '/ai-connector');
define('AI_CONNECTOR_DATA_DIR', CONTENT_DIR . '/ai-connector-data');
define('AI_CONNECTOR_CONFIG', AI_CONNECTOR_DATA_DIR . '/config.json');

// Include provider files
require_once AI_CONNECTOR_DIR . '/includes/AIProviderInterface.php';
require_once AI_CONNECTOR_DIR . '/includes/AIConnector.php';
require_once AI_CONNECTOR_DIR . '/includes/OpenAIProvider.php';
require_once AI_CONNECTOR_DIR . '/includes/GeminiProvider.php';
require_once AI_CONNECTOR_DIR . '/includes/ClaudeProvider.php';
require_once AI_CONNECTOR_DIR . '/includes/QwenProvider.php';

use AIConnector\AIConnector;
use AIConnector\OpenAIProvider;
use AIConnector\GeminiProvider;
use AIConnector\ClaudeProvider;
use AIConnector\QwenProvider;

// Initialize the plugin
function ai_connector_init() {
    global $ai_connector;

    // Create data directory if it doesn't exist
    if (!file_exists(AI_CONNECTOR_DATA_DIR)) {
        mkdir(AI_CONNECTOR_DATA_DIR, 0755, true);
    }

    // Initialize the connector
    $ai_connector = new AIConnector(AI_CONNECTOR_CONFIG);
    $config = $ai_connector->getConfig();

    // Register providers
    $ai_connector->registerProvider('openai', new OpenAIProvider(
        $config['providers']['openai']['api_key'] ?? '',
        $config['providers']['openai']['model'] ?? 'gpt-4o'
    ));
    $ai_connector->registerProvider('gemini', new GeminiProvider(
        $config['providers']['gemini']['api_key'] ?? '',
        $config['providers']['gemini']['model'] ?? 'gemini-1.5-pro'
    ));
    $ai_connector->registerProvider('claude', new ClaudeProvider(
        $config['providers']['claude']['api_key'] ?? '',
        $config['providers']['claude']['model'] ?? 'claude-3-5-sonnet-20240620'
    ));
    $ai_connector->registerProvider('qwen', new QwenProvider(
        $config['providers']['qwen']['api_key'] ?? '',
        $config['providers']['qwen']['model'] ?? 'qwen-plus'
    ));

    // Register admin section
    fcms_register_admin_section('ai_connector', [
        'label' => 'AI Connector',
        'menu_order' => 60,
        'parent' => 'manage_plugins',
        'render_callback' => 'ai_connector_admin_page'
    ]);
}

// Global function for content generation
function fcms_ai_generate_content($prompt, $options = []) {
    global $ai_connector;
    if (!$ai_connector) {
        throw new \Exception("AI Connector not initialized.");
    }
    return $ai_connector->generate($prompt, $options);
}

// Global function for predicted completion
function fcms_ai_complete($text, $options = []) {
    $prompt = "Please complete the following text naturally:

" . $text;
    return fcms_ai_generate_content($prompt, array_merge(['max_tokens' => 100], $options));
}

// Admin page implementation
function ai_connector_admin_page() {
    global $ai_connector;
    $success_message = '';
    $error_message = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_settings') {
        $new_config = [
            'default_provider' => $_POST['default_provider'] ?? 'openai',
            'providers' => [
                'openai' => [
                    'api_key' => trim($_POST['openai_api_key'] ?? ''),
                    'model' => trim($_POST['openai_model'] ?? 'gpt-4o')
                ],
                'gemini' => [
                    'api_key' => trim($_POST['gemini_api_key'] ?? ''),
                    'model' => trim($_POST['gemini_model'] ?? 'gemini-1.5-pro')
                ],
                'claude' => [
                    'api_key' => trim($_POST['claude_api_key'] ?? ''),
                    'model' => trim($_POST['claude_model'] ?? 'claude-3-5-sonnet-20240620')
                ],
                'qwen' => [
                    'api_key' => trim($_POST['qwen_api_key'] ?? ''),
                    'model' => trim($_POST['qwen_model'] ?? 'qwen-plus')
                ]
            ]
        ];
        
        if ($ai_connector->updateConfig($new_config)) {
            $success_message = 'Settings saved successfully!';
            // Re-initialize providers with new config
            ai_connector_init();
        } else {
            $error_message = 'Failed to save settings. Check file permissions.';
        }
    }

    $config = $ai_connector->getConfig();
    $providers = $ai_connector->getAvailableProviders();

    ob_start();
    ?>
    <div class="max-w-4xl mx-auto">
        <h2 class="text-2xl font-bold mb-6">AI Connector Settings</h2>

        <?php if ($success_message): ?>
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
                <?= htmlspecialchars($success_message) ?>
            </div>
        <?php endif; ?>

        <?php if ($error_message): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">
                <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="space-y-8 bg-white p-6 rounded shadow">
            <input type="hidden" name="action" value="save_settings">
            <?php if (function_exists('csrf_token_field')) echo csrf_token_field(); ?>

            <div>
                <label class="block font-bold mb-2">Default Provider</label>
                <select name="default_provider" class="w-full border rounded px-3 py-2">
                    <?php foreach ($providers as $pid): ?>
                        <option value="<?= $pid ?>" <?= ($config['default_provider'] ?? 'openai') === $pid ? 'selected' : '' ?>>
                            <?= ucfirst($pid) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <hr>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- OpenAI -->
                <div class="border p-4 rounded bg-gray-50">
                    <h3 class="font-bold mb-4 border-bottom">OpenAI (ChatGPT)</h3>
                    <div class="mb-4">
                        <label class="block text-sm font-medium mb-1">API Key</label>
                        <input type="password" name="openai_api_key" value="<?= htmlspecialchars($config['providers']['openai']['api_key'] ?? '') ?>" class="w-full border rounded px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1">Model</label>
                        <input type="text" name="openai_model" value="<?= htmlspecialchars($config['providers']['openai']['model'] ?? 'gpt-4o') ?>" class="w-full border rounded px-3 py-2">
                    </div>
                </div>

                <!-- Gemini -->
                <div class="border p-4 rounded bg-gray-50">
                    <h3 class="font-bold mb-4">Google Gemini</h3>
                    <div class="mb-4">
                        <label class="block text-sm font-medium mb-1">API Key</label>
                        <input type="password" name="gemini_api_key" value="<?= htmlspecialchars($config['providers']['gemini']['api_key'] ?? '') ?>" class="w-full border rounded px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1">Model</label>
                        <input type="text" name="gemini_model" value="<?= htmlspecialchars($config['providers']['gemini']['model'] ?? 'gemini-1.5-pro') ?>" class="w-full border rounded px-3 py-2">
                    </div>
                </div>

                <!-- Claude -->
                <div class="border p-4 rounded bg-gray-50">
                    <h3 class="font-bold mb-4">Anthropic Claude</h3>
                    <div class="mb-4">
                        <label class="block text-sm font-medium mb-1">API Key</label>
                        <input type="password" name="claude_api_key" value="<?= htmlspecialchars($config['providers']['claude']['api_key'] ?? '') ?>" class="w-full border rounded px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1">Model</label>
                        <input type="text" name="claude_model" value="<?= htmlspecialchars($config['providers']['claude']['model'] ?? 'claude-3-5-sonnet-20240620') ?>" class="w-full border rounded px-3 py-2">
                    </div>
                </div>

                <!-- Qwen -->
                <div class="border p-4 rounded bg-gray-50">
                    <h3 class="font-bold mb-4">Alibaba Qwen</h3>
                    <div class="mb-4">
                        <label class="block text-sm font-medium mb-1">API Key</label>
                        <input type="password" name="qwen_api_key" value="<?= htmlspecialchars($config['providers']['qwen']['api_key'] ?? '') ?>" class="w-full border rounded px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1">Model</label>
                        <input type="text" name="qwen_model" value="<?= htmlspecialchars($config['providers']['qwen']['model'] ?? 'qwen-plus') ?>" class="w-full border rounded px-3 py-2">
                    </div>
                </div>
            </div>

            <div class="pt-4">
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded font-bold">
                    Save AI Settings
                </button>
            </div>
        </form>

        <!-- Test Interface -->
        <div class="mt-12 bg-white p-6 rounded shadow">
            <h3 class="text-xl font-bold mb-4">Test AI Generation</h3>
            <div id="ai-test-results" class="hidden mb-4 p-4 border rounded bg-gray-100 whitespace-pre-wrap"></div>
            
            <div class="space-y-4">
                <div>
                    <label class="block font-medium mb-1">Test Prompt</label>
                    <textarea id="test-prompt" class="w-full border rounded px-3 py-2" rows="3" placeholder="Enter a prompt to test the AI..."></textarea>
                </div>
                <button type="button" onclick="testAI()" id="test-button" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded">
                    Run Test
                </button>
            </div>
        </div>

        <script>
        async function testAI() {
            const prompt = document.getElementById('test-prompt').value;
            const button = document.getElementById('test-button');
            const resultDiv = document.getElementById('ai-test-results');
            
            if (!prompt) return alert('Please enter a prompt');
            
            button.disabled = true;
            button.textContent = 'Generating...';
            resultDiv.classList.remove('hidden');
            resultDiv.textContent = 'Contacting AI provider...';
            
            try {
                const response = await fetch('/admin/ai-test-handler.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'prompt=' + encodeURIComponent(prompt) + '&csrf_token=' + encodeURIComponent(document.querySelector('input[name="csrf_token"]').value)
                });
                
                const data = await response.json();
                if (data.success) {
                    resultDiv.textContent = data.result;
                } else {
                    resultDiv.textContent = 'Error: ' + data.message;
                    resultDiv.classList.add('text-red-600');
                }
            } catch (e) {
                resultDiv.textContent = 'System Error: ' + e.message;
                resultDiv.classList.add('text-red-600');
            } finally {
                button.disabled = false;
                button.textContent = 'Run Test';
            }
        }
        </script>
    </div>
    <?php
    return ob_get_clean();
}

// Initialize the plugin
ai_connector_init();
