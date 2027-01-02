<?php
require_once __DIR__ . '/../connection/db_connect.php';

function registrationError($message, $status = 422) {
    http_response_code($status);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Registration failed</title></head><body style="font-family:Arial,sans-serif;padding:30px;">'
        . '<h2>Registration failed</h2>'
        . '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<p><a href="admin_register.html">Go back to the registration form</a></p>'
        . '</body></html>';
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    registrationError("Invalid request.", 405);
}

$lastName        = trim((string) ($_POST["LastName"] ?? ""));
$firstName       = trim((string) ($_POST["FirstName"] ?? ""));
$middleInitial   = trim((string) ($_POST["MiddleInitial"] ?? ""));
$ageRaw          = trim((string) ($_POST["age"] ?? ""));
$gender          = trim((string) ($_POST["gender"] ?? ""));
$personnelType   = trim((string) ($_POST["personnel_type"] ?? ""));
$email           = trim((string) ($_POST["email"] ?? ""));
$password        = (string) ($_POST["password"] ?? "");
$reEnterPassword = (string) ($_POST["Re_EnterPassword"] ?? "");

if (
    $lastName === "" || $firstName === "" ||
    $ageRaw === "" || $gender === "" || $personnelType === "" ||
    $email === "" || $password === "" || $reEnterPassword === ""
) {
    registrationError("Please fill in all required fields.");
}

if (!ctype_digit($ageRaw) || (int) $ageRaw < 1 || (int) $ageRaw > 120) {
    registrationError("Please enter a valid age.");
}

if (!in_array($gender, ["Male", "Female", "Other"], true)) {
    registrationError("Please select a valid gender.");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
    registrationError("Please enter a valid email address.");
}

if (mb_strlen($lastName) > 100 || mb_strlen($firstName) > 100 || mb_strlen($middleInitial) > 20) {
    registrationError("Name fields are too long.");
}

if ($password !== $reEnterPassword) {
    registrationError("Passwords do not match.");
}

if (strlen($password) < 8 || strlen($password) > 72) {
    registrationError("The password must be 8 to 72 characters.");
}

$age = (int) $ageRaw;
$middleInitial = $middleInitial !== "" ? $middleInitial : null;

try {
    // Email must not already be registered (approved or pending)
    $stmt = mysqli_prepare(
        $conn,
        "SELECT 1 FROM dorm_personnel WHERE email = ?
         UNION
         SELECT 1 FROM unvalidated_personnel WHERE email = ?
         LIMIT 1"
    );
    mysqli_stmt_bind_param($stmt, "ss", $email, $email);
    mysqli_stmt_execute($stmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($exists) {
        registrationError("An account with this email already exists or is waiting for approval.");
    }

    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    // Personnel registrations wait for administrator approval.
    $sql = "INSERT INTO unvalidated_personnel
            (last_name, first_name, middle_initial, age, gender,
             personnel_type, email, password)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param(
        $stmt,
        "sssissss",
        $lastName,
        $firstName,
        $middleInitial,
        $age,
        $gender,
        $personnelType,
        $email,
        $hashedPassword
    );
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    header("Location: ../login/ask_Login.html?notice=registered_personnel");
    exit;
} catch (Throwable $e) {
    error_log('admin_register.php: ' . $e->getMessage());
    registrationError("Registration failed. Please try again.", 500);
}