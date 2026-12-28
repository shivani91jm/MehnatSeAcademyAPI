<?php

$JWT_SECRET = "CHANGE_THIS_TO_A_LONG_RANDOM_SECRET_KEY_123456";


function base64UrlDecode($data)
{
    $remainder = strlen($data) % 4;

    if ($remainder) {
        $data .= str_repeat("=", 4 - $remainder);
    }

    return base64_decode(
        strtr($data, "-_", "+/")
    );
}


function requireAuth($conn)
{
    global $JWT_SECRET;


    // ==========================================
    // GET AUTHORIZATION HEADER
    // ==========================================

    $headers = getallheaders();

    $authorization = "";

    foreach ($headers as $key => $value) {

        if (strtolower($key) === "authorization") {

            $authorization = $value;
            break;
        }
    }


    if (empty($authorization)) {

        http_response_code(401);

        echo json_encode([
            "success" => false,
            "message" => "Authorization token required"
        ]);

        exit;
    }


    // ==========================================
    // BEARER TOKEN
    // ==========================================

    if (!preg_match(
        '/Bearer\s+(.+)/i',
        $authorization,
        $matches
    )) {

        http_response_code(401);

        echo json_encode([
            "success" => false,
            "message" => "Invalid authorization format"
        ]);

        exit;
    }


    $token = trim($matches[1]);


    // ==========================================
    // SPLIT TOKEN
    // ==========================================

    $parts = explode(".", $token);

    if (count($parts) !== 3) {

        http_response_code(401);

        echo json_encode([
            "success" => false,
            "message" => "Invalid token"
        ]);

        exit;
    }


    [$headerEncoded, $payloadEncoded, $signatureEncoded] = $parts;


    // ==========================================
    // VERIFY SIGNATURE
    // ==========================================

    $expectedSignature = hash_hmac(
        "sha256",
        $headerEncoded . "." . $payloadEncoded,
        $JWT_SECRET,
        true
    );


    $actualSignature =
        base64UrlDecode($signatureEncoded);


    if (
        !hash_equals(
            $expectedSignature,
            $actualSignature
        )
    ) {

        http_response_code(401);

        echo json_encode([
            "success" => false,
            "message" => "Invalid token"
        ]);

        exit;
    }


    // ==========================================
    // DECODE PAYLOAD
    // ==========================================

    $payload = json_decode(
        base64UrlDecode($payloadEncoded),
        true
    );


    if (!is_array($payload)) {

        http_response_code(401);

        echo json_encode([
            "success" => false,
            "message" => "Invalid token payload"
        ]);

        exit;
    }


    // ==========================================
    // CHECK EXPIRATION
    // ==========================================

    if (
        empty($payload["exp"]) ||
        $payload["exp"] < time()
    ) {

        http_response_code(401);

        echo json_encode([
            "success" => false,
            "message" => "Session expired"
        ]);

        exit;
    }


    $userId = (int)($payload["user_id"] ?? 0);

    $tokenSessionVersion =
        (int)($payload["session_version"] ?? -1);


    if ($userId <= 0) {

        http_response_code(401);

        echo json_encode([
            "success" => false,
            "message" => "Invalid session"
        ]);

        exit;
    }


    // ==========================================
    // CHECK CURRENT DATABASE SESSION VERSION
    // ==========================================

    $stmt = $conn->prepare("
        SELECT
            id,
            name,
            email,
            mobile,
            status,
            session_version
        FROM userregister
        WHERE id = ?
        LIMIT 1
    ");

    if (!$stmt) {

        http_response_code(500);

        echo json_encode([
            "success" => false,
            "message" => "Database error"
        ]);

        exit;
    }


    $stmt->bind_param(
        "i",
        $userId
    );

    $stmt->execute();

    $result = $stmt->get_result();

    $user = $result->fetch_assoc();

    $stmt->close();


    // ==========================================
    // USER NOT FOUND
    // ==========================================

    if (!$user) {

        http_response_code(401);

        echo json_encode([
            "success" => false,
            "message" => "User not found"
        ]);

        exit;
    }


    // ==========================================
    // ACCOUNT DISABLED
    // ==========================================

    if ((int)$user["status"] !== 1) {

        http_response_code(403);

        echo json_encode([
            "success" => false,
            "message" => "Account is inactive"
        ]);

        exit;
    }


    // ==========================================
    // ONE DEVICE CHECK
    // ==========================================

    if (
        (int)$user["session_version"]
        !==
        $tokenSessionVersion
    ) {

        http_response_code(401);

        echo json_encode([
            "success" => false,
            "message" => "You have been logged out because your account was logged in on another device",
            "code" => "SESSION_REPLACED"
        ]);

        exit;
    }


    // ==========================================
    // RETURN USER
    // ==========================================

    return $user;
}

?>
