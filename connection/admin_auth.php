<?php
// Shared admin session guard. Include this file at the top of admin-only endpoints.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function isAdminLoggedIn(): bool {
    return !empty($_SESSION['admin_id']);
}

// Guard for JSON endpoints: returns HTTP 401 plus a JSON error body.
function requireAdminJson(): void {
    if (!isAdminLoggedIn()) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Please log in first.']);
        exit;
    }
}

// Guard for endpoints that return HTML table rows.
function requireAdminHtml(int $colspan = 6): void {
    if (!isAdminLoggedIn()) {
        http_response_code(401);
        echo '<tr><td colspan="' . $colspan . '" align="center">Please log in first.</td></tr>';
        exit;
    }
}

// Guard for standalone admin pages: send visitors back to the login page.
function requireAdminPage(string $loginUrl = '../../login/ask_Login.html'): void {
    if (!isAdminLoggedIn()) {
        header('Location: ' . $loginUrl);
        exit;
    }
}
