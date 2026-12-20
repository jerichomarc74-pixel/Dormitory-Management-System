<?php
require_once '../connection/db_connect.php';

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo "Invalid request.";
    exit;
}

$last_name   = trim($_POST['last_name'] ?? '');
$first_name  = trim($_POST['first_name'] ?? '');
$middle_name = trim($_POST['middle_name'] ?? '');   // column is NOT NULL, so an empty string is fine
$age         = (int) ($_POST['age'] ?? 0);
$gender      = trim($_POST['gender'] ?? '');
$student_id  = (int) ($_POST['student_id'] ?? 0);
$email       = trim($_POST['email'] ?? '');
$address     = trim($_POST['address'] ?? '');

// Every column in unvalidated_dormers is NOT NULL, so check before inserting
if ($last_name === '' || $first_name === '' || $gender === '' || $address === '' || $student_id <= 0) {
    echo "Please fill in all required fields.";
    exit;
}
if ($age < 1 || $age > 120) {
    echo "Please enter a valid age.";
    exit;
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo "Please enter a valid email address.";
    exit;
}

try {

    // The student ID must not be waiting for approval or already approved
    $check = $conn->prepare(
        "SELECT 1 FROM unvalidated_dormers WHERE student_id = ?
         UNION
         SELECT 1 FROM validated_dormers WHERE student_id = ?"
    );
    $check->bind_param("ii", $student_id, $student_id);
    $check->execute();
    $exists = $check->get_result()->fetch_assoc();
    $check->close();

    if ($exists) {
        echo "This student ID is already registered.";
        exit;
    }

    // Save the registration as pending, so the admin can approve it
    $sql = "INSERT INTO unvalidated_dormers
            (student_id, last_name, first_name, middle_name, age, gender, email, address)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        "isssisss",
        $student_id,
        $last_name,
        $first_name,
        $middle_name,
        $age,
        $gender,
        $email,
        $address
    );
    $stmt->execute();
    $stmt->close();

    echo "Registration submitted. Please wait for the dorm administrator to approve your account.";
    header("Location: ../login/ask_Login.html");
    exit;
} catch (Throwable $e) {
    error_log($e->getMessage());
    echo "Registration failed. Please try again.";
}

$conn->close();