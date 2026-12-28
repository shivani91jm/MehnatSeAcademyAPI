<?php
include "db.php";

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

// SQL Query to get id, category, title from courses
$sql = "SELECT * FROM courses ORDER BY category, title";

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