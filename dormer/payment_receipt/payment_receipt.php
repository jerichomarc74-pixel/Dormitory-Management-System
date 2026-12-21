<?php
session_start();

header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . '/../../connection/db_connect.php';

const MAX_PROOF_SIZE = 5 * 1024 * 1024; // 5 MB

function respond(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload);
    exit();
}

if (!isset($_SESSION['student_id']) || !is_numeric($_SESSION['student_id'])) {
    respond(401, [
        "success" => false,
        "message" => "Please log in first."
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(405, [
        "success" => false,
        "message" => "Invalid request."
    ]);
}

$student_id = (int) $_SESSION['student_id'];

// PHP discards $_FILES when the body exceeds post_max_size.
if (empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > MAX_PROOF_SIZE) {
    respond(413, [
        "success" => false,
        "message" => "Image is too large. Maximum size is 5 MB."
    ]);
}

if (!isset($_FILES['proof_image']) || !is_array($_FILES['proof_image'])
    || !isset($_FILES['proof_image']['error']) || is_array($_FILES['proof_image']['error'])) {
    respond(400, [
        "success" => false,
        "message" => "Please select an image to upload."
    ]);
}

$file = $_FILES['proof_image'];
$errorCode = (int) $file['error'];

switch ($errorCode) {
    case UPLOAD_ERR_OK:
        break;
    case UPLOAD_ERR_INI_SIZE:
    case UPLOAD_ERR_FORM_SIZE:
        respond(413, [
            "success" => false,
            "message" => "Image is too large. Maximum size is 5 MB."
        ]);
    case UPLOAD_ERR_NO_FILE:
        respond(400, [
            "success" => false,
            "message" => "Please select an image to upload."
        ]);
    case UPLOAD_ERR_PARTIAL:
        respond(400, [
            "success" => false,
            "message" => "The image upload was interrupted. Please try again."
        ]);
    default:
        respond(400, [
            "success" => false,
            "message" => "Image upload failed. Please try again."
        ]);
}

$tmpName = $file['tmp_name'] ?? '';

if ($tmpName === '' || !is_uploaded_file($tmpName)) {
    respond(400, [
        "success" => false,
        "message" => "Image upload failed. Please try again."
    ]);
}

$size = filesize($tmpName);

if ($size === false || $size <= 0) {
    respond(400, [
        "success" => false,
        "message" => "The selected file is empty."
    ]);
}

if ($size > MAX_PROOF_SIZE) {
    respond(413, [
        "success" => false,
        "message" => "Image is too large. Maximum size is 5 MB."
    ]);
}

$allowedMimes = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($tmpName);

if (!is_string($mime) || !isset($allowedMimes[$mime])) {
    respond(415, [
        "success" => false,
        "message" => "Only JPG, PNG, and WEBP images are allowed."
    ]);
}

if (@getimagesize($tmpName) === false) {
    respond(415, [
        "success" => false,
        "message" => "The selected file is not a valid image."
    ]);
}

$imageData = file_get_contents($tmpName);

if ($imageData === false || $imageData === '') {
    respond(400, [
        "success" => false,
        "message" => "Unable to read the uploaded image. Please try again."
    ]);
}

if (strlen($imageData) > MAX_PROOF_SIZE) {
    respond(413, [
        "success" => false,
        "message" => "Image is too large. Maximum size is 5 MB."
    ]);
}

try {
    $sql = "INSERT INTO payment_proofs (student_id, proof_image, upload_datetime, status)
            VALUES (?, ?, NOW(), 'Pending')";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        respond(500, [
            "success" => false,
            "message" => "Unable to save payment proof. Please try again."
        ]);
    }

    // Bind as a binary-safe string; mysqli's "b" type inserts an empty BLOB here
    // unless the value is sent separately with send_long_data().
    $stmt->bind_param("is", $student_id, $imageData);

    if (!$stmt->execute()) {
        $stmt->close();
        respond(500, [
            "success" => false,
            "message" => "Unable to save payment proof. Please try again."
        ]);
    }

    $stmt->close();
    $conn->close();

    respond(200, [
        "success" => true,
        "message" => "Payment proof uploaded successfully."
    ]);

} catch (Throwable $e) {
    error_log("Payment proof upload failed: " . $e->getMessage());

    respond(500, [
        "success" => false,
        "message" => "Unable to save payment proof. Please try again."
    ]);
}
