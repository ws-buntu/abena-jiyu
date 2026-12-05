<?php
session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/db.php';

if (!($_SESSION['admin_logged_in'] ?? false)) {
    http_response_code(403);
    echo json_encode(["status" => "error", "message" => "Unauthorized. Admin session required."]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Method not allowed."]);
    exit;
}

$rawInput = trim($_POST['aliexpress_product_id'] ?? '');
if (preg_match('/(\d{10,20})/', $rawInput, $matches)) {
    $productId = $matches[1];
} else {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Provide a valid AliExpress Product ID or URL."]);
    exit;
}

$appKey     = $_ENV['ALIEXPRESS_APP_KEY'] ?? '';
$appSecret  = $_ENV['ALIEXPRESS_APP_SECRET'] ?? '';
$trackingId = $_ENV['ALIEXPRESS_TRACKING_ID'] ?? '';
$gateway    = $_ENV['ALIEXPRESS_GATEWAY'] ?? 'https://api-sg.aliexpress.com/sync';

if (empty($appKey) || empty($appSecret) || empty($trackingId)) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Missing ALIEXPRESS_APP_KEY, ALIEXPRESS_APP_SECRET, or ALIEXPRESS_TRACKING_ID in .env."]);
    exit;
}

function callAliExpressAffiliateApi(string $gateway, string $method, array $bizParams, string $appKey, string $appSecret): array {
    $params = array_merge([
        'app_key'     => $appKey,
        'method'      => $method,
        'sign_method' => 'sha256',
        'timestamp'   => (string) round(microtime(true) * 1000),
        'format'      => 'json',
        'v'           => '2.0',
    ], $bizParams);

    ksort($params);
    $stringToSign = '';
    foreach ($params as $k => $v) {
        if ($v !== '' && $v !== null && !is_array($v)) {
            $stringToSign .= $k . $v;
        }
    }
    $params['sign'] = strtoupper(hash_hmac('sha256', $stringToSign, $appSecret));

    $ch = curl_init($gateway);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($params),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 25,
    ]);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        throw new Exception("cURL Error: " . $err);
    }

    $decoded = json_decode($raw, true);
    if (isset($decoded['error_response'])) {
        $code = $decoded['error_response']['code'] ?? 'API_ERROR';
        $msg  = $decoded['error_response']['msg'] ?? 'Unknown AliExpress error';
        throw new Exception("AliExpress Affiliate API [{$code}]: {$msg}");
    }

    return $decoded ?? [];
}

try {
    // 1. Fetch product details + tracked promotion link
    $detailResp = callAliExpressAffiliateApi($gateway, 'aliexpress.affiliate.productdetail.get', [
        'product_ids'     => $productId,
        'tracking_id'     => $trackingId,
        'target_currency' => 'USD',
        'target_language' => 'EN',
        'country'         => 'GH',
        'fields'          => 'product_id,product_title,product_main_image_url,target_sale_price,promotion_link,commission_rate',
    ], $appKey, $appSecret);

    $productsList = $detailResp['aliexpress_affiliate_productdetail_get_response']['resp_result']['result']['products']['product'] ?? [];
    $item = $productsList[0] ?? null;

    if (!$item) {
        throw new Exception("Product ID {$productId} was not found in the AliExpress Affiliate catalog (non-affiliate item or invalid ID).");
    }

    $title          = trim($item['product_title'] ?? "AliExpress Product #{$productId}");
    $imageUrl       = $item['product_main_image_url'] ?? '';
    $salePrice      = floatval($item['target_sale_price'] ?? 0);
    $commissionRate = $item['commission_rate'] ?? 'N/A';
    $promotionLink  = $item['promotion_link'] ?? '';

    // 2. Fallback to link.generate if promotion_link was omitted
    if (empty($promotionLink)) {
        $linkResp = callAliExpressAffiliateApi($gateway, 'aliexpress.affiliate.link.generate', [
            'promotion_link_type' => '0',
            'source_values'       => "https://www.aliexpress.com/item/{$productId}.html",
            'tracking_id'         => $trackingId,
        ], $appKey, $appSecret);

        $links = $linkResp['aliexpress_affiliate_link_generate_response']['resp_result']['result']['promotion_links']['promotion_link'] ?? [];
        $promotionLink = $links[0]['promotion_link'] ?? '';
    }

    if (empty($promotionLink)) {
        throw new Exception("Could not generate an affiliate tracking link for Product ID {$productId}.");
    }

    $slug = 'aff-' . $productId . '-' . substr(preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), 0, 40);
    $slug = rtrim($slug, '-');
    $description = "Verified AliExpress partner item • Est. Commission: {$commissionRate}";

    // 3. Upsert into MySQL products table
    $stmt = $pdo->prepare("
        INSERT INTO products (title, slug, product_type, description, price, stock, aliexpress_product_id, affiliate_url, commission_rate, image_url, is_active)
        VALUES (?, ?, 'AFFILIATE', ?, ?, 999, ?, ?, ?, ?, 1)
        ON DUPLICATE KEY UPDATE
            title           = VALUES(title),
            product_type    = 'AFFILIATE',
            description     = VALUES(description),
            price           = VALUES(price),
            affiliate_url   = VALUES(affiliate_url),
            commission_rate = VALUES(commission_rate),
            image_url       = VALUES(image_url),
            updated_at      = CURRENT_TIMESTAMP
    ");
    $stmt->execute([$title, $slug, $description, $salePrice, $productId, $promotionLink, $commissionRate, $imageUrl]);

    echo json_encode([
        "status"  => "success",
        "message" => "Imported '{$title}' (\${$salePrice} | Commission: {$commissionRate}) with tracked affiliate link.",
        "product" => [
            "aliexpress_product_id" => $productId,
            "title"                 => $title,
            "wholesale_cost"        => $salePrice,
            "retail_price"          => $salePrice,
            "stock"                 => "Affiliate Link",
            "image_url"             => $imageUrl,
            "affiliate_url"         => $promotionLink,
        ]
    ]);
} catch (Exception $e) {
    error_log("Affiliate Import Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}