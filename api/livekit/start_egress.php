
<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// ==================================================
// PREFLIGHT
// ==================================================

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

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

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Database connection not available"
    ]);
    exit;
}

// ==================================================
// LIVEKIT CONFIG
// IMPORTANT: USE NEW ROTATED CREDENTIALS
// ==================================================


$LIVEKIT_API_KEY = "APIhfnENMTyh8r4";

$LIVEKIT_API_SECRET = "gjwwNbvmLMOtNjRz8vEB3GFIFU44KwutexLX38xZg8U";




$LIVEKIT_URL = "https://mehnatse-95tntgg0.livekit.cloud";


// ==================================================
// CLOUDFLARE R2 CONFIG
// ==================================================

$R2_ACCESS_KEY = "abd4e4646661ea2147e0d46a3a12a1ba";

$R2_SECRET_KEY = "bbbafab6482bd4d900ecaba60d7b29b6c274d752c03e1e013eeb99c6f67b2070";

$R2_BUCKET =  "mehnat-bucket";

$R2_ENDPOINT = "https://2b87f02def0922fcb6b2deed25b6286c.r2.cloudflarestorage.com";


$R2_REGION = "auto";

// Your R2 Public Development URL from your screenshot
$R2_PUBLIC_BASE_URL =
    "https://pub-d5f78650191247018c388a26f484786c.r2.dev";

// ==================================================
// CHECK CONFIG
// ==================================================

if (
    strpos($LIVEKIT_API_KEY, "PUT_YOUR_") === 0 ||
    strpos($LIVEKIT_API_SECRET, "PUT_YOUR_") === 0 ||
    strpos($R2_ACCESS_KEY, "PUT_YOUR_") === 0 ||
    strpos($R2_SECRET_KEY, "PUT_YOUR_") === 0
) {
    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Please configure your new LiveKit and R2 credentials"
    ]);

    exit;
}

// ==================================================
// GET REQUEST DATA
// ==================================================

$contentType = $_SERVER["CONTENT_TYPE"] ?? "";

if (stripos($contentType, "application/json") !== false) {

    $data = json_decode(file_get_contents("php://input"), true);

    if (!is_array($data)) {
        $data = [];
    }

} else {

    $data = $_POST;
}

// ==================================================
// REQUEST VALUES
// ==================================================

$userId = (int)($data["user_id"] ?? 0);

$courseId = (int)($data["course_id"] ?? 0);

$sectionId = (int)($data["section_id"] ?? 0);

$lectureId = (int)($data["lecture_id"] ?? 0);

$roomName = trim($data["room_name"] ?? "");

$title = trim($data["title"] ?? "");

// ==================================================
// VALIDATION
// ==================================================

if (
    $userId <= 0 ||
    $courseId <= 0 ||
    $sectionId <= 0 ||
    $lectureId <= 0 ||
    $roomName === "" ||
    $title === ""
) {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => "Required fields are missing",
        "required_fields" => [
            "user_id",
            "course_id",
            "section_id",
            "lecture_id",
            "room_name",
            "title"
        ]
    ]);

    exit;
}

if (
    strlen($roomName) > 150 ||
    !preg_match('/^[A-Za-z0-9_-]+$/', $roomName)
) {
    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => "Invalid room_name"
    ]);

    exit;
}

if (strlen($title) > 255) {
    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => "Title must not exceed 255 characters"
    ]);

    exit;
}

// ==================================================
// CHECK TEACHER
// ==================================================

$stmt = $conn->prepare("
    SELECT id, name, email, status
    FROM userregister
    WHERE id = ?
    LIMIT 1
");

if (!$stmt) {
    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "User query preparation failed"
    ]);

    exit;
}

$stmt->bind_param("i", $userId);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();

$stmt->close();

if (!$user) {
    http_response_code(404);

    echo json_encode([
        "success" => false,
        "message" => "User not found"
    ]);

    exit;
}

if ((int)$user["status"] !== 1) {
    http_response_code(403);

    echo json_encode([
        "success" => false,
        "message" => "Your account is inactive"
    ]);

    exit;
}

// ==================================================
// PREVENT DUPLICATE ACTIVE RECORDING
// ==================================================

$stmt = $conn->prepare("
    SELECT id
    FROM live_recordings
    WHERE room_name = ?
      AND status IN ('recording', 'processing')
    LIMIT 1
");

$stmt->bind_param("s", $roomName);
$stmt->execute();

$activeResult = $stmt->get_result();
$activeRecording = $activeResult->fetch_assoc();

$stmt->close();

if ($activeRecording) {
    http_response_code(409);

    echo json_encode([
        "success" => false,
        "message" => "A recording is already active for this room",
        "recording_id" => $activeRecording["id"]
    ]);

    exit;
}

// ==================================================
// BASE64 URL ENCODE
// ==================================================

function base64UrlEncode($data)
{
    return rtrim(
        strtr(base64_encode($data), "+/", "-_"),
        "="
    );
}

// ==================================================
// GENERATE LIVEKIT EGRESS JWT
// ==================================================

$issuedAt = time();

$expiration = $issuedAt + 3600;

$header = [
    "alg" => "HS256",
    "typ" => "JWT"
];

$payload = [
    "iss" => $LIVEKIT_API_KEY,
    "sub" => "mehnatse-egress-" . $userId,
    "iat" => $issuedAt,
    "exp" => $expiration,
    "video" => [
        "roomRecord" => true
    ]
];

$headerEncoded = base64UrlEncode(
    json_encode($header)
);

$payloadEncoded = base64UrlEncode(
    json_encode($payload)
);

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

// ==================================================
// FILE PATHS
// ==================================================

$filePath =
    "recordings/" .
    $roomName .
    "/" .
    $roomName .
    "-{time}.mp4";

$hlsFolder =
    "recordings/" . $roomName . "/hls/";

$hlsFilenamePrefix =
    $hlsFolder . $roomName;

$hlsPlaylistName =
    $hlsFolder . $roomName . ".m3u8";

$hlsLivePlaylistName =
    $hlsFolder . $roomName . "-live.m3u8";

// ==================================================
// PUBLIC HLS URLS
// ==================================================

$publicBase = rtrim($R2_PUBLIC_BASE_URL, "/");

$hlsLiveUrl =
    $publicBase . "/" . $hlsLivePlaylistName;

$hlsArchiveUrl =
    $publicBase . "/" . $hlsPlaylistName;

// ==================================================
// LIVEKIT START EGRESS URL
// ==================================================

$egressUrl =
    rtrim($LIVEKIT_URL, "/") .
    "/twirp/livekit.Egress/StartEgress";

// ==================================================
// START EGRESS REQUEST
// ==================================================

$requestBody = [

    "room_name" => $roomName,

    "template" => [
        "layout" => "speaker"
    ],

    "preset" => "H264_720P_30",

    "outputs" => [

        // ------------------------------------------
        // MP4 OUTPUT
        // ------------------------------------------

        [
            "file" => [
                "file_type" => "MP4",
                "filepath" => $filePath,
                "disable_manifest" => false
            ]
        ],

        // ------------------------------------------
        // HLS OUTPUT
        // ------------------------------------------

        [
            "segments" => [
                "filename_prefix" => $hlsFilenamePrefix,
                "playlist_name" => $hlsPlaylistName,
                "live_playlist_name" => $hlsLivePlaylistName,
                "segment_duration" => 2
            ]
        ]

    ],

    // ----------------------------------------------
    // R2 STORAGE
    // ----------------------------------------------

    "storage" => [

        "s3" => [

            "access_key" => $R2_ACCESS_KEY,

            "secret" => $R2_SECRET_KEY,

            "region" => $R2_REGION,

            "bucket" => $R2_BUCKET,

            "endpoint" => $R2_ENDPOINT,

            "force_path_style" => true

        ]

    ]

];

// ==================================================
// CURL REQUEST
// ==================================================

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

$httpCode = curl_getinfo(
    $ch,
    CURLINFO_HTTP_CODE
);

$curlError = curl_error($ch);

curl_close($ch);

// ==================================================
// CURL ERROR
// ==================================================

if ($response === false) {

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Unable to connect to LiveKit",
        "error" => $curlError
    ]);

    exit;
}

// ==================================================
// LIVEKIT RESPONSE
// ==================================================

$livekitResponse = json_decode($response, true);

if (
    $httpCode < 200 ||
    $httpCode >= 300 ||
    empty($livekitResponse["egress_id"])
) {

    http_response_code(500);

    echo json_encode([

        "success" => false,

        "message" => "LiveKit Egress start failed",

        "http_code" => $httpCode,

        "livekit_response" => $livekitResponse

    ]);

    exit;
}

// ==================================================
// GET EGRESS ID
// ==================================================

$egressId = $livekitResponse["egress_id"];

// ==================================================
// SAVE RECORDING IN DATABASE
// ==================================================

$stmt = $conn->prepare("

    INSERT INTO live_recordings (

        course_id,
        section_id,
        lecture_id,
        egress_id,
        room_name,
        title,
        video_url,
        object_key,
        duration_seconds,
        file_size_bytes,
        status,
        hls_live_url,
        hls_archive_url,
        started_at,
        ended_at

    )

    VALUES (

        ?, ?, ?, ?, ?, ?,
        NULL, ?,
        0, 0,
        'recording',
        ?, ?,
        NOW(),
        NULL

    )

");

if (!$stmt) {

    http_response_code(500);

    echo json_encode([

        "success" => false,

        "message" => "Recording started but database query preparation failed",

        "egress_id" => $egressId,

        "error" => $conn->error

    ]);

    exit;
}

$stmt->bind_param(

    "iiissssss",

    $courseId,
    $sectionId,
    $lectureId,
    $egressId,
    $roomName,
    $title,
    $filePath,
    $hlsLiveUrl,
    $hlsArchiveUrl

);

if (!$stmt->execute()) {

    $dbError = $stmt->error;

    $stmt->close();

    http_response_code(500);

    echo json_encode([

        "success" => false,

        "message" => "Egress started but database insert failed. Stop this Egress manually.",

        "egress_id" => $egressId,

        "database_error" => $dbError

    ]);

    exit;
}

$recordingId = $stmt->insert_id;

$stmt->close();

// ==================================================
// SUCCESS RESPONSE
// ==================================================

http_response_code(200);

echo json_encode([

    "success" => true,

    "message" => "Live recording started successfully",

    "recording_id" => $recordingId,

    "egress_id" => $egressId,

    "room_name" => $roomName,

    "recording_status" => "recording",

    "hls_live_url" => $hlsLiveUrl,

    "hls_archive_url" => $hlsArchiveUrl,

    "mp4_url" => null,

    "recording_path" => $filePath,

    "livekit_status" => $livekitResponse["status"] ?? null

]);

?>
