<?php
ob_start();            // swallows stray output so the redirect still works
session_start();

$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $p["path"], $p["domain"], $p["secure"], $p["httponly"]);
}

session_destroy();

if (!headers_sent()) {
    header("Cache-Control: no-store, no-cache, must-revalidate");
    header("Pragma: no-cache");
    header("Location: ask_Login.html");
} else {
    // fallback if something was already sent
    echo '<script>window.location.href = "ask_Login.html";</script>';
}
exit;