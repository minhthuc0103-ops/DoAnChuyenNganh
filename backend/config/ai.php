<?php
/**
 * Cấu hình AI Chat RoomManager
 * Provider:
 *   'hybrid' : (Khuyên dùng) Tự xử lý nhanh các câu có dữ liệu chính xác (SQL/Nội quy/Đơn giá),
 *              nếu không hiểu thì tự động chuyển sang LLM (Gemini/Claude/OpenAI) làm lớp dự phòng.
 *   'local'  : Chỉ dùng logic nội bộ PHP và kho kiến thức, không gọi API ngoài.
 *   'gemini' : Dùng Google Gemini API.
 *   'claude' : Dùng Anthropic Claude API.
 *   'openai' : Dùng OpenAI API.
 */

// Nạp cấu hình riêng từ ai.local.php (nếu có, file này nằm trong .gitignore)
$aiLocalFile = __DIR__ . '/ai.local.php';
$aiLocal = is_file($aiLocalFile) ? (include $aiLocalFile) : [];
if (!is_array($aiLocal)) $aiLocal = [];

if (!defined('AI_PROVIDER')) {
    define('AI_PROVIDER', $aiLocal['provider'] ?? 'hybrid');
}

// Google Gemini (Khuyên dùng, miễn phí & tốc độ cao)
// Lấy API key tại: https://aistudio.google.com
if (!defined('GEMINI_API_KEY')) {
    define('GEMINI_API_KEY', $aiLocal['gemini_api_key'] ?? '');
}
if (!defined('GEMINI_MODEL')) {
    define('GEMINI_MODEL', $aiLocal['gemini_model'] ?? 'gemini-2.0-flash');
}

// Claude / Anthropic
// Lấy API key tại: https://console.anthropic.com
if (!defined('CLAUDE_API_KEY')) {
    define('CLAUDE_API_KEY', $aiLocal['claude_api_key'] ?? '');
}
if (!defined('CLAUDE_MODEL')) {
    define('CLAUDE_MODEL', $aiLocal['claude_model'] ?? 'claude-3-5-haiku-20241022');
}

// OpenAI
// Lấy API key tại: https://platform.openai.com
if (!defined('OPENAI_API_KEY')) {
    define('OPENAI_API_KEY', $aiLocal['openai_api_key'] ?? '');
}
if (!defined('OPENAI_MODEL')) {
    define('OPENAI_MODEL', $aiLocal['openai_model'] ?? 'gpt-4o-mini');
}

// System prompt cơ bản
if (!defined('AI_SYSTEM_PROMPT')) {
    define('AI_SYSTEM_PROMPT', 'Bạn là trợ lý AI thông minh của hệ thống quản lý phòng trọ RoomManager. Bạn trả lời ngắn gọn, lịch sự, chính xác và thân thiện.');
}
