<?php
/**
 * Cấu hình AI.
 * Mode chat: 'local' = tự trả lời bằng logic PHP (không cần API key)
 *            'gemini' = dùng Google Gemini API
 *            'openai' = dùng OpenAI API
 *
 * KHÓA API đặt trong  backend/config/ai.local.php  (file riêng, nằm trong .gitignore, KHÔNG lên GitHub).
 * Mẫu: ai.local.example.php. Dòng nào không khai báo ở file local thì dùng mặc định bên dưới.
 *
 * ĐỌC CÔNG TƠ ĐIỆN/NƯỚC bằng ảnh: cần GEMINI_API_KEY (miễn phí tại https://aistudio.google.com/apikey).
 * Không có khóa thì hệ thống KHÔNG tự đoán số: chủ trọ nhìn ảnh và nhập số tay.
 */
if (is_file(__DIR__ . '/ai.local.php')) {
    require_once __DIR__ . '/ai.local.php';
}

$__aiMacDinh = [
    'AI_PROVIDER'    => 'local',   // chat: 'local' = không cần API, tự xử lý
    'CLAUDE_API_KEY' => '',
    'CLAUDE_MODEL'   => 'claude-haiku-4-5-20251001',
    'GEMINI_API_KEY' => '',
    // Google ngừng cấp gemini-2.5-flash cho khóa mới. Model chính là bản Google khuyên dùng; model này đôi lúc quá tải
    // hoặc phản hồi chậm nên có chuỗi dự phòng (ngăn cách bằng dấu phẩy, thử lần lượt). Đổi tên ở ai.local.php nếu Google đổi tiếp.
    'GEMINI_MODEL'   => 'gemini-3.8-flash',
    // Tên lấy từ danh sách model thật của khóa (ListModels). Hạn mức tính riêng từng model nên càng nhiều model càng quét được nhiều.
    'GEMINI_MODEL_DU_PHONG' => 'gemini-3-flash-preview,gemini-3.7-flash,gemini-3.6-flash,gemini-3.5-flash,gemini-3.1-flash-lite,gemini-3.5-flash-lite,gemini-flash-latest,gemini-4-hydrogen',
    // true = chatbot dùng Gemini + dữ liệu thật (cần GEMINI_API_KEY); lỗi hoặc hết hạn mức thì tự quay về chatbot theo luật. false = chỉ dùng luật.
    'CHAT_DUNG_GEMINI' => true,
    'GEMINI_ENDPOINT' => 'https://generativelanguage.googleapis.com/v1beta/models',   // chỉ đổi khi cần thử qua máy chủ giả
    'OPENAI_API_KEY' => '',
    'OPENAI_MODEL'   => 'gpt-3.5-turbo',
    'AI_SYSTEM_PROMPT' => 'Bạn là trợ lý AI của hệ thống quản lý phòng trọ RoomManager.',
];
foreach ($__aiMacDinh as $__k => $__v) {
    if (!defined($__k)) {
        define($__k, $__v);
    }
}
unset($__aiMacDinh, $__k, $__v);
