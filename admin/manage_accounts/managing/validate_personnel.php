<?php
header("Content-Type: application/json");
require_once __DIR__ . '/../../../connection/db_connect.php';

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["success" => false, "message" => "Invalid request."]);
    exit;
}

$registration_id = (int)($_POST["registration_id"] ?? 0);

if ($registration_id <= 0) {
    echo json_encode(["success" => false, "message" => "Missing registration ID."]);
    exit;
}

try {
    mysqli_begin_transaction($conn);

    // GET THE REGISTRATION
    $stmt = mysqli_prepare($conn, "SELECT last_name, first_name, middle_initial, age, gender,
                                          personnel_type, email, password
                                   FROM unvalidated_personnel
                                   WHERE registration_id = ? FOR UPDATE");
    mysqli_stmt_bind_param($stmt, "i", $registration_id);
    mysqli_stmt_execute($stmt);
    $p = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$p) { throw new Exception("Registration not found."); }

    // dorm_personnel requires age and a gender of Male / Female / Other
    $age = (int)$p["age"];
    if ($age <= 0) { throw new Exception("This registration has no age. Reject it or fix the record first."); }

    $gender = ucfirst(strtolower(trim($p["gender"] ?? "")));
    if (!in_array($gender, ["Male", "Female", "Other"], true)) {
        throw new Exception("Gender must be Male, Female or Other.");
    }

    // dorm_personnel.middle_initial is shorter (10 characters)
    $mi = $p["middle_initial"] !== null ? mb_substr($p["middle_initial"], 0, 10) : null;

    // EMAIL MUST NOT ALREADY BE A PERSONNEL ACCOUNT
    $stmt = mysqli_prepare($conn, "SELECT 1 FROM dorm_personnel WHERE email = ?");
    mysqli_stmt_bind_param($stmt, "s", $p["email"]);
    mysqli_stmt_execute($stmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($exists) { throw new Exception("A personnel account with this email already exists."); }

    // INSERT INTO DORM_PERSONNEL (password is copied as registered)
    $stmt = mysqli_prepare($conn, "INSERT INTO dorm_personnel
        (last_name, first_name, middle_initial, age, gender, personnel_type, email, password)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "sssissss",
        $p["last_name"], $p["first_name"], $mi, $age, $gender,
        $p["personnel_type"], $p["email"], $p["password"]);

    if (!mysqli_stmt_execute($stmt)) { throw new Exception("Unable to create the personnel account."); }
    mysqli_stmt_close($stmt);

    // DELETE FROM UNVALIDATED
    $stmt = mysqli_prepare($conn, "DELETE FROM unvalidated_personnel WHERE registration_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $registration_id);
    mysqli_stmt_execute($stmt);
    if (mysqli_stmt_affected_rows($stmt) !== 1) { throw new Exception("Unable to remove the registration."); }
    mysqli_stmt_close($stmt);

    mysqli_commit($conn);

    echo json_encode(["success" => true, "message" => "Personnel account approved."]);

} catch (Throwable $e) {
    mysqli_rollback($conn);
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
}