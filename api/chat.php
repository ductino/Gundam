<?php
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

function ensureChatTables($conn) {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    $conn->query(
        "CREATE TABLE IF NOT EXISTS chat_sessions (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NOT NULL,
            title VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_chat_sessions_user_updated (user_id, updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS chat_messages (
            id INT PRIMARY KEY AUTO_INCREMENT,
            session_id INT NOT NULL,
            user_id INT NOT NULL,
            role ENUM('user', 'assistant') NOT NULL,
            message TEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (session_id) REFERENCES chat_sessions(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_chat_messages_session_created (session_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function getOrCreateChatSession($conn, $userId) {
    $stmt = $conn->prepare("SELECT id FROM chat_sessions WHERE user_id = ? ORDER BY updated_at DESC, id DESC LIMIT 1");
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $session = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($session) {
        return (int)$session['id'];
    }

    $title = 'Tu van Gundam';
    $stmt = $conn->prepare("INSERT INTO chat_sessions (user_id, title) VALUES (?, ?)");
    $stmt->bind_param('is', $userId, $title);
    $stmt->execute();
    $sessionId = (int)$stmt->insert_id;
    $stmt->close();
    return $sessionId;
}

function getChatHistory($conn, $sessionId, $limit = 12) {
    $stmt = $conn->prepare(
        "SELECT role, message
         FROM (
            SELECT id, role, message
            FROM chat_messages
            WHERE session_id = ?
            ORDER BY id DESC
            LIMIT ?
         ) recent
         ORDER BY id ASC"
    );
    $stmt->bind_param('ii', $sessionId, $limit);
    $stmt->execute();
    $result = $stmt->get_result();

    $messages = [];
    while ($row = $result->fetch_assoc()) {
        $messages[] = $row;
    }
    $stmt->close();
    return $messages;
}

function saveChatMessage($conn, $sessionId, $userId, $role, $message) {
    $stmt = $conn->prepare("INSERT INTO chat_messages (session_id, user_id, role, message) VALUES (?, ?, ?, ?)");
    $stmt->bind_param('iiss', $sessionId, $userId, $role, $message);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("UPDATE chat_sessions SET updated_at = NOW() WHERE id = ?");
    $stmt->bind_param('i', $sessionId);
    $stmt->execute();
    $stmt->close();
}

function localGundamReply($message) {
    $text = mb_strtolower($message, 'UTF-8');

    if (strpos($text, 'ship') !== false || strpos($text, 'giao') !== false) {
        return 'Shop ho tro giao hang toan quoc. Don tu 2.000.000d duoc mien phi ship, don thap hon phi ship 30.000d. Ban co the thanh toan COD hoac chuyen khoan.';
    }

    if (strpos($text, 'hg') !== false || strpos($text, 'rg') !== false || strpos($text, 'mg') !== false || strpos($text, 'pg') !== false) {
        return 'HG de lap va gia mem, hop nguoi moi. RG nho nhung chi tiet cao. MG ti le 1/100, dep de trung bay. PG lon nhat, nhieu chi tiet va hop nguoi da co kinh nghiem.';
    }

    if (strpos($text, 'moi') !== false || strpos($text, 'new') !== false || strpos($text, 'bat dau') !== false) {
        return 'Neu ban moi choi Gunpla, minh goi y bat dau voi HG hoac SD vi de lap, it ap luc va chi phi hop ly. Khi quen tay hon hay thu RG hoac MG.';
    }

    if (strpos($text, 'sale') !== false || strpos($text, 'giam') !== false || strpos($text, 'khuyen') !== false) {
        return 'Ban co the xem cac mau dang giam gia o muc San pham sale. Neu can chon nhanh, hay uu tien mau dung series ban thich va phu hop ngan sach.';
    }

    return 'Minh la tro ly tu van cua Gundam Store HUMG. Ban co the hoi minh ve cach chon HG/RG/MG/PG, san pham cho nguoi moi, giao hang, thanh toan hoac cac mau dang sale.';
}

const PRICE_PLAIN_RE = '/(\d{1,3}(?:[.,]\d{3})+|\d{4,})(?:\s*(?:đ|₫|vnd|vnđ|đồng))?(?!\p{L})/u';

/**
 * RAG - bước retrieval: rút bộ lọc từ câu hỏi (phân khúc, khoảng giá, sale, ý định, từ khoá).
 */
function extractProductFilters($message) {
    $upper = mb_strtoupper($message, 'UTF-8');
    $lower = mb_strtolower($message, 'UTF-8');
    $filters = ['grades' => [], 'min_price' => null, 'max_price' => null, 'sale' => false,
        'sort' => null, 'keywords' => []];

    if (preg_match_all('/\b(MGEX|HG|RG|MG|PG|SD|EG)\b/u', $upper, $m)) {
        $filters['grades'] = array_values(array_unique($m[1]));
    }

    // Ý định của khách: người mới → HG/SD; cao cấp → MG/PG (chỉ khi khách chưa nêu phân khúc)
    if (empty($filters['grades'])) {
        if (preg_match('/người mới|nguoi moi|mới chơi|moi choi|mới bắt đầu|moi bat dau|lần đầu|lan dau/u', $lower)) {
            $filters['grades'] = ['HG', 'SD'];
        } elseif (preg_match('/cao cấp|cao cap|chuyên sâu|chuyen sau|hàng xịn|hang xin/u', $lower)) {
            $filters['grades'] = ['MG', 'PG'];
        }
    }
    if (preg_match('/rẻ|tiết kiệm|tiet kiem|giá thấp|gia thap/u', $lower)) {
        $filters['sort'] = 'price_asc';
    }

    // Giá: đọc mọi số tiền trong câu (300000, 300.000, 2 triệu, 2tr, 500k)
    $normalized = preg_replace('/(\d)\.(\d{3})(?!\d)/', '$1$2', $lower);
    $amounts = [];
    preg_match_all('/(\d+(?:[.,]\d+)?)\s*(triệu|trieu|tr|k)?(?:\s*(?:đ|₫|vnđ|vnd|đồng))?(?!\p{L})/u',
        $normalized, $am, PREG_OFFSET_CAPTURE);
    foreach ($am[0] as $idx => $whole) {
        $num = (float)str_replace(',', '.', $am[1][$idx][0]);
        $unit = $am[2][$idx][0];
        if ($unit === 'triệu' || $unit === 'trieu' || $unit === 'tr') {
            $value = $num * 1000000;
        } elseif ($unit === 'k') {
            $value = $num * 1000;
        } else {
            $value = $num >= 1000 ? $num : null; // số nhỏ (1/144, 78) không phải giá
        }
        if ($value !== null) {
            $offset = $whole[1];
            $amounts[] = ['value' => $value, 'offset' => $offset, 'end' => $offset + strlen($whole[0])];
        }
    }

    if (count($amounts) >= 2
        && preg_match('/đến|den|tới|toi|–|-/u', substr($normalized, $amounts[0]['end'], $amounts[1]['offset'] - $amounts[0]['end']))) {
        // Khoảng giá: "từ 2 triệu đến 3 triệu"
        $filters['min_price'] = min($amounts[0]['value'], $amounts[1]['value']);
        $filters['max_price'] = max($amounts[0]['value'], $amounts[1]['value']);
    } elseif (!empty($amounts)) {
        $value = $amounts[0]['value'];
        if (preg_match('/dưới|duoi|không quá|khong qua|tối đa|toi da|nhỏ hơn|nho hon|trở xuống|tro xuong/u', $lower)) {
            $filters['max_price'] = $value;
        } elseif (preg_match('/trên|tren|từ|tu |lớn hơn|lon hon|trở lên|tro len/u', $lower)) {
            $filters['min_price'] = $value;
        } else {
            // Không nói rõ chiều: coi là khoảng quanh mức giá đó
            $filters['min_price'] = $value * 0.8;
            $filters['max_price'] = $value * 1.2;
        }
    }

    $filters['sale'] = (bool)preg_match('/sale|giảm giá|giam gia|khuyến mãi|khuyen mai|đang giảm/u', $lower);

    $stop = ['tôi','muốn','mua','tìm','có','không','nào','gì','cho','mình','bạn','mẫu','sản','phẩm','hàng',
        'là','và','của','một','những','các','giá','bao','nhiêu','hay','giúp','với','về','người','mới','chơi',
        'lắp','ráp','nên','chọn','loại','này','đó','thì','được','shop','triệu','dưới','trên','sale','giảm','khuyến','mãi',
        'toi','muon','tim','khong','nao','gi','minh','ban','mau','san','pham','hang','la','va','cua','mot',
        'nhung','cac','gia','bao','nhieu','hay','giup','voi','ve','nguoi','moi','choi','lap','rap','nen','chon','loai','shop',
        'khoảng','đang','xin','chào','chao','hello','hi','ơi','ạ','nhé','cần','tư','vấn','tu','van','được','duoc','ở','o',
        'gundam','mô','hình','tầm','mua','bán','giúp','đặt','đơn','hàng','sản','mẫu','loại','nào','có',
        'đến','den','tới','toi','từ','trở','xuống','lên','len','rẻ','re','tiết','kiệm','tiet','kiem','cao','cấp','cap',
        'xịn','xin','sâu','sau','sẵn','san','bắt','đầu','bat','dau','lần','lan','thấp','thap','giá'];
    // Bỏ phần giá đã đọc ở trên để không biến "500k", "3tr" thành từ khoá
    $withoutPrice = preg_replace('/\d+(?:[.,]\d+)?\s*(?:triệu|trieu|tr|k)(?!\p{L})|\d+\s*(?:đ|₫|vnđ|vnd|đồng)(?!\p{L})/u', ' ', $normalized);
    $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $withoutPrice);
    $keywords = [];
    foreach (preg_split('/\s+/u', trim($clean)) as $w) {
        // Bỏ từ quá ngắn, số 3 chữ số trở lên (144, 300000); giữ số 2 chữ số như "00"
        if ($w === '' || mb_strlen($w) < 2 || in_array($w, $stop, true) || preg_match('/^\d{3,}$/', $w)) continue;
        if (in_array(mb_strtoupper($w, 'UTF-8'), ['MGEX','HG','RG','MG','PG','SD','EG'], true)) continue;
        $keywords[] = $w;
    }
    $filters['keywords'] = array_slice(array_values(array_unique($keywords)), 0, 5);
    return $filters;
}

/**
 * RAG - truy vấn sản phẩm khớp với câu hỏi. Chỉ lấy sản phẩm đang bán (status = active).
 */
function searchProductsForChat($conn, $message, $limit = 10) {
    $f = extractProductFilters($message);
    $where = ["p.status = 'active'"];
    $types = '';
    $params = [];

    if (!empty($f['grades'])) {
        $where[] = 'p.grade IN (' . implode(',', array_fill(0, count($f['grades']), '?')) . ')';
        $types .= str_repeat('s', count($f['grades']));
        $params = array_merge($params, $f['grades']);
    }
    if ($f['min_price'] !== null) {
        $where[] = 'p.price >= ?';
        $types .= 'd';
        $params[] = $f['min_price'];
    }
    if ($f['max_price'] !== null) {
        $where[] = 'p.price <= ?';
        $types .= 'd';
        $params[] = $f['max_price'];
    }
    if ($f['sale']) {
        $where[] = 'p.is_sale = 1';
    }

    $hasStructural = !empty($f['grades']) || $f['min_price'] !== null || $f['max_price'] !== null
        || $f['sale'] || $f['sort'] !== null;
    $hasKeywords = !empty($f['keywords']);
    if (!$hasStructural && !$hasKeywords) {
        // Câu hỏi chung chung: lấy sản phẩm nổi bật làm gợi ý mẫu
        $where[] = 'p.is_featured = 1';
    }

    // Lọc cứng theo phân khúc/giá/sale trong SQL; từ khoá được chấm điểm trong PHP
    $order = $f['sort'] === 'price_asc' ? 'p.price ASC, p.id ASC' : 'p.is_featured DESC, p.id DESC';
    $sql = 'SELECT p.name, p.grade, p.series, p.scale, p.price, p.old_price, p.stock, p.is_featured
            FROM products p
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY ' . $order;
    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    if ($hasKeywords) {
        // Khớp tên được 2 điểm, khớp dòng phim được 1 điểm; chỉ giữ sản phẩm có điểm > 0
        $scored = [];
        foreach ($rows as $r) {
            $score = 0;
            foreach ($f['keywords'] as $kw) {
                if (mb_stripos((string)$r['name'], $kw, 0, 'UTF-8') !== false) {
                    $score += 2;
                } elseif (mb_stripos((string)$r['series'], $kw, 0, 'UTF-8') !== false) {
                    $score += 1;
                }
            }
            if ($score > 0) {
                $r['_score'] = $score;
                $scored[] = $r;
            }
        }
        if (!empty($scored)) {
            usort($scored, function ($a, $b) {
                return ($b['_score'] <=> $a['_score']) ?: ($b['is_featured'] <=> $a['is_featured']);
            });
            return array_slice($scored, 0, $limit);
        }
        // Từ khoá không khớp mẫu nào: nếu có bộ lọc cấu trúc thì bỏ từ khoá, còn không thì không có kết quả
        if (!$hasStructural) {
            return [];
        }
    }
    return array_slice($rows, 0, $limit);
}

/**
 * Tóm tắt cửa hàng (số mẫu theo phân khúc, khoảng giá, số mẫu sale) để bot hiểu phạm vi dữ liệu.
 */
function buildStoreSummary($conn) {
    $r = $conn->query("SELECT COUNT(*) AS total, SUM(is_sale = 1) AS sale, MIN(price) AS pmin, MAX(price) AS pmax
        FROM products WHERE status = 'active'")->fetch_assoc();
    $grades = [];
    $res = $conn->query("SELECT grade, COUNT(*) AS c FROM products WHERE status = 'active' GROUP BY grade ORDER BY grade");
    while ($row = $res->fetch_assoc()) {
        $grades[] = $row['grade'] . ': ' . $row['c'] . ' mẫu';
    }
    return 'Tổng quan cửa hàng: đang bán ' . (int)$r['total'] . ' mẫu (' . implode(', ', $grades) . '). '
        . 'Giá từ ' . formatPrice($r['pmin']) . ' đến ' . formatPrice($r['pmax']) . '. '
        . 'Đang sale: ' . (int)$r['sale'] . ' mẫu.';
}

/**
 * Toàn bộ danh mục đang bán, đưa vào system prompt để bot thấy cả cửa hàng (giống phạm vi dữ liệu của admin AI).
 */
function buildCatalogContext($conn) {
    $res = $conn->query("SELECT name, grade, series, scale, price, old_price, stock, is_sale
        FROM products WHERE status = 'active' ORDER BY grade, price");
    $lines = [];
    while ($p = $res->fetch_assoc()) {
        $price = formatPrice($p['price']);
        if (!empty($p['old_price']) && (float)$p['old_price'] > (float)$p['price']) {
            $price .= ' (giá gốc ' . formatPrice($p['old_price']) . ')';
        }
        $lines[] = sprintf('- %s | %s | %s | %s | %s | %s%s',
            $p['name'], $p['grade'], $p['series'] ?: '-', $p['scale'] ?: '-', $price,
            (int)$p['stock'] > 0 ? 'còn hàng' : 'hết hàng', $p['is_sale'] ? ' | sale' : '');
    }
    return implode("\n", $lines);
}

function buildProductContext($products) {
    if (empty($products)) {
        return 'Không tìm thấy sản phẩm nào khớp yêu cầu trong cơ sở dữ liệu của cửa hàng.';
    }
    $lines = [];
    foreach ($products as $p) {
        $price = formatPrice($p['price']);
        if (!empty($p['old_price']) && (float)$p['old_price'] > (float)$p['price']) {
            $price .= ' (giá gốc ' . formatPrice($p['old_price']) . ')';
        }
        $stock = (int)$p['stock'] > 0 ? 'còn hàng' : 'hết hàng';
        $lines[] = sprintf('- %s | %s | %s | %s | %s | %s',
            $p['name'], $p['grade'], $p['series'] ?: '-', $p['scale'] ?: '-', $price, $stock);
    }
    return implode("\n", $lines);
}

ensureChatTables($conn);
$userId = isLoggedIn() ? (int)getUserId() : null;
$sessionId = $userId ? getOrCreateChatSession($conn, $userId) : null;

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!$sessionId) {
        jsonResponse(['success' => true, 'messages' => []]);
    }

    jsonResponse(['success' => true, 'messages' => getChatHistory($conn, $sessionId, 20)]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);
$message = trim($input['message'] ?? '');

if ($message === '') {
    jsonResponse(['success' => false, 'message' => 'Vui long nhap cau hoi.'], 400);
}

if (mb_strlen($message) > 500) {
    jsonResponse(['success' => false, 'message' => 'Tin nhan qua dai (toi da 500 ky tu).'], 400);
}

$history = $sessionId ? getChatHistory($conn, $sessionId, 12) : [];
if ($sessionId) {
    saveChatMessage($conn, $sessionId, $userId, 'user', $message);
}

$config = require __DIR__ . '/../config/gemini.php';
$apiKey = $config['api_key'];
$model = $config['model'];

function respondWithReply($conn, $sessionId, $userId, $message, $reply) {
    if ($sessionId) {
        saveChatMessage($conn, $sessionId, $userId, 'assistant', $reply);
    }
    jsonResponse(['success' => true, 'reply' => $reply]);
}

if (!function_exists('curl_init')) {
    respondWithReply($conn, $sessionId, $userId, $message, localGundamReply($message));
}

$contents = [];
foreach ($history as $item) {
    $contents[] = [
        'role' => $item['role'] === 'assistant' ? 'model' : 'user',
        'parts' => [['text' => $item['message']]]
    ];
}
// RAG: đưa dữ liệu sản phẩm thật vào lượt hỏi hiện tại (không lưu vào lịch sử chat)
$productContext = buildProductContext(searchProductsForChat($conn, $message));
$contents[] = [
    'role' => 'user',
    'parts' => [['text' => "Dữ liệu sản phẩm từ cơ sở dữ liệu cửa hàng (nguồn duy nhất để nêu tên, giá, tồn kho):\n"
        . $productContext . "\n\nCâu hỏi của khách: " . $message]]
];

$payload = [
    'system_instruction' => [
        'parts' => [[
            'text' => $config['system_prompt']
                . ' Neu lich su chat cho thay so thich, ngan sach, cap do lap rap cua khach, hay dua tren do de tu van lan tiep theo.'
                . ' Chi neu ten san pham, gia va tinh trang ton kho co trong phan "Dữ liệu sản phẩm" cua tin nhan hien tai. '
                . 'Neu phan do ghi la khong tim thay, noi ro la chua tim thay va goi y khach xem trang San pham hoac lien he shop. Tuyet doi khong bia san pham hay gia. '
                . 'Khi phan "Dữ liệu sản phẩm" co nhieu mau phu hop cau hoi, hay liet ke DAY DU tung mau trong do (ten, gia, tinh trang), khong duoc chon loc hay bo sot mau nao. '
                . 'Danh sach do chi la ket qua loc, khong phai toan bo san pham cua shop: khong dung cac cum "tat ca", "deu", "chi co", "duy nhat", "rat nhieu" de noi ve pham vi; chi noi "trong cac mau duoc tim thay". '
                . 'Xung ho la "shop" hoac "minh", tuyet doi khong noi "chung ta". '
                . 'Neu khach hoi loi khuyen chung (nguoi moi, ngan sach, dang cap, cach chon), hay tu van dua tren phan khuc va cac mau trong du lieu, giai thich ly do. '
                . 'Chi noi "chua tim thay" khi khach hoi mot san pham cu the khong co trong du lieu. '
                . 'Khi liet ke nhieu mau, dung danh sach danh so, moi mau mot dong. '
                . 'Tong quan cua hang: ' . buildStoreSummary($conn)
                . "\n\nDANH MUC DANG BAN (toan bo, dung de tra loi cau hoi tong quat, so sanh va goi y):\n" . buildCatalogContext($conn)
        ]]
    ],
    'contents' => $contents,
    'generationConfig' => [
        'temperature' => 0.8,
        'maxOutputTokens' => 2048,
    ]
];

$result = geminiGenerate($apiKey, array_merge([$model], $config['fallback_models'] ?? []), $payload, 30);

if (!$result['ok']) {
    error_log('Gemini chat error: ' . $result['error']);
    respondWithReply($conn, $sessionId, $userId, $message, localGundamReply($message));
}

respondWithReply($conn, $sessionId, $userId, $message, $result['text']);
