<?php
/**
 * API: Admin AI Chat (Gemini)
 * Prompt khác hoàn toàn với chatbot khách hàng — dành cho admin phân tích kinh doanh
 */
require_once '../includes/auth.php';
requireAdmin();

header('Content-Type: application/json; charset=utf-8');

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    echo json_encode(['success' => false, 'error' => 'Dữ liệu không hợp lệ']);
    exit;
}

$history     = $input['history']     ?? [];
$contextData = $input['context']     ?? '';

$config  = require __DIR__ . '/../config/gemini.php';
$apiKey  = $config['api_key'] ?? '';
$model   = $config['model'] ?? 'gemini-3.5-flash-lite';

if (empty($apiKey)) {
    echo json_encode(['success' => false, 'error' => 'Chưa cấu hình API key Gemini'], JSON_UNESCAPED_UNICODE);
    exit;
}

// ======================================================
// SYSTEM PROMPT dành riêng cho ADMIN - khác chatbot khách hàng
// ======================================================
$adminSystemPrompt = 
    "Bạn là Chuyên gia Chiến lược Kinh doanh AI của Gundam Store HUMG — cửa hàng mô hình Gunpla chính hãng Bandai tại Việt Nam.\n\n" .
    "NHIỆM VỤ CỦA BẠN:\n" .
    "1. Phân tích dữ liệu kinh doanh thực tế được cung cấp\n" .
    "2. Đề xuất chiến lược tăng trưởng doanh thu cụ thể và khả thi\n" .
    "3. Tư vấn quản lý tồn kho và nhập hàng thông minh\n" .
    "4. Phân tích hành vi mua sắm và phân khúc khách hàng\n" .
    "5. Gợi ý chiến lược marketing, khuyến mãi, pricing phù hợp thị trường Gunpla Việt Nam\n" .
    "6. Dự báo xu hướng và rủi ro kinh doanh\n\n" .
    "NGUYÊN TẮC:\n" .
    "- Luôn trả lời bằng tiếng Việt\n" .
    "- Phân tích SÂU, cụ thể, có số liệu dựa trên dữ liệu được cung cấp\n" .
    "- Đề xuất HÀNH ĐỘNG CỤ THỂ, không chung chung\n" .
    "- Tham chiếu dữ liệu thực tế khi phân tích\n" .
    "- Sử dụng kiến thức về thị trường Gunpla Việt Nam, fanbase Gundam, xu hướng anime\n" .
    "- Format câu trả lời rõ ràng với tiêu đề, bullet points khi cần\n" .
    "- Đây là môi trường ADMIN — có thể thảo luận về giá cost, margin, chiến lược cạnh tranh\n\n" .
    "KIẾN THỨC NỀN:\n" .
    "- Gunpla (Gundam Plastic Models) là dòng sản phẩm của Bandai Spirits Nhật Bản\n" .
    "- Phân khúc: SD (đơn giản, rẻ) → HG (cơ bản, phổ biến nhất) → RG (chi tiết cao) → MG (master) → PG/MGEX (cao cấp, đắt)\n" .
    "- Khách hàng Việt Nam chủ yếu yêu thích HG và MG; SD cho người mới/trẻ em\n" .
    "- Mùa cao điểm: Tết, khai giảng, sinh nhật, dịp anime mới ra mắt\n" .
    "- Cạnh tranh: shop online, Shopee, Lazada, các cửa hàng mô hình khác\n\n";

// Inject context data vào system prompt
if (!empty($contextData)) {
    $adminSystemPrompt .= $contextData;
}

// Build request body cho Gemini (role phải là user/model, xen kẽ)
$contents = [];
foreach ($history as $msg) {
    if (!isset($msg['parts'][0]['text'])) continue;
    $role = ($msg['role'] ?? '') === 'model' ? 'model' : 'user';
    $contents[] = [
        'role'  => $role,
        'parts' => [['text' => trim($msg['parts'][0]['text'])]]
    ];
}

if (empty($contents)) {
    echo json_encode(['success' => false, 'error' => 'Tin nhắn trống'], JSON_UNESCAPED_UNICODE);
    exit;
}

$body = [
    'system_instruction' => [
        'parts' => [['text' => $adminSystemPrompt]]
    ],
    'contents'           => $contents,
    'generationConfig'   => [
        'temperature'     => 0.8,
        'maxOutputTokens' => 2048,
        'topP'            => 0.95,
    ]
];

if (!function_exists('curl_init')) {
    echo json_encode(['success' => false, 'error' => 'Máy chủ chưa bật cURL'], JSON_UNESCAPED_UNICODE);
    exit;
}

$result = geminiGenerate($apiKey, array_merge([$model], $config['fallback_models'] ?? []), $body, 60);

if ($result['ok']) {
    $reply = $result['text'];
    $reply = preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $reply);
    $reply = preg_replace('/<img[^>]*>/i', '', $reply);
    echo json_encode([
        'success' => true,
        'reply'   => $reply
    ], JSON_UNESCAPED_UNICODE);
} else {
    error_log('Gemini admin AI error: ' . $result['error']);
    echo json_encode([
        'success' => false,
        'error'   => 'Không nhận được phản hồi từ AI, vui lòng thử lại sau. (' . $result['error'] . ')'
    ], JSON_UNESCAPED_UNICODE);
}
