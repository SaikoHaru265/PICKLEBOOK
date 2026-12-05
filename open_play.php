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

$sqlToday = "SELECT CONVERT(VARCHAR(10), GETDATE(), 23) AS TODAY";
$ansToday = sqlsrv_query($connected, $sqlToday);
$TodayArray = sqlsrv_fetch_array($ansToday);
$today_ymd = $TodayArray['TODAY'];

$filter_skill = "All";
$filter_venue = 0;
if ($_POST) {
    $filter_skill = $_POST['skill'];
    $filter_venue = $_POST['venue_id'];
}

$keepFilters = '<input type="hidden" name="skill" value="' . $filter_skill . '">
                <input type="hidden" name="venue_id" value="' . $filter_venue . '">';

$alert_type = "";
$alert_msg = "";

if ($pageaction == "join") {
    if ($user_role != "player") {
        header("Location: login.php");
        exit;
    }

    $op_id = $_POST['openplay_id'];
    $slots_req = $_POST['slots_reserved'];

    $sql1 = "SELECT * FROM OPEN_PLAYS WHERE OPENPLAY_ID = '$op_id'";
    $ans1 = sqlsrv_query($connected, $sql1);
    $op_row = sqlsrv_fetch_array($ans1);

    $sql2 = "SELECT SUM(slots_reserved) AS taken FROM OPEN_PLAY_ROSTER WHERE OPENPLAY_ID = '$op_id'";
    $ans2 = sqlsrv_query($connected, $sql2);
    $TakenArray = sqlsrv_fetch_array($ans2);
    $taken_slots = $TakenArray['taken'];
    if ($taken_slots == null) {
        $taken_slots = 0;
    }

    $sql3 = "SELECT * FROM OPEN_PLAY_ROSTER WHERE OPENPLAY_ID = '$op_id' AND ACCOUNT_ID = '$account_id'";
    $ans3 = sqlsrv_query($connected, $sql3);
    $existing_row = sqlsrv_fetch_array($ans3);

    if ($op_row == null) {
        $alert_type = "danger";
        $alert_msg = "Open Play session not found.";
    } else if ($slots_req < 1) {
        $alert_type = "warning";
        $alert_msg = "Choose at least 1 player slot.";
    } else if ($slots_req > $op_row['max_slots'] - $taken_slots) {
        $remaining = $op_row['max_slots'] - $taken_slots;
        if ($remaining < 0) {
            $remaining = 0;
        }
        $alert_type = "warning";
        $alert_msg = "Only " . $remaining . " spot(s) left for this session.";
    } else {
        if ($existing_row != null) {
            $rid = $existing_row['ROSTER_ID'];
            $sql = "UPDATE OPEN_PLAY_ROSTER SET slots_reserved = slots_reserved + '$slots_req' WHERE ROSTER_ID = '$rid'";
        } else {
            $sql = "INSERT INTO OPEN_PLAY_ROSTER (OPENPLAY_ID, ACCOUNT_ID, slots_reserved)
                    VALUES ('$op_id', '$account_id', '$slots_req')";
        }
        $result = sqlsrv_query($connected, $sql);
        if ($result) {
            $alert_type = "success";
            $alert_msg = "Reserved " . $slots_req . " player slot(s) for \"" . $op_row['title'] . "\"!";
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }
}

if ($pageaction == "leave") {
    if ($user_role == "player") {
        $op_id = $_POST['openplay_id'];
        $sql = "DELETE FROM OPEN_PLAY_ROSTER WHERE OPENPLAY_ID = '$op_id' AND ACCOUNT_ID = '$account_id'";
        $result = sqlsrv_query($connected, $sql);
        if ($result) {
            $alert_type = "info";
            $alert_msg = "You left the Open Play roster.";
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }
}

$res_venues = sqlsrv_query($connected, "SELECT VENUE_ID, venue_name, city FROM VENUES ORDER BY venue_name ASC");

$where = "WHERE play_date >= '$today_ymd'";
if ($filter_skill != "" && $filter_skill != "All") {
    $where = $where . " AND skill_level = '$filter_skill'";
}
if ($filter_venue > 0) {
    $where = $where . " AND VENUE_ID = '$filter_venue'";
}
$sql_ops = "SELECT *,
                   FORMAT(price, 'N2') AS price_text,
                   FORMAT(CAST(play_date AS DATE), 'MMM dd, yyyy') AS pd_lbl,
                   FORMAT(CAST(start_time AS DATETIME), 'h:mm tt') AS st_lbl,
                   FORMAT(CAST(end_time AS DATETIME), 'h:mm tt') AS et_lbl
            FROM OPEN_PLAYS $where
            ORDER BY play_date ASC, start_time ASC";
$res_ops = sqlsrv_query($connected, $sql_ops);
if ($res_ops == false) {
    die(print_r(sqlsrv_errors(), true));
}
$sqlCount = "SELECT COUNT(OPENPLAY_ID) AS session_count FROM OPEN_PLAYS $where";
$ansCount = sqlsrv_query($connected, $sqlCount);
$CountArray = sqlsrv_fetch_array($ansCount);
$session_count = $CountArray['session_count'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Open Play Sessions | PickleBook</title>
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
                    <button type="submit" class="nav-link pb-link-button active">Open play</button>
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
                                    <button type="submit" class="dropdown-item active">Open Play</button>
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
.pb-op-filter-bar {
    background-color: #242221;
    border: 1px solid #363331;
    border-radius: 18px;
    padding: 16px 20px;
}

.pb-op-select {
    background-color: #181615;
    border: 1px solid #3A3734;
    border-radius: 12px;
    color: #F4F2EC;
    font-size: 0.9rem;
    font-weight: 600;
    padding: 10px 14px;
    color-scheme: dark;
}

.pb-op-select:focus {
    border-color: #DD2E28;
    outline: none;
}

.pb-op-card {
    background-color: #242221;
    border: 1px solid #363331;
    border-radius: 22px;
    overflow: hidden;
    transition: border-color 0.2s ease, transform 0.2s ease;
}

.pb-op-card:hover {
    border-color: #4B4744;
}

.pb-op-media {
    position: relative;
    height: 195px;
    background-color: #181615;
    overflow: hidden;
    border-bottom: 1px solid #33302E;
}

.pb-op-media img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.pb-op-media-overlay {
    position: absolute;
    inset: 0;
    background: linear-gradient(180deg, rgba(18, 16, 15, 0.35) 0%, rgba(18, 16, 15, 0.1) 45%, rgba(24, 22, 21, 0.85) 100%);
    padding: 14px 16px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.pb-op-skill-badge {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    background-color: rgba(24, 22, 21, 0.88);
    border: 1px solid rgba(255, 255, 255, 0.16);
    color: #F4F2EC;
    border-radius: 999px;
    padding: 5px 13px;
    font-size: 0.76rem;
    font-weight: 700;
}

.pb-op-price-badge {
    display: inline-flex;
    align-items: center;
    background-color: rgba(24, 22, 21, 0.9);
    border: 1px solid rgba(221, 46, 40, 0.55);
    color: #FF8A85;
    border-radius: 999px;
    padding: 5px 13px;
    font-size: 0.78rem;
    font-weight: 700;
}

.pb-op-roster-box {
    background-color: #1B1918;
    border: 1px solid #322F2D;
    border-radius: 14px;
    padding: 14px 16px;
}

.pb-roster-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background-color: #272423;
    border: 1px solid #3A3734;
    color: #E6E2D8;
    border-radius: 999px;
    padding: 4px 11px;
    font-size: 0.76rem;
    font-weight: 600;
}
</style>

<section class="pb-dir-header">
    <section class="container">
        <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <article>
                <span class="pb-eyebrow mb-2">COMMUNITY ROTATIONS</span>
                <h1 class="display-5 fw-bold mb-2">Open Play Sessions</h1>
                <p class="pb-subcopy mb-0">
                    Drop into skill-matched paddle stacks across registered Cavite pickleball clubs.
                </p>
            </article>
            <span class="pb-count-pill"><?php echo $session_count; ?> session<?php if ($session_count != 1) { echo "s"; } ?> available</span>
        </header>

        <form method="POST" action="open_play.php" class="pb-op-filter-bar row g-2 align-items-center">
            <?php echo $hidden; ?>
            <article class="col-12 col-md-5">
                <select name="venue_id" class="pb-op-select w-100" aria-label="Filter by Venue">
                    <option value="0">All Venues</option>
                    <?php
                    while ($v = sqlsrv_fetch_array($res_venues)) {
                        $selected = "";
                        if ($filter_venue == $v['VENUE_ID']) {
                            $selected = "selected";
                        }
                        echo '<option value="' . $v['VENUE_ID'] . '" ' . $selected . '>' . $v['venue_name'] . ' (' . $v['city'] . ')</option>';
                    }
                    ?>
                </select>
            </article>
            <article class="col-12 col-md-4">
                <select name="skill" class="pb-op-select w-100" aria-label="Filter by Skill Level">
                    <?php
                    $skillValues = array('All', 'All Levels', 'Beginner', 'Intermediate', 'Advanced');
                    $skillLabels = array('All Skill Levels', 'All Levels', 'Beginner', 'Intermediate', 'Advanced');
                    $i = 0;
                    while ($i < 5) {
                        $selected = "";
                        if ($filter_skill == $skillValues[$i]) {
                            $selected = "selected";
                        }
                        echo '<option value="' . $skillValues[$i] . '" ' . $selected . '>' . $skillLabels[$i] . '</option>';
                        $i = $i + 1;
                    }
                    ?>
                </select>
            </article>
            <article class="col-12 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-picklebook w-100 py-2">Filter</button>
                <?php if ($filter_venue > 0 || ($filter_skill != "" && $filter_skill != "All")) { ?>
                    <button type="submit" formaction="open_play.php" name="skill" value="All" class="pb-btn-ghost-pill d-inline-flex align-items-center pb-link-button" onclick="this.form.venue_id.value = '0';">Reset</button>
                <?php } ?>
            </article>
        </form>
    </section>
</section>

<section class="pb-dark-band">
    <section class="container">
        <?php if ($alert_msg != "") { ?>
            <section class="alert alert-<?php echo $alert_type; ?> rounded-4 mb-4" role="alert">
                <?php echo $alert_msg; ?>
            </section>
        <?php } ?>

        <?php if ($session_count > 0) { ?>
            <section class="row g-4">
                <?php
                while ($op = sqlsrv_fetch_array($res_ops)) {
                    $op_id = $op['OPENPLAY_ID'];
                    $opvenue = $op['VENUE_ID'];
                    $time_lbl = $op['st_lbl'] . ' – ' . $op['et_lbl'];

                    $sqlVenue = "SELECT * FROM VENUES WHERE VENUE_ID = '$opvenue'";
                    $ansVenue = sqlsrv_query($connected, $sqlVenue);
                    $VENUE = sqlsrv_fetch_array($ansVenue);
                    $venue_img = "images/pickle-yard.jpg";
                    if ($VENUE['photo_path'] != null && $VENUE['photo_path'] != "") {
                        $venue_img = $VENUE['photo_path'];
                    }

                    $sqlTaken = "SELECT SUM(slots_reserved) AS taken FROM OPEN_PLAY_ROSTER WHERE OPENPLAY_ID = '$op_id'";
                    $ansTaken = sqlsrv_query($connected, $sqlTaken);
                    $TAKEN = sqlsrv_fetch_array($ansTaken);
                    $taken_slots = $TAKEN['taken'];
                    if ($taken_slots == null) {
                        $taken_slots = 0;
                    }
                    $sqlMine = "SELECT SUM(slots_reserved) AS mine FROM OPEN_PLAY_ROSTER
                                WHERE OPENPLAY_ID = '$op_id' AND ACCOUNT_ID = '$account_id'";
                    $ansMine = sqlsrv_query($connected, $sqlMine);
                    $MINE = sqlsrv_fetch_array($ansMine);
                    $my_slots = $MINE['mine'];
                    if ($my_slots == null) {
                        $my_slots = 0;
                    }

                    $max_slots = $op['max_slots'];
                    $left_slots = $max_slots - $taken_slots;
                    if ($left_slots < 0) {
                        $left_slots = 0;
                    }
                ?>
                    <article class="col-12 col-lg-6">
                        <section class="pb-op-card h-100 d-flex flex-column">
                            <figure class="pb-op-media m-0">
                                <img src="<?php echo $venue_img; ?>" alt="<?php echo $VENUE['venue_name']; ?>">
                                <section class="pb-op-media-overlay">
                                    <header class="d-flex justify-content-between align-items-center gap-2">
                                        <span class="pb-op-skill-badge">
                                            <span style="width: 8px; height: 8px; border-radius: 50%; background-color: #DD2E28; display: inline-block;"></span>
                                            <span><?php echo $op['skill_level']; ?></span>
                                        </span>
                                        <span class="pb-op-price-badge">
                                            &#8369;<?php echo $op['price_text']; ?> / player
                                        </span>
                                    </header>

                                    <p class="small fw-semibold text-light mb-0">
                                        <?php echo $VENUE['venue_name']; ?> &bull; <?php echo $VENUE['city']; ?>
                                    </p>
                                </section>
                            </figure>

                            <section class="p-4 d-flex flex-column flex-grow-1">
                                <h2 class="h4 fw-bold text-light mb-2"><?php echo $op['title']; ?></h2>

                                <p class="small mb-3" style="color: #C9C3B8;">
                                    <strong>Date:</strong> <?php echo $op['pd_lbl']; ?>
                                    &nbsp;&bull;&nbsp;
                                    <strong><?php echo $time_lbl; ?></strong>
                                    &nbsp;&bull;&nbsp;
                                    <strong style="color: <?php if ($left_slots > 0) { echo "#4ADE80"; } else { echo "#FF8A85"; } ?>;">
                                        Spots: <?php echo $taken_slots . ' / ' . $max_slots; ?>
                                    </strong>
                                </p>

                                <section class="pb-op-roster-box mb-4">
                                    <header class="d-flex justify-content-between align-items-center mb-2">
                                        <strong class="small text-light">Confirmed Player Roster</strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo $left_slots; ?> left</span>
                                    </header>

                                    <?php
                                    $sqlRoster = "SELECT * FROM OPEN_PLAY_ROSTER WHERE OPENPLAY_ID = '$op_id' ORDER BY ROSTER_ID ASC";
                                    $ansRoster = sqlsrv_query($connected, $sqlRoster);
                                    $rostercount = 0;
                                    while ($R = sqlsrv_fetch_array($ansRoster)) {
                                        if ($rostercount == 0) {
                                            echo '<section class="d-flex flex-wrap gap-2">';
                                        }
                                        $rostercount = $rostercount + 1;
                                        $rid_account = $R['ACCOUNT_ID'];

                                        $sqlName = "SELECT P.first_name, P.last_name, A.email,
                                                           LEFT(A.email, CHARINDEX('@', A.email + '@') - 1) AS email_name
                                                    FROM ACCOUNTS A LEFT JOIN PROFILES P ON A.ACCOUNT_ID = P.ACCOUNT_ID
                                                    WHERE A.ACCOUNT_ID = '$rid_account'";
                                        $ansName = sqlsrv_query($connected, $sqlName);
                                        $NAME = sqlsrv_fetch_array($ansName);
                                        $pname = $NAME['first_name'] . " " . $NAME['last_name'];
                                        if ($NAME['first_name'] == "" && $NAME['last_name'] == "") {
                                            $pname = $NAME['email_name'];
                                        }

                                        $chipStyle = "";
                                        if ($rid_account == $account_id) {
                                            $chipStyle = "border-color: rgba(74, 222, 128, 0.5); color: #4ADE80;";
                                        }
                                        $slotsText = "";
                                        if ($R['slots_reserved'] > 1) {
                                            $slotsText = " (" . $R['slots_reserved'] . ")";
                                        }
                                        echo '<span class="pb-roster-chip" style="' . $chipStyle . '">' . $pname . $slotsText . '</span>';
                                    }
                                    if ($rostercount > 0) {
                                        echo '</section>';
                                    } else {
                                        echo '<p class="small mb-0" style="color: #9D978E;">No players on the roster yet. Be the first to join!</p>';
                                    }
                                    ?>
                                </section>

                                <section class="mt-auto">
                                    <?php if ($user_role == "player") { ?>
                                        <?php if ($left_slots > 0) { ?>
                                            <form method="POST" action="open_play.php" class="row g-2 align-items-center">
                                                <?php echo $hidden; ?>
                                                <?php echo $keepFilters; ?>
                                                <input type="hidden" name="pageaction" value="join">
                                                <input type="hidden" name="openplay_id" value="<?php echo $op_id; ?>">
                                                <article class="col-5">
                                                    <select name="slots_reserved" class="pb-op-select w-100" aria-label="Number of Players">
                                                        <?php
                                                        $s = 1;
                                                        while ($s <= 4 && $s <= $left_slots) {
                                                            echo '<option value="' . $s . '">' . $s . ' Player(s)</option>';
                                                            $s = $s + 1;
                                                        }
                                                        ?>
                                                    </select>
                                                </article>
                                                <article class="col-7">
                                                    <button type="submit" class="btn btn-picklebook w-100 py-2">
                                                        <?php if ($my_slots > 0) { echo "Add More Spots"; } else { echo "Join Open Play"; } ?>
                                                    </button>
                                                </article>
                                            </form>
                                        <?php } else { ?>
                                            <button type="button" class="btn btn-secondary w-100 py-2 rounded-pill" disabled>Session Full</button>
                                        <?php } ?>

                                        <?php if ($my_slots > 0) { ?>
                                            <form method="POST" action="open_play.php" class="mt-2 text-end" onsubmit="return confirm('Leave this Open Play roster?');">
                                                <?php echo $hidden; ?>
                                                <?php echo $keepFilters; ?>
                                                <input type="hidden" name="pageaction" value="leave">
                                                <input type="hidden" name="openplay_id" value="<?php echo $op_id; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                                    Leave Session (<?php echo $my_slots; ?> spot<?php if ($my_slots != 1) { echo "s"; } ?>)
                                                </button>
                                            </form>
                                        <?php } ?>
                                    <?php } else if ($user_role == "manager") { ?>
                                        <form class="pb-link-form" action="admin.php" method="POST">
                                            <?php echo $hidden; ?>
                                            <input type="hidden" name="venue_id" value="<?php echo $opvenue; ?>">
                                            <button type="submit" class="pb-btn-ghost-pill w-100 text-center d-block pb-link-button">
                                                Manage in Admin Workspace
                                            </button>
                                        </form>
                                    <?php } else { ?>
                                        <a href="login.php" class="btn btn-picklebook w-100 py-2">Sign In as Player to Join</a>
                                    <?php } ?>
                                </section>
                            </section>
                        </section>
                    </article>
                <?php } ?>
            </section>
        <?php } else { ?>
            <section class="pb-op-card p-5 text-center">
                <h2 class="h4 fw-bold text-light mb-2">No upcoming Open Play sessions found</h2>
                <p class="pb-subcopy small mb-3">Try clearing your filters or check back once venue managers post new rotations.</p>
                <form class="pb-link-form" action="player_home.php" method="POST">
                    <?php echo $toBrowse; ?>
                    <button type="submit" class="btn btn-picklebook px-4">Browse Private Courts</button>
                </form>
            </section>
        <?php } ?>
    </section>
</section>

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
