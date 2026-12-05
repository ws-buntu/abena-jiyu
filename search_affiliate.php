<?php
session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/db.php';

if (!($_SESSION['admin_logged_in'] ?? false)) {
    http_response_code(403);
    echo json_encode(["status" => "error", "message" => "Unauthorized. Admin session required."]);
    exit;
}

$keywords  = trim($_GET['keywords'] ?? '');
$sort      = trim($_GET['sort'] ?? 'SALE_PRICE_ASC');
$pageNo    = max(1, intval($_GET['page_no'] ?? 1));
$pageSize  = 12;

if ($keywords === '') {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Please enter a search keyword."]);
    exit;
}

$allowedSorts = ['SALE_PRICE_ASC', 'SALE_PRICE_DESC', 'LAST_VOLUME_ASC', 'LAST_VOLUME_DESC'];
if (!in_array($sort, $allowedSorts, true)) {
    $sort = 'LAST_VOLUME_DESC';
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

$params = [
    'app_key'         => $appKey,
    'method'          => 'aliexpress.affiliate.product.query',
    'sign_method'     => 'sha256',
    'timestamp'       => (string) round(microtime(true) * 1000),
    'format'          => 'json',
    'v'               => '2.0',
    'keywords'        => $keywords,
    'tracking_id'     => $trackingId,
    'target_currency' => 'USD',
    'target_language' => 'EN',
    'ship_to_country' => 'GH',
    'sort'            => $sort,
    'page_no'         => (string) $pageNo,
    'page_size'       => (string) $pageSize,
    'fields'          => 'product_id,product_title,product_main_image_url,target_sale_price,target_original_price,discount,commission_rate,lastest_volume,promotion_link',
];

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
    http_response_code(502);
    echo json_encode(["status" => "error", "message" => "cURL Error: " . $err]);
    exit;
}

$decoded = json_decode($raw, true);

if (isset($decoded['error_response'])) {
    $code = $decoded['error_response']['code'] ?? 'API_ERROR';
    $msg  = $decoded['error_response']['msg'] ?? 'Unknown AliExpress Affiliate API error';
    http_response_code(502);
    echo json_encode(["status" => "error", "message" => "AliExpress API [{$code}]: {$msg}"]);
    exit;
}

$resultBlock = $decoded['aliexpress_affiliate_product_query_response']['resp_result']['result'] ?? [];
$rawProducts = $resultBlock['products']['product'] ?? [];
$totalCount  = intval($resultBlock['total_record_count'] ?? count($rawProducts));

// Check which returned IDs are already imported into local `products` table
$existingIds = [];
if (!empty($rawProducts)) {
    $ids = array_map(fn($p) => (string) ($p['product_id'] ?? ''), $rawProducts);
    $ids = array_values(array_filter($ids));
    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT aliexpress_product_id FROM products WHERE aliexpress_product_id IN ({$placeholders})");
        $stmt->execute($ids);
        $existingIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}

$items = [];
foreach ($rawProducts as $p) {
    $pid = (string) ($p['product_id'] ?? '');
    if ($pid === '') continue;

    $items[] = [
        'product_id'      => $pid,
        'title'           => $p['product_title'] ?? "AliExpress Product #{$pid}",
        'image_url'       => $p['product_main_image_url'] ?? '',
        'sale_price'      => floatval($p['target_sale_price'] ?? 0),
        'original_price'  => floatval($p['target_original_price'] ?? 0),
        'discount'        => $p['discount'] ?? '',
        'commission_rate' => $p['commission_rate'] ?? 'N/A',
        'orders_count'    => intval($p['lastest_volume'] ?? 0),
        'promotion_link'  => $p['promotion_link'] ?? '',
        'already_imported'=> in_array($pid, $existingIds, true),
    ];
}

echo json_encode([
    'status'       => 'success',
    'total_record' => $totalCount,
    'page_no'      => $pageNo,
    'products'     => $items,
]);