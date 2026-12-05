<?php

$serverName = "LAPTOP-LU9GF9V1\\SQLEXPRESS";
$connectionOptions = [
    "Database" => "PICKLEBOOK",
    "Uid" => "",
    "PWD" => "",
    "ReturnDatesAsStrings" => true
];

$connected = sqlsrv_connect($serverName, $connectionOptions);
if ($connected == false) {
    die(print_r(sqlsrv_errors(), true));
}

$loginemail = "";
$loginpassword = "";
$pageaction = "";
if ($_POST) {
    $loginemail    = $_POST['loginemail'];
    $loginpassword = $_POST['loginpassword'];
    $pageaction    = $_POST['pageaction'];
}

$hidden = '<input type="hidden" name="loginemail" value="' . $loginemail . '">
           <input type="hidden" name="loginpassword" value="' . $loginpassword . '">
           <input type="hidden" name="pageaction" value="">';

$toBrowse = $hidden . '<input type="hidden" name="search" value="">
           <input type="hidden" name="surface" value="">
           <input type="hidden" name="price" value="">
           <input type="hidden" name="live" value="">
           <input type="hidden" name="mode" value="venues">
           <input type="hidden" name="date" value="">
           <input type="hidden" name="time" value="">';
$toBook = $hidden . '<input type="hidden" name="venue_id" value="0">
           <input type="hidden" name="date" value="">';
$toOpenPlay = $hidden . '<input type="hidden" name="skill" value="All">
           <input type="hidden" name="venue_id" value="0">';
$toAdmin = $hidden . '<input type="hidden" name="venue_id" value="0">';

$sqlLogin = "SELECT * FROM ACCOUNTS WHERE email = '$loginemail' AND password = '$loginpassword'";
$ansLogin = sqlsrv_query($connected, $sqlLogin);
$user = sqlsrv_fetch_array($ansLogin);

$is_logged_in = 0;
$user_role = "guest";
$account_id = 0;
if ($user != null) {
    $is_logged_in = 1;
    $user_role = $user['role'];
    $account_id = $user['ACCOUNT_ID'];
}

$display_name = "Player";
$avatar_initial = "P";
$nav_avatar_path = "";
if ($user != null) {
    $display_name = $user['username'];
    $sqlNav = "SELECT first_name, last_name, avatar_path, UPPER(LEFT(first_name, 1)) AS initial
               FROM PROFILES WHERE ACCOUNT_ID = '$account_id'";
    $ansNav = sqlsrv_query($connected, $sqlNav);
    $NAV = sqlsrv_fetch_array($ansNav);
    if ($NAV != null) {
        if ($NAV['first_name'] != "") {
            $display_name = $NAV['first_name'] . " " . $NAV['last_name'];
            $avatar_initial = $NAV['initial'];
        }
        if ($NAV['avatar_path'] != null) {
            $nav_avatar_path = $NAV['avatar_path'];
        }
    }
}

$has_upcoming_notif = 0;
if ($user_role == "player") {
    $sqlNotif = "SELECT COUNT(BOOKING_ID) AS upcoming FROM COURT_BOOKINGS
                 WHERE ACCOUNT_ID = '$account_id' AND status = 'Confirmed'
                   AND booking_date >= CONVERT(VARCHAR(10), GETDATE(), 23)";
    $ansNotif = sqlsrv_query($connected, $sqlNotif);
    $NOTIF = sqlsrv_fetch_array($ansNotif);
    if ($NOTIF['upcoming'] > 0) {
        $has_upcoming_notif = 1;
    }
}

if ($user_role != "player") {
    header("Location: login.php");
    exit;
}

$sqlName = "SELECT A.username, P.first_name, P.last_name
            FROM ACCOUNTS A LEFT JOIN PROFILES P ON A.ACCOUNT_ID = P.ACCOUNT_ID
            WHERE A.ACCOUNT_ID = '$account_id'";
$ansName = sqlsrv_query($connected, $sqlName);
$NameArray = sqlsrv_fetch_array($ansName);
$player_full_name = $NameArray['first_name'] . " " . $NameArray['last_name'];
if ($NameArray['first_name'] == "" && $NameArray['last_name'] == "") {
    $player_full_name = $NameArray['username'];
    if ($player_full_name == "") {
        $player_full_name = "Player #" . $account_id;
    }
}

$alert_type = "";
$alert_msg = "";

if ($pageaction == "cancel") {
    $booking_id = $_POST['booking_id'];
    $sql = "UPDATE COURT_BOOKINGS SET status = 'Cancelled'
            WHERE BOOKING_ID = '$booking_id' AND ACCOUNT_ID = '$account_id'";
    $result = sqlsrv_query($connected, $sql);
    if ($result) {
        $alert_type = "info";
        $alert_msg = "Court reservation cancelled and time slot released.";
    } else {
        $alert_type = "danger";
        $alert_msg = "Could not cancel reservation.";
    }
}

if ($pageaction == "leave") {
    $roster_id = $_POST['roster_id'];
    $sql = "DELETE FROM OPEN_PLAY_ROSTER WHERE ROSTER_ID = '$roster_id' AND ACCOUNT_ID = '$account_id'";
    $result = sqlsrv_query($connected, $sql);
    if ($result) {
        $alert_type = "info";
        $alert_msg = "You left the Open Play session.";
    } else {
        $alert_type = "danger";
        $alert_msg = "Could not leave Open Play session.";
    }
}

$sqlToday = "SELECT CONVERT(VARCHAR(10), GETDATE(), 23) AS TODAY";
$ansToday = sqlsrv_query($connected, $sqlToday);
$TodayArray = sqlsrv_fetch_array($ansToday);
$today_ymd = $TodayArray['TODAY'];

$courtColumns = "CB.BOOKING_ID, CB.status,
                 'PB-CB-' + RIGHT('0000' + CAST(CB.BOOKING_ID AS VARCHAR(10)), 4) AS ref,
                 C.court_name + ' (' + C.court_type + ')' AS title,
                 V.venue_name, V.city,
                 FORMAT(CAST(CB.booking_date AS DATE), 'MMM dd, yyyy') AS date_label,
                 FORMAT(CAST(CB.start_time AS DATETIME), 'h:mm tt') + ' – ' +
                 FORMAT(DATEADD(HOUR, 1, CAST(CB.start_time AS DATETIME)), 'h:mm tt') AS time_range,
                 FORMAT(CB.amount, 'N2') AS amount_text,
                 FORMAT(CAST(CB.date_booked AS DATETIME), 'MMM dd, yyyy h:mm tt') AS booked_at";
$courtFrom = "FROM COURT_BOOKINGS CB
              JOIN COURTS C ON CB.COURT_ID = C.COURT_ID
              JOIN VENUES V ON C.VENUE_ID = V.VENUE_ID";

$opColumns = "R.ROSTER_ID, R.slots_reserved,
              'PB-OP-' + RIGHT('0000' + CAST(R.ROSTER_ID AS VARCHAR(10)), 4) AS ref,
              OP.title + ' (' + OP.skill_level + ')' AS title,
              V.venue_name, V.city,
              FORMAT(CAST(OP.play_date AS DATE), 'MMM dd, yyyy') AS date_label,
              FORMAT(CAST(OP.start_time AS DATETIME), 'h:mm tt') + ' – ' +
              FORMAT(CAST(OP.end_time AS DATETIME), 'h:mm tt') AS time_range,
              FORMAT(R.slots_reserved * OP.price, 'N2') AS amount_text,
              FORMAT(CAST(R.date_joined AS DATETIME), 'MMM dd, yyyy h:mm tt') AS booked_at";
$opFrom = "FROM OPEN_PLAY_ROSTER R
           JOIN OPEN_PLAYS OP ON R.OPENPLAY_ID = OP.OPENPLAY_ID
           JOIN VENUES V ON OP.VENUE_ID = V.VENUE_ID";

$whereUpCourts = "WHERE CB.ACCOUNT_ID = '$account_id' AND CB.booking_date >= '$today_ymd' AND CB.status = 'Confirmed'";
$res_up_courts = sqlsrv_query($connected, "SELECT $courtColumns $courtFrom $whereUpCourts ORDER BY CB.booking_date DESC, CB.start_time DESC");
$ansCount = sqlsrv_query($connected, "SELECT COUNT(CB.BOOKING_ID) AS total $courtFrom $whereUpCourts");
$CountArray = sqlsrv_fetch_array($ansCount);
$count_up_courts = $CountArray['total'];

$whereUpOp = "WHERE R.ACCOUNT_ID = '$account_id' AND OP.play_date >= '$today_ymd'";
$res_up_op = sqlsrv_query($connected, "SELECT $opColumns $opFrom $whereUpOp ORDER BY OP.play_date DESC, OP.start_time DESC");
$ansCount = sqlsrv_query($connected, "SELECT COUNT(R.ROSTER_ID) AS total $opFrom $whereUpOp");
$CountArray = sqlsrv_fetch_array($ansCount);
$count_up_op = $CountArray['total'];

$wherePastCourts = "WHERE CB.ACCOUNT_ID = '$account_id' AND (CB.booking_date < '$today_ymd' OR CB.status <> 'Confirmed')";
$res_past_courts = sqlsrv_query($connected, "SELECT $courtColumns, CONVERT(VARCHAR(10), CB.booking_date, 23) AS bd_ymd
                                             $courtFrom $wherePastCourts ORDER BY CB.booking_date DESC, CB.start_time DESC");
$ansCount = sqlsrv_query($connected, "SELECT COUNT(CB.BOOKING_ID) AS total $courtFrom $wherePastCourts");
$CountArray = sqlsrv_fetch_array($ansCount);
$count_past = $CountArray['total'];

$wherePastOp = "WHERE R.ACCOUNT_ID = '$account_id' AND OP.play_date < '$today_ymd'";
$res_past_op = sqlsrv_query($connected, "SELECT $opColumns $opFrom $wherePastOp ORDER BY OP.play_date DESC, OP.start_time DESC");
$ansCount = sqlsrv_query($connected, "SELECT COUNT(R.ROSTER_ID) AS total $opFrom $wherePastOp");
$CountArray = sqlsrv_fetch_array($ansCount);
$count_past = $count_past + $CountArray['total'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Bookings &amp; History | PickleBook</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Syne:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="picklebook.css">
</head>
<body>

<nav class="navbar navbar-expand-lg site-navbar sticky-top">
    <section class="container d-flex flex-wrap align-items-center justify-content-between gap-3">
        <form class="pb-link-form" action="index.php" method="POST">
            <?php echo $hidden; ?>
            <button type="submit" class="navbar-brand d-inline-flex align-items-center m-0 pb-link-button">
                <img src="images/picklebook-logo.jpg" alt="PickleBook" style="height: 38px; width: auto; border-radius: 6px;">
            </button>
        </form>

        <ul class="nav nav-pill-group align-items-center mx-auto">
            <li class="nav-item">
                <form class="pb-link-form" action="index.php" method="POST">
                    <?php echo $hidden; ?>
                    <button type="submit" class="nav-link pb-link-button">Home</button>
                </form>
            </li>
            <li class="nav-item">
                <form class="pb-link-form" action="player_home.php" method="POST">
                    <?php echo $toBrowse; ?>
                    <button type="submit" class="nav-link pb-link-button">Browse venues</button>
                </form>
            </li>
            <li class="nav-item">
                <form class="pb-link-form" action="open_play.php" method="POST">
                    <?php echo $toOpenPlay; ?>
                    <button type="submit" class="nav-link pb-link-button">Open play</button>
                </form>
            </li>

            <?php if ($user_role == "player") { ?>
                <li class="nav-item">
                    <form class="pb-link-form" action="my_bookings.php" method="POST">
                        <?php echo $hidden; ?>
                        <button type="submit" class="nav-link pb-link-button active">My bookings</button>
                    </form>
                </li>
            <?php } else if ($user_role == "manager") { ?>
                <li class="nav-item">
                    <form class="pb-link-form" action="admin.php" method="POST">
                        <?php echo $toAdmin; ?>
                        <button type="submit" class="nav-link pb-link-button">Admin workspace</button>
                    </form>
                </li>
            <?php } else { ?>
                <li class="nav-item">
                    <form class="pb-link-form" action="register.php" method="POST">
                        <?php echo $hidden; ?>
                        <input type="hidden" name="role" value="manager">
                        <button type="submit" class="nav-link pb-link-button">For owners</button>
                    </form>
                </li>
            <?php } ?>
        </ul>

        <section class="d-flex align-items-center gap-2">
            <form class="pb-link-form" action="index.php" method="POST">
                <?php echo $hidden; ?>
                <button type="submit" class="btn-nav-circle pb-link-button" title="Public storefront" aria-label="Public storefront">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                        <line x1="8" y1="21" x2="16" y2="21"></line>
                        <line x1="12" y1="17" x2="12" y2="21"></line>
                    </svg>
                </button>
            </form>

            <?php if ($is_logged_in == 1) { ?>
                <?php if ($user_role == "manager") { ?>
                    <form class="pb-link-form" action="admin.php" method="POST">
                        <?php echo $toAdmin; ?>
                        <button type="submit" class="btn-nav-circle position-relative pb-link-button" title="Manage schedule" aria-label="Notifications">
                <?php } else { ?>
                    <form class="pb-link-form" action="my_bookings.php" method="POST">
                        <?php echo $hidden; ?>
                        <button type="submit" class="btn-nav-circle position-relative pb-link-button" title="Upcoming bookings" aria-label="Notifications">
                <?php } ?>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                        </svg>
                        <?php if ($has_upcoming_notif == 1) { ?>
                            <span class="position-absolute top-0 end-0 translate-middle p-1 rounded-circle" style="background-color: #DD2E28;" aria-hidden="true"></span>
                        <?php } ?>
                    </button>
                </form>

                <section class="dropdown">
                    <button type="button"
                            class="btn-nav-circle border-0 overflow-hidden p-0"
                            data-bs-toggle="dropdown"
                            aria-expanded="false"
                            aria-label="Account menu"
                            style="background-color: #DD2E28; color: #FFFFFF; font-weight: 700; font-size: 0.9rem;">
                        <?php if ($nav_avatar_path != "") { ?>
                            <img src="<?php echo $nav_avatar_path; ?>" alt="<?php echo $display_name; ?>" style="width: 100%; height: 100%; object-fit: cover;">
                        <?php } else { ?>
                            <span><?php echo $avatar_initial; ?></span>
                        <?php } ?>
                    </button>

                    <ul class="dropdown-menu dropdown-menu-end dropdown-menu-pb mt-2">
                        <li class="px-3 py-2">
                            <strong class="d-block text-light small"><?php echo $display_name; ?></strong>
                            <span class="small" style="color: #8A847C;"><?php if ($user_role == "manager") { echo "Venue Manager"; } else { echo "Player Account"; } ?></span>
                        </li>
                        <li><hr class="dropdown-divider" style="border-color: #363331;"></li>
                        <li>
                            <form class="pb-link-form" action="profile.php" method="POST">
                                <?php echo $hidden; ?>
                                <button type="submit" class="dropdown-item">My Profile</button>
                            </form>
                        </li>
                        <?php if ($user_role == "manager") { ?>
                            <li>
                                <form class="pb-link-form" action="admin.php" method="POST">
                                    <?php echo $toAdmin; ?>
                                    <button type="submit" class="dropdown-item">Admin Workspace</button>
                                </form>
                            </li>
                        <?php } else { ?>
                            <li>
                                <form class="pb-link-form" action="my_bookings.php" method="POST">
                                    <?php echo $hidden; ?>
                                    <button type="submit" class="dropdown-item active">My Bookings</button>
                                </form>
                            </li>
                            <li>
                                <form class="pb-link-form" action="open_play.php" method="POST">
                                    <?php echo $toOpenPlay; ?>
                                    <button type="submit" class="dropdown-item">Open Play</button>
                                </form>
                            </li>
                        <?php } ?>
                        <li><hr class="dropdown-divider" style="border-color: #363331;"></li>
                        <li>
                            <a class="dropdown-item text-danger fw-semibold" href="logout.php">Sign Out</a>
                        </li>
                    </ul>
                </section>
            <?php } else { ?>
                <a href="login.php" class="pb-btn-ghost-pill py-2 px-3">Sign in</a>
                <a href="register.php" class="btn btn-picklebook py-2 px-3">Get started</a>
            <?php } ?>
        </section>
    </section>
</nav>

<main></main>

<style>
.pb-dash-panel {
    background-color: #242221;
    border: 1px solid #363331;
    border-radius: 20px;
    padding: 24px;
}

.pb-table-shell {
    border: 1px solid #363331;
    border-radius: 14px;
    overflow: hidden;
    background-color: #1D1B1A;
}

.pb-dash-table {
    --bs-table-bg: #1D1B1A;
    --bs-table-striped-bg: #1D1B1A;
    --bs-table-hover-bg: #262322;
    --bs-table-color: #F4F2EC;
    --bs-table-border-color: #322F2D;
    background-color: #1D1B1A !important;
    color: #F4F2EC !important;
    margin-bottom: 0;
}

.pb-dash-table > :not(caption) > * > * {
    background-color: #1D1B1A !important;
    color: #F4F2EC !important;
    border-bottom: 1px solid #322F2D !important;
    padding: 15px 16px;
    vertical-align: middle;
    font-size: 0.9rem;
}

.pb-dash-table thead th {
    background-color: #161413 !important;
    color: #ACA69C !important;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    border-bottom: 1px solid #383533 !important;
    padding: 13px 16px;
}

.pb-dash-table tbody tr:hover > * {
    background-color: #262322 !important;
}

.pb-dash-table tbody tr:last-child > * {
    border-bottom: none !important;
}

.pb-receipt-btn {
    background-color: #2A2726;
    border: 1px solid #4A4643;
    color: #F4F2EC;
    border-radius: 999px;
    padding: 5px 14px;
    font-size: 0.78rem;
    font-weight: 600;
    transition: all 0.2s ease;
}

.pb-receipt-btn:hover {
    border-color: #DD2E28;
    background-color: rgba(221, 46, 40, 0.16);
    color: #FF8A85;
}

.pb-receipt-modal .modal-content {
    background-color: #211F1E;
    border: 1px solid #3B3835;
    border-radius: 22px;
    color: #F4F2EC;
}

.pb-receipt-slip {
    background-color: #181615;
    border: 1px dashed #45413E;
    border-radius: 16px;
    padding: 20px;
}
</style>

<section class="pb-dir-header">
    <section class="container">
        <header class="d-flex flex-wrap justify-content-between align-items-end gap-3">
            <article>
                <span class="pb-eyebrow mb-2">PLAYER DASHBOARD</span>
                <h1 class="display-5 fw-bold mb-2">My Bookings &amp; Activity</h1>
                <p class="pb-subcopy mb-0">
                    Manage upcoming court rentals, active Open Play spots, and past session receipts.
                </p>
            </article>

            <nav class="d-flex flex-wrap gap-2">
                <form class="pb-link-form" action="player_home.php" method="POST">
                    <?php echo $toBrowse; ?>
                    <button type="submit" class="btn btn-picklebook">Book a court</button>
                </form>
                <form class="pb-link-form" action="open_play.php" method="POST">
                    <?php echo $toOpenPlay; ?>
                    <button type="submit" class="pb-btn-ghost-pill pb-link-button">Join open play</button>
                </form>
            </nav>
        </header>
    </section>
</section>

<section class="pb-dark-band">
    <section class="container d-flex flex-column gap-5">
        <?php if ($alert_msg != "") { ?>
            <section class="alert alert-<?php echo $alert_type; ?> rounded-4 mb-0" role="alert">
                <?php echo $alert_msg; ?>
            </section>
        <?php } ?>

        <section class="pb-dash-panel">
            <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <article>
                    <span class="pb-eyebrow mb-1">UPCOMING RENTALS</span>
                    <h2 class="h4 fw-bold text-light mb-0">Reserved Private Courts</h2>
                </article>
                <span class="pb-count-pill"><?php echo $count_up_courts; ?> active</span>
            </header>

            <?php if ($count_up_courts > 0) { ?>
                <section class="table-responsive pb-table-shell">
                    <table class="table pb-dash-table">
                        <thead>
                            <tr>
                                <th>Ref #</th>
                                <th>Venue &amp; Court</th>
                                <th>Date &amp; Time</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            while ($cb = sqlsrv_fetch_array($res_up_courts)) {
                                $booked_at = "Recorded on PickleBook";
                                if ($cb['booked_at'] != null) {
                                    $booked_at = $cb['booked_at'];
                                }
                            ?>
                                <tr>
                                    <td class="fw-bold" style="color: #FF8A85;"><?php echo $cb['ref']; ?></td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;"><?php echo $cb['venue_name']; ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo $cb['title']; ?></span>
                                    </td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;"><?php echo $cb['date_label']; ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo $cb['time_range']; ?></span>
                                    </td>
                                    <td class="fw-bold" style="color: #F4F2EC;">&#8369;<?php echo $cb['amount_text']; ?></td>
                                    <td>
                                        <span class="badge rounded-pill" style="background-color: rgba(34, 197, 94, 0.18); color: #4ADE80; border: 1px solid rgba(34, 197, 94, 0.4);">
                                            <?php echo $cb['status']; ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <section class="d-inline-flex flex-wrap gap-2 justify-content-end">
                                            <button type="button"
                                                    class="pb-receipt-btn"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#receiptModal"
                                                    data-ref="<?php echo $cb['ref']; ?>"
                                                    data-type="Court Rental"
                                                    data-venue="<?php echo $cb['venue_name'] . ' (' . $cb['city'] . ')'; ?>"
                                                    data-item="<?php echo $cb['title']; ?>"
                                                    data-schedule="<?php echo $cb['date_label'] . ' | ' . $cb['time_range']; ?>"
                                                    data-qty="<?php echo '1 Hour Private Court'; ?>"
                                                    data-amount="&#8369;<?php echo $cb['amount_text']; ?>"
                                                    data-status="<?php echo $cb['status']; ?>"
                                                    data-recorded="<?php echo $booked_at; ?>">
                                                Receipt
                                            </button>

                                            <form method="POST" action="my_bookings.php" class="d-inline" onsubmit="return confirm('Cancel this court reservation?');">
                                                <?php echo $hidden; ?>
                                                <input type="hidden" name="pageaction" value="cancel">
                                                <input type="hidden" name="booking_id" value="<?php echo $cb['BOOKING_ID']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                                    Cancel
                                                </button>
                                            </form>
                                        </section>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </section>
            <?php } else { ?>
                <section class="small mb-0" style="color: #9D978E;">No upcoming private court reservations.
                    <form class="pb-link-form" action="player_home.php" method="POST">
                        <?php echo $toBrowse; ?>
                        <button type="submit" class="pb-view-link ms-1 pb-link-button">Browse venues &rarr;</button>
                    </form>
                </section>
            <?php } ?>
        </section>

        <section class="pb-dash-panel">
            <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <article>
                    <span class="pb-eyebrow mb-1">COMMUNITY ROTATIONS</span>
                    <h2 class="h4 fw-bold text-light mb-0">Joined Open Play Sessions</h2>
                </article>
                <span class="pb-count-pill"><?php echo $count_up_op; ?> active</span>
            </header>

            <?php if ($count_up_op > 0) { ?>
                <section class="table-responsive pb-table-shell">
                    <table class="table pb-dash-table">
                        <thead>
                            <tr>
                                <th>Ref #</th>
                                <th>Session &amp; Venue</th>
                                <th>Date &amp; Time</th>
                                <th>Slots &amp; Total</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            while ($op = sqlsrv_fetch_array($res_up_op)) {
                                $booked_at = "Recorded on PickleBook";
                                if ($op['booked_at'] != null) {
                                    $booked_at = $op['booked_at'];
                                }
                                $qty_label = $op['slots_reserved'] . " Player Slot";
                                if ($op['slots_reserved'] != 1) {
                                    $qty_label = $qty_label . "s";
                                }
                            ?>
                                <tr>
                                    <td class="fw-bold" style="color: #FF8A85;"><?php echo $op['ref']; ?></td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;"><?php echo $op['title']; ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo $op['venue_name']; ?></span>
                                    </td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;"><?php echo $op['date_label']; ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo $op['time_range']; ?></span>
                                    </td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;">&#8369;<?php echo $op['amount_text']; ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo $qty_label; ?></span>
                                    </td>
                                    <td>
                                        <span class="badge rounded-pill" style="background-color: rgba(34, 197, 94, 0.18); color: #4ADE80; border: 1px solid rgba(34, 197, 94, 0.4);">
                                            Joined
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <section class="d-inline-flex flex-wrap gap-2 justify-content-end">
                                            <button type="button"
                                                    class="pb-receipt-btn"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#receiptModal"
                                                    data-ref="<?php echo $op['ref']; ?>"
                                                    data-type="Open Play"
                                                    data-venue="<?php echo $op['venue_name'] . ' (' . $op['city'] . ')'; ?>"
                                                    data-item="<?php echo $op['title']; ?>"
                                                    data-schedule="<?php echo $op['date_label'] . ' | ' . $op['time_range']; ?>"
                                                    data-qty="<?php echo $qty_label; ?>"
                                                    data-amount="&#8369;<?php echo $op['amount_text']; ?>"
                                                    data-status="<?php echo 'Joined'; ?>"
                                                    data-recorded="<?php echo $booked_at; ?>">
                                                Receipt
                                            </button>

                                            <form method="POST" action="my_bookings.php" class="d-inline" onsubmit="return confirm('Leave this Open Play roster?');">
                                                <?php echo $hidden; ?>
                                                <input type="hidden" name="pageaction" value="leave">
                                                <input type="hidden" name="roster_id" value="<?php echo $op['ROSTER_ID']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                                    Leave
                                                </button>
                                            </form>
                                        </section>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </section>
            <?php } else { ?>
                <section class="small mb-0" style="color: #9D978E;">No upcoming Open Play games joined yet.
                    <form class="pb-link-form" action="open_play.php" method="POST">
                        <?php echo $toOpenPlay; ?>
                        <button type="submit" class="pb-view-link ms-1 pb-link-button">Explore Open Play &rarr;</button>
                    </form>
                </section>
            <?php } ?>
        </section>

        <section class="pb-dash-panel">
            <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <article>
                    <span class="pb-eyebrow mb-1">HISTORICAL LOG</span>
                    <h2 class="h4 fw-bold text-light mb-0">Past Activity &amp; Receipts</h2>
                </article>
                <span class="pb-count-pill"><?php echo $count_past; ?> record<?php if ($count_past != 1) { echo "s"; } ?></span>
            </header>

            <?php if ($count_past > 0) { ?>
                <section class="table-responsive pb-table-shell">
                    <table class="table pb-dash-table">
                        <thead>
                            <tr>
                                <th>Ref #</th>
                                <th>Category</th>
                                <th>Venue &amp; Details</th>
                                <th>Session Date</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th class="text-end">Receipt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            while ($hist = sqlsrv_fetch_array($res_past_courts)) {
                                $booked_at = "Recorded on PickleBook";
                                if ($hist['booked_at'] != null) {
                                    $booked_at = $hist['booked_at'];
                                }
                                $qty_label = "1 Hour Private Court";
                                $hist_status = $hist['status'];
                                if ($hist['bd_ymd'] < $today_ymd && $hist_status == "Confirmed") {
                                    $hist_status = "Completed";
                                }
                            ?>
                                <tr>
                                    <td class="fw-bold" style="color: #D8D3C8;"><?php echo $hist['ref']; ?></td>
                                    <td>
                                        <span class="pb-surface-pill">
                                            <span class="pb-media-dot"></span>
                                            <span>Court Rental</span>
                                        </span>
                                    </td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;"><?php echo $hist['venue_name']; ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo $hist['title']; ?></span>
                                    </td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;"><?php echo $hist['date_label']; ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo $hist['time_range']; ?></span>
                                    </td>
                                    <td class="fw-bold" style="color: #F4F2EC;">&#8369;<?php echo $hist['amount_text']; ?></td>
                                    <td>
                                        <?php if ($hist_status == "Cancelled") { ?>
                                            <span class="badge rounded-pill" style="background-color: rgba(221, 46, 40, 0.18); color: #FF8A85; border: 1px solid rgba(221, 46, 40, 0.45);">
                                                Cancelled
                                            </span>
                                        <?php } else { ?>
                                            <span class="badge rounded-pill" style="background-color: rgba(255, 255, 255, 0.08); color: #E6E2D8; border: 1px solid rgba(255, 255, 255, 0.2);">
                                                <?php echo $hist_status; ?>
                                            </span>
                                        <?php } ?>
                                    </td>
                                    <td class="text-end">
                                        <button type="button"
                                                    class="pb-receipt-btn"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#receiptModal"
                                                    data-ref="<?php echo $hist['ref']; ?>"
                                                    data-type="Court Rental"
                                                    data-venue="<?php echo $hist['venue_name'] . ' (' . $hist['city'] . ')'; ?>"
                                                    data-item="<?php echo $hist['title']; ?>"
                                                    data-schedule="<?php echo $hist['date_label'] . ' | ' . $hist['time_range']; ?>"
                                                    data-qty="<?php echo $qty_label; ?>"
                                                    data-amount="&#8369;<?php echo $hist['amount_text']; ?>"
                                                    data-status="<?php echo $hist_status; ?>"
                                                    data-recorded="<?php echo $booked_at; ?>">
                                                View Receipt
                                            </button>
                                    </td>
                                </tr>
                            <?php } ?>
                            <?php
                            while ($hist = sqlsrv_fetch_array($res_past_op)) {
                                $booked_at = "Recorded on PickleBook";
                                if ($hist['booked_at'] != null) {
                                    $booked_at = $hist['booked_at'];
                                }
                                $qty_label = $hist['slots_reserved'] . " Player Slot";
                                if ($hist['slots_reserved'] != 1) {
                                    $qty_label = $qty_label . "s";
                                }
                                $hist_status = "Completed";
                            ?>
                                <tr>
                                    <td class="fw-bold" style="color: #D8D3C8;"><?php echo $hist['ref']; ?></td>
                                    <td>
                                        <span class="pb-surface-pill">
                                            <span class="pb-media-dot"></span>
                                            <span>Open Play</span>
                                        </span>
                                    </td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;"><?php echo $hist['venue_name']; ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo $hist['title']; ?></span>
                                    </td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;"><?php echo $hist['date_label']; ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo $hist['time_range']; ?></span>
                                    </td>
                                    <td class="fw-bold" style="color: #F4F2EC;">&#8369;<?php echo $hist['amount_text']; ?></td>
                                    <td>
                                        <?php if ($hist_status == "Cancelled") { ?>
                                            <span class="badge rounded-pill" style="background-color: rgba(221, 46, 40, 0.18); color: #FF8A85; border: 1px solid rgba(221, 46, 40, 0.45);">
                                                Cancelled
                                            </span>
                                        <?php } else { ?>
                                            <span class="badge rounded-pill" style="background-color: rgba(255, 255, 255, 0.08); color: #E6E2D8; border: 1px solid rgba(255, 255, 255, 0.2);">
                                                <?php echo $hist_status; ?>
                                            </span>
                                        <?php } ?>
                                    </td>
                                    <td class="text-end">
                                        <button type="button"
                                                    class="pb-receipt-btn"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#receiptModal"
                                                    data-ref="<?php echo $hist['ref']; ?>"
                                                    data-type="Open Play"
                                                    data-venue="<?php echo $hist['venue_name'] . ' (' . $hist['city'] . ')'; ?>"
                                                    data-item="<?php echo $hist['title']; ?>"
                                                    data-schedule="<?php echo $hist['date_label'] . ' | ' . $hist['time_range']; ?>"
                                                    data-qty="<?php echo $qty_label; ?>"
                                                    data-amount="&#8369;<?php echo $hist['amount_text']; ?>"
                                                    data-status="<?php echo $hist_status; ?>"
                                                    data-recorded="<?php echo $booked_at; ?>">
                                                View Receipt
                                            </button>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </section>
            <?php } else { ?>
                <p class="small mb-0" style="color: #9D978E;">Completed or cancelled court bookings and past Open Play sessions will appear here with full receipt details.</p>
            <?php } ?>
        </section>
    </section>
</section>

<section class="modal fade pb-receipt-modal" id="receiptModal" tabindex="-1" aria-labelledby="receiptModalLabel" aria-hidden="true">
    <section class="modal-dialog modal-dialog-centered">
        <section class="modal-content p-2">
            <header class="modal-header border-0 pb-1">
                <article>
                    <span class="pb-eyebrow d-block mb-1">PICKLEBOOK OFFICIAL RECEIPT</span>
                    <h3 class="h5 fw-bold text-light mb-0" id="receiptModalLabel">Reservation Summary</h3>
                </article>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </header>

            <section class="modal-body">
                <section class="pb-receipt-slip d-flex flex-column gap-2 small">
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Reference Code</span>
                        <strong id="recRef" style="color: #FF8A85;">-</strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Player Name</span>
                        <strong><?php echo $player_full_name; ?></strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Booking Type</span>
                        <strong id="recType">-</strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Venue</span>
                        <strong id="recVenue" class="text-end">-</strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Court / Session</span>
                        <strong id="recItem" class="text-end">-</strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Schedule</span>
                        <strong id="recSchedule" class="text-end">-</strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Allocation</span>
                        <strong id="recQty">-</strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Status</span>
                        <strong id="recStatus">-</strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Timestamp</span>
                        <span id="recRecorded" style="color: #ACA69C;">-</span>
                    </p>

                    <hr style="border-color: #383533; margin: 8px 0;">

                    <p class="d-flex justify-content-between align-items-center mb-0 fs-6">
                        <span class="fw-semibold" style="color: #C9C3B8;">Total Amount</span>
                        <strong id="recAmount" class="text-light fs-5">-</strong>
                    </p>
                </section>
            </section>

            <footer class="modal-footer border-0 pt-1">
                <button type="button" class="btn btn-picklebook px-4" data-bs-dismiss="modal">Done</button>
            </footer>
        </section>
    </section>
</section>

<script>
(function() {
    var receiptModal = document.getElementById('receiptModal');
    if (receiptModal) {
        receiptModal.addEventListener('show.bs.modal', function(event) {
            var btn = event.relatedTarget;
            if (!btn) return;
            document.getElementById('recRef').textContent = btn.getAttribute('data-ref') || '-';
            document.getElementById('recType').textContent = btn.getAttribute('data-type') || '-';
            document.getElementById('recVenue').textContent = btn.getAttribute('data-venue') || '-';
            document.getElementById('recItem').textContent = btn.getAttribute('data-item') || '-';
            document.getElementById('recSchedule').textContent = btn.getAttribute('data-schedule') || '-';
            document.getElementById('recQty').textContent = btn.getAttribute('data-qty') || '-';
            document.getElementById('recAmount').textContent = btn.getAttribute('data-amount') || '-';
            document.getElementById('recStatus').textContent = btn.getAttribute('data-status') || '-';
            document.getElementById('recRecorded').textContent = btn.getAttribute('data-recorded') || '-';
        });
    }
})();
</script>

</main>

    <footer class="pt-5 pb-4 mt-0">
        <section class="container">
            <section class="row g-4 pb-5">
                <article class="col-12 col-lg-5">
                    <img src="images/picklebook-logo.jpg" alt="PickleBook" height="40" class="mb-3">
                    <p class="pb-eyebrow d-block mb-2">FIND. BOOK. PLAY.</p>
                    <p class="small mb-0" style="color: #9D978E; max-width: 340px; line-height: 1.65;">
                        Find and book pickleball courts with less back-and-forth, while venue teams keep schedules, open plays, and storefronts together.
                    </p>
                </article>

                <article class="col-6 col-md-4 col-lg-2">
                    <h4 class="pb-footer-heading">For players</h4>
                    <a href="index.php#venues" class="pb-footer-link">Browse venues</a>
                    <a href="index.php#openplay" class="pb-footer-link">Open play</a>
                    <a href="register.php?role=player" class="pb-footer-link">Create account</a>
                    <a href="login.php" class="pb-footer-link">Sign in</a>
                </article>

                <article class="col-6 col-md-4 col-lg-2">
                    <h4 class="pb-footer-heading">For venue teams</h4>
                    <a href="index.php#owners" class="pb-footer-link">Why PickleBook</a>
                    <a href="register.php?role=manager" class="pb-footer-link">List your venue</a>
                    <a href="login.php" class="pb-footer-link">Owner sign in</a>
                </article>

                <article class="col-12 col-md-4 col-lg-3">
                    <h4 class="pb-footer-heading">Connect with us</h4>
                    <a href="index.php#faq" class="pb-footer-link">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="me-2">
                            <path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"></path>
                        </svg>
                        Facebook
                    </a>
                    <a href="index.php#faq" class="pb-footer-link">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="me-2">
                            <rect x="2" y="2" width="20" height="20" rx="5" ry="5"></rect>
                            <path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"></path>
                            <line x1="17.5" y1="6.5" x2="17.51" y2="6.5"></line>
                        </svg>
                        Instagram
                    </a>
                    <a href="index.php#faq" class="pb-footer-link">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="me-2">
                            <path d="M9 12a4 4 0 1 0 4 4V4a5 5 0 0 0 5 5"></path>
                        </svg>
                        TikTok
                    </a>
                    <a href="mailto:hello@picklebook.ph" class="pb-footer-link">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="me-2">
                            <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                            <polyline points="22,6 12,13 2,6"></polyline>
                        </svg>
                        hello@picklebook.ph
                    </a>
                </article>
            </section>

            <section class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-4" style="border-top: 1px solid #33302E;">
                <p class="small mb-0" style="color: #7D7870;">&copy; 2026 PickleBook PH. All rights reserved.</p>
                <nav class="d-flex gap-3">
                    <a href="index.php#faq" class="pb-footer-link mb-0">Terms</a>
                    <a href="index.php#faq" class="pb-footer-link mb-0">Privacy</a>
                    <a href="index.php#faq" class="pb-footer-link mb-0">Court Guidelines</a>
                </nav>
            </section>
        </section>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
