<?php
require_once __DIR__ . "/config/session.php";
require_once __DIR__ . "/config/database.php";

date_default_timezone_set("Asia/Manila");

$message = "";
$messageType = "";

// Check OTP request session
if (
    empty($_SESSION["otp_user_id"]) ||
    empty($_SESSION["otp_email"])
) {
    header("Location: forgot_password.php");
    exit;
}

if (empty($_SESSION["verify_otp_csrf"])) {
    $_SESSION["verify_otp_csrf"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $otpInput = $_POST["otp"] ?? "";
    $csrfToken = $_POST["csrf_token"] ?? "";

    $otp = is_string($otpInput) ? trim($otpInput) : "";
    $csrfToken = is_string($csrfToken) ? $csrfToken : "";

    if (!hash_equals($_SESSION["verify_otp_csrf"], $csrfToken)) {

        $message = "Invalid request. Please try again.";
        $messageType = "error";
    } elseif (!preg_match('/^[0-9]{6}$/', $otp)) {

        $message = "Please enter a valid 6-digit OTP.";
        $messageType = "error";
    } else {

        $userId = (int) $_SESSION["otp_user_id"];

        try {

            $stmt = $pdo->prepare("
                SELECT otp_id, otp_hash, expires_at, attempts
                FROM password_reset_otps
                WHERE user_id = ?
                  AND used_at IS NULL
                ORDER BY created_at DESC, otp_id DESC
                LIMIT 1
            ");

            $stmt->execute([$userId]);
            $otpRecord = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$otpRecord) {

                $message = "No valid OTP found. Please request a new code.";
                $messageType = "error";
            } elseif (strtotime($otpRecord["expires_at"]) <= time()) {

                $message = "Your OTP has expired. Please request a new code.";
                $messageType = "error";
            } elseif ((int) $otpRecord["attempts"] >= 5) {

                $message = "Too many incorrect attempts. Please request a new OTP.";
                $messageType = "error";
            } elseif (!password_verify($otp, $otpRecord["otp_hash"])) {

                $updateStmt = $pdo->prepare("
                    UPDATE password_reset_otps
                    SET attempts = attempts + 1
                    WHERE otp_id = ?
                ");

                $updateStmt->execute([$otpRecord["otp_id"]]);

                $message = "Incorrect OTP. Please check your email and try again.";
                $messageType = "error";
            } else {

                // Mark OTP as used.
                $updateStmt = $pdo->prepare("
                    UPDATE password_reset_otps
                    SET used_at = NOW()
                    WHERE otp_id = ?
                      AND used_at IS NULL
                ");

                $updateStmt->execute([$otpRecord["otp_id"]]);

                if ($updateStmt->rowCount() !== 1) {
                    $message = "OTP could not be verified. Please request a new code.";
                    $messageType = "error";
                } else {

                    // Mark this session as verified.
                    $_SESSION["otp_verified"] = true;
                    $_SESSION["otp_verified_at"] = time();

                    header("Location: reset_password.php");
                    exit;
                }
            }
        } catch (PDOException $error) {

            error_log("OTP verification error: " . $error->getMessage());

            $message = "Something went wrong. Please try again.";
            $messageType = "error";
        }
    }

    $_SESSION["verify_otp_csrf"] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>IT-PULSE | Verify OTP</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #f1f5f9;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .container {
            width: 100%;
            max-width: 430px;
            background: white;
            padding: 35px;
            border-radius: 18px;
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.08);
        }

        .logo {
            text-align: center;
            margin-bottom: 25px;
        }

        .logo h1 {
            color: #166534;
            font-size: 30px;
        }

        .logo p {
            color: #64748b;
            font-size: 13px;
            margin-top: 8px;
        }

        h2 {
            text-align: center;
            color: #1e293b;
            margin-bottom: 10px;
        }

        .description {
            text-align: center;
            color: #64748b;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 25px;
        }

        label {
            display: block;
            color: #334155;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 8px;
        }

        input {
            width: 100%;
            padding: 15px;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            outline: none;
            font-size: 24px;
            text-align: center;
            letter-spacing: 8px;
            margin-bottom: 20px;
        }

        input:focus {
            border-color: #166534;
            box-shadow: 0 0 0 3px rgba(22, 101, 52, 0.10);
        }

        button {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 9px;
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
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 18px;
            line-height: 1.5;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 22px;
            color: #166534;
            font-size: 14px;
            text-decoration: none;
            font-weight: 600;
        }

        .back-link:hover {
            text-decoration: underline;
        }
    </style>
    <link rel="stylesheet" href="assets/css/auth-theme.css?v=20261129-1">
    <link rel="icon" type="image/png" href="assets/images/icon-192.png">
</head>

<body class="auth-blue">

    <div class="container">

        <div class="logo">
            <img class="auth-brand-logo" src="assets/images/it-pulse-logo.png" alt="IT-PULSE">
            <h1>IT-PULSE</h1>
            <p>QR-Based Attendance & Student Monitoring</p>
        </div>

        <h2>Verify Your Email</h2>

        <p class="description">
            Enter the 6-digit verification code
            sent to your registered email address.
        </p>

        <?php if ($message !== ""): ?>
            <div class="message <?= htmlspecialchars($messageType, ENT_QUOTES, "UTF-8") ?>">
                <?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="verify_otp.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["verify_otp_csrf"], ENT_QUOTES, "UTF-8") ?>">

            <label for="otp">6-Digit OTP Code</label>

            <input
                type="text"
                id="otp"
                name="otp"
                placeholder="000000"
                maxlength="6"
                inputmode="numeric"
                pattern="[0-9]{6}"
                autocomplete="one-time-code"
                required>

            <button type="submit">
                Verify Code
            </button>

        </form>

        <a href="forgot_password.php" class="back-link">
            Request a New Code
        </a>

    </div>

</body>

</html>
