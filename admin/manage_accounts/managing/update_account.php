<?php
require_once __DIR__ . '/../../../connection/admin_auth.php';
require_once __DIR__ . '/../../../connection/db_connect.php';
header("Content-Type: application/json");

requireAdminJson();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode([
        "success" => false,
        "message" => "Invalid request."
    ]);
    exit;
}

class AccountUpdateException extends Exception {}

// GET FORM DATA
$student_id = trim($_POST["student_id"] ?? "");

$first_name = trim($_POST["first_name"] ?? "");
$middle_name = trim($_POST["middle_name"] ?? "");
$last_name = trim($_POST["last_name"] ?? "");
$age = trim($_POST["age"] ?? "");
$gender = trim($_POST["gender"] ?? "");
$year_level = trim($_POST["year_level"] ?? "");
$email = trim($_POST["email"] ?? "");
$address = trim($_POST["address"] ?? "");
$room_assignment_input = trim($_POST["room_assignment"] ?? "");
$room_id = (int) ($_POST["room_id"] ?? 0);

// VALIDATE REQUIRED FIELDS
if (
    $student_id === "" ||
    $first_name === "" ||
    $last_name === "" ||
    $age === "" ||
    $gender === "" ||
    $email === "" ||
    $address === ""
) {
    echo json_encode([
        "success" => false,
        "message" => "Please complete all required fields."
    ]);
    exit;
}

if ($room_id <= 0 && $room_assignment_input === "") {
    echo json_encode([
        "success" => false,
        "message" => "Please select a room."
    ]);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid email address."
    ]);
    exit;
}

if (mb_strlen($email) > 100) {
    echo json_encode(["success" => false, "message" => "Email must be 100 characters or fewer."]);
    exit;
}

if (mb_strlen($address) > 100) {
    echo json_encode(["success" => false, "message" => "Address must be 100 characters or fewer."]);
    exit;
}

if (mb_strlen($year_level) > 50) {
    echo json_encode(["success" => false, "message" => "Year level must be 50 characters or fewer."]);
    exit;
}

if (!ctype_digit($age) || (int) $age < 1 || (int) $age > 120) {
    echo json_encode([
        "success" => false,
        "message" => "Please enter a valid age."
    ]);
    exit;
}

try {

    // RESOLVE ROOM (by room_id, or by "Floor X - room Y" / "X-Y")
    if ($room_id > 0) {
        $stmt = mysqli_prepare($conn, "SELECT room_id, room_name, floor_number, capacity FROM rooms WHERE room_id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "i", $room_id);
        mysqli_stmt_execute($stmt);
        $room = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    } else {
        $floor = 0;
        $roomName = "";
        if (preg_match('/^Floor\s+(\d+)\s*-\s*(.+)$/i', $room_assignment_input, $m)) {
            $floor = (int) $m[1];
            $roomName = trim($m[2]);
        } elseif (preg_match('/^(\d+)\s*-\s*(\d+)$/', $room_assignment_input, $m)) {
            $floor = (int) $m[1];
            $roomName = "room " . (int) $m[2];
        }

        if ($floor <= 0 || $roomName === "") {
            throw new AccountUpdateException("Please select a valid room.");
        }

        $stmt = mysqli_prepare($conn, "SELECT room_id, room_name, floor_number, capacity
                                       FROM rooms
                                       WHERE floor_number = ? AND LOWER(room_name) = LOWER(?)
                                       LIMIT 1");
        mysqli_stmt_bind_param($stmt, "is", $floor, $roomName);
        mysqli_stmt_execute($stmt);
        $room = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    }

    if (!$room) {
        throw new AccountUpdateException("Selected room was not found.");
    }

    $room_id = (int) $room["room_id"];
    $room_assignment = "Floor " . $room["floor_number"] . " - " . $room["room_name"];

    // Make sure the student exists
    $existsStmt = mysqli_prepare($conn, "SELECT student_id FROM validated_dormers WHERE student_id = ? LIMIT 1");
    mysqli_stmt_bind_param($existsStmt, "s", $student_id);
    mysqli_stmt_execute($existsStmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($existsStmt));
    mysqli_stmt_close($existsStmt);

    if (!$exists) {
        throw new AccountUpdateException("Student account not found.");
    }

    // CAPACITY CHECK (ignore this student's current slot)
    $takenStmt = mysqli_prepare($conn, "SELECT COUNT(*) AS taken FROM validated_dormers WHERE room_id = ? AND student_id <> ?");
    mysqli_stmt_bind_param($takenStmt, "is", $room_id, $student_id);
    mysqli_stmt_execute($takenStmt);
    $taken = (int) mysqli_fetch_assoc(mysqli_stmt_get_result($takenStmt))["taken"];
    mysqli_stmt_close($takenStmt);

    if ($taken >= (int) $room["capacity"]) {
        throw new AccountUpdateException("That room is already full.");
    }

    // UPDATE VALIDATED DORMER
    $sql = "UPDATE validated_dormers SET
                first_name = ?,
                middle_name = ?,
                last_name = ?,
                age = ?,
                gender = ?,
                year_level = ?,
                email = ?,
                address = ?,
                room_assignment = ?,
                room_id = ?
            WHERE student_id = ?";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        throw new Exception("Unable to prepare update query.");
    }

    $ageInt = (int) $age;
    mysqli_stmt_bind_param(
        $stmt,
        "sssisssssii",
        $first_name,
        $middle_name,
        $last_name,
        $ageInt,
        $gender,
        $year_level,
        $email,
        $address,
        $room_assignment,
        $room_id,
        $student_id
    );

    if (!mysqli_stmt_execute($stmt)) {
        throw new Exception("Unable to update student information.");
    }
    mysqli_stmt_close($stmt);

    echo json_encode([
        "success" => true,
        "message" => "Student information successfully updated.",
        "room_assignment" => $room_assignment,
        "room_id" => $room_id
    ]);

} catch (AccountUpdateException $e) {

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);

} catch (Throwable $e) {

    error_log('update_account.php: ' . $e->getMessage());
    echo json_encode([
        "success" => false,
        "message" => "Unable to update student information."
    ]);

}