<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// ==================================================
// HANDLE PREFLIGHT
// ==================================================

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// ==================================================
// ONLY POST
// ==================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    echo json_encode([
        "success" => false,
        "message" => "Only POST method is allowed"
    ]);

    exit;
}

// ==================================================
// DATABASE
// ==================================================

require_once __DIR__ . "/../db.php";

// ==================================================
// LIVEKIT CONFIG
// ==================================================

// IMPORTANT:
// API Secret ko Flutter me kabhi mat rakhiye.

$LIVEKIT_API_KEY = (getenv("LIVEKIT_API_KEY") ?: "");

// YAHAN APNA ACTUAL LIVEKIT API SECRET DALIYE
$LIVEKIT_API_SECRET = (getenv("LIVEKIT_API_SECRET") ?: "");

// LiveKit Cloud URL
$LIVEKIT_URL = "https://mehnatse-95tntgg0.livekit.cloud";


// ==================================================
// GET REQUEST DATA
// ==================================================

$contentType = $_SERVER["CONTENT_TYPE"] ?? "";

$data = [];

if (stripos($contentType, "application/json") !== false) {

    $json = file_get_contents("php://input");

    $data = json_decode($json, true);

    if (!is_array($data)) {
        $data = [];
    }

} else {

    $data = $_POST;
}

// ==================================================
// GET VALUES
// ==================================================

$userId = (int)($data["user_id"] ?? 0);
$roomName = trim($data["room_name"] ?? "");

// ==================================================
// VALIDATION
// ==================================================

if ($userId <= 0) {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => "user_id is required"
    ]);

    exit;
}

if ($roomName === "") {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => "room_name is required"
    ]);

    exit;
}

// ==================================================
// CHECK USER
// ==================================================

$stmt = $conn->prepare("
    SELECT
        id,
        name,
        email,
        status
    FROM userregister
    WHERE id = ?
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

$stmt->bind_param("i", $userId);

$stmt->execute();

$result = $stmt->get_result();

$user = $result->fetch_assoc();

$stmt->close();

// ==================================================
// USER NOT FOUND
// ==================================================

if (!$user) {

    http_response_code(404);

    echo json_encode([
        "success" => false,
        "message" => "User not found"
    ]);

    exit;
}

// ==================================================
// CHECK USER STATUS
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
// LIVEKIT TOKEN GENERATOR
// ==================================================

function base64UrlEncode($data)
{
    return rtrim(
        strtr(
            base64_encode($data),
            "+/",
            "-_"
        ),
        "="
    );
}

// ==================================================
// TOKEN EXPIRATION
// ==================================================

// Token valid for 2 hours
$issuedAt = time();
$expiration = $issuedAt + (2 * 60 * 60);

// ==================================================
// LIVEKIT JWT HEADER
// ==================================================

$header = [
    "alg" => "HS256",
    "typ" => "JWT"
];

// ==================================================
// LIVEKIT VIDEO GRANT
// ==================================================

$videoGrant = [
    "roomJoin" => true,
    "room" => $roomName,
    "canPublish" => true,
    "canSubscribe" => true,
    "canPublishData" => true
];

// ==================================================
// JWT PAYLOAD
// ==================================================

$payload = [
    "iss" => $LIVEKIT_API_KEY,

    // Unique participant identity
    "sub" => "user_" . $userId,

    "name" => $user["name"],

    "iat" => $issuedAt,

    "exp" => $expiration,

    "video" => $videoGrant
];

// ==================================================
// ENCODE
// ==================================================

$headerEncoded = base64UrlEncode(
    json_encode($header)
);

$payloadEncoded = base64UrlEncode(
    json_encode($payload)
);

// ==================================================
// SIGN
// ==================================================

$signature = hash_hmac(
    "sha256",
    $headerEncoded . "." . $payloadEncoded,
    $LIVEKIT_API_SECRET,
    true
);

$signatureEncoded = base64UrlEncode($signature);

// ==================================================
// FINAL TOKEN
// ==================================================

$token =
    $headerEncoded .
    "." .
    $payloadEncoded .
    "." .
    $signatureEncoded;

// ==================================================
// SUCCESS RESPONSE
// ==================================================

http_response_code(200);

echo json_encode([
    "success" => true,
    "message" => "LiveKit token generated",

    "token" => $token,

    "livekit_url" => $LIVEKIT_URL,

    "room_name" => $roomName,

    "user" => [
        "id" => (int)$user["id"],
        "name" => $user["name"],
        "email" => $user["email"]
    ],

    "expires_at" => $expiration
]);

?>