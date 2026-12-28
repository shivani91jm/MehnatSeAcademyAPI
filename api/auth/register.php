
<?php

// ==========================================
// CORS
// ==========================================

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "../db.php";

// ==========================================
// CONFIG
// ==========================================

// IMPORTANT: Login API में भी यही secret रखें।
$JWT_SECRET = "CHANGE_THIS_TO_A_LONG_RANDOM_SECRET_KEY_123456";

// ==========================================
// REQUEST DATA
// ==========================================

$contentType = $_SERVER["CONTENT_TYPE"] ?? "";

if (stripos($contentType, "application/json") !== false) {
    $data = json_decode(file_get_contents("php://input"), true);
    $data = is_array($data) ? $data : [];
} else {
    $data = $_POST;
}

// ==========================================
// INPUT
// ==========================================

$name = trim($data["name"] ?? "");
$email = trim($data["email"] ?? "");
$mobile = trim($data["mobile"] ?? "");
$password = $data["password"] ?? "";

if ($name === "" || $email === "" || $mobile === "" || $password === "") {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "All fields are required"
    ]);
    exit;
}

// ==========================================
// VALIDATION
// ==========================================

if (strlen($name) < 2) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Name must be at least 2 characters"
    ]);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Invalid email address"
    ]);
    exit;
}

if (!preg_match('/^[6-9][0-9]{9}$/', $mobile)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Invalid mobile number"
    ]);
    exit;
}

if (strlen($password) < 6) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Password must be at least 6 characters"
    ]);
    exit;
}

// ==========================================
// CHECK EXISTING USER
// ==========================================

$stmt = $conn->prepare("
    SELECT id
    FROM userregister
    WHERE email = ? OR mobile = ?
    LIMIT 1
");

if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Database query failed"
    ]);
    exit;
}

$stmt->bind_param("ss", $email, $mobile);
$stmt->execute();

$existingUser = $stmt->get_result()->fetch_assoc();

$stmt->close();

if ($existingUser) {
    http_response_code(409);
    echo json_encode([
        "success" => false,
        "message" => "Email or mobile already registered"
    ]);
    exit;
}

// ==========================================
// PASSWORD HASH
// ==========================================

$passwordHash = password_hash($password, PASSWORD_DEFAULT);

// ==========================================
// DEFAULT ROLE
// ==========================================

$userType = "student";
$sessionVersion = 1;
$status = 1;

// ==========================================
// INSERT USER
// ==========================================

$stmt = $conn->prepare("
    INSERT INTO userregister
    (
        name,
        email,
        mobile,
        password,
        status,
        session_version,
        user_type
    )
    VALUES (?, ?, ?, ?, ?, ?, ?)
");

if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Database insert preparation failed"
    ]);
    exit;
}

$stmt->bind_param(
    "sssssis",
    $name,
    $email,
    $mobile,
    $passwordHash,
    $status,
    $sessionVersion,
    $userType
);

if (!$stmt->execute()) {
    $stmt->close();

    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Registration failed"
    ]);
    exit;
}

$userId = (int)$conn->insert_id;

$stmt->close();

// ==========================================
// JWT TOKEN
// ==========================================

function base64UrlEncode($data)
{
    return rtrim(
        strtr(base64_encode($data), "+/", "-_"),
        "="
    );
}

$header = [
    "alg" => "HS256",
    "typ" => "SESSION"
];

$payload = [
    "user_id" => $userId,
    "user_type" => $userType,
    "session_version" => $sessionVersion,
    "iat" => time(),
    "exp" => time() + (30 * 24 * 60 * 60)
];

$headerEncoded = base64UrlEncode(json_encode($header));

$payloadEncoded = base64UrlEncode(json_encode($payload));

$signature = hash_hmac(
    "sha256",
    $headerEncoded . "." . $payloadEncoded,
    $JWT_SECRET,
    true
);

$signatureEncoded = base64UrlEncode($signature);

$token = $headerEncoded . "." .
         $payloadEncoded . "." .
         $signatureEncoded;

// ==========================================
// SUCCESS RESPONSE
// SAME AS LOGIN API
// ==========================================

http_response_code(201);

echo json_encode([
    "success" => true,
    "message" => "Registration successful",

    "token" => $token,

    "user" => [
        "id" => $userId,
        "name" => $name,
        "email" => $email,
        "mobile" => $mobile,
        "user_type" => $userType
    ]
]);

?>
