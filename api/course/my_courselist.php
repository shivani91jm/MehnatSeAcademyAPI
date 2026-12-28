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


// POST
if (empty($data)) {
    $data = $_POST;
}


// GET
if (empty($data)) {
    $data = $_GET;
}


// =====================================================
// USER ID
// =====================================================

$user_id = isset($data['user_id'])
    ? (int)$data['user_id']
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


// =====================================================
// GET PURCHASED COURSES
// =====================================================

$sql = "
    SELECT

        ce.id AS enrollment_id,

        ce.user_id,
        ce.course_id,

        ce.purchase_status,
        ce.purchased_at,
        ce.start_at,
        ce.expires_at,

        c.title,
        c.full_description,
        c.image,
        c.price,
        c.status

    FROM course_enrollments ce

    INNER JOIN courses c
        ON c.id = ce.course_id

    WHERE ce.user_id = ?

      AND ce.purchase_status = 'paid'

    ORDER BY ce.id DESC
";


$stmt = $conn->prepare($sql);

if (!$stmt) {

    echo json_encode([
        "success" => false,
        "message" => "Course query failed",
        "error" => $conn->error
    ]);

    exit;
}


$stmt->bind_param(
    "i",
    $user_id
);


$stmt->execute();


$result = $stmt->get_result();


// =====================================================
// COURSE LIST
// =====================================================

$courses = [];


// =====================================================
// LOOP COURSES
// =====================================================

while ($course = $result->fetch_assoc()) {

    $course_id =
        (int)$course['course_id'];


    // =================================================
    // EXPIRY
    // =================================================

    $expired = false;

    $remaining_seconds = 0;
    $remaining_days = 0;


    if (!empty($course['expires_at'])) {

        $expiry_timestamp =
            strtotime($course['expires_at']);


        if (
            $expiry_timestamp !== false &&
            $expiry_timestamp <= time()
        ) {

            $expired = true;
        }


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


    // =================================================
    // COURSE DATA
    // =================================================

    $course_data = [

        "id" =>
            $course_id,

        "title" =>
            $course['title'],

        "description" =>
            $course['full_description'] ?? null,

        "image" =>
            $course['image'] ?? null,

        "price" =>
            (float)$course['price'],


        // ---------------------------------------------
        // PURCHASE
        // ---------------------------------------------

        "purchase_status" =>
            $course['purchase_status'],

        "purchased_at" =>
            $course['purchased_at'],

        "start_at" =>
            $course['start_at'],

        "expires_at" =>
            $course['expires_at'],


        // ---------------------------------------------
        // ACCESS
        // ---------------------------------------------

        "enrolled" =>
            true,

        "expired" =>
            $expired,

        "remaining_days" =>
            $remaining_days,

        "remaining_seconds" =>
            $remaining_seconds,


        // ---------------------------------------------
        // SECTIONS
        // ---------------------------------------------

        "sections" => []

    ];


    // =================================================
    // ONLY GIVE VIDEO IF NOT EXPIRED
    // =================================================

    if (!$expired) {


        // =============================================
        // GET SECTIONS
        // =============================================

        $section_sql = "

            SELECT

                id,
                title,
                sort_order

            FROM course_sections

            WHERE course_id = ?

            ORDER BY
                sort_order ASC,
                id ASC
        ";


        $section_stmt =
            $conn->prepare($section_sql);


        if (!$section_stmt) {

            echo json_encode([
                "success" => false,
                "message" => "Section query failed",
                "error" => $conn->error
            ]);

            exit;
        }


        $section_stmt->bind_param(
            "i",
            $course_id
        );


        $section_stmt->execute();


        $section_result =
            $section_stmt->get_result();


        // =============================================
        // SECTION LOOP
        // =============================================

        while (
            $section =
            $section_result->fetch_assoc()
        ) {


            $section_data = [

                "id" =>
                    (int)$section['id'],

                "title" =>
                    $section['title'],

                "lectures" => []

            ];


            // =========================================
            // GET LECTURES
            // =========================================

            $lecture_sql = "

                SELECT

                    l.id,
                    l.title,
                    l.video_url,
                    l.duration,

                    COALESCE(
                        lp.completed,
                        0
                    ) AS completed,

                    COALESCE(
                        lp.watched_seconds,
                        0
                    ) AS watched_seconds

                FROM course_lectures l

                LEFT JOIN lecture_progress lp

                    ON lp.lecture_id = l.id

                    AND lp.user_id = ?

                WHERE l.section_id = ?

                  AND l.status = 'active'

                ORDER BY

                    l.sort_order ASC,
                    l.id ASC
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


            // =========================================
            // LECTURE LOOP
            // =========================================

            while (
                $lecture =
                $lecture_result->fetch_assoc()
            ) {


                $section_data['lectures'][] = [

                    "id" =>
                        (int)$lecture['id'],

                    "title" =>
                        $lecture['title'],

                    "video_url" =>
                        $lecture['video_url'],

                    "duration" =>
                        (int)$lecture['duration'],

                    "completed" =>
                        (bool)$lecture['completed'],

                    "watched_seconds" =>
                        (int)$lecture['watched_seconds']

                ];
            }


            $lecture_stmt->close();


            // =========================================
            // ADD SECTION
            // =========================================

            $course_data['sections'][] =
                $section_data;
        }


        $section_stmt->close();
    }


    // =================================================
    // ADD COURSE
    // =================================================

    $courses[] =
        $course_data;
}


$stmt->close();


// =====================================================
// FINAL RESPONSE
// =====================================================

echo json_encode(

    [
        "success" => true,

        "user_id" => $user_id,

        "total_courses" =>
            count($courses),

        "courses" =>
            $courses
    ],

    JSON_UNESCAPED_SLASHES |
    JSON_UNESCAPED_UNICODE

);

?>