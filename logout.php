<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Only allow Admin logout
if (($_SESSION["role"] ?? "") !== "Admin") {
    header("Location: login.php");
    exit;
}

// Clear session
$_SESSION = [];

// Remove session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Destroy session
session_destroy();

// Redirect to shared login
header("Location: login.php");
exit;