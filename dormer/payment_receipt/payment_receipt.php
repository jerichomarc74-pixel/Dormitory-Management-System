
<?php

session_start();

header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . '/../../connection/db_connect.php';

if (!isset($_SESSION['student_id'])) {
    http_response_code(401);

    echo json_encode([
        "success" => false,
        "message" => "Please log in first."
    ]);

    exit();
}

$student_id = $_SESSION['student_id'];

$sql = "SELECT proof_image, upload_datetime, status
        FROM payment_proofs
        WHERE student_id = ?
        ORDER BY upload_datetime DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $student_id);
$stmt->execute();

$result = $stmt->get_result();

$payments = [];

while ($row = $result->fetch_assoc()) {

    $stored_image = $row['proof_image'];

    // Check if database contains an image path
    if (str_starts_with($stored_image, "uploads/payment_proofs/")) {

        // Image is saved in the uploads folder
        $image_url = $stored_image;

    } else {

        // Image is stored as a BLOB
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($stored_image);

        $base64Image = base64_encode($stored_image);

        $image_url = "data:" . $mime . ";base64," . $base64Image;

    }

    $timestamp = strtotime($row['upload_datetime']);

    $payments[] = [
        "image_url" => $image_url,
        "date" => date("F d, Y", $timestamp),
        "time" => date("h:i:s A", $timestamp),
        "status" => $row['status'] ?? "Pending"
    ];

}


$stmt->close();
$conn->close();

?>
