<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: *");

header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");


include "db.php";

$services = [];


if (isset($_GET['id']) && !empty($_GET['id'])) {

    $id = intval($_GET['id']); // security

    $sql = "SELECT * FROM services WHERE id = $id";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        $services[] = $result->fetch_assoc();
    }

} else {

    
    $sql = "SELECT * FROM services ORDER BY id DESC";
    $result = $conn->query($sql);

    while ($row = $result->fetch_assoc()) {
        $services[] = $row;
    }
}


echo json_encode([
    "status" => true,
    "data" => $services
]);
?>