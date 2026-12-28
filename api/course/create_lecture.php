
<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["success" => false, "message" => "POST only"]);
    exit;
}

require_once __DIR__ . "/../db.php";

$userId = (int)($_POST["user_id"] ?? 0);
$courseId = (int)($_POST["course_id"] ?? 0);
$sectionId = (int)($_POST["section_id"] ?? 0);
$title = trim($_POST["title"] ?? "");
$description = trim($_POST["description"] ?? "");
$type = $_POST["lecture_type"] ?? "";

if (
    $userId <= 0 || $courseId <= 0 || $sectionId <= 0 ||
    $title === "" || !in_array($type, ["recorded", "live"], true)
) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Required fields missing"]);
    exit;
}

if (strlen($title) > 255) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Title too long"]);
    exit;
}

// Teacher check
$stmt = $conn->prepare(
    "SELECT id FROM userregister
     WHERE id = ? AND user_type = 'teacher' AND status = 1 LIMIT 1"
);
$stmt->bind_param("i", $userId);
$stmt->execute();
$teacher = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$teacher) {
    http_response_code(403);
    echo json_encode(["success" => false, "message" => "Teacher account required"]);
    exit;
}

// Verify section belongs to selected course
$stmt = $conn->prepare(
    "SELECT id FROM course_sections WHERE id = ? AND course_id = ? LIMIT 1"
);
$stmt->bind_param("ii", $sectionId, $courseId);
$stmt->execute();
$section = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$section) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Section does not belong to this course"]);
    exit;
}

// Thumbnail is required
if (!isset($_FILES["thumbnail"]) || $_FILES["thumbnail"]["error"] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Please upload a thumbnail"]);
    exit;
}

$file = $_FILES["thumbnail"];

if ($file["size"] > 5 * 1024 * 1024) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Thumbnail must be under 5 MB"]);
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file["tmp_name"]);

$allowed = [
    "image/jpeg" => "jpg",
    "image/png" => "png",
    "image/webp" => "webp"
];

if (!isset($allowed[$mime])) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Only JPG, PNG and WEBP images allowed"]);
    exit;
}

$uploadDir = __DIR__ . "/../../uploads/lectures/";

if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Cannot create upload folder"]);
    exit;
}

$fileName = bin2hex(random_bytes(16)) . "." . $allowed[$mime];
$target = $uploadDir . $fileName;

if (!move_uploaded_file($file["tmp_name"], $target)) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Thumbnail upload failed"]);
    exit;
}

$thumbnailPath = "uploads/lectures/" . $fileName;

// Existing video_url is NOT NULL.
// Video is attached separately; pending is a placeholder, not a playable URL.
$videoUrl = "pending";

$stmt = $conn->prepare(
    "INSERT INTO course_lectures
     (section_id, title, video_url, duration, sort_order, status,
      description, thumbnail_url, lecture_type)
     VALUES (?, ?, ?, 0, 0, 'active', ?, ?, ?)"
);

if (!$stmt) {
    unlink($target);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database query preparation failed"]);
    exit;
}

$stmt->bind_param(
    "isssss",
    $sectionId,
    $title,
    $videoUrl,
    $description,
    $thumbnailPath,
    $type
);

if (!$stmt->execute()) {
    $error = $stmt->error;
    $stmt->close();
    unlink($target);
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Lecture save failed", "error" => $error]);
    exit;
}

$lectureId = $stmt->insert_id;
$stmt->close();

echo json_encode([
    "success" => true,
    "message" => "Lecture created successfully",
    "lecture_id" => $lectureId,
    "section_id" => $sectionId,
    "course_id" => $courseId,
    "title" => $title,
    "lecture_type" => $type,
    "thumbnail_url" => $thumbnailPath
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
