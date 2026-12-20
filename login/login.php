<?php
session_start();

require_once "../connection/db_connect.php";
$loginPage = "ask_Login.html";   // the exact name of your login page

// Send the person back to the login page with a reason
// $error: "invalid" = wrong ID/email or password, "pending" = not approved yet
function loginFail($role, $error = "invalid") {
    global $loginPage;
    header("Location: " . $loginPage . "?error=" . urlencode($error) . "&role=" . urlencode($role));
    exit();
}

// Works with hashed passwords and the old plain-text ones
function passwordMatches($input, $stored) {
    $stored = (string) $stored;
    if (password_get_info($stored)['algoName'] !== 'unknown') {
        return password_verify($input, $stored);
    }
    return hash_equals($stored, (string) $input);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: " . $loginPage);
    exit();
}

$login    = trim($_POST["email"] ?? "");      // student ID or email, depending on the role
$password = $_POST["password"] ?? "";
$role     = $_POST["role"] ?? (strpos($login, "@") !== false ? "personnel" : "student");
if ($role !== "personnel") { $role = "student"; }

if ($login === "" || $password === "") {
    loginFail($role);
}

// =====================================================
// DORM PERSONNEL / ADMIN: email + password
// =====================================================
if ($role === "personnel") {

    $stmt = $conn->prepare("SELECT * FROM dorm_personnel WHERE email = ?");
    $stmt->bind_param("s", $login);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        // approved account: check the password
        if (password_verify($password, $row["password"])) {

            session_regenerate_id(true);

            $_SESSION["admin_id"]       = $row["personnel_id"];
            $_SESSION["admin_email"]    = $row["email"];
            $_SESSION["admin_name"]     = $row["first_name"];
            $_SESSION["admin_lastname"] = $row["last_name"];
            $_SESSION["personnel_type"] = $row["personnel_type"];

            $conn->close();
            header("Location: ../admin/dashboard/dashboard.html");
            exit();
        }
        loginFail("personnel");                       // wrong password
    }

    // no approved account: is the registration still waiting for approval?
    $stmt = $conn->prepare("SELECT password FROM unvalidated_personnel WHERE email = ?");
    $stmt->bind_param("s", $login);
    $stmt->execute();
    $pending = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // only say "pending" when the password they typed is the one they registered with
    if ($pending && passwordMatches($password, $pending["password"])) {
        loginFail("personnel", "pending");
    }

    loginFail("personnel");                           // no such account
}

// =====================================================
// STUDENT DORMER: student ID + password
// =====================================================
if (!ctype_digit($login)) {                           // student IDs are numbers only
    loginFail("student");
}
$studentId = (int) $login;

$stmt = $conn->prepare("SELECT student_id, password FROM validated_dormers WHERE student_id = ?");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($row) {
    // approved account: check the password
    if (passwordMatches($password, $row["password"])) {

        session_regenerate_id(true);

        $_SESSION["student_id"] = $row["student_id"];

        $conn->close();
        header("Location: ../dormer/dashboard/dashboardStudent.html");
        exit();
    }
    loginFail("student");                             // wrong password
}

// no approved account: is the registration still waiting for approval?
$stmt = $conn->prepare("SELECT 1 FROM unvalidated_dormers WHERE student_id = ?");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$pending = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($pending) {
    loginFail("student", "pending");
}

loginFail("student");                                 // no such account