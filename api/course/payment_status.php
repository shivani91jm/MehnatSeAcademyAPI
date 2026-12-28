<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

require_once __DIR__ . "/../db.php";

$data = json_decode(file_get_contents("php://input"), true);

$user_id = $data['user_id'] ?? null;
$course_id = $data['course_id'] ?? null;
$order_id = $data['order_id'] ?? null;
$payment_id = $data['payment_id'] ?? null;
$signature = $data['signature'] ?? null;
$status = $data['status'] ?? null;

if (!$user_id || !$course_id || !$order_id || !$status) {
    echo json_encode([
        "success" => false,
        "message" => "Required fields missing"
    ]);
    exit;
}

/*
|--------------------------------------------------------------------------
| PAYMENT FAILED
|--------------------------------------------------------------------------
*/

if ($status === "failed") {

    $stmt = $conn->prepare("
        INSERT INTO payments
        (user_id, course_id, order_id, payment_id, payment_status, created_at)
        VALUES (?, ?, ?, ?, 'failed', NOW())
    ");

    $stmt->bind_param(
        "iiss",
        $user_id,
        $course_id,
        $order_id,
        $payment_id
    );

    $stmt->execute();

    echo json_encode([
        "success" => true,
        "payment_status" => "failed",
        "message" => "Payment failed"
    ]);

    exit;
}

/*
|--------------------------------------------------------------------------
| PAYMENT SUCCESS
|--------------------------------------------------------------------------
*/

if ($status === "success") {

    if (!$payment_id || !$signature) {
        echo json_encode([
            "success" => false,
            "message" => "Payment ID or signature missing"
        ]);
        exit;
    }

    /*
    IMPORTANT:
    Razorpay secret ko yahan apne actual secret se replace karein.
    */

    $razorpay_secret = (getenv("RAZORPAY_KEY_SECRET") ?: "");

    $generated_signature = hash_hmac(
        'sha256',
        $order_id . "|" . $payment_id,
        $razorpay_secret
    );

    if (!hash_equals($generated_signature, $signature)) {

        echo json_encode([
            "success" => false,
            "payment_status" => "failed",
            "message" => "Invalid Razorpay signature"
        ]);

        exit;
    }

    /*
    |--------------------------------------------------------------------------
    | SAVE PAYMENT
    |--------------------------------------------------------------------------
    */

    $stmt = $conn->prepare("
        INSERT INTO payments
        (user_id, course_id, order_id, payment_id, payment_status, created_at)
        VALUES (?, ?, ?, ?, 'paid', NOW())
    ");

    $stmt->bind_param(
        "iiss",
        $user_id,
        $course_id,
        $order_id,
        $payment_id
    );

    $stmt->execute();

    /*
    |--------------------------------------------------------------------------
    | ACTIVATE COURSE
    |--------------------------------------------------------------------------
    */

    $start_at = date("Y-m-d H:i:s");

    $expires_at = date(
        "Y-m-d H:i:s",
        strtotime("+365 days")
    );

    $stmt2 = $conn->prepare("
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

    $stmt2->bind_param(
        "iiss",
        $user_id,
        $course_id,
        $start_at,
        $expires_at
    );

    $stmt2->execute();

    echo json_encode([
        "success" => true,
        "payment_status" => "paid",
        "enrolled" => true,
        "order_id" => $order_id,
        "payment_id" => $payment_id,
        "message" => "Payment successful and course activated"
    ]);

    exit;
}

echo json_encode([
    "success" => false,
    "message" => "Invalid payment status"
]);
?>