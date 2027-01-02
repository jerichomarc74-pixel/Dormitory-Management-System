<?php
require_once __DIR__ . '/../connection/db_connect.php';

function studentRegistrationError($message, $status = 422) {
    http_response_code($status);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Registration failed</title></head><body style="font-family:Arial,sans-serif;padding:30px;">'
        . '<h2>Registration failed</h2>'
        . '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<p><a href="register.html">Go back to the registration form</a></p>'
        . '</body></html>';
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    studentRegistrationError("Invalid request.", 405);
}

$last_name   = trim((string) ($_POST['last_name'] ?? ''));
$first_name  = trim((string) ($_POST['first_name'] ?? ''));
$middle_name = trim((string) ($_POST['middle_name'] ?? ''));   // column is NOT NULL, so an empty string is fine
$age         = (int) ($_POST['age'] ?? 0);
$gender      = trim((string) ($_POST['gender'] ?? ''));
$year_level  = trim((string) ($_POST['year_level'] ?? ''));
$email       = trim((string) ($_POST['email'] ?? ''));
$address     = trim((string) ($_POST['address'] ?? ''));
$student_id_raw = trim((string) ($_POST['student_id'] ?? ''));

// Every column in unvalidated_dormers is NOT NULL, so check before inserting
if (
    $last_name === '' || $first_name === '' || $gender === '' ||
    $year_level === '' || $address === '' || $student_id_raw === ''
) {
    studentRegistrationError("Please fill in all required fields.");
}

if (!ctype_digit($student_id_raw) || (int) $student_id_raw <= 0) {
    studentRegistrationError("Please enter a valid student ID.");
}
$student_id = (int) $student_id_raw;

if ($age < 1 || $age > 120) {
    studentRegistrationError("Please enter a valid age.");
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    studentRegistrationError("Please enter a valid email address.");
}
if (mb_strlen($last_name) > 100 || mb_strlen($first_name) > 100 || mb_strlen($middle_name) > 100) {
    studentRegistrationError("Name fields are too long.");
}
if (mb_strlen($email) > 100 || mb_strlen($address) > 100 || mb_strlen($year_level) > 50) {
    studentRegistrationError("Some fields are too long.");
}

try {

    // The student ID must not be waiting for approval or already approved
    $check = $conn->prepare(
        "SELECT 1 FROM unvalidated_dormers WHERE student_id = ?
         UNION
         SELECT 1 FROM validated_dormers WHERE student_id = ?
         LIMIT 1"
    );
    $check->bind_param("ii", $student_id, $student_id);
    $check->execute();
    $exists = $check->get_result()->fetch_assoc();
    $check->close();

    if ($exists) {
        studentRegistrationError("This student ID is already registered.");
    }

    // Save the registration as pending, so the admin can approve it
    $sql = "INSERT INTO unvalidated_dormers
            (student_id, last_name, first_name, middle_name, age, gender, year_level, email, address)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        "isssissss",
        $student_id,
        $last_name,
        $first_name,
        $middle_name,
        $age,
        $gender,
        $year_level,
        $email,
        $address
    );
    $stmt->execute();
    $stmt->close();

    header("Location: ../login/ask_Login.html?notice=registered_student");
    exit;
} catch (Throwable $e) {
    error_log('register.php: ' . $e->getMessage());
    studentRegistrationError("Registration failed. Please try again.", 500);
}