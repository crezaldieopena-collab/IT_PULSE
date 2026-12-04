<?php
require_once __DIR__ . "/config/session.php";
require_once __DIR__ . "/config/database.php";

// Redirect if already logged in
if (isset($_SESSION["user_id"])) {
    if (($_SESSION["role"] ?? "") === "Admin") {
        header("Location: index.php");
        exit;
    }

    if (($_SESSION["role"] ?? "") === "Student") {
        header("Location: student/dashboard.php");
        exit;
    }
}

// CSRF Token
if (empty($_SESSION["login_csrf"])) {
    $_SESSION["login_csrf"] = bin2hex(random_bytes(32));
}

$error = "";
$selectedRole = "Student";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $selectedRole = $_POST["role"] ?? "Student";
    $usernameInput = $_POST["username"] ?? "";
    $password = $_POST["password"] ?? "";
    $csrfToken = $_POST["csrf_token"] ?? "";

    // Validate input types
    if (!is_string($selectedRole)) {
        $selectedRole = "Student";
    }

    $username = is_string($usernameInput)
        ? trim($usernameInput)
        : "";

    if (!is_string($password)) {
        $password = "";
    }

    if (!is_string($csrfToken)) {
        $csrfToken = "";
    }

    if (!in_array($selectedRole, ["Admin", "Student"], true)) {
        $error = "Invalid login role.";
    } elseif (
        !hash_equals($_SESSION["login_csrf"], $csrfToken)
    ) {
        $error = "Invalid request. Please try again.";
    } elseif ($username === "" || $password === "") {
        $error = "Please enter your username and password.";
    } else {

        $stmt = $pdo->prepare("
            SELECT user_id, username, password, role,
                   account_status, student_id
            FROM users
            WHERE username = ?
            LIMIT 1
        ");

        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            $user &&
            $user["role"] === $selectedRole &&
            $user["account_status"] === "Active" &&
            password_verify($password, $user["password"])
        ) {

            // Additional student validation
            if ($selectedRole === "Student") {

                $studentStmt = $pdo->prepare("
                    SELECT student_id
                    FROM students
                    WHERE student_id = ?
                      AND status = 'Active'
                    LIMIT 1
                ");

                $studentStmt->execute([$user["student_id"]]);
                $student = $studentStmt->fetch(PDO::FETCH_ASSOC);

                if (!$student) {
                    $error = "Your student account is inactive.";
                }
            }

            if ($error === "") {

                session_regenerate_id(true);

                $_SESSION["user_id"] = $user["user_id"];
                $_SESSION["username"] = $user["username"];
                $_SESSION["role"] = $user["role"];

                if ($selectedRole === "Student") {
                    $_SESSION["student_id"] = $user["student_id"];
                }

                unset($_SESSION["login_csrf"]);

                if ($selectedRole === "Admin") {
                    header("Location: index.php");
                    exit;
                }

                if ($selectedRole === "Student") {
                    header("Location: student/dashboard.php");
                    exit;
                }
            }
        } else {
            $error = "Incorrect username or password for the selected portal.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sign In | IT-PULSE</title>
    <meta name="theme-color" content="#071a35">
    <link rel="icon" type="image/png" href="assets/images/icon-192.png">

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

        .login-container {
            width: 100%;
            max-width: 430px;
            background: #ffffff;
            padding: 35px;
            border-radius: 18px;
            box-shadow: 0 10px 35px rgba(0, 0, 0, 0.08);
        }

        .logo {
            text-align: center;
            margin-bottom: 25px;
        }

        .institution-logo {
            display: block;
            width: 200px;
            height: 170px;
            object-fit: contain;
            margin: 0 auto 12px;
        }

        .logo h1 {
            color: #166534;
            font-size: 30px;
            letter-spacing: 1px;
        }

        .logo p {
            color: #64748b;
            font-size: 13px;
            margin-top: 8px;
        }

        h2 {
            text-align: center;
            color: #1e293b;
            margin-bottom: 8px;
        }

        .subtitle {
            text-align: center;
            color: #64748b;
            font-size: 14px;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #334155;
            font-size: 14px;
            font-weight: 600;
        }

        input[type="text"],
        input[type="password"] {
            width: 100%;
            padding: 13px;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            outline: none;
            font-size: 15px;
            transition: 0.2s;
        }

        input:focus {
            border-color: #166534;
            box-shadow: 0 0 0 3px rgba(22, 101, 52, 0.10);
        }

        .forgot-password {
            display: block;
            text-align: right;
            margin-top: -7px;
            margin-bottom: 20px;
        }

        .forgot-password a {
            color: #166534;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
        }

        .forgot-password a:hover {
            text-decoration: underline;
        }

        .login-btn {
            width: 100%;
            border: none;
            padding: 14px;
            background: #166534;
            color: white;
            border-radius: 9px;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.2s;
        }

        .login-btn:hover {
            background: #14532d;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
            padding: 12px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 18px;
            text-align: center;
        }

        .portal-section {
            margin-top: 25px;
            border-top: 1px solid #e2e8f0;
            padding-top: 22px;
        }

        .portal-title {
            text-align: center;
            color: #475569;
            font-size: 13px;
            margin-bottom: 15px;
        }

        .portal-buttons {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .portal-btn {
            padding: 15px 10px;
            border: 1px solid #e2e8f0;
            background: #ffffff;
            border-radius: 12px;
            cursor: pointer;
            transition: 0.2s;
            color: #334155;
        }

        .portal-btn:hover {
            background: #f8fafc;
            border-color: #94a3b8;
        }

        .portal-btn.active {
            border: 2px solid #166534;
            background: #f0fdf4;
            color: #166534;
        }

        .portal-icon {
            font-size: 25px;
            margin-bottom: 8px;
        }

        .portal-btn strong {
            display: block;
            font-size: 14px;
        }

        .portal-btn small {
            display: block;
            margin-top: 5px;
            font-size: 11px;
            color: #64748b;
        }

        .footer {
            text-align: center;
            font-size: 12px;
            color: #94a3b8;
            margin-top: 25px;
        }

        @media (max-width: 480px) {
            .login-container {
                padding: 25px;
            }
        }

        :root {
            --login-green: #173e35;
            --login-accent: #55a777;
            --login-ink: #1c2d25;
            --login-muted: #68776f;
            --login-border: #e1e9e3;
        }

        body {
            min-height: 100vh;
            padding: clamp(14px, 4vh, 36px);
            background:
                radial-gradient(circle at 10% 12%, rgba(99, 173, 126, .15), transparent 27rem),
                linear-gradient(135deg, #edf3ef, #f7f9f7 52%, #e8f0ea);
            color: var(--login-ink);
            font-family: Inter, "Segoe UI", Arial, sans-serif;
        }

        .login-container {
            display: grid;
            grid-template-columns: minmax(0, .92fr) minmax(0, 1.08fr);
            width: min(100%, 1000px);
            max-width: 1000px;
            min-height: 610px;
            padding: 0;
            overflow: hidden;
            border: 1px solid rgba(222, 232, 225, .9);
            border-radius: 24px;
            background: white;
            box-shadow: 0 28px 75px rgba(30, 65, 45, .14);
        }

        .login-brand-panel {
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 40px;
            min-width: 0;
            padding: clamp(28px, 4vw, 50px);
            overflow: hidden;
            background:
                radial-gradient(circle at 88% 83%, rgba(121, 200, 149, .22), transparent 15rem),
                linear-gradient(150deg, #173e35, #1f6044);
            color: white;
        }

        .login-brand-panel::after {
            position: absolute;
            right: -95px;
            bottom: -130px;
            width: 330px;
            height: 330px;
            border: 1px solid rgba(255,255,255,.12);
            border-radius: 50%;
            content: "";
            pointer-events: none;
        }

        .brand-lockup {
            position: relative;
            z-index: 1;
            display: inline-flex;
            align-items: center;
            gap: 13px;
            color: white;
            text-decoration: none;
        }

        .institution-logo {
            width: 64px;
            height: 64px;
            margin: 0;
            padding: 5px;
            border: 1px solid rgba(255,255,255,.5);
            border-radius: 15px;
            background: white;
            object-fit: contain;
        }

        .brand-lockup span {
            display: grid;
            gap: 3px;
        }

        .brand-lockup strong {
            font-size: 19px;
            letter-spacing: .06em;
        }

        .brand-lockup small {
            color: #d0e5d7;
            font-size: 12px;
        }

        .login-brand-copy {
            position: relative;
            z-index: 1;
            max-width: 390px;
            margin: auto 0;
        }

        .brand-eyebrow,
        .form-eyebrow {
            margin: 0 0 12px;
            color: #a8ddb9;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .14em;
            text-transform: uppercase;
        }

        .login-brand-copy h1 {
            margin: 0;
            font-size: clamp(32px, 4vw, 48px);
            line-height: 1.08;
            letter-spacing: -.04em;
        }

        .login-brand-copy > p:last-child {
            max-width: 345px;
            margin: 18px 0 0;
            color: #d7e8dc;
            font-size: 15px;
            line-height: 1.7;
        }

        .brand-footer {
            position: relative;
            z-index: 1;
            margin: 0;
            color: #c0d8c8;
            font-size: 12px;
        }

        .login-form-panel {
            min-width: 0;
            align-self: center;
            padding: clamp(28px, 5vw, 58px);
        }

        .form-eyebrow {
            margin-bottom: 8px;
            color: #43815d;
        }

        .login-form-panel h2 {
            margin: 0;
            color: var(--login-ink);
            font-size: 29px;
            text-align: left;
            letter-spacing: -.03em;
        }

        .subtitle {
            margin: 7px 0 25px;
            color: var(--login-muted);
            font-size: 14px;
            text-align: left;
        }

        .form-group {
            margin-bottom: 17px;
        }

        label {
            margin-bottom: 7px;
            color: #35483c;
            font-size: 13px;
            font-weight: 700;
        }

        input[type="text"],
        input[type="password"] {
            min-height: 47px;
            padding: 12px 13px;
            border: 1px solid #d6e0d9;
            border-radius: 10px;
            background: #fbfcfb;
            color: var(--login-ink);
            font: inherit;
            transition: border-color .18s ease, box-shadow .18s ease, background .18s ease;
        }

        input:focus {
            border-color: #5b9d73;
            background: white;
            box-shadow: 0 0 0 4px rgba(75, 148, 99, .12);
            outline: none;
        }

        .password-input {
            display: flex;
            align-items: stretch;
            overflow: hidden;
            border: 1px solid #d6e0d9;
            border-radius: 10px;
            background: #fbfcfb;
        }

        .password-input input[type="password"],
        .password-input input[type="text"] {
            min-width: 0;
            border: 0;
            border-radius: 0;
            background: transparent;
            box-shadow: none;
        }

        .password-input:focus-within {
            border-color: #5b9d73;
            box-shadow: 0 0 0 4px rgba(75, 148, 99, .12);
            background: white;
        }

        .password-input input:focus {
            outline: none;
        }

        .password-toggle {
            display: inline-flex;
            width: 48px;
            min-height: 46px;
            flex: 0 0 48px;
            align-items: center;
            justify-content: center;
            padding: 0;
            border: 0;
            border-left: 1px solid #e3ebe5;
            background: transparent;
            color: #3b7754;
            cursor: pointer;
            transition: background .18s ease, color .18s ease;
        }

        .password-toggle:hover {
            background: #f0f7f2;
            color: #205743;
        }

        .password-toggle svg {
            width: 20px;
            height: 20px;
        }

        .password-toggle .eye-off-icon,
        .password-toggle[aria-pressed="true"] .eye-icon {
            display: none;
        }

        .password-toggle[aria-pressed="true"] .eye-off-icon {
            display: block;
        }

        .forgot-password {
            margin: -4px 0 18px;
        }

        .forgot-password a {
            color: #36734f;
            font-size: 13px;
            font-weight: 700;
        }

        .login-btn {
            min-height: 48px;
            padding: 13px 16px;
            border-radius: 10px;
            background: var(--login-green);
            font: inherit;
            font-size: 14px;
            font-weight: 750;
            box-shadow: 0 7px 15px rgba(23, 62, 53, .15);
            transition: transform .18s ease, background .18s ease, box-shadow .18s ease;
        }

        .login-btn:hover {
            background: #205b43;
            box-shadow: 0 10px 19px rgba(23, 62, 53, .2);
            transform: translateY(-1px);
        }

        .error {
            border: 1px solid #f2caca;
            text-align: left;
        }

        .portal-section {
            margin-top: 23px;
            padding-top: 20px;
            border-top-color: var(--login-border);
        }

        .portal-title {
            margin-bottom: 12px;
            color: #526258;
            font-weight: 650;
        }

        .portal-buttons {
            gap: 10px;
        }

        .portal-btn {
            min-height: 99px;
            padding: 13px 10px;
            border: 1px solid var(--login-border);
            border-radius: 12px;
            text-align: left;
        }

        .portal-btn:hover {
            border-color: #99bda4;
            background: #f7faf8;
        }

        .portal-btn.active {
            border: 2px solid #43815d;
            background: #eff7f1;
            box-shadow: inset 0 0 0 1px rgba(67, 129, 93, .05);
        }

        .portal-icon {
            display: grid;
            width: 27px;
            height: 27px;
            place-items: center;
            margin-bottom: 7px;
            border-radius: 8px;
            background: #e6f1e9;
            color: #36734f;
            font-size: 12px;
            font-weight: 800;
        }

        .portal-icon svg {
            width: 18px;
            height: 18px;
            fill: none;
            stroke: currentColor;
            stroke-linecap: round;
            stroke-linejoin: round;
            stroke-width: 1.8;
        }

        .login-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
        }

        .login-btn .ui-icon {
            width: 17px;
            height: 17px;
            fill: none;
            stroke: currentColor;
            stroke-linecap: round;
            stroke-linejoin: round;
            stroke-width: 1.8;
        }

        .portal-btn strong { color: #263a2e; }
        .portal-btn small { color: var(--login-muted); }

        .footer {
            margin-top: 20px;
            color: #7e8d83;
        }

        button:focus-visible,
        a:focus-visible,
        input:focus-visible {
            outline: 3px solid #8bcba0;
            outline-offset: 3px;
        }

        @media (max-width: 760px) {
            body {
                align-items: flex-start;
                padding: 14px;
            }

            .login-container {
                grid-template-columns: 1fr;
                min-height: 0;
                border-radius: 18px;
            }

            .login-brand-panel {
                min-height: 190px;
                gap: 18px;
                padding: 22px;
            }

            .login-brand-copy { margin: 0; }
            .login-brand-copy h1 { font-size: 25px; }
            .login-brand-copy > p:last-child { display: none; }
            .brand-footer { display: none; }

            .login-form-panel {
                padding: 25px clamp(20px, 6vw, 34px) 27px;
            }

            .portal-section { margin-top: 18px; }
        }

        @media (max-width: 400px) {
            .portal-buttons { grid-template-columns: 1fr; }
            .portal-btn { min-height: 76px; }
            .portal-icon { display: none; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                scroll-behavior: auto !important;
                transition-duration: .01ms !important;
                animation-duration: .01ms !important;
            }
        }
    </style>
    <link rel="stylesheet" href="assets/css/auth-theme.css?v=20261129-1">
</head>

<body class="auth-blue login-page">

    <main class="login-container">

        <aside class="login-brand-panel">
            <a class="brand-lockup" href="login.php" aria-label="IT-PULSE sign in">
                <img
                    class="institution-logo"
                    src="assets/images/it-pulse-logo.png"
                    alt="">
                <span>
                    <strong>IT-PULSE</strong>
                    <small>Attendance &amp; ID Station</small>
                </span>
            </a>

            <div class="login-brand-copy">
                <p class="brand-eyebrow">Campus attendance, made simple</p>
                <h1>Your campus day,<br>organized.</h1>
                <p>Sign in to check attendance, manage sessions, and stay up to date with your campus account.</p>
            </div>

            <p class="brand-footer">Scan · Register · Attend</p>
        </aside>

        <section class="login-form-panel" aria-labelledby="loginHeading">
            <p class="form-eyebrow">Secure sign in</p>
            <h2 id="loginHeading">Welcome back</h2>
            <p class="subtitle">Choose your portal and enter your account details.</p>

            <?php if ($error !== ""): ?>
                <div class="error" role="alert" aria-live="assertive">
                    <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION["login_csrf"], ENT_QUOTES, "UTF-8") ?>">

                <input
                    type="hidden"
                    name="role"
                    id="selectedRole"
                    value="<?= htmlspecialchars($selectedRole, ENT_QUOTES, "UTF-8") ?>">

                <div class="form-group">
                    <label for="username" id="usernameLabel">
                        <?= $selectedRole === "Student" ? "School ID Number" : "Username" ?>
                    </label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="<?= $selectedRole === "Student" ? "Example: 251-00213" : "Enter your username" ?>"
                        autocomplete="username"
                        maxlength="50"
                        required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="password-input">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required>
                        <button
                            type="button"
                            class="password-toggle"
                            id="passwordToggle"
                            aria-label="Show password"
                            aria-controls="password"
                            aria-pressed="false"
                            title="Show password">
                            <svg class="eye-icon" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                            <svg class="eye-off-icon" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="m3 3 18 18"/>
                                <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/>
                                <path d="M9.9 5.2A10 10 0 0 1 12 5c6 0 10 7 10 7a14 14 0 0 1-3 3.8M6.2 6.2A14.8 14.8 0 0 0 2 12s3.6 7 10 7a10.6 10.6 0 0 0 4.3-.9"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="forgot-password">
                    <a href="forgot_password.php">Forgot password?</a>
                </div>

                <button type="submit" class="login-btn">
                    <span>Sign in</span>
                    <svg class="ui-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </button>
            </form>

            <div class="portal-section">
                <p class="portal-title">Select your login portal</p>

                <div class="portal-buttons" role="group" aria-label="Choose a login portal">
                    <button
                        type="button"
                        class="portal-btn <?= $selectedRole === 'Student' ? 'active' : '' ?>"
                        aria-pressed="<?= $selectedRole === 'Student' ? 'true' : 'false' ?>"
                        id="studentBtn">
                        <span class="portal-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m2 9 10-5 10 5-10 5L2 9z"/><path d="M6 11v5c3.5 2.7 8.5 2.7 12 0v-5M22 9v6"/></svg></span>
                        <strong>Student Login</strong>
                        <small>Student portal</small>
                    </button>

                    <button
                        type="button"
                        class="portal-btn <?= $selectedRole === 'Admin' ? 'active' : '' ?>"
                        aria-pressed="<?= $selectedRole === 'Admin' ? 'true' : 'false' ?>"
                        id="adminBtn">
                        <span class="portal-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3 20 6v5c0 5-3.2 8-8 10-4.8-2-8-5-8-10V6l8-3z"/><path d="m9 12 2 2 4-4"/></svg></span>
                        <strong>Admin Login</strong>
                        <small>Administration</small>
                    </button>
                </div>
            </div>

            <p class="footer">&copy; <?= date("Y") ?> IT Department</p>
        </section>

    </main>
    <script>
        const selectedRole = document.getElementById("selectedRole");
        const usernameLabel = document.getElementById("usernameLabel");
        const usernameInput = document.getElementById("username");
        const studentButton = document.getElementById("studentBtn");
        const adminButton = document.getElementById("adminBtn");

        function selectRole(role) {
            selectedRole.value = role;
            studentButton.classList.toggle("active", role === "Student");
            adminButton.classList.toggle("active", role === "Admin");
            studentButton.setAttribute("aria-pressed", String(role === "Student"));
            adminButton.setAttribute("aria-pressed", String(role === "Admin"));

            usernameLabel.textContent = role === "Student" ? "School ID Number" : "Username";
            usernameInput.placeholder = role === "Student" ? "Example: 251-00213" : "Enter your username";
        }

        studentButton.addEventListener("click", function() {
            selectRole("Student");
        });

        adminButton.addEventListener("click", function() {
            selectRole("Admin");
        });

        const passwordInput = document.getElementById("password");
        const passwordToggle = document.getElementById("passwordToggle");
        passwordToggle.addEventListener("click", function() {
            const shouldShow = passwordInput.type === "password";
            passwordInput.type = shouldShow ? "text" : "password";
            passwordToggle.setAttribute("aria-pressed", String(shouldShow));
            const actionLabel = shouldShow ? "Hide password" : "Show password";
            passwordToggle.setAttribute("aria-label", actionLabel);
            passwordToggle.setAttribute("title", actionLabel);
        });
    </script>
</body>

</html>
