<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Accept");
header("Content-Type: application/json");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit;
}

header("Content-Type: application/json");


include 'db.php';

$input = json_decode(
    file_get_contents("php://input"),
    true
);

$user_id = intval($input["user_id"] ?? 0);
$course_id = intval($input["course_id"] ?? 0);

if ($user_id <= 0 || $course_id <= 0) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid user or course"
    ]);
    exit;
}

/*
 * Get course price from DATABASE here.
 * Do NOT trust price coming from Flutter.
 */

$price = 50.00; // example

$gst = $price * 0.05;

$total = $price + $gst;

/*
 * Razorpay amount is in paise.
 *
 * ₹52.50 = 5250
 */

$amount = (int) round($total * 100);

$key_id = (getenv("RAZORPAY_KEY_ID") ?: "");
$key_secret = (getenv("RAZORPAY_KEY_SECRET") ?: "");

$orderData = [
    "amount" => $amount,
    "currency" => "INR",
    "receipt" => "course_" . $course_id . "_" . time(),
    "notes" => [
        "user_id" => $user_id,
        "course_id" => $course_id
    ]
];

$ch = curl_init(
    "https://api.razorpay.com/v1/orders"
);

curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

curl_setopt($ch, CURLOPT_POST, true);

curl_setopt($ch, CURLOPT_USERPWD,
    $key_id . ":" . $key_secret
);

curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Content-Type: application/json"
]);

curl_setopt(
    $ch,
    CURLOPT_POSTFIELDS,
    json_encode($orderData)
);

$result = curl_exec($ch);

$httpCode = curl_getinfo(
    $ch,
    CURLINFO_HTTP_CODE
);

curl_close($ch);

if ($httpCode < 200 || $httpCode >= 300) {
    echo json_encode([
        "success" => false,
        "message" => "Razorpay order creation failed",
        "razorpay_response" => json_decode($result, true)
    ]);
    exit;
}

$order = json_decode($result, true);

echo json_encode([
    "success" => true,
    "key_id" => $key_id,
    "order_id" => $order["id"],
    "amount" => $order["amount"],
    "currency" => $order["currency"]
]);


?>