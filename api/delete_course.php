<?php
include "db.php";

header("Content-Type: application/json");

$id = $_POST['id'] ?? null;

if (!$id) {
    echo json_encode(["error" => "ID required"]);
    exit;
}

// Optional: delete image too
$get = $conn->query("SELECT image FROM courses WHERE id=$id");
$row = $get->fetch_assoc();

if ($row && $row['image']) {
    unlink("uploads/" . $row['image']);
}

$sql = "DELETE FROM courses WHERE id=?";
$stmt = $conn->prepare($sql);

$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    echo json_encode(["message" => "Course deleted"]);
} else {
    echo json_encode(["error" => $stmt->error]);
}
?>