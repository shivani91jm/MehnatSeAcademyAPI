<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "../db.php";

// ==================================================
// CONFIG
// ==================================================

$JWT_SECRET = "CHANGE_THIS_TO_A_LONG_RANDOM_SECRET_KEY_123456";

// ==================================================
// REQUEST DATA
// ==================================================

$data = [];

$contentType = $_SERVER["CONTENT_TYPE"] ?? "";

if (stripos($contentType, "application/json") !== false) {

    $data = json_decode(file_get_contents("php://input"), true) ?? [];

} else {

    $data = $_POST;
}

// ==================================================
// INPUT
// ==================================================

$identifier = trim($data["identifier"] ?? "");
$password = $data["password"] ?? "";

if ($identifier === "" || $password === "") {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => "Email/mobile and password are required"
    ]);

    exit;
}

// ==================================================
// FIND USER
// ==================================================

$stmt = $conn->prepare("
    SELECT
        id,
        name,
        email,
        mobile,
        password,
        status,
        session_version,
        user_type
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

$stmt->bind_param("ss", $identifier, $identifier);

$stmt->execute();

$result = $stmt->get_result();

$user = $result->fetch_assoc();

$stmt->close();

// ==================================================
// USER CHECK
// ==================================================

if (!$user) {

    http_response_code(401);

    echo json_encode([
        "success" => false,
        "message" => "Invalid email/mobile or password"
    ]);

    exit;
}

// ==================================================
// ACCOUNT STATUS
// ==================================================

if ((int)$user["status"] !== 1) {

    http_response_code(403);

    echo json_encode([
        "success" => false,
        "message" => "Your account is inactive"
    ]);

    exit;
}

// ==================================================
// PASSWORD VERIFY
// ==================================================

if (!password_verify($password, $user["password"])) {

    http_response_code(401);

    echo json_encode([
        "success" => false,
        "message" => "Invalid email/mobile or password"
    ]);

    exit;
}

// ==================================================
// USER ROLE
// ==================================================

$userType = $user["user_type"] ?? "student";

if (!in_array($userType, ["student", "teacher"], true)) {

    http_response_code(403);

    echo json_encode([
        "success" => false,
        "message" => "Invalid user role"
    ]);

    exit;
}

// ==================================================
// SESSION TRANSACTION
// ==================================================

$conn->begin_transaction();

try {

    $stmt = $conn->prepare("
        SELECT session_version, user_type, status
        FROM userregister
        WHERE id = ?
        FOR UPDATE
    ");

    if (!$stmt) {
        throw new Exception("Failed to lock user");
    }

    $userId = (int)$user["id"];

    $stmt->bind_param("i", $userId);

    $stmt->execute();

    $currentUser = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$currentUser || (int)$currentUser["status"] !== 1) {
        throw new Exception("Account unavailable");
    }

    // Read current role from locked database row
    $userType = $currentUser["user_type"] ?? "student";

    if (!in_array($userType, ["student", "teacher"], true)) {
        throw new Exception("Invalid user role");
    }

    $newSessionVersion =
        (int)$currentUser["session_version"] + 1;

    $stmt = $conn->prepare("
        UPDATE userregister
        SET session_version = ?
        WHERE id = ?
    ");

    if (!$stmt) {
        throw new Exception("Failed to update session");
    }

    $stmt->bind_param("ii", $newSessionVersion, $userId);

    $stmt->execute();

    $stmt->close();

    $conn->commit();

} catch (Exception $e) {

    $conn->rollback();

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Login failed"
    ]);

    exit;
}

// ==================================================
// JWT TOKEN
// ==================================================

$header = [
    "alg" => "HS256",
    "typ" => "SESSION"
];

$payload = [
    "user_id" => $userId,
    "user_type" => $userType,
    "session_version" => $newSessionVersion,
    "iat" => time(),
    "exp" => time() + (30 * 24 * 60 * 60)
];

function base64UrlEncode($data)
{
    return rtrim(
        strtr(base64_encode($data), "+/", "-_"),
        "="
    );
}

$headerEncoded = base64UrlEncode(json_encode($header));

$payloadEncoded = base64UrlEncode(json_encode($payload));

$signature = hash_hmac(
    "sha256",
    $headerEncoded . "." . $payloadEncoded,
    $JWT_SECRET,
    true
);

$signatureEncoded = base64UrlEncode($signature);

$token =
    $headerEncoded . "." .
    $payloadEncoded . "." .
    $signatureEncoded;

// ==================================================
// SUCCESS RESPONSE
// ==================================================

http_response_code(200);

echo json_encode([
    "success" => true,
    "message" => "Login successful",

    "token" => $token,

    "user" => [
        "id" => $userId,
        "name" => $user["name"],
        "email" => $user["email"],
        "mobile" => $user["mobile"],
        "user_type" => $userType
    ]
]);

?>
