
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

$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) $data = $_POST;

$userId = (int)($data["user_id"] ?? 0);
$courseId = (int)($data["course_id"] ?? 0);

if ($userId <= 0 || $courseId <= 0) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "user_id and course_id required"]);
    exit;
}

// Teacher account check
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
    echo json_encode(["success" => false, "message" => "Active teacher account required"]);
    exit;
}

// Course check
$stmt = $conn->prepare("SELECT id FROM courses WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $courseId);
$stmt->execute();
$course = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$course) {
    http_response_code(404);
    echo json_encode(["success" => false, "message" => "Course not found"]);
    exit;
}

// Sections belonging to this course
$stmt = $conn->prepare(
    "SELECT id, title FROM course_sections
     WHERE course_id = ?
     ORDER BY sort_order ASC, id ASC"
);
$stmt->bind_param("i", $courseId);
$stmt->execute();

$result = $stmt->get_result();
$sections = [];

while ($row = $result->fetch_assoc()) {
    $sections[] = [
        "id" => (int)$row["id"],
        "title" => $row["title"]
    ];
}

$stmt->close();

echo json_encode([
    "success" => true,
    "sections" => $sections
], JSON_UNESCAPED_UNICODE);
?>
