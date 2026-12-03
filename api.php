<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

$host = 'localhost';
$dbname = 'cucumber_shop';
$username = 'root';
$password = ''; // ค่าเริ่มต้นของ XAMPP คือว่าง

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'เชื่อมต่อฐานข้อมูลไม่สำเร็จ: ' . $e->getMessage()]);
    exit;
}

$action = $_GET['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true) ?? [];

$STAGES = [
    1 => 'รอร้านยืนยันสินค้า',
    2 => 'ยืนยันสินค้าแล้ว',
    3 => 'กำลังเก็บ/จัดเตรียมสินค้า',
    4 => 'กำลังจัดส่ง / พร้อมรับสินค้า',
    5 => 'จัดส่งสินค้าแล้ว (สำเร็จ)'
];

function respond($data) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function getCurrentUser($pdo) {
    if (!isset($_SESSION['user_id'])) return null;
    $stmt = $pdo->prepare("SELECT id, name, email, role FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch() ?: null;
}

switch ($action) {
    // ตรวจสอบสถานะการ Login ปัจจุบัน
    case 'me':
        respond(['success' => true, 'user' => getCurrentUser($pdo)]);
        break;

    // สมัครสมาชิก (เข้ารหัสรหัสผ่านด้วย password_hash)
    case 'register':
        $name = trim($input['name'] ?? '');
        $email = trim($input['email'] ?? '');
        $pass = $input['password'] ?? '';

        if (!$name || !$email || !$pass) {
            respond(['success' => false, 'message' => 'กรุณากรอกข้อมูลให้ครบถ้วน']);
        }

        $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $check->execute([$email]);
        if ($check->fetch()) {
            respond(['success' => false, 'message' => 'อีเมลนี้ถูกใช้งานแล้ว กรุณาใช้อีเมลอื่น']);
        }

        $hashed = password_hash($pass, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'customer')");
        $stmt->execute([$name, $email, $hashed]);
        $_SESSION['user_id'] = $pdo->lastInsertId();

        respond(['success' => true, 'user' => getCurrentUser($pdo)]);
        break;

    // เข้าสู่ระบบ (ตรวจสอบด้วย password_verify)
    case 'login':
        $email = trim($input['email'] ?? '');
        $pass = $input['password'] ?? '';

        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($pass, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            unset($user['password']);
            respond(['success' => true, 'user' => $user]);
        } else {
            respond(['success' => false, 'message' => 'อีเมลหรือรหัสผ่านไม่ถูกต้อง']);
        }
        break;

    case 'logout':
        session_destroy();
        respond(['success' => true]);
        break;

    // ดึงรายการสินค้าทั้งหมด
    case 'get_products':
        $stmt = $pdo->query("SELECT id, cucumber_type AS cucumberType, name, tag, price, stock, description AS `desc` FROM products ORDER BY id ASC");
        respond(['success' => true, 'products' => $stmt->fetchAll()]);
        break;

    // แอดมิน: เพิ่มสินค้า
    case 'add_product':
        $user = getCurrentUser($pdo);
        if (!$user || $user['role'] !== 'admin') respond(['success' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึง']);

        $type = trim($input['cucumberType'] ?? '');
        $name = trim($input['name'] ?? '');
        $tag = trim($input['tag'] ?? '');
        $price = (float)($input['price'] ?? 0);
        $stock = (int)($input['stock'] ?? 0);
        $desc = trim($input['desc'] ?? '');

        $check = $pdo->prepare("SELECT id FROM products WHERE name = ?");
        $check->execute([$name]);
        if ($check->fetch()) respond(['success' => false, 'message' => 'มีชื่อสินค้านี้อยู่แล้วในระบบ']);

        $stmt = $pdo->prepare("INSERT INTO products (cucumber_type, name, tag, price, stock, description) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$type, $name, $tag, $price, $stock, $desc]);
        respond(['success' => true]);
        break;

    // แอดมิน: อัปเดตราคา/สต็อก
    case 'update_product':
        $user = getCurrentUser($pdo);
        if (!$user || $user['role'] !== 'admin') respond(['success' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึง']);

        $id = (int)($input['id'] ?? 0);
        if (isset($input['price'])) {
            $stmt = $pdo->prepare("UPDATE products SET price = ? WHERE id = ?");
            $stmt->execute([max(1, (float)$input['price']), $id]);
        }
        if (isset($input['stock'])) {
            $stmt = $pdo->prepare("UPDATE products SET stock = ? WHERE id = ?");
            $stmt->execute([max(0, (int)$input['stock']), $id]);
        }
        respond(['success' => true]);
        break;

    // แอดมิน: ลบสินค้า
    case 'delete_product':
        $user = getCurrentUser($pdo);
        if (!$user || $user['role'] !== 'admin') respond(['success' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึง']);

        $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
        $stmt->execute([(int)($input['id'] ?? 0)]);
        respond(['success' => true]);
        break;

    // ลูกค้า: ดึงข้อมูลตะกร้า (ดึงราคาล่าสุดจากตาราง products เสมอ)
    case 'get_cart':
        $user = getCurrentUser($pdo);
        if (!$user) respond(['success' => true, 'items' => []]);

        $stmt = $pdo->prepare("
            SELECT c.id AS cart_id, p.id AS product_id, p.name AS productName, p.price, p.stock, c.qty
            FROM cart_items c
            JOIN products p ON c.product_id = p.id
            WHERE c.user_id = ?
        ");
        $stmt->execute([$user['id']]);
        respond(['success' => true, 'items' => $stmt->fetchAll()]);
        break;

    // ลูกค้า: เพิ่มสินค้าลงตะกร้า
    case 'add_to_cart':
        $user = getCurrentUser($pdo);
        if (!$user) respond(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบก่อนทำการจอง']);

        $productId = (int)($input['productId'] ?? 0);
        $qty = max(1, (int)($input['qty'] ?? 1));

        $pStmt = $pdo->prepare("SELECT * FROM products WHERE id = ?");
        $pStmt->execute([$productId]);
        $prod = $pStmt->fetch();
        if (!$prod) respond(['success' => false, 'message' => 'ไม่พบสินค้า']);

        $cStmt = $pdo->prepare("SELECT * FROM cart_items WHERE user_id = ? AND product_id = ?");
        $cStmt->execute([$user['id'], $productId]);
        $existing = $cStmt->fetch();

        $newQty = ($existing ? (int)$existing['qty'] : 0) + $qty;
        if ($prod['stock'] < $newQty) {
            respond(['success' => false, 'message' => "สินค้าไม่เพียงพอ! ในสต็อกเหลือเพียง {$prod['stock']} กก."]);
        }

        if ($existing) {
            $upd = $pdo->prepare("UPDATE cart_items SET qty = ? WHERE id = ?");
            $upd->execute([$newQty, $existing['id']]);
        } else {
            $ins = $pdo->prepare("INSERT INTO cart_items (user_id, product_id, qty) VALUES (?, ?, ?)");
            $ins->execute([$user['id'], $productId, $qty]);
        }
        respond(['success' => true]);
        break;

    // ลูกค้า: ลบสินค้าออกจากตะกร้า
    case 'remove_from_cart':
        $user = getCurrentUser($pdo);
        if (!$user) respond(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ']);

        $stmt = $pdo->prepare("DELETE FROM cart_items WHERE id = ? AND user_id = ?");
        $stmt->execute([(int)($input['cartId'] ?? 0), $user['id']]);
        respond(['success' => true]);
        break;

    // ลูกค้า: ยืนยันการสั่งจอง (ใช้ Transaction ตัดสต็อกจริงในฐานข้อมูล)
    case 'checkout':
        $user = getCurrentUser($pdo);
        if (!$user) respond(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบ']);

        $address = trim($input['address'] ?? '');
        $pickupTime = trim($input['pickupTime'] ?? '');
        if (!$address || !$pickupTime) respond(['success' => false, 'message' => 'กรุณากรอกที่อยู่และเวลานัดรับให้ครบถ้วน']);

        $pdo->beginTransaction();
        try {
            $cStmt = $pdo->prepare("
                SELECT c.qty, p.id AS product_id, p.name, p.price, p.stock
                FROM cart_items c
                JOIN products p ON c.product_id = p.id
                WHERE c.user_id = ? FOR UPDATE
            ");
            $cStmt->execute([$user['id']]);
            $cartItems = $cStmt->fetchAll();

            if (empty($cartItems)) {
                $pdo->rollBack();
                respond(['success' => false, 'message' => 'ตะกร้าของคุณว่างเปล่า']);
            }

            $totalAmount = 0;
            foreach ($cartItems as $item) {
                if ($item['stock'] < $item['qty']) {
                    $pdo->rollBack();
                    respond(['success' => false, 'message' => "สินค้า \"{$item['name']}\" มีสต็อกไม่เพียงพอ (เหลือ {$item['stock']} กก.)"]);
                }
                $totalAmount += $item['price'] * $item['qty'];
            }

            $orderCode = 'ORD-' . random_int(100000, 999999);
            $oStmt = $pdo->prepare("INSERT INTO orders (order_code, user_id, address, pickup_time, total, stage_step, status) VALUES (?, ?, ?, ?, ?, 1, ?)");
            $oStmt->execute([$orderCode, $user['id'], $address, $pickupTime, $totalAmount, $STAGES[1]]);
            $orderId = $pdo->lastInsertId();

            $oiStmt = $pdo->prepare("INSERT INTO order_items (order_id, product_name, price, qty) VALUES (?, ?, ?, ?)");
            $updStock = $pdo->prepare("UPDATE products SET stock = stock - ? WHERE id = ?");

            foreach ($cartItems as $item) {
                $oiStmt->execute([$orderId, $item['name'], $item['price'], $item['qty']]);
                $updStock->execute([$item['qty'], $item['product_id']]);
            }

            $delCart = $pdo->prepare("DELETE FROM cart_items WHERE user_id = ?");
            $delCart->execute([$user['id']]);

            $pdo->commit();
            respond(['success' => true, 'orderId' => $orderCode]);
        } catch (Exception $e) {
            $pdo->rollBack();
            respond(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการบันทึกออเดอร์: ' . $e->getMessage()]);
        }
        break;

    // ดึงรายการออเดอร์ (ลูกค้าเห็นของตัวเอง / แอดมินเห็นทั้งหมด เรียงจากใหม่ไปเก่าจาก SQL โดยตรง)
    case 'get_orders':
        $user = getCurrentUser($pdo);
        if (!$user) respond(['success' => true, 'orders' => []]);

        if ($user['role'] === 'admin') {
            $stmt = $pdo->query("
                SELECT o.*, u.name AS customerName, u.email AS customerEmail
                FROM orders o
                JOIN users u ON o.user_id = u.id
                ORDER BY o.id DESC
            ");
        } else {
            $stmt = $pdo->prepare("
                SELECT o.*, u.name AS customerName, u.email AS customerEmail
                FROM orders o
                JOIN users u ON o.user_id = u.id
                WHERE o.user_id = ?
                ORDER BY o.id DESC
            ");
            $stmt->execute([$user['id']]);
        }

        $orders = $stmt->fetchAll();
        $itemStmt = $pdo->prepare("SELECT product_name AS productName, price, qty FROM order_items WHERE order_id = ?");

        foreach ($orders as &$ord) {
            $itemStmt->execute([$ord['id']]);
            $ord['items'] = $itemStmt->fetchAll();
            $ord['orderId'] = $ord['order_code'];
            $ord['stageStep'] = (int)$ord['stage_step'];
            $ord['pickupTime'] = $ord['pickup_time'];
            $ord['date'] = date('d/m/Y H:i', strtotime($ord['created_at']));
            $ord['updatedAt'] = date('d/m/Y H:i', strtotime($ord['updated_at']));
            $ord['confirmedAt'] = $ord['confirmed_at'] ? date('d/m/Y H:i', strtotime($ord['confirmed_at'])) : null;
        }
        respond(['success' => true, 'orders' => $orders]);
        break;

    // แอดมิน: ยืนยันสินค้า / อัปเดตขั้นตอนความคืบหน้า
    case 'update_order_stage':
        $user = getCurrentUser($pdo);
        if (!$user || $user['role'] !== 'admin') respond(['success' => false, 'message' => 'ไม่มีสิทธิ์เข้าถึง']);

        $orderId = (int)($input['id'] ?? 0);
        $step = (int)($input['stageStep'] ?? 1);
        if (!isset($STAGES[$step])) $step = 1;

        $statusLabel = $STAGES[$step];
        if ($step >= 2) {
            $stmt = $pdo->prepare("UPDATE orders SET stage_step = ?, status = ?, confirmed_at = COALESCE(confirmed_at, NOW()) WHERE id = ?");
        } else {
            $stmt = $pdo->prepare("UPDATE orders SET stage_step = ?, status = ? WHERE id = ?");
        }
        $stmt->execute([$step, $statusLabel, $orderId]);
        respond(['success' => true, 'statusLabel' => $statusLabel]);
        break;

    default:
        respond(['success' => false, 'message' => 'Invalid API action']);
}
