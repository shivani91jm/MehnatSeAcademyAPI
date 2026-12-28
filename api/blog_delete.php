<?php

include 'db.php';
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET");
header("Content-Type: application/json");

$id = $_GET['id'];

// Get image paths
$res = $conn->query("SELECT * FROM blogs WHERE id=$id");
$row = $res->fetch_assoc();

if ($row) {
    if (file_exists($row['image'])) unlink($row['image']);
    if (file_exists($row['banner_image'])) unlink($row['banner_image']);
}

$sql = "DELETE FROM blogs WHERE id=$id";

if ($conn->query($sql)) {
    echo json_encode(["message" => "Deleted successfully"]);
} else {
    echo json_encode(["message" => "Delete failed"]);
}
?>