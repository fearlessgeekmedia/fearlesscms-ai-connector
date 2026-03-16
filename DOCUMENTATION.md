# AI Connector Plugin Technical Documentation

The AI Connector plugin is built on a provider-based architecture, allowing it to easily support multiple AI models through a unified interface.

## Provider Architecture

The plugin uses an `AIProviderInterface` to define a standard way to interact with AI models.

### `AIProviderInterface.php`

```php
interface AIProviderInterface {
    public function generate($prompt, $options = []);
    public function getName();
    public function isConfigured();
}
```

### `AIConnector.php`

The `AIConnector` class is the main manager that handles:
1. **Provider Registration**: Add new AI providers.
2. **Provider Selection**: Determine which provider to use for each request.
3. **Configuration Management**: Manage API keys and default models.
4. **Routing Requests**: Send prompts to the appropriate provider.

### Supported Providers

- **ChatGPT (OpenAI)**: Uses OpenAI's chat completions API.
- **Google Gemini**: Uses Google's Gemini Pro API.
- **Anthropic Claude**: Uses Anthropic's Messages API.
- **Alibaba Qwen**: Uses Alibaba's DashScope API (OpenAI-compatible).

## Admin Interface

The plugin's admin interface is located in the **Plugins > AI Connector** section. It allows users to:
1. **Set API Keys**: Enter keys for each AI provider.
2. **Select Models**: Customize which model each provider uses.
3. **Set Default Provider**: Choose the default AI for generation requests.
4. **Test Connection**: Use the built-in test interface to verify connectivity.

## Predictive Text Completion

When enabled in the admin settings, the plugin provides inline text predictions as the user types in the Quill content editor.

### How it works
1. The user types in the rich text editor and pauses for 1.5 seconds.
2. The plugin sends the recent text context to the configured AI provider via the `ai_complete` AJAX endpoint.
3. The AI returns a short predicted continuation (up to ~60 tokens).
4. The suggestion appears as grey italic ghost text at the cursor position.
5. Press **Tab** to accept the suggestion and insert it into the editor.
6. Press **Escape** or continue typing to dismiss the suggestion.

### Requirements
- Predictive completion must be enabled in the AI Connector admin settings.
- A default AI provider must be configured with a valid API key.
- The editor must be in rich text mode (not code view).
- At least 20 characters of text must be present before predictions trigger.

## Integration Hooks

The plugin integrates with Fearless CMS via the standard plugin system.

### `init` Hook
Initializes the `AIConnector` class and registers all providers based on the stored configuration.

### Global Functions
The following functions are available throughout the CMS after the `init` hook:
- `fcms_ai_generate_content($prompt, $options)` — Full content generation.
- `fcms_ai_complete($text, $options)` — Predictive text completion (returns a short continuation).

## Data Storage

Settings are stored in:
`/content/ai-connector-data/config.json`

Format:
```json
{
    "default_provider": "openai",
    "predictive_completion": true,
    "providers": {
        "openai": { "api_key": "sk-...", "model": "gpt-4o" },
        "gemini": { "api_key": "...", "model": "gemini-1.5-pro" },
        "claude": { "api_key": "...", "model": "claude-3-5-sonnet-20240620" },
        "qwen": { "api_key": "...", "model": "qwen-plus" }
    }
}
```

## Error Handling

All AI provider requests are wrapped in `try-catch` blocks. In case of an error, an `Exception` is thrown with a descriptive message including the HTTP status code and API error response.

### Common Errors:
1. **Empty API Key**: Provider not configured.
2. **HTTP 401/403**: Invalid API key.
3. **HTTP 429**: Rate limit exceeded.
4. **HTTP 500/503**: Provider service unavailable.

## Security Considerations

1. **API Keys**: Stored in the `content/` directory, which should be protected from direct web access.
2. **Input Sanitization**: All prompt inputs and configuration values are sanitized before use.
3. **Authentication**: Admin interface and AJAX handlers require a valid user session.
