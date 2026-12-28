<?php
include 'db.php';

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Content-Type: application/json");

function response($status, $message, $data = []) {
    echo json_encode([
        "status" => $status,
        "message" => $message,
        "data" => $data
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method");
}

// Required fields
if (empty($_POST['title']) || empty($_POST['category'])) {
    response(false, "Title and Category are required");
}

$title = mysqli_real_escape_string($conn, $_POST['title']);
$category = mysqli_real_escape_string($conn, $_POST['category']);
$short = mysqli_real_escape_string($conn, $_POST['short_description'] ?? '');
$full = mysqli_real_escape_string($conn, $_POST['full_description'] ?? '');

// Upload folder
$uploadDir = __DIR__ . "/uploads/";
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

function uploadFile($key, $uploadDir) {
    if (!empty($_FILES[$key]['name'])) {
        $fileName = time() . "_" . basename($_FILES[$key]['name']);
        $path = $uploadDir . $fileName;

        if (move_uploaded_file($_FILES[$key]['tmp_name'], $path)) {
            return "uploads/" . $fileName;
        }
    }
    return null;
}

$image = uploadFile('image', $uploadDir);

$stmt = $conn->prepare("
    INSERT INTO services (category, title, short_description, full_description, image)
    VALUES (?, ?, ?, ?, ?)
");

$stmt->bind_param("sssss", $category, $title, $short, $full, $image);

if ($stmt->execute()) {
    response(true, "Service added successfully");
} else {
    response(false, $stmt->error);
}
?>