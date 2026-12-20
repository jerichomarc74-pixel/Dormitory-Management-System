<?php
session_start();
header("Content-Type: application/json");

require_once "../../connection/db_connect.php";

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Please log in first."]);
    exit;
}

$adminId = (int) $_SESSION['admin_id'];

try {
    // accept JSON or normal form posts
    $input = json_decode(file_get_contents("php://input"), true);
    if (!is_array($input)) $input = $_POST;

    $action = $_GET['action'] ?? ($input['action'] ?? 'change_password');

    // load the logged-in account
    $stmt = $conn->prepare("
        SELECT personnel_id, first_name, last_name, personnel_type, password
        FROM dorm_personnel
        WHERE personnel_id = ?
    ");
    $stmt->bind_param("i", $adminId);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if (!$user) {
        http_response_code(404);
        throw new Exception("Account not found.");
    }

    $isAdmin = stripos($user['personnel_type'], 'admin') !== false;

    // ---------------------------------------------
    // WHO AM I (for the name and the "admins only" notice)
    // ---------------------------------------------
    if ($action === "me") {
        echo json_encode([
            "success" => true,
            "name"    => $user['first_name'] . " " . $user['last_name'],
            "last_name" => $user['last_name'],
            "role"    => $user['personnel_type'],
            "is_admin" => $isAdmin
        ]);
        exit;
    }

    // ---------------------------------------------
    // CHANGE PASSWORD
    // ---------------------------------------------
    if ($action === "change_password") {

        if (!$isAdmin) {
            http_response_code(403);
            throw new Exception("Only administrator accounts can change the password here.");
        }

        $current = (string) ($input['current_password'] ?? '');
        $new     = (string) ($input['new_password'] ?? '');
        $confirm = (string) ($input['confirm_password'] ?? '');

        if ($current === '' || $new === '' || $confirm === '') {
            throw new Exception("Please fill in all password fields.");
        }
        if (strlen($new) < 8) {
            throw new Exception("The new password must be at least 8 characters.");
        }
        if ($new !== $confirm) {
            throw new Exception("The new passwords do not match.");
        }
        if ($new === $current) {
            throw new Exception("The new password must be different from the current one.");
        }

        // check the current password (supports hashed and old plain-text values)
        $stored = (string) $user['password'];
        $isHash = password_get_info($stored)['algo'] !== null;

        $valid = $isHash
            ? password_verify($current, $stored)
            : hash_equals($stored, $current);

        if (!$valid) {
            throw new Exception("The current password is incorrect.");
        }

        // save the new password as a hash
        $hash = password_hash($new, PASSWORD_DEFAULT);

        $stmt = $conn->prepare("
            UPDATE dorm_personnel
            SET password = ?
            WHERE personnel_id = ?
        ");
        $stmt->bind_param("si", $hash, $adminId);
        $stmt->execute();

        // keep the admin signed in, with a fresh session id
        session_regenerate_id(true);

        echo json_encode(["success" => true, "message" => "Password updated successfully."]);
        exit;
    }

    throw new Exception("Invalid action.");

} catch (Throwable $e) {
    if (http_response_code() < 400) http_response_code(400);
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
}