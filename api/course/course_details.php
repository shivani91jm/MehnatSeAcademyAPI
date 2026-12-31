<?php

header("Content-Type: application/json");

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

require_once __DIR__ . "/../db.php";


// =====================================================
// GET REQUEST DATA
// =====================================================

$data = json_decode(
    file_get_contents("php://input"),
    true
);

if (!is_array($data)) {
    $data = [];
}


// Support POST
if (empty($data)) {
    $data = $_POST;
}


// Support GET
if (empty($data)) {
    $data = $_GET;
}


// =====================================================
// GET IDs
// =====================================================

$user_id = isset($data['user_id'])
    ? (int)$data['user_id']
    : 0;

$course_id = isset($data['course_id'])
    ? (int)$data['course_id']
    : 0;


// =====================================================
// VALIDATION
// =====================================================

if ($user_id <= 0) {

    echo json_encode([
        "success" => false,
        "message" => "user_id is required"
    ]);

    exit;
}


if ($course_id <= 0) {

    echo json_encode([
        "success" => false,
        "message" => "course_id is required"
    ]);

    exit;
}


// =====================================================
// CHECK COURSE
// =====================================================

$course_sql = "
    SELECT
        id,
        title,
        full_description,
        image,
        price,
        status
    FROM courses
    WHERE id = ?
    LIMIT 1
";


$stmt = $conn->prepare($course_sql);

if (!$stmt) {

    echo json_encode([
        "success" => false,
        "message" => "Course query failed",
        "error" => $conn->error
    ]);

    exit;
}


$stmt->bind_param("i", $course_id);

$stmt->execute();

$result = $stmt->get_result();

$course = $result->fetch_assoc();

$stmt->close();


if (!$course) {

    echo json_encode([
        "success" => false,
        "message" => "Course not found"
    ]);

    exit;
}




$enrollment_sql = "
    SELECT
        id,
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


$stmt = $conn->prepare($enrollment_sql);

if (!$stmt) {

    echo json_encode([
        "success" => false,
        "message" => "Enrollment query failed",
        "error" => $conn->error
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

$enrollment = $result->fetch_assoc();

$stmt->close();


// =====================================================
// DEFAULT ACCESS VALUES
// =====================================================

$enrolled = false;
$expired = false;

$start_at = null;
$expires_at = null;

$remaining_seconds = 0;
$remaining_days = 0;


// =====================================================
// CHECK PAID + DURATION
// =====================================================

if ($enrollment) {

    if ($enrollment['purchase_status'] === 'paid') {

        // User purchased course
        $enrolled = true;


        // ---------------------------------------------
        // START DATE
        // ---------------------------------------------

        if (!empty($enrollment['start_at'])) {

            $start_at =
                $enrollment['start_at'];
        }


        // ---------------------------------------------
        // EXPIRY DATE
        // ---------------------------------------------

        if (!empty($enrollment['expires_at'])) {

            $expires_at =
                $enrollment['expires_at'];


            $expiry_timestamp =
                strtotime($expires_at);


            // -----------------------------------------
            // CHECK EXPIRED
            // -----------------------------------------

            if (
                $expiry_timestamp !== false &&
                $expiry_timestamp <= time()
            ) {

                $expired = true;
            }


            // -----------------------------------------
            // CURRENT REMAINING DURATION
            // -----------------------------------------

            if (
                $expiry_timestamp !== false &&
                $expiry_timestamp > time()
            ) {

                $remaining_seconds =
                    $expiry_timestamp - time();


                $remaining_days =
                    (int)ceil(
                        $remaining_seconds / 86400
                    );
            }
        }
    }
}


// =====================================================
// COURSE RESPONSE
// =====================================================

$course_data = [

    "id" =>
        (int)$course['id'],

    "title" =>
        $course['title'],

    "description" =>
        $course['full_description'] ?? null,

    "thumbnail" =>
        $course['image'] ?? null,

    "price" =>
        (float)$course['price'],


    // ---------------------------------------------
    // ACCESS
    // ---------------------------------------------

    "enrolled" =>
        $enrolled,

    "expired" =>
        $expired,


    // ---------------------------------------------
    // PURCHASE DATES
    // ---------------------------------------------

    "start_at" =>
        $start_at,

    "expires_at" =>
        $expires_at,


    // ---------------------------------------------
    // CURRENT REMAINING DURATION
    // ---------------------------------------------

    "remaining_days" =>
        $remaining_days,

    "remaining_seconds" =>
        $remaining_seconds,


    // ---------------------------------------------
    // CONTENT
    // ---------------------------------------------

    "sections" => []

];


// =====================================================
// IMPORTANT
// =====================================================
// If user has NOT purchased OR course is expired,
// don't return sections / lectures / video URLs.
// =====================================================

if (!$enrolled || $expired) {

    echo json_encode(

        [
            "success" => true,
            "course" => $course_data
        ],

        JSON_UNESCAPED_SLASHES |
        JSON_UNESCAPED_UNICODE

    );

    exit;
}


// =====================================================
// GET SECTIONS
// =====================================================

$section_sql = "
    SELECT
        id,
        title,
        sort_order
    FROM course_sections
    WHERE course_id = ?
    ORDER BY sort_order ASC, id ASC
";


$stmt = $conn->prepare($section_sql);

if (!$stmt) {

    echo json_encode([
        "success" => false,
        "message" => "Section query failed",
        "error" => $conn->error
    ]);

    exit;
}


$stmt->bind_param(
    "i",
    $course_id
);

$stmt->execute();

$section_result =
    $stmt->get_result();


// =====================================================
// LOOP SECTIONS
// =====================================================

while (
    $section =
    $section_result->fetch_assoc()
) {


    // =================================================
    // SECTION DATA
    // =================================================

    $section_data = [

        "id" =>
            (int)$section['id'],

        "title" =>
            $section['title'],

        "lectures" => []

    ];


    // =================================================
    // GET LECTURES
    // =================================================

    // $lecture_sql = "
    //     SELECT

    //         l.id,
    //         l.title,
    //         l.video_url,
    //         l.duration,

    //         COALESCE(
    //             lp.completed,
    //             0
    //         ) AS completed,

    //         COALESCE(
    //             lp.watched_seconds,
    //             0
    //         ) AS watched_seconds

    //     FROM course_lectures l

    //     LEFT JOIN lecture_progress lp

    //         ON lp.lecture_id = l.id

    //         AND lp.user_id = ?

    //     WHERE l.section_id = ?

    //       AND l.status = 'active'

    //     ORDER BY
    //         l.sort_order ASC,
    //         l.id ASC
    // ";
$lecture_sql = "
    SELECT
        l.id,
        l.title,
        l.video_url,
        l.pdf_url,
        l.duration,

        COALESCE(lp.completed, 0) AS completed,
        COALESCE(lp.watched_seconds, 0) AS watched_seconds,

        lr.id AS recording_id,
        lr.egress_id,
        lr.room_name,
        lr.video_url AS recording_url,
        lr.hls_live_url,
        lr.hls_archive_url,
        lr.status AS recording_status

    FROM course_lectures l

    LEFT JOIN lecture_progress lp
        ON lp.lecture_id = l.id
        AND lp.user_id = ?

    LEFT JOIN live_recordings lr
        ON lr.id = (
            SELECT MAX(lr2.id)
            FROM live_recordings lr2
            WHERE lr2.lecture_id = l.id
        )

    WHERE l.section_id = ?
      AND l.status = 'active'

    ORDER BY l.sort_order ASC, l.id ASC
";

    $lecture_stmt =
        $conn->prepare($lecture_sql);


    if (!$lecture_stmt) {

        echo json_encode([
            "success" => false,
            "message" => "Lecture query failed",
            "error" => $conn->error
        ]);

        exit;
    }


    $lecture_stmt->bind_param(
        "ii",
        $user_id,
        $section['id']
    );


    $lecture_stmt->execute();


    $lecture_result =
        $lecture_stmt->get_result();


    // =================================================
    // LOOP LECTURES
    // =================================================

    while (
        $lecture =
        $lecture_result->fetch_assoc()
    ) {


        $section_data['lectures'][] = [

    "id" => (int)$lecture['id'],
    "title" => $lecture['title'],

    "video_url" => $lecture['video_url'],
    "pdf_url" => $lecture['pdf_url'] ?? null,

    "recording_id" => $lecture['recording_id'],
    "egress_id" => $lecture['egress_id'],
    "room_name" => $lecture['room_name'],

    "recording_url" => $lecture['recording_url'],
    "hls_live_url" => $lecture['hls_live_url'],
    "hls_archive_url" => $lecture['hls_archive_url'],

    "recording_status" => $lecture['recording_status'],

    "duration" => (int)$lecture['duration'],
    "completed" => (bool)$lecture['completed'],
    "watched_seconds" => (int)$lecture['watched_seconds']
];
    }


    $lecture_stmt->close();


    // =================================================
    // ADD SECTION
    // =================================================

    $course_data['sections'][] =
        $section_data;
}


$stmt->close();


// =====================================================
// FINAL RESPONSE
// =====================================================

echo json_encode(

    [
        "success" => true,

        "course" => $course_data
    ],

    JSON_UNESCAPED_SLASHES |
    JSON_UNESCAPED_UNICODE

);

?>