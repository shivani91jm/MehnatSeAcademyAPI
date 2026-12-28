<?php
include 'db.php';

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Content-Type: application/json");

function response($status, $message) {
    echo json_encode(["status"=>$status,"message"=>$message]);
    exit;
}

if (empty($_POST['id'])) {
    response(false, "Service ID required");
}

$id = $_POST['id'];
$title = $_POST['title'] ?? '';
$category = $_POST['category'] ?? '';
$short = $_POST['short_description'] ?? '';
$full = $_POST['full_description'] ?? '';

$uploadDir = __DIR__ . "/uploads/";
$image = null;

// Upload new image (optional)
if (!empty($_FILES['image']['name'])) {
    $fileName = time() . "_" . $_FILES['image']['name'];
    move_uploaded_file($_FILES['image']['tmp_name'], $uploadDir . $fileName);
    $image = "uploads/" . $fileName;
}

// Build dynamic query
$query = "UPDATE services SET category=?, title=?, short_description=?, full_description=?";
$params = [$category, $title, $short, $full];
$types = "ssss";

if ($image) {
    $query .= ", image=?";
    $params[] = $image;
    $types .= "s";
}

$query .= " WHERE id=?";
$params[] = $id;
$types .= "i";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);

if ($stmt->execute()) {
    response(true, "Service updated successfully");
} else {
    response(false, $stmt->error);
}
?>