<?php
include "db.php";

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Content-Type: application/json");

// Create uploads folder if not exists
$uploadDir = "uploads/";
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

// Required fields
$category = $_POST['category'] ?? null;
$title = $_POST['title'] ?? null;

// Optional fields
$short_description = $_POST['short_description'] ?? null;
$full_description = $_POST['full_description'] ?? null;
$teacher_name = $_POST['teacher_name'] ?? null;
$last_updated = $_POST['last_updated'] ?? null;
$review_start = $_POST['review_start'] ?? null;
$price = $_POST['price'] ?? null;

// Validate required
if (!$category || !$title) {
    http_response_code(400);
    echo json_encode(["message" => "Category and title are required"]);
    exit;
}

// Image upload (optional)
$imageName = null;
if (isset($_FILES['image']) && $_FILES['image']['name'] != "") {
    $file = $_FILES['image'];

    // Validate image type (optional but recommended)
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
    if (!in_array($file['type'], $allowedTypes)) {
        http_response_code(400);
        echo json_encode(["error" => "Invalid image type"]);
        exit;
    }

    $imageName = time() . "_" . basename($file["name"]);
    $targetFile = $uploadDir . $imageName;

    if (!move_uploaded_file($file["tmp_name"], $targetFile)) {
        http_response_code(500);
        echo json_encode(["error" => "Image upload failed"]);
        exit;
    }
}

// Prepare Insert with image field
$sql = "INSERT INTO courses 
    (category, title, short_description, full_description, teacher_name, last_updated, review_start, price, image)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

$stmt = $conn->prepare($sql);

$stmt->bind_param(
    "sssssssss",
    $category,
    $title,
    $short_description,
    $full_description,
    $teacher_name,
    $last_updated,
    $review_start,
    $price,
    $imageName
);

if ($stmt->execute()) {
    echo json_encode([
        "message" => "Course added successfully",
        "courseId" => $stmt->insert_id,
        "image" => $imageName ? $uploadDir . $imageName : null
    ]);
} else {
    http_response_code(500);
    echo json_encode(["error" => $stmt->error]);
}
?>