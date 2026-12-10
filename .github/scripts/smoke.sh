#!/usr/bin/env bash
# Smoke test: gọi các trang/API chính trên một server đang chạy và kiểm tra
# mã HTTP + không có lỗi PHP lọt ra HTML.
#
# Usage: .github/scripts/smoke.sh [base_url]
#   base_url mặc định: http://127.0.0.1:8000  (php -S 127.0.0.1:8000 -t .)
set -uo pipefail

BASE="${1:-http://127.0.0.1:8000}"
BASE="${BASE%/}"
FAILED=0
BODY="$(mktemp)"
trap 'rm -f "$BODY"' EXIT

# check <đường dẫn> <mã HTTP mong đợi> [chuỗi phải có trong nội dung]
check() {
    local path="$1" expect="$2" must="${3:-}"
    local code
    code=$(curl -s -o "$BODY" -w '%{http_code}' --max-time 20 "$BASE/$path")
    local problem=""

    if [ "$code" != "$expect" ]; then
        problem="HTTP $code (mong đợi $expect)"
    elif grep -qE '(Fatal error|Parse error|Warning|Notice|Deprecated)</b>:|Uncaught (Error|Exception)|Kết nối thất bại' "$BODY"; then
        problem="có lỗi PHP trong nội dung: $(grep -oE '(Fatal error|Parse error|Warning|Notice|Deprecated)</b>:[^<]*<b>[^<]*' "$BODY" | head -1)"
    elif [ -n "$must" ] && ! grep -qF -- "$must" "$BODY"; then
        problem="thiếu nội dung \"$must\""
    fi

    if [ -n "$problem" ]; then
        echo "FAIL  $path -> $problem"
        FAILED=$((FAILED + 1))
    else
        echo "ok    $path ($code)"
    fi
}

echo "Smoke test: $BASE"

# Trang công khai
check "public/index.php"                    200 "hero-banner"
check "public/product/list.php"             200 "product-card"
check "public/product/list.php?type=SALE"   200
check "public/product/list.php?search=gundam&sort=price_asc" 200
check "public/product/detail.php?id=7"      200 "detail-title"
check "public/login.php"                    200 'name="password"'
check "public/register.php"                 200

# Trang cần đăng nhập: khách phải bị chuyển hướng
check "public/cart.php"                     302
check "public/checkout.php"                 302
check "public/profile.php"                  302
check "public/order/history.php"            302

# Trang quản trị: khách phải bị chuyển hướng
check "admin/index.php"                     302
check "admin/models.php"                    302
check "admin/orders.php"                    302

# API JSON
check "api/search_products.php?q=gundam"    200 '"success"'
check "api/get_cart_count.php"              200

# File nhạy cảm không được lộ nội dung khi gọi trực tiếp
check "config/db.php"                       200
if grep -q "getenv" "$BODY"; then
    echo "FAIL  config/db.php -> lộ mã nguồn PHP"
    FAILED=$((FAILED + 1))
fi

echo
if [ "$FAILED" -gt 0 ]; then
    echo "$FAILED kiểm tra thất bại."
    exit 1
fi
echo "Tất cả kiểm tra đều qua."
