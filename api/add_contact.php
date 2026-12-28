<?php
include "db.php";

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Read JSON input
$json = file_get_contents('php://input');
$data = json_decode($json, true);

// If JSON decoding failed, try $_POST as fallback
if (!$data) {
    $data = $_POST;
}

// Validate
if (
    empty($data['name']) ||
    empty($data['email']) ||
    empty($data['message'])
) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Required fields missing"]);
    exit;
}

// Prepare statement (secure)
$stmt = $conn->prepare("INSERT INTO contact_messages (name, email, phone, message) VALUES (?, ?, ?, ?)");

if (!$stmt) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Database prepare failed: " . $conn->error]);
    exit;
}

$stmt->bind_param(
    "ssss",
    $data['name'],
    $data['email'],
    $data['phone'],
    $data['message']
);

if ($stmt->execute()) {
    echo json_encode([
        "status" => "success",
        "message" => "Contact saved successfully"
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Database error: " . $stmt->error
    ]);
}

$stmt->close();
$conn->close();
?>