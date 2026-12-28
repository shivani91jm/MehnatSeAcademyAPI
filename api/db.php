<?php

$host = "localhost";
$user = "root";
$password = "";
$database = "mehnatse";

$conn = new mysqli(
    $host,
    $user,
    $password,
    $database
);

if ($conn->connect_error) {
    http_response_code(500);

    die(json_encode([
        "success" => false,
        "error" => "Database connection failed"
    ]));
}

$conn->set_charset("utf8mb4");

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

?>