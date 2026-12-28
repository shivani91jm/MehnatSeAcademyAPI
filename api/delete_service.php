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

// (Optional) delete image from folder
$res = $conn->query("SELECT image FROM services WHERE id=$id");
if ($res && $row = $res->fetch_assoc()) {
    if (!empty($row['image']) && file_exists($row['image'])) {
        unlink($row['image']);
    }
}

$stmt = $conn->prepare("DELETE FROM services WHERE id=?");
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    response(true, "Service deleted successfully");
} else {
    response(false, $stmt->error);
}
?>