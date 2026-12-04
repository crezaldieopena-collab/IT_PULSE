
<?php
session_start();

require_once __DIR__ . "/config/database.php";

// Prevent creating another initial admin account
$adminCount = $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'Admin'"
)->fetchColumn();

$message = "";

if ($adminCount > 0) {
    die("An Admin account already exists. Delete or disable this setup file.");
}

// CSRF protection
if (empty($_SESSION["setup_csrf"])) {
    $_SESSION["setup_csrf"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals(
        $_SESSION["setup_csrf"],
        $_POST["csrf_token"] ?? ""
    )) {
        die("Invalid request.");
    }

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    if (!preg_match('/^[a-zA-Z0-9_]{4,50}$/', $username)) {
        $message = "Username must be 4-50 characters and use letters, numbers, or underscores.";
    } elseif (strlen($password) < 8) {
        $message = "Password must contain at least 8 characters.";
    } elseif ($password !== $confirmPassword) {
        $message = "Passwords do not match.";
    } else {

        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $pdo->prepare(
            "INSERT INTO users (username, password, role, account_status)
             VALUES (?, ?, 'Admin', 'Active')"
        );

        $stmt->execute([$username, $hashedPassword]);

        unset($_SESSION["setup_csrf"]);

        header("Location: login.php?created=1");
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Admin | IT-PULSE</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f3f6f5;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
        }

        .setup-box {
            background: white;
            width: 350px;
            max-width: calc(100% - 40px);
            padding: 25px;
            border-radius: 10px;
            box-sizing: border-box;
        }

        input, button {
            width: 100%;
            padding: 12px;
            margin-top: 10px;
            box-sizing: border-box;
        }

        button {
            background: #276452;
            color: white;
            border: 0;
            cursor: pointer;
        }

        .message {
            color: #b00020;
        }
    </style>
</head>

<body>

<div class="setup-box">
    <h2>IT-PULSE Admin Setup</h2>
    <p>Create your first administrator account.</p>

    <?php if ($message): ?>
        <p class="message">
            <?= htmlspecialchars($message) ?>
        </p>
    <?php endif; ?>

    <form method="POST">

        <input type="hidden"
               name="csrf_token"
               value="<?= htmlspecialchars($_SESSION["setup_csrf"]) ?>">

        <input type="text"
               name="username"
               placeholder="Admin Username"
               minlength="4"
               maxlength="50"
               required>

        <input type="password"
               name="password"
               placeholder="Password (minimum 8 characters)"
               minlength="8"
               required>

        <input type="password"
               name="confirm_password"
               placeholder="Confirm Password"
               required>

        <button type="submit">Create Admin Account</button>

    </form>
</div>

</body>
</html>
