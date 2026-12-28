<?php

include 'db.php';
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Content-Type: application/json");

$id = $_POST['id'];

$title = $_POST['title'];
$author = $_POST['author'];
$badge = $_POST['badge'];
$short = $_POST['short_description'];
$full = $_POST['full_description'];
$date = $_POST['published_date'];

// Get old data
$res = $conn->query("SELECT * FROM blogs WHERE id=$id");
$row = $res->fetch_assoc();

$image = $row['image'];
$banner = $row['banner_image'];

// Update Image
if (!empty($_FILES['image']['name'])) {
    if (file_exists($image)) unlink($image);

    $image = "uploads/" . time() . "_" . $_FILES['image']['name'];
    move_uploaded_file($_FILES['image']['tmp_name'], $image);
}

// Update Banner
if (!empty($_FILES['banner_image']['name'])) {
    if (file_exists($banner)) unlink($banner);

    $banner = "uploads/" . time() . "_" . $_FILES['banner_image']['name'];
    move_uploaded_file($_FILES['banner_image']['tmp_name'], $banner);
}

$sql = "UPDATE blogs SET
title='$title',
author='$author',
image='$image',
banner_image='$banner',
badge='$badge',
short_description='$short',
full_description='$full',
published_date='$date'
WHERE id=$id";

if ($conn->query($sql)) {
    echo json_encode(["message" => "Blog updated successfully"]);
} else {
    echo json_encode(["message" => "Update failed"]);
}
?>