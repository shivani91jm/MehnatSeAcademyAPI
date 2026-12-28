<?php

header("Content-Type: application/json");

require_once "../db.php";
require_once "auth_middleware.php";

$user = requireAuth($conn);


echo json_encode([
    "success" => true,
    "message" => "Profile loaded",
    "user" => [
        "id" => (int)$user["id"],
        "name" => $user["name"],
        "email" => $user["email"],
        "mobile" => $user["mobile"]
    ]
]);

?>
