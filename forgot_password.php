
<?php
require_once __DIR__ . "/config/session.php";
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/config/mail.php";

date_default_timezone_set("Asia/Manila");

$message = "";
$messageType = "";

if (empty($_SESSION["forgot_password_csrf"])) {
    $_SESSION["forgot_password_csrf"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $emailInput = $_POST["email"] ?? "";
    $csrfToken = $_POST["csrf_token"] ?? "";

    $email = is_string($emailInput)
        ? strtolower(trim($emailInput))
        : "";

    $csrfToken = is_string($csrfToken)
        ? $csrfToken
        : "";

    if (!hash_equals($_SESSION["forgot_password_csrf"], $csrfToken)) {

        $message = "Invalid request. Please refresh the page.";
        $messageType = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";
        $messageType = "error";

    } else {

        try {

            // Find active Admin or Student account.
            $stmt = $pdo->prepare("
                SELECT
                    u.user_id,
                    u.username,
                    u.role,
                    u.email AS registered_email
                FROM users u
                WHERE LOWER(u.email) = ?
                  AND u.role = 'Admin'
                  AND u.account_status = 'Active'

                UNION ALL

                SELECT
                    u.user_id,
                    u.username,
                    u.role,
                    s.email AS registered_email
                FROM users u
                INNER JOIN students s
                    ON s.student_id = u.student_id
                WHERE LOWER(s.email) = ?
                  AND u.role = 'Student'
                  AND u.account_status = 'Active'
                  AND s.status = 'Active'
            ");

            $stmt->execute([$email, $email]);

            $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (count($accounts) > 1) {

                // Avoid sending a code when an email belongs
                // to multiple accounts.
                $message = "If an active account is registered with that email, an OTP will be sent.";
                $messageType = "success";

            } elseif (count($accounts) === 1) {

                $account = $accounts[0];

                $userId = (int) $account["user_id"];

                // Remove previous unused OTPs.
                $deleteStmt = $pdo->prepare("
                    DELETE FROM password_reset_otps
                    WHERE user_id = ?
                      AND used_at IS NULL
                ");

                $deleteStmt->execute([$userId]);

                // Generate a cryptographically secure 6-digit OTP.
                $otp = (string) random_int(100000, 999999);

                // Hash OTP before database storage.
                $otpHash = password_hash($otp, PASSWORD_DEFAULT);

                // OTP expires after 5 minutes.
                $expiresAt = date(
                    "Y-m-d H:i:s",
                    time() + 300
                );

                // Save OTP hash.
                $insertStmt = $pdo->prepare("
                    INSERT INTO password_reset_otps
                        (user_id, otp_hash, expires_at)
                    VALUES (?, ?, ?)
                ");

                $insertStmt->execute([
                    $userId,
                    $otpHash,
                    $expiresAt
                ]);

                try {

                    $mail = createMailer();

                    $mail->addAddress($email);
                    $mail->Subject = "IT-PULSE Password Reset OTP";

                    $safeUsername = htmlspecialchars(
                        $account["username"],
                        ENT_QUOTES,
                        "UTF-8"
                    );

                    $mail->Body = "
                        <div style='font-family:Arial,sans-serif;
                                    max-width:600px;
                                    margin:auto;
                                    color:#334155;'>

                            <h2 style='color:#166534;'>
                                IT-PULSE
                            </h2>

                            <h3>Password Reset Verification</h3>

                            <p>
                                Hello {$safeUsername},
                            </p>

                            <p>
                                You requested to reset your
                                IT-PULSE account password.
                            </p>

                            <p>
                                Your 6-digit verification code is:
                            </p>

                            <div style='background:#f0fdf4;
                                        padding:20px;
                                        text-align:center;
                                        border-radius:10px;'>

                                <h1 style='color:#166534;
                                           letter-spacing:8px;
                                           margin:0;'>
                                    {$otp}
                                </h1>

                            </div>

                            <p>
                                This OTP expires in
                                <strong>5 minutes</strong>.
                            </p>

                            <p>
                                Do not share this code with anyone.
                            </p>

                            <p>
                                If you did not request this,
                                please ignore this email.
                            </p>

                            <hr>

                            <small>
                                IT-PULSE | IT Department
                            </small>

                        </div>
                    ";

                    $mail->AltBody =
                        "Your IT-PULSE password reset OTP is: " .
                        $otp .
                        ". It expires in 5 minutes.";

                    $mail->send();

                    $_SESSION["otp_user_id"] = $userId;
                    $_SESSION["otp_email"] = $email;
                    $_SESSION["otp_verified"] = false;

                } catch (Exception $mailError) {

                    // Remove OTP if sending fails.
                    $removeStmt = $pdo->prepare("
                        DELETE FROM password_reset_otps
                        WHERE user_id = ?
                          AND used_at IS NULL
                    ");

                    $removeStmt->execute([$userId]);

                    error_log(
                        "IT-PULSE OTP email error: " .
                        $mailError->getMessage()
                    );

                    $message = "Unable to send OTP. Please check the email configuration and try again.";
                    $messageType = "error";
                }

                if ($messageType !== "error") {

                    header("Location: verify_otp.php");
                    exit;
                }

            } else {

                // Same response for unknown email.
                $message = "If an active account is registered with that email, an OTP will be sent.";
                $messageType = "success";
            }

        } catch (PDOException $databaseError) {

            error_log(
                "IT-PULSE OTP database error: " .
                $databaseError->getMessage()
            );

            $message = "Something went wrong. Please try again later.";
            $messageType = "error";
        }
    }

    $_SESSION["forgot_password_csrf"] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>IT-PULSE | Forgot Password</title>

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
            box-shadow: 0 10px 35px rgba(0,0,0,0.08);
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
            padding: 13px;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            font-size: 15px;
            outline: none;
            margin-bottom: 20px;
        }

        input:focus {
            border-color: #166534;
            box-shadow: 0 0 0 3px rgba(22,101,52,0.10);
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

        <h2>Forgot Password?</h2>

        <p class="description">
            Enter your registered email address.
            We will send a 6-digit verification code.
        </p>

        <?php if ($message !== ""): ?>
            <div class="message <?= htmlspecialchars($messageType, ENT_QUOTES, "UTF-8") ?>">
                <?= htmlspecialchars($message, ENT_QUOTES, "UTF-8") ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="forgot_password.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["forgot_password_csrf"], ENT_QUOTES, "UTF-8") ?>">

            <label for="email">Registered Email Address</label>

            <input
                type="email"
                id="email"
                name="email"
                placeholder="Enter your registered email"
                maxlength="150"
                autocomplete="email"
                required>

            <button type="submit">
                Send Verification Code
            </button>

        </form>

        <a href="login.php" class="back-link">
            &larr; Back to Login
        </a>

    </div>

</body>

</html>
