
<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, Accept");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "verified" => false,
        "message" => "POST method required"
    ]);
    exit;
}

require_once __DIR__ . "/../db.php";

function response($success, $message, $extra = [], $httpCode = 200) {
    http_response_code($httpCode);

    echo json_encode(array_merge([
        "success" => $success,
        "verified" => false,
        "message" => $message
    ], $extra));

    exit;
}

// ----------------------------------
// 1. Read request
// ----------------------------------

$data = json_decode(file_get_contents("php://input"), true);

$user_id = intval($data["user_id"] ?? 0);
$course_id = intval($data["course_id"] ?? 0);

$order_id = trim($data["order_id"] ?? "");
$payment_id = trim($data["payment_id"] ?? "");
$signature = trim($data["signature"] ?? "");
$status = trim($data["status"] ?? "");

if (
    $user_id <= 0 ||
    $course_id <= 0 ||
    $order_id === "" ||
    $payment_id === "" ||
    $signature === "" ||
    $status !== "success"
) {
    response(false, "Invalid or incomplete payment details", [], 400);
}

// ----------------------------------
// 2. Load Razorpay credentials
// ----------------------------------

$key_id = getenv("RAZORPAY_KEY_ID") ?: "rzp_test_TZbEQ9ojyZ6So8";
$key_secret = getenv("RAZORPAY_KEY_SECRET") ?: "jI52LQ3Y6kjPE6xSi0wqa3qX";

if (
    $key_id === "" ||
    $key_secret === "" ||
    strpos($key_id, "rzp_test_") !== 0
) {
    response(false, "Razorpay test credentials are not configured", [], 500);
}

// ----------------------------------
// 3. Calculate actual course amount
// ----------------------------------

$stmt = $conn->prepare(
    "SELECT id, price FROM courses WHERE id = ? LIMIT 1"
);

if (!$stmt) {
    response(false, "Course query failed", [], 500);
}

$stmt->bind_param("i", $course_id);
$stmt->execute();

$course = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$course) {
    response(false, "Course not found", [], 404);
}

$price = (float) $course["price"];

if ($price <= 0) {
    response(false, "Invalid course price", [], 400);
}

$gst = round($price * 0.05, 2);
$total = round($price + $gst, 2);
$expected_amount = (int) round($total * 100);

// ----------------------------------
// 4. Verify Razorpay signature
// ----------------------------------

$generated_signature = hash_hmac(
    "sha256",
    $order_id . "|" . $payment_id,
    $key_secret
);

if (!hash_equals($generated_signature, $signature)) {
    response(false, "Invalid Razorpay signature", [], 400);
}

// ----------------------------------
// 5. Razorpay API request helper
// ----------------------------------

function razorpayGet($url, $key_id, $key_secret) {

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPGET => true,
        CURLOPT_USERPWD => $key_id . ":" . $key_secret,
        CURLOPT_HTTPHEADER => [
            "Accept: application/json"
        ],
        CURLOPT_TIMEOUT => 30
    ]);

    $result = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);

    curl_close($ch);

    if ($result === false || $error !== "") {
        return [
            "success" => false,
            "data" => null
        ];
    }

    $decoded = json_decode($result, true);

    if (
        $httpCode < 200 ||
        $httpCode >= 300 ||
        !is_array($decoded)
    ) {
        return [
            "success" => false,
            "data" => null
        ];
    }

    return [
        "success" => true,
        "data" => $decoded
    ];
}

// ----------------------------------
// 6. Fetch Razorpay order
// ----------------------------------

$orderResult = razorpayGet(
    "https://api.razorpay.com/v1/orders/" . rawurlencode($order_id),
    $key_id,
    $key_secret
);

if (!$orderResult["success"]) {
    response(false, "Unable to verify Razorpay order", [], 502);
}

$order = $orderResult["data"];

if (
    ($order["id"] ?? "") !== $order_id ||
    ($order["currency"] ?? "") !== "INR" ||
    intval($order["amount"] ?? 0) !== $expected_amount ||
    intval($order["notes"]["user_id"] ?? 0) !== $user_id ||
    intval($order["notes"]["course_id"] ?? 0) !== $course_id
) {
    response(false, "Order details do not match this course or student", [], 400);
}

// ----------------------------------
// 7. Fetch actual Razorpay payment
// ----------------------------------

$paymentResult = razorpayGet(
    "https://api.razorpay.com/v1/payments/" . rawurlencode($payment_id),
    $key_id,
    $key_secret
);

if (!$paymentResult["success"]) {
    response(false, "Unable to verify Razorpay payment", [], 502);
}

$payment = $paymentResult["data"];

if (
    ($payment["id"] ?? "") !== $payment_id ||
    ($payment["order_id"] ?? "") !== $order_id ||
    ($payment["status"] ?? "") !== "captured" ||
    ($payment["currency"] ?? "") !== "INR" ||
    intval($payment["amount"] ?? 0) !== $expected_amount
) {
    response(false, "Payment is not captured or amount does not match", [], 400);
}

// ----------------------------------
// 8. Save payment and activate course
// ----------------------------------

try {

    $conn->begin_transaction();

    // Check whether this order/payment was already recorded.
    $check = $conn->prepare("
        SELECT payment_status
        FROM payments
        WHERE order_id = ? OR payment_id = ?
        LIMIT 1
    ");

    if (!$check) {
        throw new Exception("Payment lookup failed");
    }

    $check->bind_param("ss", $order_id, $payment_id);
    $check->execute();

    $existing = $check->get_result()->fetch_assoc();
    $check->close();

    if ($existing && $existing["payment_status"] !== "paid") {

        $update = $conn->prepare("
            UPDATE payments
            SET user_id = ?,
                course_id = ?,
                order_id = ?,
                payment_id = ?,
                payment_status = 'paid'
            WHERE order_id = ? OR payment_id = ?
        ");

        if (!$update) {
            throw new Exception("Payment update preparation failed");
        }

        $update->bind_param(
            "iissss",
            $user_id,
            $course_id,
            $order_id,
            $payment_id,
            $order_id,
            $payment_id
        );

        if (!$update->execute()) {
            throw new Exception("Payment update failed");
        }

        $update->close();

    } elseif (!$existing) {

        $insert = $conn->prepare("
            INSERT INTO payments
            (
                user_id,
                course_id,
                order_id,
                payment_id,
                payment_status,
                created_at
            )
            VALUES (?, ?, ?, ?, 'paid', NOW())
        ");

        if (!$insert) {
            throw new Exception("Payment insert preparation failed");
        }

        $insert->bind_param(
            "iiss",
            $user_id,
            $course_id,
            $order_id,
            $payment_id
        );

        if (!$insert->execute()) {
            throw new Exception("Payment save failed");
        }

        $insert->close();
    }

    // Activate course for 365 days.
    $start_at = date("Y-m-d H:i:s");
    $expires_at = date(
        "Y-m-d H:i:s",
        strtotime("+365 days")
    );

    $enrollment = $conn->prepare("
        INSERT INTO course_enrollments
        (
            user_id,
            course_id,
            purchase_status,
            purchased_at,
            start_at,
            expires_at,
            created_at,
            updated_at
        )
        VALUES (?, ?, 'paid', NOW(), ?, ?, NOW(), NOW())

        ON DUPLICATE KEY UPDATE
            purchase_status = 'paid',
            purchased_at = NOW(),
            start_at = VALUES(start_at),
            expires_at = VALUES(expires_at),
            updated_at = NOW()
    ");

    if (!$enrollment) {
        throw new Exception("Enrollment preparation failed");
    }

    $enrollment->bind_param(
        "iiss",
        $user_id,
        $course_id,
        $start_at,
        $expires_at
    );

    if (!$enrollment->execute()) {
        throw new Exception("Course enrollment failed");
    }

    $enrollment->close();

    $conn->commit();

    // ----------------------------------
    // 9. Success response for Flutter
    // ----------------------------------

    response(true, "Payment verified and course activated", [
        "verified" => true,
        "payment_status" => "paid",
        "enrolled" => true,
        "user_id" => $user_id,
        "course_id" => $course_id,
        "order_id" => $order_id,
        "payment_id" => $payment_id,
        "amount" => $expected_amount,
        "currency" => "INR"
    ]);

} catch (Throwable $e) {

    $conn->rollback();

    error_log("Payment verification error: " . $e->getMessage());

    response(false, "Payment verification could not be completed. Please contact support.", [], 500);
}

?>
