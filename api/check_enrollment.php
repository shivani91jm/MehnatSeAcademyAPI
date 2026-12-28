<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

require_once __DIR__ . "/db.php";

$data = json_decode(
    file_get_contents("php://input"),
    true
);

$user_id = isset($data['user_id'])
    ? intval($data['user_id'])
    : 0;

$course_id = isset($data['course_id'])
    ? intval($data['course_id'])
    : 0;


// ======================================
// VALIDATION
// ======================================

if ($user_id <= 0 || $course_id <= 0) {

    echo json_encode([
        "success" => false,
        "message" => "user_id and course_id are required"
    ]);

    exit;
}


// ======================================
// CHECK ENROLLMENT
// ======================================

$sql = "
    SELECT
        id,
        user_id,
        course_id,
        purchase_status,
        purchased_at,
        start_at,
        expires_at
    FROM course_enrollments
    WHERE user_id = ?
    AND course_id = ?
    ORDER BY id DESC
    LIMIT 1
";

$stmt = $conn->prepare($sql);

if (!$stmt) {

    echo json_encode([
        "success" => false,
        "message" => "Database query preparation failed"
    ]);

    exit;
}

$stmt->bind_param(
    "ii",
    $user_id,
    $course_id
);

$stmt->execute();

$result = $stmt->get_result();


// ======================================
// COURSE NOT PURCHASED
// ======================================

if ($result->num_rows === 0) {

    echo json_encode([
        "success" => true,
        "enrolled" => false,
        "expired" => false,
        "message" => "Course not purchased"
    ]);

    exit;
}


$enrollment = $result->fetch_assoc();


// ======================================
// CHECK EXPIRY
// ======================================

if (
    $enrollment['purchase_status'] === 'paid'
    &&
    $enrollment['expires_at'] !== null
    &&
    strtotime($enrollment['expires_at']) <= time()
) {

    $updateSql = "
        UPDATE course_enrollments
        SET purchase_status = 'expired'
        WHERE id = ?
    ";

    $updateStmt = $conn->prepare($updateSql);

    if ($updateStmt) {

        $updateStmt->bind_param(
            "i",
            $enrollment['id']
        );

        $updateStmt->execute();

        $updateStmt->close();
    }


    echo json_encode([
        "success" => true,
        "enrolled" => false,
        "expired" => true,
        "status" => "expired",
        "message" => "Course has expired"
    ]);

    exit;
}


// ======================================
// ACTIVE COURSE
// ======================================

if ($enrollment['purchase_status'] === 'paid') {

    echo json_encode([
        "success" => true,
        "enrolled" => true,
        "expired" => false,
        "status" => "paid",
        "message" => "Course is active",
        "data" => $enrollment
    ]);

    exit;
}


// ======================================
// OTHER STATUS
// ======================================

echo json_encode([
    "success" => true,
    "enrolled" => false,
    "expired" => false,
    "status" => $enrollment['purchase_status'],
    "message" => "Course is not active"
]);

$stmt->close();
$conn->close();