<?php
error_reporting(0);
header('Content-Type: application/json');
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $product_id = intval($_POST['product_id'] ?? 0);
    $quantity   = max(1, intval($_POST['quantity'] ?? 1));
    $name       = trim($_POST['customer_name'] ?? '');
    $email      = filter_var(trim($_POST['customer_email'] ?? ''), FILTER_SANITIZE_EMAIL);
    $phone      = trim($_POST['customer_phone'] ?? '');
    $address    = trim($_POST['shipping_address'] ?? '');

    if (empty($name) || !filter_var($email, FILTER_VALIDATE_EMAIL) || empty($address) || $product_id <= 0) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Please provide valid contact, shipping, and product information."]);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT title, price, stock FROM products WHERE id = ? AND is_active = 1");
        $stmt->execute([$product_id]);
        $product = $stmt->fetch();

        if (!$product) {
            http_response_code(404);
            echo json_encode(["status" => "error", "message" => "Selected product not found or inactive."]);
            exit;
        }

        if ($product['stock'] < $quantity) {
            http_response_code(400);
            echo json_encode(["status" => "error", "message" => "Requested quantity exceeds available stock."]);
            exit;
        }

        $total_amount = $product['price'] * $quantity;
        $order_number = 'ORD-' . strtoupper(uniqid());

        $pdo->beginTransaction();

        $order_stmt = $pdo->prepare("INSERT INTO orders (order_number, customer_name, customer_email, customer_phone, shipping_address, total_amount, status) VALUES (?, ?, ?, ?, ?, ?, 'PENDING')");
        $order_stmt->execute([$order_number, $name, $email, $phone, $address, $total_amount]);
        $order_id = $pdo->lastInsertId();

        $item_stmt = $pdo->prepare("INSERT INTO order_items (order_id, product_id, quantity, unit_price) VALUES (?, ?, ?, ?)");
        $item_stmt->execute([$order_id, $product_id, $quantity, $product['price']]);

        $stock_stmt = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");
        $stock_stmt->execute([$quantity, $product_id]);

        $pdo->commit();

        $mail_subject = "New Order Inquiry: " . $order_number;
        $mail_body = "New inquiry received for {$product['title']} (Qty: {$quantity}).\n\nCustomer: {$name}\nEmail: {$email}\nPhone: {$phone}\nAddress:\n{$address}\n\nTotal: $" . number_format($total_amount, 2);
        @mail("support@schwak-it.org", $mail_subject, $mail_body, "From: {$email}\r\n");

        http_response_code(200);
        echo json_encode(["status" => "success", "message" => "Order inquiry submitted successfully! Your Order # is " . $order_number]);

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Server error processing order: " . $e->getMessage()]);
    }
}
