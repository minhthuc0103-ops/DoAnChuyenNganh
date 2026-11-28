<?php
/**
 * Sao chép file này thành  ai.local.php  và điền API key thật của bạn.
 * ai.local.php KHÔNG được commit lên Git (đã nằm trong .gitignore).
 */
return [
    // Chế độ: 'hybrid' (khuyên dùng): rule-based trước, câu chưa hiểu tự đẩy sang LLM
    'provider'       => 'hybrid',

    // Google Gemini (Miễn phí, khuyến nghị): lấy key tại https://aistudio.google.com
    'gemini_api_key' => 'AIzaSy...',
    'gemini_model'   => 'gemini-2.0-flash',

    // Claude (Anthropic): lấy key tại https://console.anthropic.com
    'claude_api_key' => '',
    'claude_model'   => 'claude-3-5-haiku-20241022',

    // OpenAI: lấy key tại https://platform.openai.com
    'openai_api_key' => '',
    'openai_model'   => 'gpt-4o-mini',
];
