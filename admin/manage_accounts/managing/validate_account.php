<?php
header("Content-Type: application/json");
require_once __DIR__ . '/../../../connection/db_connect.php';

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["success" => false, "message" => "Invalid request."]);
    exit;
}

$student_id = $_POST["student_id"] ?? "";
$room_id    = (int)($_POST["room_id"] ?? 0);

if ($student_id === "" || $room_id <= 0) {
    echo json_encode(["success" => false, "message" => "Please provide the student ID and select a room."]);
    exit;
}

function generatePassword() {
    $words = ["Tiger","Cloud","River","Eagle","Apple","Ocean","Moon","Forest",
              "Silver","Mountain","Star","Crystal","Dragon","Sunrise","Thunder","Garden"];
    $w1 = $words[random_int(0, count($words) - 1)];
    $w2 = $words[random_int(0, count($words) - 1)];
    return $w1 . "-" . $w2 . "-" . random_int(1000, 9999);
}

$password = generatePassword();
$qr_token = bin2hex(random_bytes(32));

try {
    mysqli_begin_transaction($conn);

    // GET STUDENT
    $stmt = mysqli_prepare($conn, "SELECT student_id, last_name, first_name, middle_name, age, gender, email, address
                                   FROM unvalidated_dormers WHERE student_id = ? FOR UPDATE");
    mysqli_stmt_bind_param($stmt, "s", $student_id);
    mysqli_stmt_execute($stmt);
    $student = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$student) { throw new Exception("Student account not found."); }

    // GET ROOM AND CHECK CAPACITY
    $stmt = mysqli_prepare($conn, "SELECT room_name, floor_number, capacity FROM rooms WHERE room_id = ? FOR UPDATE");
    mysqli_stmt_bind_param($stmt, "i", $room_id);
    mysqli_stmt_execute($stmt);
    $room = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$room) { throw new Exception("Room not found."); }

    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS taken FROM validated_dormers WHERE room_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $room_id);
    mysqli_stmt_execute($stmt);
    $taken = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))["taken"];
    mysqli_stmt_close($stmt);

    if ($taken >= (int)$room["capacity"]) { throw new Exception("That room is already full."); }

    $room_assignment = "Floor " . $room["floor_number"] . " - " . $room["room_name"];

    // INSERT INTO VALIDATED DORMERS
    $stmt = mysqli_prepare($conn, "INSERT INTO validated_dormers
        (student_id, last_name, first_name, middle_name, age, gender, email, address, password, qr_token, room_assignment, room_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "ssssissssssi",
        $student["student_id"], $student["last_name"], $student["first_name"], $student["middle_name"],
        $student["age"], $student["gender"], $student["email"], $student["address"],
        $password, $qr_token, $room_assignment, $room_id);

    if (!mysqli_stmt_execute($stmt)) { throw new Exception("Unable to validate student account."); }
    mysqli_stmt_close($stmt);

    // DELETE FROM UNVALIDATED
    $stmt = mysqli_prepare($conn, "DELETE FROM unvalidated_dormers WHERE student_id = ?");
    mysqli_stmt_bind_param($stmt, "s", $student_id);
    mysqli_stmt_execute($stmt);
    if (mysqli_stmt_affected_rows($stmt) !== 1) { throw new Exception("Unable to remove the original student record."); }
    mysqli_stmt_close($stmt);

    mysqli_commit($conn);

    echo json_encode([
        "success" => true,
        "message" => "Student account successfully validated.",
        "password" => $password,
        "room_assignment" => $room_assignment
    ]);

} catch (Throwable $e) {
    mysqli_rollback($conn);
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
}