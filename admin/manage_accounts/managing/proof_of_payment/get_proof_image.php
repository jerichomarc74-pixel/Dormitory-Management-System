<?php
session_start();

// Same depth as violation/ - copy this line from get_violation.php if yours differs
require_once "../../../../connection/db_connect.php";

if (!isset($_SESSION["admin_id"])) {
    http_response_code(401);
    exit("Not logged in.");
}

$proofId = (int) ($_GET["id"] ?? 0);

if ($proofId === 0) {
    http_response_code(400);
    exit("Missing id.");
}

try {

    $stmt = $conn->prepare("SELECT proof_image FROM payment_proofs WHERE proof_id = ?");
    $stmt->bind_param("i", $proofId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || $row["proof_image"] === null || $row["proof_image"] === "") {
        http_response_code(404);
        exit("No image.");
    }

    // Work out the real image type from the file contents
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->buffer($row["proof_image"]);

    $allowed = ["image/jpeg", "image/png", "image/gif", "image/webp"];
    if (!in_array($mime, $allowed, true)) {
        http_response_code(415);
        exit("The stored file is not a valid image.");
    }

    header("Content-Type: " . $mime);
    header("Content-Length: " . strlen($row["proof_image"]));
    header("X-Content-Type-Options: nosniff");
    echo $row["proof_image"];

} catch (Throwable $e) {

    http_response_code(500);
    exit("Server error.");
}
?>
