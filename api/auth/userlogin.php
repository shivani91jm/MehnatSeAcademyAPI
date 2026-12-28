
<?php

// ==================================================
// CORS CONFIGURATION - MUST BE FIRST
// ==================================================

$allowedOrigins = [
    "https://www.mehnatse.com",
    "https://mehnatse.com"
];

$origin = $_SERVER["HTTP_ORIGIN"] ?? "";

if (in_array($origin, $allowedOrigins, true)) {
    header("Access-Control-Allow-Origin: " . $origin);
    header("Vary: Origin");
}

header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, Accept");
header("Access-Control-Max-Age: 86400");
header("Content-Type: application/json; charset=UTF-8");

// Handle browser preflight BEFORE database connection
if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(204);
    exit;
}

// Allow only POST for login
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);

    echo json_encode([
        "success" => false,
        "message" => "Method not allowed"
    ]);

    exit;
}

// ==================================================
// DATABASE CONNECTION
// ==================================================

require_once __DIR__ . "/../db.php";

// ==================================================
// JWT CONFIGURATION
// ==================================================

// IMPORTANT: Replace this placeholder with a long,
// random secret stored securely on the server.
$JWT_SECRET = "CHANGE_THIS_TO_A_LONG_RANDOM_SECRET_KEY_123456";

// ==================================================
// READ REQUEST DATA
// ==================================================

$data = [];

$contentType = $_SERVER["CONTENT_TYPE"] ?? "";

if (stripos($contentType, "application/json") !== false) {

    $rawInput = file_get_contents("php://input");
    $decoded = json_decode($rawInput, true);

    if (is_array($decoded)) {
        $data = $decoded;
    }

} else {

    $data = $_POST;
}

// ==================================================
// VALIDATE INPUT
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

if (!$stmt->execute()) {

    $stmt->close();

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Login query failed"
    ]);

    exit;
}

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

    if (!$stmt->execute()) {
        throw new Exception("Failed to read session");
    }

    $currentUser = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$currentUser || (int)$currentUser["status"] !== 1) {
        throw new Exception("Account unavailable");
    }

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

    if (!$stmt->execute()) {
        throw new Exception("Session update failed");
    }

    $stmt->close();

    $conn->commit();

} catch (Throwable $e) {

    $conn->rollback();

    error_log("Login transaction error: " . $e->getMessage());

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Login failed"
    ]);

    exit;
}

// ==================================================
// JWT TOKEN GENERATION
// ==================================================

$jwtHeader = [
    "alg" => "HS256",
    "typ" => "JWT"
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

$headerEncoded = base64UrlEncode(
    json_encode($jwtHeader)
);

$payloadEncoded = base64UrlEncode(
    json_encode($payload)
);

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
