
<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Accept, Authorization");
header("Content-Type: application/json");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit;
}

require_once __DIR__ . "/db.php";

function sendResponse($success, $message, $extra = []) {
    echo json_encode(array_merge([
        "success" => $success,
        "message" => $message
    ], $extra));
    exit;
}

// Read request
$input = json_decode(file_get_contents("php://input"), true);

$user_id = intval($input["user_id"] ?? 0);
$course_id = intval($input["course_id"] ?? 0);

if ($user_id <= 0 || $course_id <= 0) {
    http_response_code(400);
    sendResponse(false, "Invalid user or course");
}

// Fetch actual course price from database
$stmt = $conn->prepare(
    "SELECT id, price FROM courses WHERE id = ? LIMIT 1"
);

if (!$stmt) {
    http_response_code(500);
    sendResponse(false, "Database query preparation failed");
}

$stmt->bind_param("i", $course_id);
$stmt->execute();

$result = $stmt->get_result();
$course = $result->fetch_assoc();
$stmt->close();

if (!$course) {
    http_response_code(404);
    sendResponse(false, "Course not found");
}

// Dynamic price from database
$price = (float) $course["price"];

if ($price <= 0) {
    http_response_code(400);
    sendResponse(false, "Invalid course price");
}

// Calculate GST 5%
$gst = round($price * 0.05, 2);
$total = round($price + $gst, 2);

// Razorpay amount is in paise
$amount = (int) round($total * 100);

// Razorpay TEST credentials must be configured on server
$key_id = getenv("RAZORPAY_KEY_ID") ?: "";
$key_secret = getenv("RAZORPAY_KEY_SECRET") ?: "";

if (
    empty($key_id) ||
    empty($key_secret) ||
    strpos($key_id, "rzp_test_") !== 0
) {
    http_response_code(500);
    sendResponse(false, "Razorpay test credentials are not configured");
}

// Create Razorpay order
$orderData = [
    "amount" => $amount,
    "currency" => "INR",
    "receipt" => "course_" . $course_id . "_" . time(),
    "notes" => [
        "user_id" => $user_id,
        "course_id" => $course_id
    ]
];

$ch = curl_init("https://api.razorpay.com/v1/orders");

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,
    CURLOPT_USERPWD => $key_id . ":" . $key_secret,
    CURLOPT_HTTPHEADER => [
        "Content-Type: application/json"
    ],
    CURLOPT_POSTFIELDS => json_encode($orderData),
    CURLOPT_TIMEOUT => 30
]);

$result = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);

curl_close($ch);

if ($result === false || $curlError) {
    http_response_code(502);
    sendResponse(false, "Razorpay connection failed");
}

$order = json_decode($result, true);

if (
    $httpCode < 200 ||
    $httpCode >= 300 ||
    empty($order["id"])
) {
    http_response_code(502);
    sendResponse(false, "Razorpay order creation failed");
}

// Return order details to Flutter
sendResponse(true, "Order created successfully", [
    "key_id" => $key_id,
    "order_id" => $order["id"],
    "amount" => $order["amount"],
    "currency" => $order["currency"],
    "price" => $price,
    "gst" => $gst,
    "total" => $total
]);
?>
