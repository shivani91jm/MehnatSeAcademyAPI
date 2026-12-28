<?php

header("Content-Type: application/json");

require_once "../db.php";
require_once "auth_middleware.php";

$user = requireAuth($conn);


// Increment session version.
// Current token immediately becomes invalid.

$stmt = $conn->prepare("
    UPDATE userregister
    SET session_version = session_version + 1
    WHERE id = ?
");

$userId = (int)$user["id"];

$stmt->bind_param(
    "i",
    $userId
);

$stmt->execute();

$stmt->close();


echo json_encode([
    "success" => true,
    "message" => "Logout successful"
]);

?>
