<?php
require_once __DIR__ . "/config/session.php";
require_once __DIR__ . "/config/database.php";

date_default_timezone_set("Asia/Manila");

// CHECK OTP VERIFICATION
if (
    empty($_SESSION["otp_verified"]) ||
    empty($_SESSION["otp_user_id"]) ||
    empty($_SESSION["otp_verified_at"]) ||
    (time() - $_SESSION["otp_verified_at"] > 600)
) {
    unset(
        $_SESSION["otp_verified"],
        $_SESSION["otp_user_id"],
        $_SESSION["otp_email"],
        $_SESSION["otp_verified_at"]
    );

    header("Location: forgot_password.php");
    exit;
}

$userId = (int) $_SESSION["otp_user_id"];

$message = "";
$messageType = "";

// CSRF TOKEN
if (empty($_SESSION["reset_password_csrf"])) {
    $_SESSION["reset_password_csrf"] = bin2hex(random_bytes(32));
}

// PROCESS PASSWORD RESET
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $csrfToken = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["reset_password_csrf"], $csrfToken)) {
        $message = "Invalid request. Please try again.";
        $messageType = "error";
    } else {

        $newPassword = $_POST["new_password"] ?? "";
        $confirmPassword = $_POST["confirm_password"] ?? "";

        if (strlen($newPassword) < 8) {
            $message = "Password must be at least 8 characters.";
            $messageType = "error";
        } elseif ($newPassword !== $confirmPassword) {
            $message = "Passwords do not match.";
            $messageType = "error";
        } else {

            try {
                $pdo->beginTransaction();

                // CHECK USER
                $stmt = $pdo->prepare("
                    SELECT user_id
                    FROM users
                    WHERE user_id = ?
                    LIMIT 1
                ");

                $stmt->execute([$userId]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$user) {
                    throw new Exception("Account not found.");
                }

                // HASH NEW PASSWORD
                $passwordHash = password_hash(
                    $newPassword,
                    PASSWORD_DEFAULT
                );

                // UPDATE PASSWORD
                $stmt = $pdo->prepare("
                    UPDATE users
                    SET password = ?
                    WHERE user_id = ?
                ");

                $stmt->execute([$passwordHash, $userId]);

                // INVALIDATE ALL PREVIOUS OTP CODES
                $stmt = $pdo->prepare("
                    UPDATE password_reset_otps
                    SET used_at = NOW()
                    WHERE user_id = ?
                    AND used_at IS NULL
                ");

                $stmt->execute([$userId]);

                // REMOVE OLD RESET LINKS IF ANY
                $stmt = $pdo->prepare("
                    DELETE FROM password_resets
                    WHERE user_id = ?
                ");

                $stmt->execute([$userId]);

                $pdo->commit();

                // CLEAR RESET SESSION
                unset(
                    $_SESSION["otp_user_id"],
                    $_SESSION["otp_email"],
                    $_SESSION["otp_verified"],
                    $_SESSION["otp_verified_at"],
                    $_SESSION["reset_password_csrf"]
                );

                session_regenerate_id(true);

                $message = "Your password has been changed successfully.";
                $messageType = "success";
            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log("Password Reset Error: " . $e->getMessage());

                $message = "Unable to reset password. Please try again.";
                $messageType = "error";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reset Password | IT-PULSE</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: Arial, sans-serif;
        }

        body {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            background: #f3f6f4;
            padding: 20px;
        }

        .container {
            width: 100%;
            max-width: 420px;
            background: white;
            padding: 35px;
            border-radius: 12px;
            box-shadow: 0 5px 25px rgba(0, 0, 0, 0.08);
        }

        h2 {
            color: #166534;
            text-align: center;
            margin-bottom: 10px;
        }

        .subtitle {
            text-align: center;
            color: #666;
            font-size: 14px;
            margin-bottom: 25px;
            line-height: 1.5;
        }

        label {
            display: block;
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 8px;
            color: #333;
        }

        input {
            width: 100%;
            padding: 13px;
            border: 1px solid #ccc;
            border-radius: 7px;
            margin-bottom: 18px;
            font-size: 15px;
        }

        input:focus {
            outline: none;
            border-color: #166534;
        }

        button {
            width: 100%;
            padding: 13px;
            border: none;
            border-radius: 7px;
            background: #166534;
            color: white;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #14532d;
        }

        .message {
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 18px;
            font-size: 14px;
            text-align: center;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .back {
            display: block;
            text-align: center;
            margin-top: 20px;
            color: #166534;
            text-decoration: none;
            font-size: 14px;
        }

        .back:hover {
            text-decoration: underline;
        }
    </style>
    <link rel="stylesheet" href="assets/css/auth-theme.css?v=20261129-1">
    <link rel="icon" type="image/png" href="assets/images/icon-192.png">
</head>

<body class="auth-blue">

    <div class="container">

        <img class="auth-brand-logo" src="assets/images/it-pulse-logo.png" alt="IT-PULSE">

        <h2>Reset Password</h2>

        <p class="subtitle">
            Create a new password for your IT-PULSE account.
        </p>

        <?php if ($message): ?>
            <div class="message <?= htmlspecialchars($messageType) ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($messageType === "success"): ?>

            <a href="login.php" class="back">
                Proceed to Login
            </a>

        <?php else: ?>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION["reset_password_csrf"]) ?>">

                <label>New Password</label>

                <input
                    type="password"
                    name="new_password"
                    placeholder="Enter new password"
                    minlength="8"
                    required
                    autocomplete="new-password">

                <label>Confirm New Password</label>

                <input
                    type="password"
                    name="confirm_password"
                    placeholder="Confirm new password"
                    minlength="8"
                    required
                    autocomplete="new-password">

                <button type="submit">
                    Reset Password
                </button>

            </form>

            <a href="login.php" class="back">
                Back to Login
            </a>

        <?php endif; ?>

    </div>

</body>

</html>
