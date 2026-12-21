<?php
session_start();

require_once __DIR__ . '/../../connection/db_connect.php';

if (!isset($_SESSION['student_id']) || !is_numeric($_SESSION['student_id'])) {
    http_response_code(401);
    exit();
}

$student_id = (int) $_SESSION['student_id'];
$proof_id = (int) ($_GET['id'] ?? 0);

if ($proof_id <= 0) {
    http_response_code(400);
    exit();
}

try {
    $stmt = $conn->prepare(
        "SELECT proof_image FROM payment_proofs WHERE proof_id = ? AND student_id = ?"
    );

    if (!$stmt) {
        http_response_code(500);
        exit();
    }

    $stmt->bind_param("ii", $proof_id, $student_id);
    $stmt->execute();

    $result = $stmt->get_result();
    $row = $result ? $result->fetch_assoc() : null;
    $stmt->close();
    $conn->close();

    if (!$row || !isset($row['proof_image']) || $row['proof_image'] === null || $row['proof_image'] === '') {
        http_response_code(404);
        exit();
    }

    $stored = $row['proof_image'];
    $imageData = null;

    // Legacy rows may store a relative path instead of the image BLOB.
    if (is_string($stored) && str_starts_with($stored, 'uploads/payment_proofs/')
        && !str_contains($stored, "\0")) {
        $uploadsRoot = realpath(__DIR__ . '/uploads/payment_proofs');
        $realPath = realpath(__DIR__ . '/' . $stored);
        $normalizedRoot = $uploadsRoot !== false ? str_replace('\\', '/', $uploadsRoot) : null;
        $normalizedFile = $realPath !== false ? str_replace('\\', '/', $realPath) : null;

        if ($normalizedRoot !== null && $normalizedFile !== null
            && str_starts_with($normalizedFile, $normalizedRoot . '/')
            && is_file($realPath)) {
            $contents = file_get_contents($realPath);

            if ($contents !== false) {
                $imageData = $contents;
            }
        }
    }

    if ($imageData === null) {
        $imageData = (string) $stored;
    }

    if ($imageData === '') {
        http_response_code(404);
        exit();
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->buffer($imageData);
    $allowed = ["image/jpeg", "image/png", "image/webp"];

    if (!is_string($mime) || !in_array($mime, $allowed, true)) {
        http_response_code(415);
        exit();
    }

    if (ob_get_level() > 0) {
        ob_clean();
    }

    header("Content-Type: " . $mime);
    header("Content-Length: " . strlen($imageData));
    header("X-Content-Type-Options: nosniff");
    header("Cache-Control: private, no-store");
    echo $imageData;

} catch (Throwable $e) {
    error_log("Unable to load payment proof image: " . $e->getMessage());
    http_response_code(500);
    exit();
}
