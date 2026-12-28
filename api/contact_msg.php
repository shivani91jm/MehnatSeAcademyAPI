<?php
include "db.php";

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

// FIX: add column name after ORDER BY
$sql = "SELECT * FROM contact_messages ORDER BY id DESC";

$result = $conn->query($sql);

if (!$result) {
    http_response_code(500);
    echo json_encode(["error" => $conn->error]);
    exit;
}

$courses = [];

while ($row = $result->fetch_assoc()) {
    $courses[] = $row;
}

echo json_encode($courses);
?>