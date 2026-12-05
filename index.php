<?php
require_once __DIR__ . '/db.php';

$search = trim($_GET['search'] ?? '');
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 9;
$offset = ($page - 1) * $limit;

try {
    $countQuery = "SELECT COUNT(*) FROM products WHERE is_active = 1";
    $params = [];
    if (!empty($search)) {
        $countQuery .= " AND (title LIKE ? OR description LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
    $stmt = $pdo->prepare($countQuery);
    $stmt->execute($params);
    $totalProducts = $stmt->fetchColumn();
    $totalPages = ceil($totalProducts / $limit);

    $sql = "SELECT * FROM products WHERE is_active = 1";
    if (!empty($search)) {
        $sql .= " AND (title LIKE ? OR description LIKE ?)";
    }
    $sql .= " ORDER BY id DESC LIMIT $limit OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $products = $stmt->fetchAll();
} catch (PDOException $e) {
    $products = [];
    $totalPages = 1;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Abena-Jiyu | Curated Storefront &amp; Digital Media</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="bg-[#FAF9F6] text-gray-900 min-h-screen flex flex-col">
    <header class="bg-white border-b border-gray-200 sticky top-0 z-30">
        <div class="max-w-7xl mx-auto px-4 py-4 flex items-center justify-between">
            <a href="index.php" class="flex items-center gap-2">
                <span class="w-8 h-8 rounded-lg bg-[#1B4332] text-white flex items-center justify-center font-bold">🌿</span>
                <span class="font-bold text-lg text-[#1B4332]">Abena-Jiyu</span>
            </a>
            <div class="flex items-center gap-3">
                <form method="GET" class="hidden sm:flex items-center">
                    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search products..." class="px-3 py-1.5 border rounded-l-lg text-xs outline-none focus:ring-1 focus:ring-[#1B4332]">
                    <button type="submit" class="px-3 py-1.5 bg-[#1B4332] text-white text-xs rounded-r-lg hover:bg-[#133023]">Search</button>
                </form>
                <a href="admin_logs.php" class="px-3 py-1.5 bg-gray-100 text-gray-700 rounded-lg text-xs font-semibold hover:bg-gray-200">🔒 Admin Portal</a>
            </div>
        </div>
    </header>

    <main class="flex-grow max-w-7xl mx-auto px-4 py-8 w-full">
        <div class="mb-8 text-center sm:text-left">
            <h1 class="text-3xl font-extrabold text-[#1B4332]">Curated Digital &amp; Physical Store</h1>
            <p class="text-sm text-gray-500 mt-1">Explore apps, courses, digital templates, and dropship goods.</p>
        </div>

        <?php if (empty($products)): ?>
            <div class="bg-white rounded-xl p-12 text-center border border-gray-200">
                <p class="text-gray-500 text-sm">No products found matching your search.</p>
                <a href="index.php" class="mt-3 inline-block px-4 py-2 bg-[#1B4332] text-white text-xs rounded-lg font-medium">Reset Search</a>
            </div>
        <?php else: ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php foreach ($products as $prod): ?>
                    <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-sm flex flex-col justify-between hover:shadow-md transition-shadow">
                        <div>
                            <?php if (!empty($prod['image_url'])): ?>
                                <img src="<?= htmlspecialchars($prod['image_url']) ?>" alt="<?= htmlspecialchars($prod['title']) ?>" class="w-full h-48 object-cover">
                            <?php else: ?>
                                <div class="w-full h-48 bg-emerald-50 flex items-center justify-center text-3xl">📦</div>
                            <?php endif; ?>
                            <div class="p-5 space-y-2">
                                <div class="flex justify-between items-start">
                                    <h3 class="font-bold text-gray-900 text-base"><?= htmlspecialchars($prod['title']) ?></h3>
                                    <span class="font-extrabold text-[#1B4332] text-base">$<?= number_format($prod['price'], 2) ?></span>
                                </div>
                                <p class="text-xs text-gray-500 line-clamp-2"><?= htmlspecialchars($prod['description'] ?? 'No description provided.') ?></p>
                            </div>
                        </div>
                        <div class="p-5 pt-0 flex items-center justify-between border-t border-gray-100 mt-4">
                            <span class="text-xs font-semibold <?= $prod['stock'] > 0 ? 'text-emerald-600' : 'text-red-500' ?>">
                                <?= $prod['stock'] > 0 ? $prod['stock'] . ' in stock' : 'Out of stock' ?>
                            </span>
                            <?php if ($prod['stock'] > 0): ?>
                                <button type="button" onclick="openCheckoutModal(<?= $prod['id'] ?>, '<?= htmlspecialchars(addslashes($prod['title'])) ?>', <?= $prod['price'] ?>)" class="px-4 py-2 bg-[#1B4332] text-white text-xs font-semibold rounded-lg hover:bg-[#133023] transition-colors">
                                    Inquire / Buy
                                </button>
                            <?php else: ?>
                                <button disabled class="px-4 py-2 bg-gray-200 text-gray-400 text-xs font-semibold rounded-lg cursor-not-allowed">
                                    Sold Out
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="mt-8 flex justify-center gap-2">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>" class="px-3.5 py-2 rounded-lg text-xs font-semibold border <?= $page === $i ? 'bg-[#1B4332] text-white border-[#1B4332]' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <footer class="bg-white border-t border-gray-200 py-6 text-center text-xs text-gray-400">
        &copy; <?= date('Y') ?> Abena-Jiyu. All rights reserved. Secured via Paystack &amp; reCAPTCHA v3.
    </footer>

    <div id="checkoutModal" class="fixed inset-0 bg-black/50 backdrop-blur-sm hidden items-center justify-center z-50 p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 modal-animate shadow-2xl border border-gray-100">
            <div class="flex justify-between items-center mb-4">
                <h3 id="modalProductTitle" class="font-bold text-base text-[#1B4332]">Checkout Inquiry</h3>
                <button type="button" onclick="closeCheckoutModal()" class="text-gray-400 hover:text-gray-600 text-lg">&times;</button>
            </div>
            <div id="modalAlert" class="hidden mb-4 p-3 rounded-lg text-xs font-medium"></div>
            <form id="checkoutForm" onsubmit="submitOrder(event)" class="space-y-3">
                <input type="hidden" name="product_id" id="modalProductId">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 uppercase mb-1">Quantity</label>
                    <input type="number" name="quantity" id="modalQuantity" min="1" value="1" onchange="updateTotal()" onkeyup="updateTotal()" class="w-full px-3 py-2 border rounded-lg text-sm" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 uppercase mb-1">Your Full Name</label>
                    <input type="text" name="customer_name" class="w-full px-3 py-2 border rounded-lg text-sm" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 uppercase mb-1">Email Address</label>
                    <input type="email" name="customer_email" class="w-full px-3 py-2 border rounded-lg text-sm" required>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 uppercase mb-1">Phone Number</label>
                    <input type="text" name="customer_phone" class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 uppercase mb-1">Shipping Address</label>
                    <textarea name="shipping_address" rows="2" class="w-full px-3 py-2 border rounded-lg text-sm" required></textarea>
                </div>
                <div class="flex justify-between items-center pt-2 border-t border-gray-100">
                    <span class="text-xs text-gray-500 font-medium">Total Amount:</span>
                    <span id="modalTotalDisplay" class="text-lg font-extrabold text-[#1B4332]">$0.00</span>
                </div>
                <button type="submit" id="submitOrderBtn" class="w-full py-3 bg-[#1B4332] text-white font-medium text-xs rounded-lg hover:bg-[#133023] transition-colors">
                    Submit Inquiry Order
                </button>
            </form>
        </div>
    </div>

    <script src="assets/js/checkout.js" defer></script>
</body>
</html>
