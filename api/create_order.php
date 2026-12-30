
<?php

// ==========================================
// CORS & RESPONSE HEADERS
// ==========================================

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Accept, Authorization");
header("Content-Type: application/json; charset=UTF-8");

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// ==========================================
// HANDLE PREFLIGHT REQUEST
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);

    echo json_encode([
        "success" => false,
        "message" => "Only POST method is allowed"
    ]);

    exit;
}

// ==========================================
// DATABASE CONNECTION
// ==========================================

require_once __DIR__ . "/db.php";

// ==========================================
// RESPONSE FUNCTION
// ==========================================

function sendResponse($success, $message, $extra = [], $status = 200)
{
    http_response_code($status);

    echo json_encode(
        array_merge([
            "success" => $success,
            "message" => $message
        ], $extra),
        JSON_UNESCAPED_SLASHES
    );

    exit;
}

// ==========================================
// READ JSON REQUEST
// ==========================================

$rawInput = file_get_contents("php://input");

$input = json_decode($rawInput, true);

if (!is_array($input)) {
    sendResponse(
        false,
        "Invalid JSON request",
        [],
        400
    );
}

// Dynamic IDs from Flutter
$user_id = filter_var(
    $input["user_id"] ?? null,
    FILTER_VALIDATE_INT
);

$course_id = filter_var(
    $input["course_id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$user_id || !$course_id || $user_id <= 0 || $course_id <= 0) {
    sendResponse(
        false,
        "Invalid user ID or course ID",
        [],
        400
    );
}

// ==========================================
// DATABASE CONNECTION VALIDATION
// ==========================================

if (!isset($conn) || $conn->connect_error) {
    error_log("Database connection failed");

    sendResponse(
        false,
        "Database connection failed",
        [],
        500
    );
}

// ==========================================
// FETCH COURSE PRICE FROM DATABASE
// ==========================================

$stmt = $conn->prepare(
    "SELECT id, price FROM courses WHERE id = ? LIMIT 1"
);

if (!$stmt) {
    error_log("Course query preparation failed: " . $conn->error);

    sendResponse(
        false,
        "Unable to prepare course query",
        [],
        500
    );
}

$stmt->bind_param("i", $course_id);

if (!$stmt->execute()) {
    error_log("Course query execution failed: " . $stmt->error);

    $stmt->close();

    sendResponse(
        false,
        "Unable to fetch course details",
        [],
        500
    );
}

$result = $stmt->get_result();

$course = $result->fetch_assoc();

$stmt->close();

if (!$course) {
    sendResponse(
        false,
        "Course not found",
        [],
        404
    );
}

// ==========================================
// DYNAMIC COURSE PRICE
// ==========================================

$price = (float) $course["price"];

if (!is_finite($price) || $price <= 0) {
    sendResponse(
        false,
        "Invalid course price",
        [],
        400
    );
}

// ==========================================
// GST CALCULATION
// ==========================================

$gstRate = 5;

$gst = round(
    $price * ($gstRate / 100),
    2
);

$total = round(
    $price + $gst,
    2
);

// Razorpay accepts amount in paise
$amount = (int) round($total * 100);

if ($amount <= 0) {
    sendResponse(
        false,
        "Invalid payment amount",
        [],
        400
    );
}

// ==========================================
// RAZORPAY TEST CREDENTIALS
// ==========================================

$key_id = getenv("RAZORPAY_KEY_ID") ?: "rzp_test_TZbEQ9ojyZ6So8";
$key_secret = getenv("RAZORPAY_KEY_SECRET") ?: "jI52LQ3Y6kjPE6xSi0wqa3qX";

if (
    empty($key_id) ||
    empty($key_secret) ||
    strpos($key_id, "rzp_test_") !== 0
) {
    error_log("Razorpay test credentials are missing or invalid");

    sendResponse(
        false,
        "Razorpay test credentials are not configured",
        [],
        500
    );
}

// ==========================================
// CREATE RAZORPAY ORDER
// ==========================================

$orderData = [
    "amount" => $amount,
    "currency" => "INR",
    "receipt" => "course_" . $course_id . "_" . bin2hex(random_bytes(6)),

    "notes" => [
        "user_id" => (string) $user_id,
        "course_id" => (string) $course_id
    ]
];

// Check cURL availability
if (!function_exists("curl_init")) {
    sendResponse(
        false,
        "PHP cURL extension is not enabled",
        [],
        500
    );
}

$ch = curl_init(
    "https://api.razorpay.com/v1/orders"
);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST => true,

    CURLOPT_USERPWD => $key_id . ":" . $key_secret,

    CURLOPT_HTTPHEADER => [
        "Content-Type: application/json",
        "Accept: application/json"
    ],

    CURLOPT_POSTFIELDS => json_encode($orderData),

    CURLOPT_TIMEOUT => 30,
    CURLOPT_CONNECTTIMEOUT => 10
]);

$razorpayResponse = curl_exec($ch);

$httpCode = curl_getinfo(
    $ch,
    CURLINFO_HTTP_CODE
);

$curlError = curl_error($ch);

curl_close($ch);

// ==========================================
// CONNECTION ERROR
// ==========================================

if ($razorpayResponse === false) {

    error_log("Razorpay cURL error: " . $curlError);

    sendResponse(
        false,
        "Unable to connect to Razorpay",
        [],
        502
    );
}

// ==========================================
// DECODE RAZORPAY RESPONSE
// ==========================================

$order = json_decode(
    $razorpayResponse,
    true
);

if (
    $httpCode < 200 ||
    $httpCode >= 300 ||
    !is_array($order) ||
    empty($order["id"])
) {

    error_log(
        "Razorpay API error. HTTP: " .
        $httpCode .
        " Response: " .
        $razorpayResponse
    );

    sendResponse(
        false,
        "Razorpay order creation failed",
        [
            "razorpay_status" => $httpCode
        ],
        502
    );
}

// ==========================================
// SUCCESS RESPONSE TO FLUTTER
// ==========================================

sendResponse(
    true,
    "Order created successfully",
    [
        "key_id" => $key_id,

        "order_id" => $order["id"],

        "amount" => (int) $order["amount"],

        "currency" => $order["currency"],

        "course_id" => $course_id,

        "user_id" => $user_id,

        "price" => $price,

        "gst_rate" => $gstRate,

        "gst" => $gst,

        "total" => $total
    ]
);

?>
