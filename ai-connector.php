<?php
/*
Plugin Name: AI Connector
Description: Connects Fearless CMS to multiple AI providers (ChatGPT, Gemini, Claude, Qwen, OpenRouter) for content generation and predicted completion.
Version: 1.0.0
Author: FearlessGeek
*/

// Define constants
define('AI_CONNECTOR_DIR', PLUGIN_DIR . '/ai-connector');
define('AI_CONNECTOR_DATA_DIR', CONTENT_DIR . '/ai-connector-data');
define('AI_CONNECTOR_CONFIG', AI_CONNECTOR_DATA_DIR . '/config.json');

// Include provider files
require_once AI_CONNECTOR_DIR . '/includes/AIProviderInterface.php';
require_once AI_CONNECTOR_DIR . '/includes/HttpHelper.php';
require_once AI_CONNECTOR_DIR . '/includes/AIConnector.php';
require_once AI_CONNECTOR_DIR . '/includes/OpenAIProvider.php';
require_once AI_CONNECTOR_DIR . '/includes/GeminiProvider.php';
require_once AI_CONNECTOR_DIR . '/includes/ClaudeProvider.php';
require_once AI_CONNECTOR_DIR . '/includes/QwenProvider.php';
require_once AI_CONNECTOR_DIR . '/includes/OpenRouterProvider.php';

use AIConnector\AIConnector;
use AIConnector\OpenAIProvider;
use AIConnector\GeminiProvider;
use AIConnector\ClaudeProvider;
use AIConnector\QwenProvider;
use AIConnector\OpenRouterProvider;

// Initialize the plugin
function ai_connector_init() {
    global $ai_connector;
    static $initialized = false;
    
    if ($initialized) {
        return;
    }
    $initialized = true;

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
        $config['providers']['gemini']['model'] ?? 'gemini-2.5-flash'
    ));
    $ai_connector->registerProvider('claude', new ClaudeProvider(
        $config['providers']['claude']['api_key'] ?? '',
        $config['providers']['claude']['model'] ?? 'claude-sonnet-4-20250514'
    ));
    $ai_connector->registerProvider('qwen', new QwenProvider(
        $config['providers']['qwen']['api_key'] ?? '',
        $config['providers']['qwen']['model'] ?? 'qwen-plus'
    ));
    $ai_connector->registerProvider('openrouter', new OpenRouterProvider(
        $config['providers']['openrouter']['api_key'] ?? '',
        $config['providers']['openrouter']['model'] ?? 'openrouter/auto'
    ));

    // Register admin section
    fcms_register_admin_section('ai_connector', [
        'label' => 'AI Connector',
        'menu_order' => 60,
        'parent' => 'manage_plugins',
        'render_callback' => 'ai_connector_admin_page'
    ]);

    // Add admin scripts for editor integration
    fcms_add_hook('admin_footer', 'ai_connector_admin_scripts');

    // Handle AJAX requests
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    if ($action === 'ai_generate') {
        ai_connector_handle_ajax();
    }
    if ($action === 'ai_list_models') {
        ai_connector_handle_list_models();
    }
    if ($action === 'ai_complete') {
        ai_connector_handle_complete();
    }
    if ($action === 'ai_complete_stream') {
        ai_connector_handle_complete_stream();
    }
}

/**
 * Handles AJAX requests for AI generation
 */
function ai_connector_handle_ajax() {
    // Aggressively clear ALL output buffers to ensure clean JSON output
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/json');

    // Check if user is logged in
    if (!isLoggedIn()) {
        error_log("AI Connector: AJAX request rejected - User not logged in");
        echo json_encode(['success' => false, 'message' => 'Not authenticated']);
        exit;
    }

    // Validate CSRF token
    if (!validate_csrf_token()) {
        error_log("AI Connector: AJAX request rejected - Invalid CSRF token");
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        exit;
    }

    $prompt = $_POST['prompt'] ?? '';
    $context = $_POST['context'] ?? '';
    if (empty($prompt)) {
        echo json_encode(['success' => false, 'message' => 'Prompt is required']);
        exit;
    }

    try {
        error_log("AI Connector: Generating content for prompt: " . substr($prompt, 0, 50) . "...");
        $result = fcms_ai_generate_content($prompt, ['context' => $context]);
        error_log("AI Connector: Generation successful, length: " . strlen($result));
        echo json_encode(['success' => true, 'result' => $result]);
    } catch (Exception $e) {
        error_log("AI Connector: Generation error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

/**
 * Handles AJAX requests for listing available models
 */
function ai_connector_handle_list_models() {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/json');

    if (!isLoggedIn()) {
        echo json_encode(['success' => false, 'message' => 'Not authenticated']);
        exit;
    }

    $provider_id = $_GET['provider'] ?? '';
    if (empty($provider_id)) {
        echo json_encode(['success' => false, 'message' => 'Provider is required']);
        exit;
    }

    global $ai_connector;
    $provider = $ai_connector->getProvider($provider_id);

    if (!$provider) {
        echo json_encode(['success' => false, 'message' => 'Unknown provider']);
        exit;
    }

    if (!$provider->isConfigured()) {
        echo json_encode(['success' => true, 'models' => []]);
        exit;
    }

    try {
        $models = $provider->listModels();
        echo json_encode(['success' => true, 'models' => $models]);
    } catch (\Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

/**
 * Handles AJAX requests for predictive text completion
 */
function ai_connector_handle_complete() {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/json');

    if (!isLoggedIn()) {
        echo json_encode(['success' => false, 'message' => 'Not authenticated']);
        exit;
    }

    if (!validate_csrf_token()) {
        echo json_encode(['success' => false, 'message' => 'Invalid security token']);
        exit;
    }

    // Check if predictive completion is enabled
    global $ai_connector;
    $config = $ai_connector->getConfig();
    if (empty($config['predictive_completion'])) {
        echo json_encode(['success' => false, 'message' => 'Predictive completion is disabled']);
        exit;
    }

    $text = $_POST['text'] ?? '';
    if (empty($text)) {
        echo json_encode(['success' => false, 'message' => 'Text context is required']);
        exit;
    }

    try {
        $result = fcms_ai_complete($text);
        echo json_encode(['success' => true, 'completion' => $result]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

/**
 * Handles streaming AJAX requests for predictive text completion
 */
function ai_connector_handle_complete_stream() {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('Connection: keep-alive');

    if (!isLoggedIn()) {
        echo "data: " . json_encode(['error' => 'Not authenticated']) . "\n\n";
        flush();
        exit;
    }

    if (!validate_csrf_token()) {
        echo "data: " . json_encode(['error' => 'Invalid security token']) . "\n\n";
        flush();
        exit;
    }

    global $ai_connector;
    $config = $ai_connector->getConfig();
    if (empty($config['predictive_completion'])) {
        echo "data: " . json_encode(['error' => 'Predictive completion is disabled']) . "\n\n";
        flush();
        exit;
    }

    $text = $_POST['text'] ?? '';
    if (empty($text)) {
        echo "data: " . json_encode(['error' => 'Text context is required']) . "\n\n";
        flush();
        exit;
    }

    try {
        fcms_ai_complete_stream($text);
        echo "data: [DONE]\n\n";
        flush();
    } catch (Exception $e) {
        echo "data: " . json_encode(['error' => $e->getMessage()]) . "\n\n";
        flush();
    }
    exit;
}

/**
 * Injects AI Generation scripts and UI into the admin footer
 */
function ai_connector_admin_scripts() {
    // Only inject on content editing pages
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    if (!in_array($action, ['edit_content', 'new_content', 'create_page'])) {
        return;
    }
    
    // Check if current default provider is configured
    global $ai_connector;
    $config = $ai_connector->getConfig();
    $default_provider = $config['default_provider'] ?? 'openai';
    $is_configured = false;
    $provider_name = 'Unknown';
    
    if (isset($config['providers'][$default_provider])) {
        $is_configured = !empty($config['providers'][$default_provider]['api_key']);
        $provider_name = ucfirst($default_provider);
    }

    ?>
    <!-- AI Connector Modal -->
    <div id="aiModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-[9999] flex items-center justify-center p-4">
        <div class="bg-white rounded-lg shadow-xl max-w-2xl w-full max-h-[90vh] flex flex-col">
            <div class="px-6 py-4 border-b flex justify-between items-center">
                <h3 class="text-xl font-bold text-gray-800">AI Content Generator</h3>
                <button type="button" onclick="closeAIModal()" class="text-gray-500 hover:text-gray-700">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
            <div class="p-6 overflow-y-auto space-y-4">
                <?php if (!$is_configured): ?>
                    <div class="bg-yellow-100 border-l-4 border-yellow-500 text-yellow-700 p-4 mb-4">
                        <p class="font-bold">Default Provider (<?php echo $provider_name; ?>) not configured</p>
                        <p>Please go to <a href="?action=ai_connector" class="underline text-blue-600">AI Connector settings</a> and ensure you have entered an API key and selected the correct Default Provider.</p>
                    </div>
                <?php endif; ?>
                
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">What should I write?</label>
                    <textarea id="aiPrompt" class="w-full border rounded-md px-3 py-2 h-32 focus:ring-2 focus:ring-purple-500 focus:border-transparent" placeholder="e.g. Write a 3-paragraph blog post about the benefits of organic gardening..."></textarea>
                </div>

                <div class="flex items-center space-x-2">
                    <input type="checkbox" id="aiUseContext" class="h-4 w-4 text-purple-600 focus:ring-purple-500 border-gray-300 rounded">
                    <label for="aiUseContext" class="text-sm text-gray-700">Use current editor content as context</label>
                </div>

                <div class="flex items-center space-x-4">                    <div class="flex-1">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Model Variation</label>
                        <select id="aiModelVariation" class="w-full border rounded-md px-3 py-1 text-sm">
                            <option value="balanced">Balanced</option>
                            <option value="creative">Creative</option>
                            <option value="precise">Precise</option>
                        </select>
                    </div>
                    <div class="flex-1">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Target Length</label>
                        <select id="aiTargetLength" class="w-full border rounded-md px-3 py-1 text-sm">
                            <option value="short">Short</option>
                            <option value="medium" selected>Medium</option>
                            <option value="long">Long</option>
                        </select>
                    </div>
                </div>

                <div id="aiResponseContainer" class="hidden space-y-2">
                    <label class="block text-sm font-medium text-gray-700">Preview:</label>
                    <div id="aiResponsePreview" class="border rounded-md p-4 bg-gray-50 max-h-60 overflow-y-auto text-sm whitespace-pre-wrap"></div>
                </div>
            </div>
            <div class="px-6 py-4 border-t bg-gray-50 flex justify-end space-x-3 rounded-b-lg">
                <button type="button" onclick="closeAIModal()" class="px-4 py-2 text-gray-700 hover:bg-gray-200 rounded-md transition">Cancel</button>
                <button type="button" id="aiRunBtn" onclick="runAIGeneration()" <?php echo !$is_configured ? 'disabled' : ''; ?> class="px-4 py-2 bg-purple-600 text-white rounded-md hover:bg-purple-700 disabled:opacity-50 disabled:cursor-not-allowed transition flex items-center gap-2">
                    <span id="aiBtnText">Generate Content</span>
                </button>
                <button type="button" id="aiInsertBtn" onclick="insertAIContent()" class="hidden px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700 transition">Insert into Editor</button>
            </div>
        </div>
    </div>

    <script>
    function getEditorContext() {
        const rc = document.getElementById('richEditorContainer');
        const isRich = rc && !rc.classList.contains('hidden');
        
        if (isRich) {
            // Try to find Quill instance
            var container = document.getElementById('richEditorContainer');
            var q = (container && container.__quill) || 
                    (typeof window.editor !== 'undefined' && window.editor instanceof Quill ? window.editor : null) ||
                    (typeof window.quill !== 'undefined' && window.quill instanceof Quill ? window.quill : null);
            
            if (!q) {
                var qlContainer = document.querySelector('.ql-container');
                if (qlContainer && qlContainer.__quill) q = qlContainer.__quill;
            }
            
            return q ? q.getText() : '';
        } else {
            const codeEditor = document.getElementById('codeEditor');
            return codeEditor ? codeEditor.value : '';
        }
    }

    function openAIModal() {
        document.getElementById('aiModal').classList.remove('hidden');
        document.getElementById('aiPrompt').focus();
    }

    function closeAIModal() {
        document.getElementById('aiModal').classList.add('hidden');
    }

    async function runAIGeneration() {
        const prompt = document.getElementById('aiPrompt').value;
        const useContext = document.getElementById('aiUseContext').checked;
        const btn = document.getElementById('aiRunBtn');
        const btnText = document.getElementById('aiBtnText');
        const responseContainer = document.getElementById('aiResponseContainer');
        const responsePreview = document.getElementById('aiResponsePreview');
        const insertBtn = document.getElementById('aiInsertBtn');
        
        if (!prompt) return alert('Please enter a prompt');
        
        btn.disabled = true;
        btnText.textContent = 'Generating...';
        
        let context = '';
        if (useContext) {
            context = getEditorContext();
        }
        
        try {
            const csrfToken = document.querySelector('input[name="csrf_token"]')?.value || '';
            const response = await fetch('?action=ai_generate', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `prompt=${encodeURIComponent(prompt)}&context=${encodeURIComponent(context)}&csrf_token=${encodeURIComponent(csrfToken)}`
            });
            
            const data = await response.json();
            if (data.success) {
                responsePreview.textContent = data.result;
                responseContainer.classList.remove('hidden');
                insertBtn.classList.remove('hidden');
                btnText.textContent = 'Regenerate';
            } else {
                alert('Error: ' + data.message);
                btnText.textContent = 'Try Again';
            }
        } catch (e) {
            alert('System Error: ' + e.message);
            btnText.textContent = 'Generate Content';
        } finally {
            btn.disabled = false;
        }
    }

    function insertAIContent() {
        const content = document.getElementById('aiResponsePreview').textContent;
        
        // Handle Quill Editor
        if (typeof editor !== 'undefined' && editor instanceof Quill) {
            // Check if we're in rich mode or code mode
            const richContainer = document.getElementById('richEditorContainer');
            if (richContainer && !richContainer.classList.contains('hidden')) {
                const range = editor.getSelection() || { index: editor.getLength() };
                editor.insertText(range.index, content);
            } else {
                const codeEditor = document.getElementById('codeEditor');
                if (codeEditor) {
                    const start = codeEditor.selectionStart;
                    const end = codeEditor.selectionEnd;
                    const text = codeEditor.value;
                    codeEditor.value = text.substring(0, start) + content + text.substring(end);
                }
            }
        } 
        // Handle new_content page (different variable name 'quill')
        else if (typeof quill !== 'undefined' && quill instanceof Quill) {
             const richContainer = document.getElementById('richEditorContainer');
            if (richContainer && !richContainer.classList.contains('hidden')) {
                const range = quill.getSelection() || { index: quill.getLength() };
                quill.insertText(range.index, content);
            } else {
                const codeEditor = document.getElementById('codeEditor');
                if (codeEditor) {
                    const start = codeEditor.selectionStart;
                    const end = codeEditor.selectionEnd;
                    const text = codeEditor.value;
                    codeEditor.value = text.substring(0, start) + content + text.substring(end);
                }
            }
        }
        
        closeAIModal();
    }

    // Inject the button into the UI
    document.addEventListener('DOMContentLoaded', function() {
        const modeToggle = document.getElementById('toggleMode');
        if (modeToggle && modeToggle.parentNode && !document.getElementById('aiGenerateBtn')) {
            const aiBtn = document.createElement('button');
            aiBtn.id = 'aiGenerateBtn';
            aiBtn.type = 'button';
            aiBtn.className = 'px-3 py-1 text-sm bg-purple-600 text-white rounded hover:bg-purple-700 transition-colors flex items-center gap-1 ml-2';
            aiBtn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg> AI Generate';
            aiBtn.onclick = openAIModal;
            
            // Insert after the toggle button
            modeToggle.after(aiBtn);
        }
    });

    <?php if (!empty($config['predictive_completion']) && $is_configured): ?>
    // --- Predictive Text Completion ---
    (function() {
        var completionTimeout = null;
        var currentSuggestion = '';
        var ghostOverlay = null;
        var isRequesting = false;
        var lastTextLength = 0;
        var retryCount = 0;
        var MAX_RETRIES = 20;

        function getQuillInstance() {
            // Check for Quill instance on the richEditorContainer DOM element
            var container = document.getElementById('richEditorContainer');
            if (container && container.__quill) return container.__quill;
            // Fallback: try global variables (var-declared or window-attached)
            if (typeof window.editor !== 'undefined' && window.editor instanceof Quill) return window.editor;
            if (typeof window.quill !== 'undefined' && window.quill instanceof Quill) return window.quill;
            // Last resort: try to find any .ql-editor and get its Quill instance
            var qlContainer = document.querySelector('.ql-container');
            if (qlContainer && qlContainer.__quill) return qlContainer.__quill;
            return null;
        }

        function isRichModeActive() {
            var rc = document.getElementById('richEditorContainer');
            return rc && !rc.classList.contains('hidden');
        }

        function createGhostOverlay() {
            if (ghostOverlay) return ghostOverlay;
            ghostOverlay = document.createElement('div');
            ghostOverlay.id = 'ai-ghost-overlay';
            ghostOverlay.style.cssText = 'position:absolute;color:#9ca3af;pointer-events:none;font-style:italic;white-space:pre-wrap;z-index:10;padding:2px 4px;background:rgba(249,250,251,0.9);border-radius:3px;border:1px solid #e5e7eb;max-width:400px;font-size:14px;line-height:1.5;box-shadow:0 1px 3px rgba(0,0,0,0.1);';
            ghostOverlay.hidden = true;
            document.body.appendChild(ghostOverlay);
            return ghostOverlay;
        }

        function clearSuggestion() {
            currentSuggestion = '';
            if (ghostOverlay) {
                ghostOverlay.hidden = true;
            }
        }

        function showSuggestionText(q, text) {
            var selection = q.getSelection();
            if (!selection) return;

            var bounds = q.getBounds(selection.index);
            var editorRect = q.container.getBoundingClientRect();

            var overlay = createGhostOverlay();
            overlay.textContent = text;
            overlay.style.top = (editorRect.top + bounds.top + bounds.height + window.scrollY) + 'px';
            overlay.style.left = (editorRect.left + bounds.left + window.scrollX) + 'px';
            overlay.hidden = false;
        }

        function showSuggestion(q, text) {
            clearSuggestion();
            currentSuggestion = text;
            showSuggestionText(q, text);
        }

        function acceptSuggestion() {
            if (!currentSuggestion) return false;
            var q = getQuillInstance();
            if (!q || !isRichModeActive()) return false;

            var text = currentSuggestion;
            clearSuggestion();

            var selection = q.getSelection();
            var index = selection ? selection.index : q.getLength() - 1;
            q.insertText(index, text);
            q.setSelection(index + text.length);
            return true;
        }

        function requestCompletion() {
            var q = getQuillInstance();
            if (!q || !isRichModeActive() || isRequesting) return;

            var plainText = q.getText();
            if (plainText.trim().length < 20) return;

            isRequesting = true;
            currentSuggestion = '';
            var csrfToken = document.querySelector('input[name="csrf_token"]')?.value || '';

            fetch('?action=ai_complete_stream', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'text=' + encodeURIComponent(plainText) + '&csrf_token=' + encodeURIComponent(csrfToken)
            })
            .then(function(response) {
                var reader = response.body.getReader();
                var decoder = new TextDecoder();
                var accumulated = '';
                var sseBuffer = '';

                function readChunk() {
                    return reader.read().then(function(result) {
                        if (result.done) {
                            isRequesting = false;
                            return;
                        }
                        sseBuffer += decoder.decode(result.value, { stream: true });
                        var lines = sseBuffer.split('\n');
                        sseBuffer = lines.pop();

                        for (var i = 0; i < lines.length; i++) {
                            var line = lines[i].trim();
                            if (line === 'data: [DONE]') {
                                isRequesting = false;
                                return;
                            }
                            if (line.indexOf('data: ') === 0) {
                                try {
                                    var data = JSON.parse(line.substring(6));
                                    if (data.error) {
                                        isRequesting = false;
                                        return;
                                    }
                                    if (data.token) {
                                        accumulated += data.token;
                                        var q2 = getQuillInstance();
                                        if (q2 && isRichModeActive() && q2.getText().length === lastTextLength) {
                                            currentSuggestion = accumulated;
                                            showSuggestionText(q2, accumulated);
                                        }
                                    }
                                } catch(e) {}
                            }
                        }
                        return readChunk();
                    });
                }
                return readChunk();
            })
            .catch(function() {
                isRequesting = false;
            });
        }

        function initPredictiveCompletion() {
            var q = getQuillInstance();
            if (!q) {
                retryCount++;
                if (retryCount < MAX_RETRIES) {
                    setTimeout(initPredictiveCompletion, 500);
                }
                return;
            }

            q.on('text-change', function(delta, oldDelta, source) {
                if (source !== 'user') return;
                clearSuggestion();
                if (!isRichModeActive()) return;
                lastTextLength = q.getText().length;
                clearTimeout(completionTimeout);
                completionTimeout = setTimeout(function() {
                    requestCompletion();
                }, 800);
            });

            q.on('selection-change', function() {
                clearSuggestion();
            });

            // Capture Tab/ArrowRight/Escape at the document level before Quill handles them
            document.addEventListener('keydown', function(e) {
                if (!currentSuggestion) return;
                if (e.key === 'Tab' || e.key === 'ArrowRight') {
                    // Only accept on ArrowRight if cursor is at the end of the text
                    if (e.key === 'ArrowRight') {
                        var sel = q.getSelection();
                        if (!sel || sel.index < q.getLength() - 1) return;
                    }
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    acceptSuggestion();
                } else if (e.key === 'Escape') {
                    e.preventDefault();
                    clearSuggestion();
                }
            }, true);
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', function() {
                setTimeout(initPredictiveCompletion, 500);
            });
        } else {
            setTimeout(initPredictiveCompletion, 500);
        }
    })();
    <?php endif; ?>
    </script>
    <?php
}

// Global function for content generation
function fcms_ai_generate_content($prompt, $options = []) {
    global $ai_connector;
    if (!$ai_connector) {
        throw new \Exception("AI Connector not initialized.");
    }

    // Prepend context if provided
    if (!empty($options['context'])) {
        $context = $options['context'];
        // Truncate context to last 10,000 characters if too long
        if (strlen($context) > 10000) {
            $context = "..." . substr($context, -10000);
        }
        $prompt = "CONTEXT OF THE CONTENT WRITTEN SO FAR:\n" . $context . "\n\n---\n\nUSER REQUEST: " . $prompt . "\n\nInstruction: Use the context above to inform your response. If the user asks to continue, write the next part based on the style and tone of the context. Do not repeat the context in your response.";
    }

    return $ai_connector->generate($prompt, $options);
}

// Global function for predictive text completion (inline suggestions while typing)
function fcms_ai_complete($text, $options = []) {
    // Take only the last ~500 chars as context to keep it fast
    $context = strlen($text) > 500 ? substr($text, -500) : $text;
    $prompt = "You are a predictive text assistant for a content editor. Given the text the user has written so far, predict and output ONLY the next sentence or phrase they are likely to type. Do not repeat any of the existing text. Do not add quotation marks, explanations, or commentary. Output ONLY the predicted continuation text, nothing else.

Text so far:
" . $context;
    return fcms_ai_generate_content($prompt, array_merge(['max_tokens' => 60, 'temperature' => 0.3], $options));
}

// Global function for streaming predictive text completion
function fcms_ai_complete_stream($text, $options = []) {
    global $ai_connector;
    if (!$ai_connector) {
        throw new \Exception("AI Connector not initialized.");
    }
    $context = strlen($text) > 500 ? substr($text, -500) : $text;
    $prompt = "You are a predictive text assistant for a content editor. Given the text the user has written so far, predict and output ONLY the next sentence or phrase they are likely to type. Do not repeat any of the existing text. Do not add quotation marks, explanations, or commentary. Output ONLY the predicted continuation text, nothing else.

Text so far:
" . $context;
    $ai_connector->generateStream($prompt, array_merge(['max_tokens' => 60, 'temperature' => 0.3], $options), function($token) {
        echo "data: " . json_encode(['token' => $token]) . "\n\n";
        if (ob_get_level()) ob_flush();
        flush();
    });
}

// Admin page implementation
function ai_connector_admin_page() {
    global $ai_connector;
    $success_message = '';
    $error_message = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_settings') {
        $new_config = [
            'default_provider' => $_POST['default_provider'] ?? 'openai',
            'predictive_completion' => isset($_POST['predictive_completion']) ? true : false,
            'providers' => [
                'openai' => [
                    'api_key' => trim($_POST['openai_api_key'] ?? ''),
                    'model' => trim($_POST['openai_model'] ?? 'gpt-4o')
                ],
                'gemini' => [
                    'api_key' => trim($_POST['gemini_api_key'] ?? ''),
                    'model' => trim($_POST['gemini_model'] ?? 'gemini-2.5-flash')
                ],
                'claude' => [
                    'api_key' => trim($_POST['claude_api_key'] ?? ''),
                    'model' => trim($_POST['claude_model'] ?? 'claude-sonnet-4-20250514')
                ],
                'qwen' => [
                    'api_key' => trim($_POST['qwen_api_key'] ?? ''),
                    'model' => trim($_POST['qwen_model'] ?? 'qwen-plus')
                ],
                'openrouter' => [
                    'api_key' => trim($_POST['openrouter_api_key'] ?? ''),
                    'model' => trim($_POST['openrouter_model'] ?? 'openrouter/auto')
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

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- OpenAI -->
                <div class="border p-4 rounded bg-gray-50 relative">
                    <div class="flex justify-between items-center mb-4 border-b pb-2">
                        <h3 class="font-bold text-lg">OpenAI (ChatGPT)</h3>
                        <label class="flex items-center cursor-pointer text-sm font-medium">
                            <input type="radio" name="default_provider" value="openai" <?= ($config['default_provider'] ?? 'openai') === 'openai' ? 'checked' : '' ?> class="mr-2">
                            Set as Default
                        </label>
                    </div>
                    <div class="mb-4">
                        <label class="block text-sm font-medium mb-1">API Key</label>
                        <input type="password" name="openai_api_key" value="<?= htmlspecialchars($config['providers']['openai']['api_key'] ?? '') ?>" class="w-full border rounded px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1">Model</label>
                        <div class="flex gap-2">
                            <select name="openai_model" id="openai_model_select" class="w-full border rounded px-3 py-2">
                                <option value="<?= htmlspecialchars($config['providers']['openai']['model'] ?? 'gpt-4o') ?>" selected><?= htmlspecialchars($config['providers']['openai']['model'] ?? 'gpt-4o') ?></option>
                            </select>
                            <button type="button" onclick="loadModels('openai')" class="px-3 py-2 bg-gray-200 hover:bg-gray-300 rounded text-sm whitespace-nowrap" title="Refresh model list">↻</button>
                        </div>
                    </div>
                </div>

                <!-- Gemini -->
                <div class="border p-4 rounded bg-gray-50">
                    <div class="flex justify-between items-center mb-4 border-b pb-2">
                        <h3 class="font-bold text-lg">Google Gemini</h3>
                        <label class="flex items-center cursor-pointer text-sm font-medium">
                            <input type="radio" name="default_provider" value="gemini" <?= ($config['default_provider'] ?? 'openai') === 'gemini' ? 'checked' : '' ?> class="mr-2">
                            Set as Default
                        </label>
                    </div>
                    <div class="mb-4">
                        <label class="block text-sm font-medium mb-1">API Key</label>
                        <input type="password" name="gemini_api_key" value="<?= htmlspecialchars($config['providers']['gemini']['api_key'] ?? '') ?>" class="w-full border rounded px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1">Model</label>
                        <div class="flex gap-2">
                            <select name="gemini_model" id="gemini_model_select" class="w-full border rounded px-3 py-2">
                                <option value="<?= htmlspecialchars($config['providers']['gemini']['model'] ?? 'gemini-2.5-flash') ?>" selected><?= htmlspecialchars($config['providers']['gemini']['model'] ?? 'gemini-2.5-flash') ?></option>
                            </select>
                            <button type="button" onclick="loadModels('gemini')" class="px-3 py-2 bg-gray-200 hover:bg-gray-300 rounded text-sm whitespace-nowrap" title="Refresh model list">↻</button>
                        </div>
                    </div>
                </div>

                <!-- Claude -->
                <div class="border p-4 rounded bg-gray-50">
                    <div class="flex justify-between items-center mb-4 border-b pb-2">
                        <h3 class="font-bold text-lg">Anthropic Claude</h3>
                        <label class="flex items-center cursor-pointer text-sm font-medium">
                            <input type="radio" name="default_provider" value="claude" <?= ($config['default_provider'] ?? 'openai') === 'claude' ? 'checked' : '' ?> class="mr-2">
                            Set as Default
                        </label>
                    </div>
                    <div class="mb-4">
                        <label class="block text-sm font-medium mb-1">API Key</label>
                        <input type="password" name="claude_api_key" value="<?= htmlspecialchars($config['providers']['claude']['api_key'] ?? '') ?>" class="w-full border rounded px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1">Model</label>
                        <div class="flex gap-2">
                            <select name="claude_model" id="claude_model_select" class="w-full border rounded px-3 py-2">
                                <option value="<?= htmlspecialchars($config['providers']['claude']['model'] ?? 'claude-sonnet-4-20250514') ?>" selected><?= htmlspecialchars($config['providers']['claude']['model'] ?? 'claude-sonnet-4-20250514') ?></option>
                            </select>
                            <button type="button" onclick="loadModels('claude')" class="px-3 py-2 bg-gray-200 hover:bg-gray-300 rounded text-sm whitespace-nowrap" title="Refresh model list">↻</button>
                        </div>
                    </div>
                </div>

                <!-- Qwen -->
                <div class="border p-4 rounded bg-gray-50">
                    <div class="flex justify-between items-center mb-4 border-b pb-2">
                        <h3 class="font-bold text-lg">Alibaba Qwen</h3>
                        <label class="flex items-center cursor-pointer text-sm font-medium">
                            <input type="radio" name="default_provider" value="qwen" <?= ($config['default_provider'] ?? 'openai') === 'qwen' ? 'checked' : '' ?> class="mr-2">
                            Set as Default
                        </label>
                    </div>
                    <div class="mb-4">
                        <label class="block text-sm font-medium mb-1">API Key</label>
                        <input type="password" name="qwen_api_key" value="<?= htmlspecialchars($config['providers']['qwen']['api_key'] ?? '') ?>" class="w-full border rounded px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1">Model</label>
                        <div class="flex gap-2">
                            <select name="qwen_model" id="qwen_model_select" class="w-full border rounded px-3 py-2">
                                <option value="<?= htmlspecialchars($config['providers']['qwen']['model'] ?? 'qwen-plus') ?>" selected><?= htmlspecialchars($config['providers']['qwen']['model'] ?? 'qwen-plus') ?></option>
                            </select>
                            <button type="button" onclick="loadModels('qwen')" class="px-3 py-2 bg-gray-200 hover:bg-gray-300 rounded text-sm whitespace-nowrap" title="Refresh model list">↻</button>
                        </div>
                    </div>
                </div>

                <!-- OpenRouter -->
                <div class="border p-4 rounded bg-gray-50">
                    <div class="flex justify-between items-center mb-4 border-b pb-2">
                        <h3 class="font-bold text-lg">OpenRouter</h3>
                        <label class="flex items-center cursor-pointer text-sm font-medium">
                            <input type="radio" name="default_provider" value="openrouter" <?= ($config['default_provider'] ?? 'openai') === 'openrouter' ? 'checked' : '' ?> class="mr-2">
                            Set as Default
                        </label>
                    </div>
                    <div class="mb-4">
                        <label class="block text-sm font-medium mb-1">API Key</label>
                        <input type="password" name="openrouter_api_key" value="<?= htmlspecialchars($config['providers']['openrouter']['api_key'] ?? '') ?>" class="w-full border rounded px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1">Model</label>
                        <div class="flex gap-2">
                            <select name="openrouter_model" id="openrouter_model_select" class="w-full border rounded px-3 py-2">
                                <option value="<?= htmlspecialchars($config['providers']['openrouter']['model'] ?? 'openrouter/auto') ?>" selected><?= htmlspecialchars($config['providers']['openrouter']['model'] ?? 'openrouter/auto') ?></option>
                            </select>
                            <button type="button" onclick="loadModels('openrouter')" class="px-3 py-2 bg-gray-200 hover:bg-gray-300 rounded text-sm whitespace-nowrap" title="Refresh model list">↻</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Predictive Completion Setting -->
            <div class="border p-4 rounded bg-gray-50 mt-6">
                <h3 class="font-bold text-lg mb-2">Predictive Text Completion</h3>
                <p class="text-sm text-gray-600 mb-3">When enabled, AI-powered text suggestions will appear as you type in the content editor. Press <kbd class="px-1.5 py-0.5 bg-gray-200 rounded text-xs font-mono">Tab</kbd> to accept a suggestion or keep typing to dismiss it.</p>
                <label class="flex items-center cursor-pointer">
                    <input type="checkbox" name="predictive_completion" value="1" <?= !empty($config['predictive_completion']) ? 'checked' : '' ?> class="mr-2 h-4 w-4">
                    <span class="font-medium">Enable predictive text completion in the editor</span>
                </label>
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
        async function loadModels(provider) {
            const select = document.getElementById(provider + '_model_select');
            const currentValue = select.value;

            select.disabled = true;
            const originalOption = select.options[select.selectedIndex]?.text;
            select.options[0].text = 'Loading models...';

            try {
                const response = await fetch('?action=ai_list_models&provider=' + encodeURIComponent(provider));
                const data = await response.json();

                if (data.success && data.models.length > 0) {
                    select.innerHTML = '';
                    data.models.forEach(function(model) {
                        const opt = document.createElement('option');
                        opt.value = model.id;
                        opt.textContent = model.name !== model.id ? model.name + ' (' + model.id + ')' : model.id;
                        if (model.id === currentValue) opt.selected = true;
                        select.appendChild(opt);
                    });
                    if (!select.querySelector('[selected]')) {
                        select.value = currentValue;
                    }
                } else {
                    select.innerHTML = '';
                    const opt = document.createElement('option');
                    opt.value = currentValue;
                    opt.textContent = currentValue;
                    opt.selected = true;
                    select.appendChild(opt);
                }
            } catch (e) {
                select.options[0].text = originalOption || currentValue;
                alert('Error loading models: ' + e.message);
            } finally {
                select.disabled = false;
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            ['openai', 'gemini', 'claude', 'qwen', 'openrouter'].forEach(function(provider) {
                loadModels(provider);
            });
        });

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
                const response = await fetch('?action=ai_generate', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: 'prompt=' + encodeURIComponent(prompt) + '&csrf_token=' + encodeURIComponent(document.querySelector('input[name="csrf_token"]')?.value || '')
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

// Register the initialization function to the 'init' hook
fcms_add_hook('init', 'ai_connector_init');
