# AI Connector Plugin for Fearless CMS

A powerful plugin that connects Fearless CMS to leading AI providers, including OpenAI (ChatGPT), Google Gemini, Anthropic Claude, and Alibaba Qwen.

## Features

- **Multiple AI Providers**: Support for ChatGPT, Gemini, Claude, and Qwen.
- **Content Generation**: Generate high-quality content directly within Fearless CMS.
- **Predicted Completion**: Naturally complete text based on previous context.
- **Developer API**: Easy-to-use global functions for other plugins to leverage AI capabilities.
- **Admin Settings**: Centralized management for API keys and default model selection.

## Installation

1. Copy the `ai-connector` folder to your `plugins/` directory.
2. Enable the plugin in the Fearless CMS Admin Panel under **Plugins**.
3. Go to **Plugins > AI Connector** to configure your API keys.

## Configuration

You can configure the following providers:
- **OpenAI**: Requires an API key. Recommended model: `gpt-4o`.
- **Google Gemini**: Requires an API key. Recommended model: `gemini-1.5-pro`.
- **Anthropic Claude**: Requires an API key. Recommended model: `claude-3-5-sonnet-20240620`.
- **Alibaba Qwen**: Requires an API key. Recommended model: `qwen-plus`.

## For Developers

Other plugins can interact with the AI Connector using the following global functions:

### `fcms_ai_generate_content($prompt, $options = [])`
Generates content based on a prompt.

**Parameters:**
- `$prompt` (string): The prompt for the AI.
- `$options` (array, optional):
    - `provider` (string): 'openai', 'gemini', 'claude', or 'qwen'.
    - `model` (string): Override the default model.
    - `temperature` (float): Randomness (0.0 to 1.0).
    - `max_tokens` (int): Maximum length of response.

**Example:**
```php
$content = fcms_ai_generate_content("Write a short blog post about SEO.");
```

### `fcms_ai_complete($text, $options = [])`
Completes the given text naturally.

**Example:**
```php
$completion = fcms_ai_complete("The best way to learn PHP is to");
```

## License

MIT
