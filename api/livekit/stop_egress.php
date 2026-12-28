
<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Only POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Only POST method is allowed"
    ]);
    exit;
}

// Database
require_once __DIR__ . "/../db.php";



$LIVEKIT_API_KEY = (getenv("LIVEKIT_API_KEY") ?: "");

$LIVEKIT_API_SECRET = (getenv("LIVEKIT_API_SECRET") ?: "");




$LIVEKIT_URL = "https://mehnatse-95tntgg0.livekit.cloud";


// ==========================================
// GET REQUEST DATA
// ==========================================

$contentType = $_SERVER["CONTENT_TYPE"] ?? "";

if (stripos($contentType, "application/json") !== false) {
    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) {
        $data = [];
    }
} else {
    $data = $_POST;
}

$egressId = trim($data["egress_id"] ?? "");

// Validate
if ($egressId === "") {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "egress_id is required"
    ]);
    exit;
}

// ==========================================
// BASE64 URL ENCODE
// ==========================================

function base64UrlEncode($data)
{
    return rtrim(
        strtr(base64_encode($data), "+/", "-_"),
        "="
    );
}

// ==========================================
// GENERATE EGRESS TOKEN
// ==========================================

$issuedAt = time();
$expiration = $issuedAt + 3600;

$header = [
    "alg" => "HS256",
    "typ" => "JWT"
];

$payload = [
    "iss" => $LIVEKIT_API_KEY,
    "sub" => "mehnatse-egress-stop",
    "iat" => $issuedAt,
    "exp" => $expiration,
    "video" => [
        "roomRecord" => true
    ]
];

$headerEncoded = base64UrlEncode(json_encode($header));
$payloadEncoded = base64UrlEncode(json_encode($payload));

$signature = hash_hmac(
    "sha256",
    $headerEncoded . "." . $payloadEncoded,
    $LIVEKIT_API_SECRET,
    true
);

$signatureEncoded = base64UrlEncode($signature);

$egressToken =
    $headerEncoded . "." .
    $payloadEncoded . "." .
    $signatureEncoded;

// ==========================================
// LIVEKIT STOP EGRESS API
// ==========================================

$egressUrl =
    rtrim($LIVEKIT_URL, "/") .
    "/twirp/livekit.Egress/StopEgress";

$requestBody = [
    "egress_id" => $egressId
];

// ==========================================
// CURL REQUEST
// ==========================================

$ch = curl_init($egressUrl);

curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        "Authorization: Bearer " . $egressToken,
        "Content-Type: application/json"
    ],
    CURLOPT_POSTFIELDS => json_encode($requestBody),
    CURLOPT_TIMEOUT => 60
]);

$response = curl_exec($ch);

$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);

curl_close($ch);

// ==========================================
// CURL ERROR
// ==========================================

if ($response === false) {
    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Unable to connect to LiveKit",
        "error" => $curlError
    ]);

    exit;
}

// ==========================================
// DECODE RESPONSE
// ==========================================

$livekitResponse = json_decode($response, true);

// ==========================================
// LIVEKIT ERROR
// ==========================================

if ($httpCode < 200 || $httpCode >= 300) {
    http_response_code($httpCode);

    echo json_encode([
        "success" => false,
        "message" => "LiveKit Egress stop failed",
        "http_code" => $httpCode,
        "livekit_response" => $livekitResponse
    ]);

    exit;
}

// ==========================================
// SUCCESS
// ==========================================

http_response_code(200);

echo json_encode([
    "success" => true,
    "message" => "Egress stop request successful",
    "egress_id" => $livekitResponse["egress_id"] ?? $egressId,
    "status" => $livekitResponse["status"] ?? null,
    "livekit_response" => $livekitResponse
]);

?>
