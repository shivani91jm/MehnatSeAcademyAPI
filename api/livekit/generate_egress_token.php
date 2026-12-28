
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

$apiKey = (getenv("LIVEKIT_API_KEY") ?: "");
$apiSecret = (getenv("LIVEKIT_API_SECRET") ?: "");



function base64UrlEncode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

$header = [
    "alg" => "HS256",
    "typ" => "JWT"
];

$payload = [
    "iss" => $apiKey,
    "sub" => "mehnatse-server",
    "nbf" => time() - 5,
    "exp" => time() + 3600,
    "video" => [
        "roomRecord" => true
    ]
];

$headerEncoded = base64UrlEncode(json_encode($header));
$payloadEncoded = base64UrlEncode(json_encode($payload));

$signature = hash_hmac(
    "sha256",
    $headerEncoded . "." . $payloadEncoded,
    $apiSecret,
    true
);

$signatureEncoded = base64UrlEncode($signature);

$jwt = $headerEncoded . "." . $payloadEncoded . "." . $signatureEncoded;

header("Content-Type: text/plain");

echo $jwt;

?>
