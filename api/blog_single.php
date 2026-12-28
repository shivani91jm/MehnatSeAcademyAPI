<?php

include "db.php"; 
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");
if (!isset($_GET['id'])) {
    echo json_encode(["status" => false, "message" => "ID required"]);
    exit;
}

$id = $_GET['id'];

$sql = "SELECT * FROM blogs WHERE id = '$id'";
$result = mysqli_query($conn, $sql);

if ($row = mysqli_fetch_assoc($result)) {
    echo json_encode($row);
} else {
    echo json_encode(["status" => false, "message" => "Blog not found"]);
}
?>