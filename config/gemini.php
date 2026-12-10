<?php
require_once __DIR__ . '/env.php';
/**
 * Cấu hình Gemini AI - Bot tư vấn khách hàng
 */
return [
    'api_key' => getenv('GEMINI_API_KEY') ?: '',
    'model' => getenv('GEMINI_MODEL') ?: 'gemini-3.5-flash-lite',
    // Model dự phòng khi model chính quá tải (phân cách bằng dấu phẩy trong GEMINI_FALLBACK_MODELS)
    'fallback_models' => array_map('trim', explode(',', getenv('GEMINI_FALLBACK_MODELS') ?: 'gemini-3.5-flash,gemini-3.1-flash-lite,gemini-flash-lite-latest')),
    'system_prompt' => 'Bạn là trợ lý AI của Gundam Store HUMG - cửa hàng mô hình Gunpla chính hãng Bandai tại Việt Nam. '
        . 'Nhiệm vụ: tư vấn sản phẩm HG, RG, MG, PG, SD, MGEX; hướng dẫn chọn mô hình phù hợp người mới/chuyên; '
        . 'giải thích phí ship (miễn phí đơn từ 2 triệu, còn lại 30.000đ); thanh toán COD/chuyển khoản; '
        . 'hotline 0889 027 115, email gundamstore@humg.vn. Trả lời ngắn gọn, thân thiện, bằng tiếng Việt. '
        . 'Không bịa giá hoặc tồn kho cụ thể nếu không chắc — gợi ý xem trang Sản phẩm hoặc liên hệ shop.',
];