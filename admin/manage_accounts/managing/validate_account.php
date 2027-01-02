<?php
require_once __DIR__ . '/../../../connection/admin_auth.php';
require_once __DIR__ . '/../../../connection/db_connect.php';
header("Content-Type: application/json");

requireAdminJson();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["success" => false, "message" => "Invalid request."]);
    exit;
}

class AccountValidationException extends Exception {}

$student_id_raw = trim((string) ($_POST["student_id"] ?? ""));
$room_id        = (int) ($_POST["room_id"] ?? 0);

if ($student_id_raw === "" || !ctype_digit($student_id_raw) || $room_id <= 0) {
    echo json_encode(["success" => false, "message" => "Please provide the student ID and select a room."]);
    exit;
}
$student_id = (int) $student_id_raw;

function generatePassword() {
    $words = ["Tiger","Cloud","River","Eagle","Apple","Ocean","Moon","Forest",
              "Silver","Mountain","Star","Crystal","Dragon","Sunrise","Thunder","Garden"];
    $w1 = $words[random_int(0, count($words) - 1)];
    $w2 = $words[random_int(0, count($words) - 1)];
    return $w1 . "-" . $w2 . "-" . random_int(1000, 9999);
}

$password = generatePassword();
$password_hash = password_hash($password, PASSWORD_DEFAULT);
$qr_token = bin2hex(random_bytes(32));

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    mysqli_begin_transaction($conn);

    // GET STUDENT
    $stmt = mysqli_prepare($conn, "SELECT student_id, last_name, first_name, middle_name, age, gender, year_level, email, address
                                   FROM unvalidated_dormers WHERE student_id = ? FOR UPDATE");
    mysqli_stmt_bind_param($stmt, "i", $student_id);
    mysqli_stmt_execute($stmt);
    $student = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$student) {
        throw new AccountValidationException("Student account not found.");
    }

    // Make sure the student is not already validated
    $stmt = mysqli_prepare($conn, "SELECT 1 FROM validated_dormers WHERE student_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $student_id);
    mysqli_stmt_execute($stmt);
    $already = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($already) {
        throw new AccountValidationException("Student ID is already validated.");
    }

    // GET ROOM AND CHECK CAPACITY
    $stmt = mysqli_prepare($conn, "SELECT room_name, floor_number, capacity FROM rooms WHERE room_id = ? FOR UPDATE");
    mysqli_stmt_bind_param($stmt, "i", $room_id);
    mysqli_stmt_execute($stmt);
    $room = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$room) {
        throw new AccountValidationException("Room not found.");
    }

    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS taken FROM validated_dormers WHERE room_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $room_id);
    mysqli_stmt_execute($stmt);
    $taken = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["taken"];
    mysqli_stmt_close($stmt);

    if ($taken >= (int) $room["capacity"]) {
        throw new AccountValidationException("That room is already full.");
    }

    $room_assignment = "Floor " . $room["floor_number"] . " - " . $room["room_name"];

    // INSERT INTO VALIDATED DORMERS
    $stmt = mysqli_prepare($conn, "INSERT INTO validated_dormers
        (student_id, last_name, first_name, middle_name, age, gender, year_level, email, address, password, qr_token, room_assignment, room_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "isssisssssssi",
        $student["student_id"], $student["last_name"], $student["first_name"], $student["middle_name"],
        $student["age"], $student["gender"], $student["year_level"], $student["email"], $student["address"],
        $password_hash, $qr_token, $room_assignment, $room_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    // DELETE FROM UNVALIDATED
    $stmt = mysqli_prepare($conn, "DELETE FROM unvalidated_dormers WHERE student_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $student_id);
    mysqli_stmt_execute($stmt);
    if (mysqli_stmt_affected_rows($stmt) !== 1) {
        throw new AccountValidationException("Unable to remove the original student record.");
    }
    mysqli_stmt_close($stmt);

    mysqli_commit($conn);

    echo json_encode([
        "success" => true,
        "message" => "Student account successfully validated.",
        "password" => $password,
        "room_assignment" => $room_assignment
    ]);

} catch (AccountValidationException $e) {
    mysqli_rollback($conn);
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
} catch (Throwable $e) {
    mysqli_rollback($conn);
    error_log('validate_account.php: ' . $e->getMessage());
    echo json_encode(["success" => false, "message" => "Unable to validate student account."]);
}