<?php
session_start();
header("Content-Type: application/json");

require_once "../../connection/db_connect.php";

// Only a logged-in admin/personnel can use this file
if (!isset($_SESSION["admin_id"])) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Not logged in."]);
    exit();
}

$personnelId = (int) $_SESSION["admin_id"];

try {

    /* GET -> send the profile to the page */
    if ($_SERVER["REQUEST_METHOD"] === "GET") {

        $stmt = $conn->prepare("
            SELECT personnel_id, last_name, first_name, middle_initial,
                   age, gender, personnel_type, email
            FROM dorm_personnel
            WHERE personnel_id = ?
        ");
        $stmt->bind_param("i", $personnelId);
        $stmt->execute();
        $profile = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$profile) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Profile not found."]);
            exit();
        }

        echo json_encode(["success" => true, "data" => $profile]);
        exit();
    }

    /* POST -> save the changes */
    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        $input = json_decode(file_get_contents("php://input"), true);
        if (!is_array($input)) {
            $input = $_POST;
        }

        $lastName      = trim($input["last_name"] ?? "");
        $firstName     = trim($input["first_name"] ?? "");
        $middleInitial = trim($input["middle_initial"] ?? "");
        $age           = $input["age"] ?? "";
        $gender        = trim($input["gender"] ?? "");
        $email         = trim($input["email"] ?? "");

        // ---- Validation ----
        $errors = [];

        if ($lastName === "" || strlen($lastName) > 100) {
            $errors[] = "Last name is required (max 100 characters).";
        }
        if ($firstName === "" || strlen($firstName) > 100) {
            $errors[] = "First name is required (max 100 characters).";
        }
        if (strlen($middleInitial) > 10) {
            $errors[] = "Middle initial is too long (max 10 characters).";
        }
        if (!ctype_digit((string) $age) || (int) $age < 1 || (int) $age > 120) {
            $errors[] = "Age must be a number from 1 to 120.";
        }
        if (!in_array($gender, ["Male", "Female", "Other"], true)) {
            $errors[] = "Gender must be Male, Female or Other.";
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $errors[] = "Please enter a valid email address.";
        }

        if ($errors) {
            http_response_code(422);
            echo json_encode(["success" => false, "message" => implode(" ", $errors)]);
            exit();
        }

        // ---- Email must not belong to someone else ----
        $stmt = $conn->prepare("
            SELECT personnel_id FROM dorm_personnel
            WHERE email = ? AND personnel_id != ?
        ");
        $stmt->bind_param("si", $email, $personnelId);
        $stmt->execute();
        $taken = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($taken) {
            http_response_code(409);
            echo json_encode(["success" => false, "message" => "That email is already used by another account."]);
            exit();
        }

        // ---- Save ----
        $age = (int) $age;
        $middleValue = ($middleInitial === "") ? null : $middleInitial;

        $stmt = $conn->prepare("
            UPDATE dorm_personnel
            SET last_name = ?, first_name = ?, middle_initial = ?,
                age = ?, gender = ?, email = ?
            WHERE personnel_id = ?
        ");
        $stmt->bind_param(
            "sssissi",
            $lastName, $firstName, $middleValue,
            $age, $gender, $email,
            $personnelId
        );
        $stmt->execute();
        $stmt->close();

        // Keep the session in step so the dashboard shows the new name
        $_SESSION["admin_name"]     = $firstName;
        $_SESSION["admin_lastname"] = $lastName;
        $_SESSION["admin_email"]    = $email;

        echo json_encode(["success" => true, "message" => "Profile updated."]);
        exit();
    }

    http_response_code(405);
    echo json_encode(["success" => false, "message" => "Method not allowed."]);

} catch (Throwable $e) {

    error_log('admin/profile/profile.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Unable to process the profile request."]);
}
?>