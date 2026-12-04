<?php

require_once __DIR__ . "/includes/auth.php";

date_default_timezone_set("Asia/Manila");

$systemName = "IT-PULSE";
$adminName = $_SESSION["username"] ?? "Administrator";


// ==========================================
// TOTAL ACTIVE STUDENTS
// ==========================================

$totalStudents = (int)$pdo->query("
    SELECT COUNT(*)
    FROM students
    WHERE status = 'Active'
")->fetchColumn();

$registeredPhysicalIDs = (int)$pdo->query("
    SELECT COUNT(*)
    FROM student_id_cards c
    INNER JOIN students s ON s.student_id = c.student_id
    WHERE c.is_active = 1
      AND s.status = 'Active'
")->fetchColumn();


// ==========================================
// TODAY'S ATTENDANCE
// ==========================================

$attendanceStmt = $pdo->prepare("
    SELECT
        SUM(
            CASE
                WHEN ar.attendance_status = 'Present'
                THEN 1 ELSE 0
            END
        ) AS total_present,

        SUM(
            CASE
                WHEN ar.attendance_status = 'Late'
                THEN 1 ELSE 0
            END
        ) AS total_late

    FROM attendance_records ar

    INNER JOIN attendance_sessions s
        ON ar.session_id = s.session_id

    WHERE s.session_date = ?
");

$attendanceStmt->execute([date("Y-m-d")]);

$attendance = $attendanceStmt->fetch(PDO::FETCH_ASSOC);

$presentToday = (int)($attendance["total_present"] ?? 0);
$lateToday = (int)($attendance["total_late"] ?? 0);

$weekStart = date("Y-m-d", strtotime("-6 days"));
$weekEnd = date("Y-m-d");
$weeklyStmt = $pdo->prepare("
    SELECT DATE(s.session_date) AS attendance_day, COUNT(*) AS attendance_count
    FROM attendance_records ar
    INNER JOIN attendance_sessions s ON s.session_id = ar.session_id
    WHERE s.session_date BETWEEN ? AND ?
    GROUP BY DATE(s.session_date)
    ORDER BY attendance_day
");
$weeklyStmt->execute([$weekStart, $weekEnd]);
$weeklyRows = $weeklyStmt->fetchAll(PDO::FETCH_ASSOC);
$weeklyCounts = [];
foreach ($weeklyRows as $weeklyRow) {
    $weeklyCounts[$weeklyRow["attendance_day"]] = (int)$weeklyRow["attendance_count"];
}

$weekChart = [];
for ($dayOffset = 6; $dayOffset >= 0; $dayOffset--) {
    $chartDate = date("Y-m-d", strtotime("-$dayOffset days"));
    $weekChart[] = [
        "label" => date("D", strtotime($chartDate)),
        "date" => $chartDate,
        "count" => $weeklyCounts[$chartDate] ?? 0,
    ];
}
$weekChartMax = max(1, max(array_column($weekChart, "count")));
$chartCoordinates = [];
foreach ($weekChart as $index => $dayPoint) {
    $x = 38 + ($index * 100);
    $y = 145 - (($dayPoint["count"] / $weekChartMax) * 112);
    $chartCoordinates[] = round($x, 1) . "," . round($y, 1);
}
$chartPointString = implode(" ", $chartCoordinates);
$chartAreaPath = "M" . str_replace(" ", " L", $chartPointString) . " L638,153 L38,153 Z";


// ==========================================
// RECENT ATTENDANCE
// ==========================================

$recentStmt = $pdo->query("
    SELECT
        st.student_number,
        st.first_name,
        st.middle_name,
        st.last_name,
        st.year_level,
        ar.attendance_status,
        ar.scanned_at

    FROM attendance_records ar

    INNER JOIN students st
        ON ar.student_id = st.student_id

    ORDER BY ar.scanned_at DESC

    LIMIT 5
");

$recentAttendance = $recentStmt->fetchAll(PDO::FETCH_ASSOC);


// HTML ESCAPE FUNCTION
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

?>


<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($systemName); ?> | Admin Dashboard</title>

    <link rel="icon" type="image/png" href="assets/images/icon-192.png">
    <link rel="stylesheet" href="assets/css/style.css?v=20261129-2">

</head>


<body>

    <div class="dashboard">


        <!-- SIDEBAR -->

        <aside class="sidebar">

            <div class="logo">
                <span class="sidebar-logo" role="img" aria-label="CSuCC IT-PULSE"></span>
                <strong>IT<span>-PULSE</span></strong>
            </div>

            <p class="sidebar-subtitle">
                IT Department Attendance System
            </p>


            <p class="menu-label">MAIN MENU</p>

            <a href="index.php" class="nav-link active">
                <svg class="nav-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="m3 10 9-7 9 7"/><path d="M5 9v11h14V9"/><path d="M9 20v-6h6v6"/></svg>
                <span>Dashboard</span>
            </a>


            <a href="admin/students.php" class="nav-link">
                <svg class="nav-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3 20v-1a6 6 0 0 1 12 0v1"/><circle cx="18" cy="9" r="2"/><path d="M17 15a4 4 0 0 1 4 4v1"/></svg>
                <span>Students</span>
            </a>
            <a href="admin/student_accounts.php" class="nav-link">
                <svg class="nav-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.7-1.5 1.7-2 3-2s2.3.5 3 2M15 10h3M15 14h3"/></svg>
                <span>Student Accounts</span>
            </a>
            <a href="admin/qr_codes.php" class="nav-link">
                <svg class="nav-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3z"/><path d="M14 14h3v3h-3zM20 14v2M14 20h2M19 19h2v2h-2z"/></svg>
                <span>QR Codes</span>
            </a>

            <a href="admin/sessions.php" class="nav-link">
                <svg class="nav-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18M8 14h3M8 17h3M15 14h2"/></svg>
                <span>Attendance Sessions</span>
            </a>

            <a href="admin/scanner.php" class="nav-link">
                <svg class="nav-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4"/><path d="M7 12h10M12 7v10"/></svg>
                <span>QR Scanner</span>
            </a>

            <a href="id-station/index.php" class="nav-link">
                <svg class="nav-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.7-1.5 1.7-2 3-2s2.3.5 3 2M15 10h3M15 14h3"/></svg>
                <span>ID Station</span>
            </a>


            <p class="menu-label">MANAGEMENT</p>

            <a href="admin/attendance.php" class="nav-link">
                <svg class="nav-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h14v17H5zM8 8h8M8 12h4M8 16h6"/><path d="m15 13 2 2 4-5"/></svg>
                <span>Attendance Records</span>
            </a>

            <a href="admin/reports.php" class="nav-link">
                <svg class="nav-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20V4M4 20h17"/><path d="m7 15 4-4 3 2 5-7"/></svg>
                <span>Reports &amp; Analytics</span>
            </a>


            <p class="menu-label">ACCOUNT</p>

            <a href="/IT-PULSE/admin/settings.php" class="nav-link">
                <svg class="nav-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1-1.7 2.9-.2-.1a1.7 1.7 0 0 0-1.8.1l-.2.1h-3.4l-.1-.2a1.7 1.7 0 0 0-1.5-1l-.3-.1-1.7-2.9.2-.2A1.7 1.7 0 0 0 9.5 14l-.1-.3v-3.4l.2-.1a1.7 1.7 0 0 0 1-1.5l.1-.3 2.9-1.7.2.2a1.7 1.7 0 0 0 1.8 0l.2-.1 2.9 1.7-.1.3a1.7 1.7 0 0 0 .1 1.8l.1.2v3.4z"/></svg>
                <span>Settings</span>
            </a>

            <a href="logout.php" class="nav-link">
                <svg class="nav-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3"/><path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/></svg>
                <span>Logout</span>
            </a>

        </aside>


        <!-- MAIN CONTENT -->

        <main class="main-content">


            <!-- HEADER -->

            <header class="topbar">

                <div>

                    <h1>Dashboard Overview</h1>

                    <p id="currentDate"></p>

                </div>

                <a class="admin-profile" href="admin/settings.php" aria-label="Manage administrator profile for <?= e($adminName); ?>">
                    <span class="admin-avatar" aria-hidden="true"><svg class="ui-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span>
                    <span class="admin-profile-copy"><small>Administrator</small><strong><?= e($adminName); ?></strong></span>
                    <span class="admin-profile-action">Manage</span>
                </a>

            </header>


            <!-- STATISTICS -->

            <section class="stats-grid">


                <div class="stat-card">

                    <p><svg class="ui-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3 20v-1a6 6 0 0 1 12 0v1M18 9h3M19.5 7.5v3"/></svg>Total IT Students</p>

                    <h2><?= $totalStudents; ?></h2>

                    <small>Registered students</small>

                </div>

                <div class="stat-card">

                    <p><svg class="ui-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.7-1.5 1.7-2 3-2s2.3.5 3 2M15 10h3M15 14h3"/></svg>Registered IDs</p>

                    <h2><?= $registeredPhysicalIDs; ?></h2>

                    <small>Active physical cards</small>

                </div>


                <div class="stat-card">

                    <p><svg class="ui-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/></svg>Present Today</p>

                    <h2><?= $presentToday; ?></h2>

                    <small>Attendance recorded</small>

                </div>


                <div class="stat-card">

                    <p><svg class="ui-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>Late Today</p>

                    <h2><?= $lateToday; ?></h2>

                    <small>Late attendance</small>

                </div>


            </section>

            <section class="panel attendance-chart-panel" aria-labelledby="attendanceChartHeading">
                <div class="chart-heading">
                    <div>
                        <h2 id="attendanceChartHeading">Attendance Overview</h2>
                        <p>Check-ins recorded during the last seven days</p>
                    </div>
                    <span class="chart-period">This week</span>
                </div>
                <div class="attendance-chart-wrap">
                    <div class="chart-scale" aria-hidden="true">
                        <span><?= $weekChartMax ?></span>
                        <span><?= (int)round($weekChartMax / 2) ?></span>
                        <span>0</span>
                    </div>
                    <svg class="attendance-chart" viewBox="0 0 680 172" role="img" aria-label="Attendance check-ins for the last seven days">
                        <defs>
                            <linearGradient id="attendanceFill" x1="0" x2="0" y1="0" y2="1">
                                <stop offset="0" stop-color="#1689ff" stop-opacity=".22"/>
                                <stop offset="1" stop-color="#1689ff" stop-opacity="0"/>
                            </linearGradient>
                        </defs>
                        <path class="chart-grid-line" d="M38 33H638M38 89H638M38 145H638"/>
                        <path class="chart-area" d="<?= e($chartAreaPath) ?>"/>
                        <polyline class="chart-line" points="<?= e($chartPointString) ?>"/>
                        <?php foreach ($weekChart as $index => $dayPoint): ?>
                            <?php
                            $pointX = 38 + ($index * 100);
                            $pointY = 145 - (($dayPoint["count"] / $weekChartMax) * 112);
                            ?>
                            <circle class="chart-point" cx="<?= $pointX ?>" cy="<?= round($pointY, 1) ?>" r="4">
                                <title><?= e($dayPoint["label"] . ": " . $dayPoint["count"] . " check-ins") ?></title>
                            </circle>
                        <?php endforeach; ?>
                    </svg>
                    <div class="chart-day-labels" aria-hidden="true">
                        <?php foreach ($weekChart as $dayPoint): ?>
                            <span><?= e($dayPoint["label"]) ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>


            <!-- CONTENT -->

            <section class="content-grid">


                <!-- RECENT ATTENDANCE -->

                <div class="panel">

                    <h3>Recent Attendance</h3>

                    <table>

                        <thead>

                            <tr>
                                <th>Student ID</th>
                                <th>Student Name</th>
                                <th>Year</th>
                                <th>Time</th>
                                <th>Status</th>
                            </tr>

                        </thead>


                        <tbody>

                            <?php if ($recentAttendance): ?>

                                <?php foreach ($recentAttendance as $record): ?>

                                    <tr>

                                        <td>
                                            <?= e($record["student_number"]); ?>
                                        </td>


                                        <td>
                                            <?= e(
                                                $record["first_name"] . " " .
                                                    ($record["middle_name"]
                                                        ? $record["middle_name"] . " "
                                                        : "") .
                                                    $record["last_name"]
                                            ); ?>
                                        </td>


                                        <td>
                                            <?php $yearLevel = (int)$record["year_level"]; ?>
                                            <?= $yearLevel . ($yearLevel === 1 ? "st" : ($yearLevel === 2 ? "nd" : ($yearLevel === 3 ? "rd" : "th"))) ?> Year
                                        </td>


                                        <td>
                                            <?= e(date(
                                                "h:i A",
                                                strtotime($record["scanned_at"])
                                            )); ?>
                                        </td>


                                        <td>

                                            <span class="status <?= strtolower(e($record["attendance_status"])); ?>">

                                                <?= e($record["attendance_status"]); ?>

                                            </span>

                                        </td>

                                    </tr>

                                <?php endforeach ?>


                            <?php else: ?>

                                <tr>

                                    <td colspan="5" style="text-align:center;">
                                        No attendance records available.
                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>




                <!-- QUICK ACTIONS -->

                <div class="panel">

                    <h3>Quick Actions</h3>


                    <a class="action-btn" href="admin/students.php">
                        <svg class="ui-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3"/><path d="M3 20v-1a6 6 0 0 1 12 0v1M19 8v6M16 11h6"/></svg>
                        <span>Register Student</span>
                    </a>


                    <a class="action-btn" href="admin/sessions.php">
                        <svg class="ui-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18M12 13v5M9.5 15.5h5"/></svg>
                        <span>Create Attendance Session</span>
                    </a>


                    <a class="action-btn" href="admin/scanner.php">
                        <svg class="ui-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V4h4M16 4h4v4M20 16v4h-4M8 20H4v-4"/><path d="M7 12h10M12 7v10"/></svg>
                        <span>Open QR Scanner</span>
                    </a>

                    <a class="action-btn" href="id-station/index.php">
                        <svg class="ui-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.7-1.5 1.7-2 3-2s2.3.5 3 2M15 10h3M15 14h3"/></svg>
                        <span>Open ID Registration &amp; Scanner</span>
                    </a>


                    <a class="action-btn" href="admin/reports.php">
                        <svg class="ui-icon" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20V4M4 20h17"/><path d="m7 15 4-4 3 2 5-7"/></svg>
                        <span>View Attendance Reports</span>
                    </a>

                </div>

            </section>

        </main>

    </div>


    <script src="assets/js/app.js"></script>

</body>

</html>
