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

$sqlToday = "SELECT CONVERT(VARCHAR(10), GETDATE(), 23) AS TODAY, DATEPART(HOUR, GETDATE()) AS NOWHOUR";
$ansToday = sqlsrv_query($connected, $sqlToday);
$TodayArray = sqlsrv_fetch_array($ansToday);
$today_ymd = $TodayArray['TODAY'];
$nowhour = $TodayArray['NOWHOUR'];

$requested_vid = 0;
$selected_date = "";
if ($_POST) {
    $requested_vid = $_POST['venue_id'];
    $selected_date = $_POST['date'];
}
if ($selected_date == "") {
    $selected_date = $today_ymd;
}

$sqlVenue = "SELECT * FROM VENUES WHERE VENUE_ID = '$requested_vid'";
$ansVenue = sqlsrv_query($connected, $sqlVenue);
$active_venue = sqlsrv_fetch_array($ansVenue);
if ($active_venue == null) {
    $sqlFirst = "SELECT * FROM VENUES ORDER BY venue_name ASC";
    $ansFirst = sqlsrv_query($connected, $sqlFirst);
    $active_venue = sqlsrv_fetch_array($ansFirst);
}
$active_venue_id = 0;
if ($active_venue != null) {
    $active_venue_id = $active_venue['VENUE_ID'];
}

$res_venues = sqlsrv_query($connected, "SELECT * FROM VENUES ORDER BY venue_name ASC");

$sql_courts = "SELECT *, FORMAT(price_per_hour, 'N2') AS rate2, FORMAT(price_per_hour, 'N0') AS rate0
               FROM COURTS WHERE VENUE_ID = '$active_venue_id' ORDER BY COURT_ID ASC";
$sqlCourtCount = "SELECT COUNT(COURT_ID) AS court_total FROM COURTS WHERE VENUE_ID = '$active_venue_id'";
$ansCourtCount = sqlsrv_query($connected, $sqlCourtCount);
$CourtCountArray = sqlsrv_fetch_array($ansCourtCount);
$court_total = $CourtCountArray['court_total'];

$sqlDates = "SELECT FORMAT(CAST('$selected_date' AS DATE), 'MMMM dd, yyyy') AS date_long,
                    FORMAT(CAST('$selected_date' AS DATE), 'MMM dd, yyyy') AS date_short";
$ansDates = sqlsrv_query($connected, $sqlDates);
$DatesArray = sqlsrv_fetch_array($ansDates);
$date_long = $DatesArray['date_long'];
$date_short = $DatesArray['date_short'];

$alert_type = "";
$alert_msg = "";
$booked_refs = "";

if ($pageaction == "book") {
    if ($user_role != "player") {
        header("Location: login.php");
        exit;
    }

    $selectedcount = 0;
    $problem = "";
    $res_check = sqlsrv_query($connected, $sql_courts);
    while ($c = sqlsrv_fetch_array($res_check)) {
        $cid = $c['COURT_ID'];
        $h = 6;
        while ($h <= 21) {
            if ($_POST['slot_' . $cid . '_' . $h] == "1") {
                $selectedcount = $selectedcount + 1;

                $stime = $h . ":00:00";
                if ($h < 10) {
                    $stime = "0" . $h . ":00:00";
                }

                $sqlBooked = "SELECT COUNT(BOOKING_ID) AS booked FROM COURT_BOOKINGS
                              WHERE COURT_ID = '$cid' AND booking_date = '$selected_date'
                                AND start_time = '$stime' AND status = 'Confirmed'";
                $ansBooked = sqlsrv_query($connected, $sqlBooked);
                $BOOKED = sqlsrv_fetch_array($ansBooked);

                $sqlBlocked = "SELECT COUNT(BLOCK_ID) AS blocked FROM BLOCKED_HOURS
                               WHERE COURT_ID = '$cid' AND block_date = '$selected_date' AND start_time = '$stime'";
                $ansBlocked = sqlsrv_query($connected, $sqlBlocked);
                $BLOCKED = sqlsrv_fetch_array($ansBlocked);

                if ($problem == "") {
                    if ($selected_date == $today_ymd && $h <= $nowhour) {
                        $problem = "One or more selected time slots have already passed today.";
                    } else if ($BOOKED['booked'] > 0) {
                        $problem = $c['court_name'] . " at " . $stime . " was just reserved by another player.";
                    } else if ($BLOCKED['blocked'] > 0) {
                        $problem = $c['court_name'] . " at " . $stime . " is closed for maintenance.";
                    }
                }
            }
            $h = $h + 1;
        }
    }

    $sqlCol = "SELECT COUNT(COLUMN_NAME) AS has_end FROM INFORMATION_SCHEMA.COLUMNS
               WHERE TABLE_NAME = 'COURT_BOOKINGS' AND COLUMN_NAME = 'end_time'";
    $ansCol = sqlsrv_query($connected, $sqlCol);
    $ColArray = sqlsrv_fetch_array($ansCol);
    $has_end = $ColArray['has_end'];

    if ($selected_date < $today_ymd) {
        $alert_type = "danger";
        $alert_msg = "You cannot book court slots on a past date.";
    } else if ($selectedcount == 0) {
        $alert_type = "warning";
        $alert_msg = "Please select at least one available time slot before confirming.";
    } else if ($problem != "") {
        $alert_type = "danger";
        $alert_msg = $problem;
    } else {
        $grand_total = 0;
        $res_save = sqlsrv_query($connected, $sql_courts);
        while ($c = sqlsrv_fetch_array($res_save)) {
            $cid = $c['COURT_ID'];
            $rate = $c['price_per_hour'];
            $h = 6;
            while ($h <= 21) {
                if ($_POST['slot_' . $cid . '_' . $h] == "1") {
                    $stime = $h . ":00:00";
                    if ($h < 10) {
                        $stime = "0" . $h . ":00:00";
                    }
                    $etime = ($h + 1) . ":00:00";
                    if ($h + 1 < 10) {
                        $etime = "0" . ($h + 1) . ":00:00";
                    }

                    $sqlClear = "DELETE FROM COURT_BOOKINGS
                                 WHERE COURT_ID = '$cid' AND booking_date = '$selected_date'
                                   AND start_time = '$stime' AND status = 'Cancelled'";
                    sqlsrv_query($connected, $sqlClear);

                    if ($has_end > 0) {
                        $sql = "INSERT INTO COURT_BOOKINGS (COURT_ID, ACCOUNT_ID, booking_date, start_time, end_time, amount, status)
                                VALUES ('$cid', '$account_id', '$selected_date', '$stime', '$etime', '$rate', 'Confirmed')";
                    } else {
                        $sql = "INSERT INTO COURT_BOOKINGS (COURT_ID, ACCOUNT_ID, booking_date, start_time, amount, status)
                                VALUES ('$cid', '$account_id', '$selected_date', '$stime', '$rate', 'Confirmed')";
                    }
                    $result = sqlsrv_query($connected, $sql);
                    if ($result == false) {
                        die(print_r(sqlsrv_errors(), true));
                    }

                    $sqlRef = "SELECT 'PB-CB-' + RIGHT('0000' + CAST(MAX(BOOKING_ID) AS VARCHAR(10)), 4) AS ref
                               FROM COURT_BOOKINGS
                               WHERE COURT_ID = '$cid' AND booking_date = '$selected_date' AND start_time = '$stime'";
                    $ansRef = sqlsrv_query($connected, $sqlRef);
                    $REF = sqlsrv_fetch_array($ansRef);
                    if ($booked_refs == "") {
                        $booked_refs = $REF['ref'];
                    } else {
                        $booked_refs = $booked_refs . ", " . $REF['ref'];
                    }
                    $grand_total = $grand_total + $rate;
                }
                $h = $h + 1;
            }
        }

        $sqlTotal = "SELECT FORMAT($grand_total, 'N2') AS total_text";
        $ansTotal = sqlsrv_query($connected, $sqlTotal);
        $TotalArray = sqlsrv_fetch_array($ansTotal);

        $slotword = " court slots";
        if ($selectedcount == 1) {
            $slotword = " court slot";
        }
        $alert_type = "success";
        $alert_msg = "Confirmed " . $selectedcount . $slotword . " totaling ₱" . $TotalArray['total_text'] . "!";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Book a Court | PickleBook</title>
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
                    <button type="submit" class="nav-link pb-link-button active">Browse venues</button>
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
                        <button type="submit" class="nav-link pb-link-button">My bookings</button>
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
                                    <button type="submit" class="dropdown-item">My Bookings</button>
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
.pb-bk-card {
    background-color: #242221;
    border: 1px solid #363331;
    border-radius: 22px;
    padding: 24px;
}

.pb-bk-control {
    background-color: #181615;
    border: 1px solid #3A3734;
    border-radius: 13px;
    padding: 10px 14px;
}

.pb-bk-control label {
    display: block;
    font-size: 0.66rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #8A847C;
    margin-bottom: 3px;
}

.pb-bk-control select,
.pb-bk-control input[type="date"] {
    width: 100%;
    background: transparent;
    border: none;
    outline: none;
    color: #F4F2EC;
    font-size: 0.92rem;
    font-weight: 600;
    color-scheme: dark;
}

.pb-bk-control select option {
    background-color: #211F1E;
    color: #F4F2EC;
}

.pb-slot-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(168px, 1fr));
    gap: 10px;
}

.pb-slot-option {
    position: relative;
    margin: 0;
}

.pb-slot-checkbox {
    position: absolute;
    opacity: 0;
    pointer-events: none;
}

.pb-slot-tile {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    background-color: #181615;
    border: 1px solid #383533;
    border-radius: 14px;
    padding: 12px 14px;
    cursor: pointer;
    transition: all 0.16s ease;
    user-select: none;
    min-height: 74px;
}

.pb-slot-tile:hover {
    border-color: #6B655E;
    background-color: #1E1C1B;
}

.pb-slot-checkbox:checked + .pb-slot-tile {
    background-color: rgba(221, 46, 40, 0.16);
    border-color: #DD2E28;
    box-shadow: 0 0 0 1px #DD2E28;
}

.pb-slot-tile.is-disabled {
    background-color: #141211;
    border-color: #282624;
    cursor: not-allowed;
    opacity: 0.58;
}

.pb-slot-tile.is-disabled:hover {
    border-color: #282624;
    background-color: #141211;
}

.pb-cart-item {
    background-color: #181615;
    border: 1px solid #33302E;
    border-radius: 13px;
    padding: 10px 13px;
}

.pb-legend-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    display: inline-block;
}
</style>

<section class="pb-dir-header">
    <section class="container">
        <?php if ($active_venue != null) {
            $v_photo = "images/pickle-yard.jpg";
            if ($active_venue['photo_path'] != null && $active_venue['photo_path'] != "") {
                $v_photo = $active_venue['photo_path'];
            }
        ?>
            <section class="pb-bk-card mb-4">
                <section class="row g-4 align-items-center">
                    <article class="col-12 col-md-4 col-lg-3">
                        <figure class="m-0 overflow-hidden" style="height: 165px; border-radius: 16px; border: 1px solid #3B3835; background-color: #181615;">
                            <img src="<?php echo $v_photo; ?>" alt="<?php echo $active_venue['venue_name']; ?>" style="width: 100%; height: 100%; object-fit: cover;">
                        </figure>
                    </article>

                    <article class="col-12 col-md-8 col-lg-9">
                        <span class="pb-eyebrow mb-2">MULTI-SLOT COURT RESERVATION</span>
                        <h1 class="display-5 fw-bold mb-1"><?php echo $active_venue['venue_name']; ?></h1>
                        <p class="pb-subcopy mb-3">
                            <?php echo $active_venue['city']; ?>
                            <?php
                            if ($active_venue['address_line'] != null && $active_venue['address_line'] != "") {
                                echo ' &bull; ' . $active_venue['address_line'];
                            }
                            ?>
                        </p>

                        <form method="POST" action="book_court.php" class="row g-2 align-items-end">
                            <?php echo $hidden; ?>
                            <article class="col-12 col-sm-5">
                                <section class="pb-bk-control">
                                    <label for="bkVenueSelect">Select Venue</label>
                                    <select id="bkVenueSelect" name="venue_id" onchange="this.form.submit()">
                                        <?php
                                        while ($vm = sqlsrv_fetch_array($res_venues)) {
                                            $selected = "";
                                            if ($vm['VENUE_ID'] == $active_venue_id) {
                                                $selected = "selected";
                                            }
                                            echo '<option value="' . $vm['VENUE_ID'] . '" ' . $selected . '>' . $vm['venue_name'] . ' (' . $vm['city'] . ')</option>';
                                        }
                                        ?>
                                    </select>
                                </section>
                            </article>
                            <article class="col-7 col-sm-4">
                                <section class="pb-bk-control">
                                    <label for="bkDateInput">Play Date</label>
                                    <input type="date" id="bkDateInput" name="date" min="<?php echo $today_ymd; ?>" value="<?php echo $selected_date; ?>" onchange="this.form.submit()">
                                </section>
                            </article>
                            <article class="col-5 col-sm-3">
                                <button type="submit" class="btn btn-picklebook w-100 py-3">Check Slots</button>
                            </article>
                        </form>
                    </article>
                </section>
            </section>
        <?php } else { ?>
            <header>
                <span class="pb-eyebrow mb-2">COURT RESERVATIONS</span>
                <h1 class="display-5 fw-bold mb-2">Book a Pickleball Court</h1>
                <p class="pb-subcopy mb-0">No venues are currently published in the directory.</p>
            </header>
        <?php } ?>
    </section>
</section>

<section class="pb-dark-band">
    <section class="container">
        <?php if ($alert_msg != "") { ?>
            <section class="alert alert-<?php echo $alert_type; ?> rounded-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3" role="alert">
                <article>
                    <strong class="d-block"><?php echo $alert_msg; ?></strong>
                    <?php if ($booked_refs != "") { ?>
                        <span class="small">Reference Codes: <strong><?php echo $booked_refs; ?></strong></span>
                    <?php } ?>
                </article>
                <?php if ($alert_type == "success") { ?>
                    <form class="pb-link-form" action="my_bookings.php" method="POST">
                        <?php echo $hidden; ?>
                        <button type="submit" class="btn btn-sm btn-dark rounded-pill px-3 fw-semibold">View Receipts &amp; Bookings</button>
                    </form>
                <?php } ?>
            </section>
        <?php } ?>

        <?php if ($active_venue != null && $court_total > 0) { ?>
            <form method="POST" action="book_court.php" id="multiBookingForm">
                <?php echo $hidden; ?>
                <input type="hidden" name="pageaction" value="book">
                <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                <input type="hidden" name="date" value="<?php echo $selected_date; ?>">

                <section class="row g-4">
                    <article class="col-12 col-lg-8">
                        <section class="pb-bk-card mb-3">
                            <header class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <article>
                                    <span class="pb-eyebrow mb-1">STEP 1 &bull; SELECT ONE OR MULTIPLE HOURS</span>
                                    <h2 class="h5 fw-bold text-light mb-0">
                                        Schedule for <?php echo $date_long; ?>
                                    </h2>
                                </article>

                                <nav class="d-flex flex-wrap align-items-center gap-3 small" style="color: #ACA69C;">
                                    <span><span class="pb-legend-dot me-1" style="background-color: #4ADE80;"></span>Open</span>
                                    <span><span class="pb-legend-dot me-1" style="background-color: #DD2E28;"></span>Selected</span>
                                    <span><span class="pb-legend-dot me-1" style="background-color: #57534E;"></span>Booked / Closed</span>
                                </nav>
                            </header>
                        </section>

                        <?php
                        $res_courts = sqlsrv_query($connected, $sql_courts);
                        while ($c = sqlsrv_fetch_array($res_courts)) {
                            $cid = $c['COURT_ID'];
                            $cname = $c['court_name'];
                            $ctype = $c['court_type'];
                            $crate = $c['price_per_hour'];
                        ?>
                            <section class="pb-bk-card mb-4">
                                <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-3" style="border-bottom: 1px solid #322F2D;">
                                    <article>
                                        <h3 class="h4 fw-bold text-light mb-1"><?php echo $cname; ?></h3>
                                        <span class="small" style="color: #ACA69C;"><?php echo $ctype; ?></span>
                                    </article>
                                    <span class="pb-count-pill">&#8369;<?php echo $c['rate2']; ?> / hour</span>
                                </header>

                                <section class="pb-slot-grid">
                                    <?php
                                    $h = 6;
                                    while ($h <= 21) {
                                        $val_24 = $h . ":00:00";
                                        if ($h < 10) {
                                            $val_24 = "0" . $h . ":00:00";
                                        }

                                        $start12 = $h;
                                        $startAmPm = "AM";
                                        if ($h >= 12) {
                                            $startAmPm = "PM";
                                        }
                                        if ($h > 12) {
                                            $start12 = $h - 12;
                                        }
                                        $end = $h + 1;
                                        $end12 = $end;
                                        $endAmPm = "AM";
                                        if ($end >= 12) {
                                            $endAmPm = "PM";
                                        }
                                        if ($end > 12) {
                                            $end12 = $end - 12;
                                        }
                                        $range_lbl = $start12 . ":00 " . $startAmPm . " – " . $end12 . ":00 " . $endAmPm;

                                        $sqlBooked = "SELECT COUNT(BOOKING_ID) AS booked FROM COURT_BOOKINGS
                                                      WHERE COURT_ID = '$cid' AND booking_date = '$selected_date'
                                                        AND start_time = '$val_24' AND status = 'Confirmed'";
                                        $ansBooked = sqlsrv_query($connected, $sqlBooked);
                                        $BOOKED = sqlsrv_fetch_array($ansBooked);

                                        $sqlBlocked = "SELECT COUNT(BLOCK_ID) AS blocked FROM BLOCKED_HOURS
                                                       WHERE COURT_ID = '$cid' AND block_date = '$selected_date' AND start_time = '$val_24'";
                                        $ansBlocked = sqlsrv_query($connected, $sqlBlocked);
                                        $BLOCKED = sqlsrv_fetch_array($ansBlocked);

                                        $is_past = 0;
                                        if ($selected_date == $today_ymd && $h <= $nowhour) {
                                            $is_past = 1;
                                        }

                                        $disabled = 0;
                                        $status_text = "Available";
                                        $status_color = "#4ADE80";
                                        if ($BOOKED['booked'] > 0) {
                                            $disabled = 1;
                                            $status_text = "Booked";
                                            $status_color = "#FF8A85";
                                        } else if ($BLOCKED['blocked'] > 0) {
                                            $disabled = 1;
                                            $status_text = "Closed";
                                            $status_color = "#FBBF24";
                                        } else if ($is_past == 1) {
                                            $disabled = 1;
                                            $status_text = "Passed";
                                            $status_color = "#8A847C";
                                        }

                                        $input_id = "slot_" . $cid . "_" . $h;
                                    ?>
                                        <label class="pb-slot-option" for="<?php echo $input_id; ?>">
                                            <input type="hidden" name="<?php echo $input_id; ?>" value="0">
                                            <?php if ($disabled == 0) { ?>
                                                <input type="checkbox"
                                                       class="pb-slot-checkbox js-slot-picker"
                                                       id="<?php echo $input_id; ?>"
                                                       name="<?php echo $input_id; ?>"
                                                       value="1"
                                                       data-court="<?php echo $cname; ?>"
                                                       data-time="<?php echo $range_lbl; ?>"
                                                       data-rate="<?php echo $crate; ?>">
                                            <?php } ?>

                                            <section class="pb-slot-tile <?php if ($disabled == 1) { echo "is-disabled"; } ?>">
                                                <strong class="small text-light d-block"><?php echo $range_lbl; ?></strong>
                                                <footer class="d-flex justify-content-between align-items-center mt-2">
                                                    <span class="small fw-semibold" style="font-size: 0.72rem; color: <?php echo $status_color; ?>;">
                                                        <?php echo $status_text; ?>
                                                    </span>
                                                    <?php if ($disabled == 0) { ?>
                                                        <span class="small fw-bold" style="font-size: 0.75rem; color: #C9C3B8;">
                                                            &#8369;<?php echo $c['rate0']; ?>
                                                        </span>
                                                    <?php } ?>
                                                </footer>
                                            </section>
                                        </label>
                                    <?php
                                        $h = $h + 1;
                                    }
                                    ?>
                                </section>
                            </section>
                        <?php } ?>
                    </article>
                    <article class="col-12 col-lg-4">
                        <section class="pb-bk-card position-sticky" style="top: 96px;">
                            <header class="d-flex justify-content-between align-items-center mb-3">
                                <article>
                                    <span class="pb-eyebrow mb-1">STEP 2 &bull; REVIEW CART</span>
                                    <h2 class="h4 fw-bold text-light mb-0">Booking Summary</h2>
                                </article>
                                <button type="button" id="clearSlotsBtn" class="btn btn-sm btn-outline-light rounded-pill px-3 d-none">
                                    Clear
                                </button>
                            </header>

                            <p class="small mb-3" style="color: #ACA69C;">
                                <strong><?php echo $active_venue['venue_name']; ?></strong><br>
                                <?php echo $date_short; ?>
                            </p>

                            <section id="selectedCartList" class="d-flex flex-column gap-2 mb-3">
                                <p class="small mb-0 p-3 rounded-3" style="background-color: #181615; border: 1px dashed #383533; color: #9D978E;">
                                    Click one or more green time slots on the left to build your reservation.
                                </p>
                            </section>

                            <section class="p-3 rounded-4 mb-3" style="background-color: #181615; border: 1px solid #33302E;">
                                <section class="d-flex justify-content-between align-items-center small mb-1" style="color: #ACA69C;">
                                    <span>Selected Slots</span>
                                    <strong id="cartSlotCount" class="text-light">0 hrs</strong>
                                </section>
                                <section class="d-flex justify-content-between align-items-center small mb-2" style="color: #ACA69C;">
                                    <span>Est. Doubles Split (&divide;4)</span>
                                    <strong id="cartSplitAmount" class="text-light">&#8369;0.00 / player</strong>
                                </section>
                                <hr style="border-color: #33302E; margin: 10px 0;">
                                <section class="d-flex justify-content-between align-items-center">
                                    <span class="fw-bold text-light">Total Due</span>
                                    <strong id="cartTotalAmount" class="h4 fw-bold mb-0" style="color: #4ADE80;">&#8369;0.00</strong>
                                </section>
                            </section>

                            <?php if ($user_role == "player") { ?>
                                <button type="submit" name="confirm_multi_booking" id="confirmMultiBtn" class="btn btn-picklebook w-100 py-3" disabled>
                                    Select Slots to Book
                                </button>
                            <?php } else if ($user_role == "manager") { ?>
                                <button type="submit" formaction="admin.php" class="pb-btn-ghost-pill w-100 text-center d-block py-2 pb-link-button">
                                    Manage Schedule in Admin
                                </button>
                            <?php } else { ?>
                                <a href="login.php" class="btn btn-picklebook w-100 py-3">Sign In as Player to Book</a>
                            <?php } ?>
                        </section>
                    </article>
                </section>
            </form>
        <?php } else if ($active_venue != null) { ?>
            <section class="pb-bk-card p-5 text-center">
                <h2 class="h4 fw-bold text-light mb-2">No courts listed yet for <?php echo $active_venue['venue_name']; ?></h2>
                <p class="pb-subcopy small mb-3">Select another venue above or check back once the facility owner adds courts.</p>
                <form class="pb-link-form" action="player_home.php" method="POST">
                    <?php echo $toBrowse; ?>
                    <button type="submit" class="btn btn-picklebook px-4">Back to Venues</button>
                </form>
            </section>
        <?php } ?>
    </section>
</section>

<script>
(function() {
    var checkboxes = document.querySelectorAll('.js-slot-picker');
    var cartList = document.getElementById('selectedCartList');
    var countEl = document.getElementById('cartSlotCount');
    var splitEl = document.getElementById('cartSplitAmount');
    var totalEl = document.getElementById('cartTotalAmount');
    var confirmBtn = document.getElementById('confirmMultiBtn');
    var clearBtn = document.getElementById('clearSlotsBtn');

    function formatPeso(num) {
        return '₱' + num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function updateCart() {
        var selected = [];
        var total = 0;

        checkboxes.forEach(function(cb) {
            if (cb.checked) {
                var rate = parseFloat(cb.getAttribute('data-rate')) || 0;
                selected.push({
                    id: cb.id,
                    court: cb.getAttribute('data-court') || 'Court',
                    time: cb.getAttribute('data-time') || '',
                    rate: rate
                });
                total += rate;
            }
        });

        if (selected.length === 0) {
            cartList.innerHTML = '<p class="small mb-0 p-3 rounded-3" style="background-color: #181615; border: 1px dashed #383533; color: #9D978E;">Click one or more green time slots on the left to build your reservation.</p>';
            if (clearBtn) clearBtn.classList.add('d-none');
            if (confirmBtn) {
                confirmBtn.disabled = true;
                confirmBtn.textContent = 'Select Slots to Book';
            }
        } else {
            var html = '';
            selected.forEach(function(item) {
                html += '<section class="pb-cart-item d-flex justify-content-between align-items-center gap-2">' +
                            '<article>' +
                                '<strong class="d-block small text-light">' + item.court + '</strong>' +
                                '<span class="small" style="color: #ACA69C; font-size: 0.76rem;">' + item.time + '</span>' +
                            '</article>' +
                            '<section class="d-flex align-items-center gap-2">' +
                                '<strong class="small text-light">' + formatPeso(item.rate) + '</strong>' +
                                '<button type="button" class="btn btn-sm btn-outline-danger rounded-circle px-2 py-0 js-remove-slot" data-target="' + item.id + '" title="Remove">&times;</button>' +
                            '</section>' +
                        '</section>';
            });
            cartList.innerHTML = html;

            if (clearBtn) clearBtn.classList.remove('d-none');
            if (confirmBtn) {
                confirmBtn.disabled = false;
                confirmBtn.textContent = 'Confirm ' + selected.length + ' Slot' + (selected.length === 1 ? '' : 's') + ' • ' + formatPeso(total);
            }
        }

        countEl.textContent = selected.length + (selected.length === 1 ? ' hr' : ' hrs');
        splitEl.textContent = formatPeso(total / 4) + ' / player';
        totalEl.textContent = formatPeso(total);
    }

    checkboxes.forEach(function(cb) {
        cb.addEventListener('change', updateCart);
    });

    if (cartList) {
        cartList.addEventListener('click', function(e) {
            if (e.target && e.target.classList.contains('js-remove-slot')) {
                var targetId = e.target.getAttribute('data-target');
                var targetCb = document.getElementById(targetId);
                if (targetCb) {
                    targetCb.checked = false;
                    updateCart();
                }
            }
        });
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', function() {
            checkboxes.forEach(function(cb) { cb.checked = false; });
            updateCart();
        });
    }

    updateCart();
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
