<?php
error_reporting(E_ALL);
ini_set('display_errors', 0); 

include "db.php";

header("Content-Type: application/json; charset=utf-8");

$conn->set_charset("utf8mb4"); 
$sql = "SELECT * FROM blogs";
$result = $conn->query($sql);

if (!$result) {
    echo json_encode(["error" => $conn->error]);
   exit;
}

$data = [];

while ($row = $result->fetch_assoc()) {
    $data[] = $row; 
}

echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
?>
