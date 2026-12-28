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

// Only POST allowed
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method");
}

// Get data
$email = $_POST['email'] ?? '';
$password = $_POST['password'] ?? '';

// Validate
if (empty($email) || empty($password)) {
    response(false, "Email and Password are required");
}

// Prepare query
$stmt = $conn->prepare("SELECT id, email, password FROM login WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();

$result = $stmt->get_result();

// Check user
if ($result->num_rows === 0) {
    response(false, "User not found");
}

$user = $result->fetch_assoc();

// 🔥 Plain text password check
if ($password !== $user['password']) {
    response(false, "Invalid password");
}

// Remove password from response
unset($user['password']);

// Success
response(true, "Login successful", $user);
?>