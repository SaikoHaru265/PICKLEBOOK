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

if ($user_role != "manager") {
    header("Location: login.php");
    exit;
}

$alert_type = "";
$alert_msg = "";

$requested_vid = 0;
if ($_POST) {
    $requested_vid = $_POST['venue_id'];
}

if ($pageaction == "add_venue") {
    $v_name = $_POST['venue_name'];
    $v_city = $_POST['city'];
    $v_addr = $_POST['address_line'];

    if ($v_name == "" || $v_city == "") {
        $alert_type = "danger";
        $alert_msg = "Venue name and city are required.";
    } else {
        $photo_path = "";
        if ($_FILES['venue_photo']['name'] != "") {
                $allowed = array("jpg", "jpeg", "png", "webp", "gif");
                $filename = basename($_FILES['venue_photo']['name']);
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    $dest = "uploads/venue_" . $filename;
                    if (move_uploaded_file($_FILES['venue_photo']['tmp_name'], $dest)) {
                        $photo_path = $dest;
                    }
                }
            }

        $sql = "INSERT INTO VENUES (ACCOUNT_ID, venue_name, city, address_line, photo_path)
                VALUES ('$account_id', '$v_name', '$v_city', '$v_addr', '$photo_path')";
        $result = sqlsrv_query($connected, $sql);
        if ($result) {
            $sqlNew = "SELECT MAX(VENUE_ID) AS new_id FROM VENUES WHERE ACCOUNT_ID = '$account_id'";
            $ansNew = sqlsrv_query($connected, $sqlNew);
            $NEW = sqlsrv_fetch_array($ansNew);
            $requested_vid = $NEW['new_id'];
            $alert_type = "success";
            $alert_msg = "New venue \"" . $v_name . "\" has been published!";
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }
}

$sqlVC = "SELECT COUNT(VENUE_ID) AS total FROM VENUES WHERE ACCOUNT_ID = '$account_id'";
$ansVC = sqlsrv_query($connected, $sqlVC);
$VC = sqlsrv_fetch_array($ansVC);
$venue_count = $VC['total'];

$active_venue_id = 0;
$sqlAV = "SELECT VENUE_ID FROM VENUES WHERE VENUE_ID = '$requested_vid' AND ACCOUNT_ID = '$account_id'";
$ansAV = sqlsrv_query($connected, $sqlAV);
$AV = sqlsrv_fetch_array($ansAV);
if ($AV == null) {
    $sqlAV = "SELECT VENUE_ID FROM VENUES WHERE ACCOUNT_ID = '$account_id' ORDER BY VENUE_ID ASC";
    $ansAV = sqlsrv_query($connected, $sqlAV);
    $AV = sqlsrv_fetch_array($ansAV);
}
if ($AV != null) {
    $active_venue_id = $AV['VENUE_ID'];
}

$venueCourts = "SELECT COURT_ID FROM COURTS WHERE VENUE_ID = '$active_venue_id'";

if ($active_venue_id > 0) {
    if ($pageaction == "update_venue") {
        $v_name = $_POST['venue_name'];
        $v_city = $_POST['city'];
        $v_addr = $_POST['address_line'];

        if ($v_name != "" && $v_city != "") {
            $sqlOld = "SELECT photo_path FROM VENUES WHERE VENUE_ID = '$active_venue_id'";
            $ansOld = sqlsrv_query($connected, $sqlOld);
            $OLD = sqlsrv_fetch_array($ansOld);
            $final_photo = $OLD['photo_path'];
            if ($_FILES['venue_photo']['name'] != "") {
                $allowed = array("jpg", "jpeg", "png", "webp", "gif");
                $filename = basename($_FILES['venue_photo']['name']);
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    $dest = "uploads/venue_" . $filename;
                    if (move_uploaded_file($_FILES['venue_photo']['tmp_name'], $dest)) {
                        $final_photo = $dest;
                    }
                }
            }

            $sql = "UPDATE VENUES
                    SET venue_name = '$v_name',
                        city = '$v_city',
                        address_line = '$v_addr',
                        photo_path = '$final_photo'
                    WHERE VENUE_ID = '$active_venue_id' AND ACCOUNT_ID = '$account_id'";
            $result = sqlsrv_query($connected, $sql);
            if ($result) {
                $alert_type = "success";
                $alert_msg = "Venue profile and photo updated.";
            } else {
                $alert_type = "danger";
                $alert_msg = "Could not update venue details.";
            }
        }
    }

    if ($pageaction == "add_court") {
        $c_name = $_POST['court_name'];
        $c_type = $_POST['court_type'];
        $c_rate = $_POST['price_per_hour'];

        if ($c_name == "" || $c_rate <= 0) {
            $alert_type = "danger";
            $alert_msg = "Please enter a valid court name and hourly rate.";
        } else {
            $c_photo = "";
            if ($_FILES['court_photo']['name'] != "") {
                $allowed = array("jpg", "jpeg", "png", "webp", "gif");
                $filename = basename($_FILES['court_photo']['name']);
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    $dest = "uploads/court_" . $filename;
                    if (move_uploaded_file($_FILES['court_photo']['tmp_name'], $dest)) {
                        $c_photo = $dest;
                    }
                }
            }

            $sql = "INSERT INTO COURTS (VENUE_ID, court_name, court_type, price_per_hour, photo_path)
                    VALUES ('$active_venue_id', '$c_name', '$c_type', '$c_rate', '$c_photo')";
            $result = sqlsrv_query($connected, $sql);
            if ($result) {
                $sqlVN = "SELECT venue_name FROM VENUES WHERE VENUE_ID = '$active_venue_id'";
                $ansVN = sqlsrv_query($connected, $sqlVN);
                $VN = sqlsrv_fetch_array($ansVN);
                $alert_type = "success";
                $alert_msg = "Court \"" . $c_name . "\" added to " . $VN['venue_name'] . ".";
            } else {
                $alert_type = "danger";
                $alert_msg = "Could not add court.";
            }
        }
    }

    if ($pageaction == "edit_court") {
        $cid = $_POST['court_id'];
        $c_name = $_POST['court_name'];
        $c_type = $_POST['court_type'];
        $c_rate = $_POST['price_per_hour'];

        if ($cid > 0 && $c_name != "" && $c_rate > 0) {
            $sqlOld = "SELECT photo_path FROM COURTS WHERE COURT_ID = '$cid' AND VENUE_ID = '$active_venue_id'";
            $ansOld = sqlsrv_query($connected, $sqlOld);
            $OLD = sqlsrv_fetch_array($ansOld);
            $final_cphoto = $OLD['photo_path'];
            if ($_FILES['court_photo']['name'] != "") {
                $allowed = array("jpg", "jpeg", "png", "webp", "gif");
                $filename = basename($_FILES['court_photo']['name']);
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    $dest = "uploads/court_" . $filename;
                    if (move_uploaded_file($_FILES['court_photo']['tmp_name'], $dest)) {
                        $final_cphoto = $dest;
                    }
                }
            }

            $sql = "UPDATE COURTS
                    SET court_name = '$c_name',
                        court_type = '$c_type',
                        price_per_hour = '$c_rate',
                        photo_path = '$final_cphoto'
                    WHERE COURT_ID = '$cid' AND VENUE_ID = '$active_venue_id'";
            $result = sqlsrv_query($connected, $sql);
            if ($result) {
                $alert_type = "success";
                $alert_msg = "Court details and photo updated.";
            }
        }
    }

    if ($pageaction == "delete_court") {
        $cid = $_POST['court_id'];
        $sqlChk = "SELECT COUNT(BOOKING_ID) AS total FROM COURT_BOOKINGS WHERE COURT_ID = '$cid'";
        $ansChk = sqlsrv_query($connected, $sqlChk);
        $CHK = sqlsrv_fetch_array($ansChk);
        if ($CHK['total'] > 0) {
            $alert_type = "warning";
            $alert_msg = "Cannot delete this court because it has historical booking records.";
        } else {
            sqlsrv_query($connected, "DELETE FROM BLOCKED_HOURS WHERE COURT_ID = '$cid'");
            $result = sqlsrv_query($connected, "DELETE FROM COURTS WHERE COURT_ID = '$cid' AND VENUE_ID = '$active_venue_id'");
            if ($result) {
                $alert_type = "info";
                $alert_msg = "Court removed from venue.";
            }
        }
    }

    if ($pageaction == "block_hour") {
        $cid = $_POST['court_id'];
        $b_date = $_POST['block_date'];
        $b_time = $_POST['start_time'];
        $b_reason = $_POST['reason'];
        if ($b_reason == "") {
            $b_reason = "Maintenance";
        }

        $sqlDup = "SELECT COUNT(BLOCK_ID) AS total FROM BLOCKED_HOURS
                   WHERE COURT_ID = '$cid' AND block_date = '$b_date' AND start_time = '$b_time'";
        $ansDup = sqlsrv_query($connected, $sqlDup);
        $DUP = sqlsrv_fetch_array($ansDup);

        if ($cid <= 0 || $b_date == "" || $b_time == "") {
            $alert_type = "danger";
            $alert_msg = "Select a court, date, and hour to block.";
        } else if ($DUP['total'] > 0) {
            $alert_type = "warning";
            $alert_msg = "That court and hour is already blocked on that date.";
        } else {
            $sql = "INSERT INTO BLOCKED_HOURS (COURT_ID, block_date, start_time, reason)
                    VALUES ('$cid', '$b_date', '$b_time', '$b_reason')";
            $result = sqlsrv_query($connected, $sql);
            if ($result) {
                $alert_type = "success";
                $alert_msg = "Time slot blocked on live player schedule.";
            } else {
                $alert_type = "danger";
                $alert_msg = "Could not block time slot.";
            }
        }
    }

    if ($pageaction == "unblock_hour") {
        $bid = $_POST['block_id'];
        $sql = "DELETE FROM BLOCKED_HOURS WHERE BLOCK_ID = '$bid' AND COURT_ID IN ($venueCourts)";
        $result = sqlsrv_query($connected, $sql);
        if ($result) {
            $alert_type = "info";
            $alert_msg = "Blocked hour removed and reopened for player booking.";
        }
    }

    if ($pageaction == "add_openplay") {
        $op_title = $_POST['title'];
        $op_skill = $_POST['skill_level'];
        $op_date = $_POST['play_date'];
        $op_start = $_POST['start_time'];
        $op_end = $_POST['end_time'];
        $op_slots = $_POST['max_slots'];
        $op_price = $_POST['price'];

        $sqlDup = "SELECT COUNT(OPENPLAY_ID) AS total FROM OPEN_PLAYS
                   WHERE VENUE_ID = '$active_venue_id' AND title = '$op_title'
                     AND play_date = '$op_date' AND start_time = '$op_start'";
        $ansDup = sqlsrv_query($connected, $sqlDup);
        $DUP = sqlsrv_fetch_array($ansDup);

        if ($op_title == "" || $op_date == "" || $op_slots < 2) {
            $alert_type = "danger";
            $alert_msg = "Please fill in Open Play title, date, and valid slot capacity.";
        } else if ($DUP['total'] > 0) {
            $alert_type = "warning";
            $alert_msg = "An Open Play session with that same title, date, and start time already exists.";
        } else {
            $op_photo = "";
            if ($_FILES['openplay_photo']['name'] != "") {
                $allowed = array("jpg", "jpeg", "png", "webp", "gif");
                $filename = basename($_FILES['openplay_photo']['name']);
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    $dest = "uploads/openplay_" . $filename;
                    if (move_uploaded_file($_FILES['openplay_photo']['tmp_name'], $dest)) {
                        $op_photo = $dest;
                    }
                }
            }

            $sql = "INSERT INTO OPEN_PLAYS (VENUE_ID, title, skill_level, play_date, start_time, end_time, max_slots, price, photo_path)
                    VALUES ('$active_venue_id', '$op_title', '$op_skill', '$op_date', '$op_start', '$op_end', '$op_slots', '$op_price', '$op_photo')";
            $result = sqlsrv_query($connected, $sql);
            if ($result) {
                $alert_type = "success";
                $alert_msg = "Open Play session \"" . $op_title . "\" published!";
            } else {
                $alert_type = "danger";
                $alert_msg = "Could not create Open Play session.";
            }
        }
    }

    if ($pageaction == "edit_openplay") {
        $opid = $_POST['openplay_id'];
        $op_title = $_POST['title'];
        $op_skill = $_POST['skill_level'];
        $op_date = $_POST['play_date'];
        $op_start = $_POST['start_time'];
        $op_end = $_POST['end_time'];
        $op_slots = $_POST['max_slots'];
        $op_price = $_POST['price'];

        if ($opid > 0 && $op_title != "" && $op_date != "") {
            $sqlOld = "SELECT photo_path FROM OPEN_PLAYS WHERE OPENPLAY_ID = '$opid' AND VENUE_ID = '$active_venue_id'";
            $ansOld = sqlsrv_query($connected, $sqlOld);
            $OLD = sqlsrv_fetch_array($ansOld);
            $final_opphoto = $OLD['photo_path'];
            if ($_FILES['openplay_photo']['name'] != "") {
                $allowed = array("jpg", "jpeg", "png", "webp", "gif");
                $filename = basename($_FILES['openplay_photo']['name']);
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    $dest = "uploads/openplay_" . $filename;
                    if (move_uploaded_file($_FILES['openplay_photo']['tmp_name'], $dest)) {
                        $final_opphoto = $dest;
                    }
                }
            }

            $sql = "UPDATE OPEN_PLAYS
                    SET title = '$op_title',
                        skill_level = '$op_skill',
                        play_date = '$op_date',
                        start_time = '$op_start',
                        end_time = '$op_end',
                        max_slots = '$op_slots',
                        price = '$op_price',
                        photo_path = '$final_opphoto'
                    WHERE OPENPLAY_ID = '$opid' AND VENUE_ID = '$active_venue_id'";
            $result = sqlsrv_query($connected, $sql);
            if ($result) {
                $alert_type = "success";
                $alert_msg = "Open Play session and photo updated.";
            }
        }
    }

    if ($pageaction == "delete_openplay") {
        $opid = $_POST['openplay_id'];
        sqlsrv_query($connected, "DELETE FROM OPEN_PLAY_ROSTER WHERE OPENPLAY_ID = '$opid'");
        $result = sqlsrv_query($connected, "DELETE FROM OPEN_PLAYS WHERE OPENPLAY_ID = '$opid' AND VENUE_ID = '$active_venue_id'");
        if ($result) {
            $alert_type = "info";
            $alert_msg = "Open Play session deleted.";
        }
    }

    if ($pageaction == "manager_cancel_booking") {
        $bkid = $_POST['booking_id'];
        $sql = "UPDATE COURT_BOOKINGS SET status = 'Cancelled'
                WHERE BOOKING_ID = '$bkid' AND COURT_ID IN ($venueCourts)";
        $result = sqlsrv_query($connected, $sql);
        if ($result) {
            $alert_type = "info";
            $alert_msg = "Court reservation cancelled and time slot freed.";
        }
    }

    if ($pageaction == "clear_cancelled_bookings") {
        $sql = "DELETE FROM COURT_BOOKINGS WHERE status = 'Cancelled' AND COURT_ID IN ($venueCourts)";
        $result = sqlsrv_query($connected, $sql);
        if ($result) {
            $alert_type = "info";
            $alert_msg = "Cancelled court bookings cleared from your feed.";
        } else {
            $alert_type = "danger";
            $alert_msg = "Could not clear cancelled court bookings.";
        }
    }
}

$sqlVenue = "SELECT * FROM VENUES WHERE VENUE_ID = '$active_venue_id'";
$ansVenue = sqlsrv_query($connected, $sqlVenue);
$active_venue = sqlsrv_fetch_array($ansVenue);

$venue_fallback_photo = "images/pickle-yard.jpg";
if ($active_venue != null && $active_venue['photo_path'] != "") {
    $venue_fallback_photo = $active_venue['photo_path'];
}

$sqlDates = "SELECT CONVERT(VARCHAR(10), GETDATE(), 23) AS today_ymd,
                    CONVERT(VARCHAR(10), DATEADD(DAY, 1, GETDATE()), 23) AS tomorrow_ymd";
$ansDates = sqlsrv_query($connected, $sqlDates);
$DATES = sqlsrv_fetch_array($ansDates);
$today_ymd = $DATES['today_ymd'];
$tomorrow_ymd = $DATES['tomorrow_ymd'];

$res_mv = sqlsrv_query($connected, "SELECT * FROM VENUES WHERE ACCOUNT_ID = '$account_id' ORDER BY VENUE_ID ASC");

$sqlCourts = "SELECT *, FORMAT(price_per_hour, 'N0') AS rate_text FROM COURTS
              WHERE VENUE_ID = '$active_venue_id' ORDER BY COURT_ID ASC";
$res_c = sqlsrv_query($connected, $sqlCourts);
$res_c2 = sqlsrv_query($connected, $sqlCourts);
$ansCnt = sqlsrv_query($connected, "SELECT COUNT(COURT_ID) AS total FROM COURTS WHERE VENUE_ID = '$active_venue_id'");
$CNT = sqlsrv_fetch_array($ansCnt);
$court_count = $CNT['total'];

$sqlBH = "SELECT BH.BLOCK_ID, BH.reason, C.court_name,
                 FORMAT(CAST(BH.block_date AS DATE), 'MMM dd, yyyy') AS d_str,
                 FORMAT(CAST(BH.start_time AS DATETIME), 'h:mm tt') AS t_lbl
          FROM BLOCKED_HOURS BH
          JOIN COURTS C ON BH.COURT_ID = C.COURT_ID
          WHERE C.VENUE_ID = '$active_venue_id'
          ORDER BY BH.block_date DESC, BH.start_time ASC";
$res_bh = sqlsrv_query($connected, $sqlBH);
$ansCnt = sqlsrv_query($connected, "SELECT COUNT(BLOCK_ID) AS total FROM BLOCKED_HOURS WHERE COURT_ID IN ($venueCourts)");
$CNT = sqlsrv_fetch_array($ansCnt);
$blocked_count = $CNT['total'];

$sqlOps = "SELECT *,
                  CONVERT(VARCHAR(10), play_date, 23) AS pd_ymd,
                  FORMAT(CAST(play_date AS DATE), 'MMM dd, yyyy') AS pd_lbl,
                  CONVERT(VARCHAR(5), start_time, 108) AS st_hm,
                  CONVERT(VARCHAR(5), end_time, 108) AS et_hm,
                  FORMAT(CAST(start_time AS DATETIME), 'h:mm tt') + ' – ' + FORMAT(CAST(end_time AS DATETIME), 'h:mm tt') AS time_lbl,
                  FORMAT(price, 'N0') AS price_text
           FROM OPEN_PLAYS
           WHERE VENUE_ID = '$active_venue_id'
           ORDER BY play_date DESC, start_time ASC";
$res_ops = sqlsrv_query($connected, $sqlOps);
$ansCnt = sqlsrv_query($connected, "SELECT COUNT(OPENPLAY_ID) AS total FROM OPEN_PLAYS WHERE VENUE_ID = '$active_venue_id'");
$CNT = sqlsrv_fetch_array($ansCnt);
$openplay_count = $CNT['total'];

$sqlVB = "SELECT CB.BOOKING_ID, CB.status, C.court_name, P.first_name, P.last_name, P.mobile_no, A.email,
                 FORMAT(CAST(CB.booking_date AS DATE), 'MMM dd, yyyy') AS bd_str,
                 FORMAT(CAST(CB.start_time AS DATETIME), 'h:mm tt') AS st_lbl
          FROM COURT_BOOKINGS CB
          JOIN COURTS C ON CB.COURT_ID = C.COURT_ID
          JOIN ACCOUNTS A ON CB.ACCOUNT_ID = A.ACCOUNT_ID
          LEFT JOIN PROFILES P ON A.ACCOUNT_ID = P.ACCOUNT_ID
          WHERE C.VENUE_ID = '$active_venue_id'
          ORDER BY CB.booking_date DESC, CB.start_time DESC";
$res_vb = sqlsrv_query($connected, $sqlVB);
$ansCnt = sqlsrv_query($connected, "SELECT COUNT(BOOKING_ID) AS total FROM COURT_BOOKINGS WHERE COURT_ID IN ($venueCourts)");
$CNT = sqlsrv_fetch_array($ansCnt);
$booking_count = $CNT['total'];
$ansCnt = sqlsrv_query($connected, "SELECT COUNT(BOOKING_ID) AS total FROM COURT_BOOKINGS WHERE status = 'Cancelled' AND COURT_ID IN ($venueCourts)");
$CNT = sqlsrv_fetch_array($ansCnt);
$cancelled_count = $CNT['total'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Venue Manager Workspace | PickleBook</title>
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
                        <button type="submit" class="nav-link pb-link-button">My bookings</button>
                    </form>
                </li>
            <?php } else if ($user_role == "manager") { ?>
                <li class="nav-item">
                    <form class="pb-link-form" action="admin.php" method="POST">
                        <?php echo $toAdmin; ?>
                        <button type="submit" class="nav-link pb-link-button active">Admin workspace</button>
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
                                    <button type="submit" class="dropdown-item active">Admin Workspace</button>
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
.pb-mgr-card {
    background-color: #242221;
    border: 1px solid #363331;
    border-radius: 22px;
    padding: 26px;
}

.pb-mgr-field {
    background-color: #181615;
    border: 1px solid #363331;
    border-radius: 13px;
    padding: 10px 14px;
    transition: border-color 0.2s ease;
}

.pb-mgr-field:focus-within {
    border-color: #DD2E28;
}

.pb-mgr-field label {
    display: block;
    font-size: 0.66rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #8A847C;
    margin-bottom: 3px;
}

.pb-mgr-field input,
.pb-mgr-field select,
.pb-mgr-field textarea {
    width: 100%;
    background: transparent;
    border: none;
    outline: none;
    color: #F4F2EC;
    font-size: 0.9rem;
    font-weight: 500;
    color-scheme: dark;
}

.pb-mgr-field select option {
    background-color: #211F1E;
    color: #F4F2EC;
}

.pb-mgr-field input[type="file"] {
    font-size: 0.8rem;
    color: #ACA69C;
}

.pb-mgr-field input[type="file"]::file-selector-button {
    background-color: #2A2726;
    border: 1px solid #3F3C39;
    border-radius: 8px;
    color: #F4F2EC;
    padding: 4px 10px;
    margin-right: 10px;
    font-size: 0.76rem;
    font-weight: 600;
    cursor: pointer;
}

.pb-venue-switcher {
    background-color: #181615;
    border: 1px solid #3D3A37;
    border-radius: 14px;
    color: #F4F2EC;
    font-weight: 700;
    font-size: 0.92rem;
    padding: 10px 16px;
    min-width: 260px;
    color-scheme: dark;
}

.pb-venue-switcher:focus {
    border-color: #DD2E28;
    outline: none;
}

.pb-media-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.pb-media-item {
    display: flex;
    align-items: center;
    gap: 16px;
    background-color: #1B1918;
    border: 1px solid #34312F;
    border-radius: 16px;
    padding: 12px;
    transition: border-color 0.2s ease, background-color 0.2s ease;
}

.pb-media-item:hover {
    border-color: #4D4945;
    background-color: #1F1D1C;
}

.pb-media-thumb-box {
    width: 156px;
    height: 104px;
    border-radius: 12px;
    overflow: hidden;
    border: 1px solid #3A3734;
    background-color: #141211;
    flex-shrink: 0;
}

.pb-media-thumb-box img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform 0.25s ease;
}

.pb-media-item:hover .pb-media-thumb-box img {
    transform: scale(1.04);
}

.pb-media-info {
    flex: 1 1 auto;
    min-width: 0;
}

.pb-media-actions {
    display: flex;
    flex-direction: column;
    gap: 6px;
    flex-shrink: 0;
}

@media (max-width: 575.98px) {
    .pb-media-item {
        flex-direction: column;
        align-items: stretch;
    }
    .pb-media-thumb-box {
        width: 100%;
        height: 170px;
    }
    .pb-media-actions {
        flex-direction: row;
        justify-content: flex-end;
    }
}

.pb-mgr-table-shell {
    border: 1px solid #353230;
    border-radius: 14px;
    overflow: hidden;
    background-color: #1D1B1A;
}

.pb-mgr-table {
    --bs-table-bg: #1D1B1A;
    --bs-table-color: #F4F2EC;
    --bs-table-border-color: #302D2B;
    background-color: #1D1B1A !important;
    color: #F4F2EC !important;
    margin-bottom: 0;
}

.pb-mgr-table > :not(caption) > * > * {
    background-color: #1D1B1A !important;
    color: #F4F2EC !important;
    border-bottom: 1px solid #302D2B !important;
    padding: 13px 14px;
    vertical-align: middle;
    font-size: 0.88rem;
}

.pb-mgr-table thead th {
    background-color: #161413 !important;
    color: #ACA69C !important;
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.pb-mgr-table tbody tr:last-child > * {
    border-bottom: none !important;
}

.pb-mgr-modal .modal-content {
    background-color: #211F1E;
    border: 1px solid #3B3835;
    border-radius: 22px;
    color: #F4F2EC;
}
</style>

<section class="pb-dir-header">
    <section class="container">
        <section class="pb-mgr-card d-flex flex-wrap justify-content-between align-items-center gap-4">
            <article class="d-flex flex-wrap align-items-center gap-4">
                <?php if ($active_venue_id > 0) { ?>
                    <figure class="m-0 overflow-hidden" style="width: 300px; max-width: 100%; height: 185px; border-radius: 18px; border: 1px solid #3B3835; background-color: #181615; flex-shrink: 0;">
                        <img src="<?php echo $venue_fallback_photo; ?>" alt="<?php echo $active_venue['venue_name']; ?>" style="width: 100%; height: 100%; object-fit: cover;">
                    </figure>
                <?php } ?>

                <article>
                    <span class="pb-eyebrow mb-2">OWNER WORKSPACE &bull; <?php echo $venue_count; ?> VENUE<?php if ($venue_count != 1) { echo "S"; } ?></span>
                    <h1 class="display-5 fw-bold mb-2">
                        <?php if ($active_venue_id > 0) { echo $active_venue['venue_name']; } else { echo "Register Your First Venue"; } ?>
                    </h1>
                    <p class="pb-subcopy mb-3">
                        <?php if ($active_venue_id > 0) { ?>
                            <?php echo $active_venue['city']; ?>
                            <?php if ($active_venue['address_line'] != "") { echo ' &bull; ' . $active_venue['address_line']; } ?>
                        <?php } else { ?>
                            Publish your pickleball facility to start listing courts, blocking maintenance hours, and hosting Open Play.
                        <?php } ?>
                    </p>

                    <nav class="d-flex flex-wrap align-items-center gap-2">
                        <?php if ($venue_count > 0) { ?>
                            <form method="POST" action="admin.php" class="m-0">
                                <?php echo $hidden; ?>
                                <select name="venue_id" class="pb-venue-switcher" onchange="this.form.submit()" aria-label="Switch Active Venue">
                                    <?php
                                    while ($mv = sqlsrv_fetch_array($res_mv)) {
                                        $selected = "";
                                        if ($mv['VENUE_ID'] == $active_venue_id) {
                                            $selected = "selected";
                                        }
                                        echo '<option value="' . $mv['VENUE_ID'] . '" ' . $selected . '>' . $mv['venue_name'] . ' (' . $mv['city'] . ')</option>';
                                    }
                                    ?>
                                </select>
                            </form>

                            <button type="button" class="pb-btn-ghost-pill" data-bs-toggle="modal" data-bs-target="#editVenueModal">
                                Edit Venue &amp; Photo
                            </button>
                        <?php } ?>

                        <button type="button" class="btn btn-picklebook" data-bs-toggle="modal" data-bs-target="#addVenueModal">
                            + Add New Venue
                        </button>
                    </nav>
                </article>
            </article>
        </section>
    </section>
</section>

<section class="pb-dark-band">
    <section class="container">
        <?php if ($alert_msg != "") { ?>
            <section class="alert alert-<?php echo $alert_type; ?> rounded-4 mb-4" role="alert">
                <?php echo $alert_msg; ?>
            </section>
        <?php } ?>

        <?php if ($active_venue_id == 0) { ?>
            <section class="pb-mgr-card" style="max-width: 720px; margin: 0 auto;">
                <header class="mb-4">
                    <span class="pb-eyebrow mb-1">FACILITY SETUP</span>
                    <h2 class="h4 fw-bold text-light mb-1">Publish your pickleball venue</h2>
                    <p class="pb-subcopy small mb-0">Once created, you can add courts, set hourly rates, and post Open Play schedules.</p>
                </header>

                <form method="POST" action="admin.php" enctype="multipart/form-data">
                    <?php echo $hidden; ?>
                    <input type="hidden" name="pageaction" value="add_venue">
                    <input type="hidden" name="venue_id" value="0">
                    <section class="row g-3 mb-3">
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="initVenueName">Venue Name *</label>
                                <input type="text" id="initVenueName" name="venue_name" placeholder="e.g. Dasma Smash Club" required>
                            </section>
                        </article>
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="initVenueCity">City / Province *</label>
                                <input type="text" id="initVenueCity" name="city" placeholder="e.g. Dasmariñas, Cavite" required>
                            </section>
                        </article>
                    </section>

                    <section class="row g-3 mb-4">
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="initVenueAddr">Street / Barangay Address</label>
                                <input type="text" id="initVenueAddr" name="address_line" placeholder="e.g. Aguinaldo Highway, Salitran">
                            </section>
                        </article>
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="initVenuePhoto">Venue Cover Photo</label>
                                <input type="file" id="initVenuePhoto" name="venue_photo" accept="image/*">
                            </section>
                        </article>
                    </section>

                    <button type="submit" class="btn btn-picklebook w-100 py-3">Publish Venue</button>
                </form>
            </section>
        <?php } else { ?>
            <section class="row g-4">
                <article class="col-12 col-lg-6">
                    <section class="pb-mgr-card h-100 d-flex flex-column">
                        <header class="d-flex justify-content-between align-items-center mb-3">
                            <article>
                                <span class="pb-eyebrow mb-1">COURT INVENTORY</span>
                                <h2 class="h4 fw-bold text-light mb-0">Courts &amp; Hourly Rates</h2>
                            </article>
                            <span class="pb-count-pill"><?php echo $court_count; ?> court<?php if ($court_count != 1) { echo "s"; } ?></span>
                        </header>

                        <form method="POST" action="admin.php" enctype="multipart/form-data" class="row g-2 mb-4">
                            <?php echo $hidden; ?>
                            <input type="hidden" name="pageaction" value="add_court">
                            <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                            <article class="col-12 col-sm-5">
                                <section class="pb-mgr-field">
                                    <label for="newCourtName">Court Name *</label>
                                    <input type="text" id="newCourtName" name="court_name" placeholder="e.g. Court 1" required>
                                </section>
                            </article>
                            <article class="col-7 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="newCourtType">Surface</label>
                                    <select id="newCourtType" name="court_type">
                                        <option value="Indoor Acrylic">Indoor Acrylic</option>
                                        <option value="Indoor Cushion">Indoor Cushion</option>
                                        <option value="Outdoor Hardcourt">Outdoor Hardcourt</option>
                                    </select>
                                </section>
                            </article>
                            <article class="col-5 col-sm-3">
                                <section class="pb-mgr-field">
                                    <label for="newCourtRate">Rate (&#8369;/hr) *</label>
                                    <input type="number" id="newCourtRate" name="price_per_hour" min="50" step="10" placeholder="450" required>
                                </section>
                            </article>
                            <article class="col-12 col-sm-8">
                                <section class="pb-mgr-field">
                                    <label for="newCourtPhoto">Court Photo (Optional)</label>
                                    <input type="file" id="newCourtPhoto" name="court_photo" accept="image/*">
                                </section>
                            </article>
                            <article class="col-12 col-sm-4">
                                <button type="submit" class="btn btn-picklebook w-100 h-100 py-2">Add Court</button>
                            </article>
                        </form>

                        <?php if ($court_count > 0) { ?>
                            <section class="pb-media-list">
                                <?php
                                while ($c = sqlsrv_fetch_array($res_c)) {
                                    $c_thumb = $venue_fallback_photo;
                                    if ($c['photo_path'] != "") {
                                        $c_thumb = $c['photo_path'];
                                    }
                                ?>
                                    <article class="pb-media-item">
                                        <figure class="pb-media-thumb-box m-0">
                                            <img src="<?php echo $c_thumb; ?>" alt="<?php echo $c['court_name']; ?>">
                                        </figure>

                                        <section class="pb-media-info">
                                            <h3 class="h5 fw-bold text-light mb-1"><?php echo $c['court_name']; ?></h3>
                                            <p class="small mb-2" style="color: #ACA69C;"><?php echo $c['court_type']; ?></p>
                                            <span class="badge rounded-pill px-3 py-1" style="background-color: rgba(74, 222, 128, 0.14); color: #4ADE80; border: 1px solid rgba(74, 222, 128, 0.35); font-size: 0.8rem;">
                                                &#8369;<?php echo $c['rate_text']; ?> / hr
                                            </span>
                                        </section>

                                        <nav class="pb-media-actions">
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-light rounded-pill px-3"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editCourtModal"
                                                    data-cid="<?php echo $c['COURT_ID']; ?>"
                                                    data-cname="<?php echo $c['court_name']; ?>"
                                                    data-ctype="<?php echo $c['court_type']; ?>"
                                                    data-crate="<?php echo $c['price_per_hour']; ?>"
                                                    data-cphoto="<?php echo $c_thumb; ?>">
                                                Edit
                                            </button>
                                            <form method="POST" action="admin.php" class="m-0" onsubmit="return confirm('Delete this court?');">
                                                <?php echo $hidden; ?>
                                                <input type="hidden" name="pageaction" value="delete_court">
                                                <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                                                <input type="hidden" name="court_id" value="<?php echo $c['COURT_ID']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3 w-100">Delete</button>
                                            </form>
                                        </nav>
                                    </article>
                                <?php } ?>
                            </section>
                        <?php } else { ?>
                            <p class="small mb-0" style="color: #9D978E;">No courts added yet for this venue. Add your first court above.</p>
                        <?php } ?>
                    </section>
                </article>

                <article class="col-12 col-lg-6">
                    <section class="pb-mgr-card h-100 d-flex flex-column">
                        <header class="d-flex justify-content-between align-items-center mb-3">
                            <article>
                                <span class="pb-eyebrow mb-1">SCHEDULE OVERRIDE</span>
                                <h2 class="h4 fw-bold text-light mb-0">Block Maintenance / Holiday Hours</h2>
                            </article>
                            <span class="pb-count-pill"><?php echo $blocked_count; ?> blocked</span>
                        </header>

                        <form method="POST" action="admin.php" class="row g-2 mb-4">
                            <?php echo $hidden; ?>
                            <input type="hidden" name="pageaction" value="block_hour">
                            <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                            <article class="col-12 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="blkCourt">Court *</label>
                                    <select id="blkCourt" name="court_id" required>
                                        <?php if ($court_count > 0) { ?>
                                            <?php
                                            while ($c = sqlsrv_fetch_array($res_c2)) {
                                                echo '<option value="' . $c['COURT_ID'] . '">' . $c['court_name'] . '</option>';
                                            }
                                            ?>
                                        <?php } else { ?>
                                            <option value="0">Add a court first</option>
                                        <?php } ?>
                                    </select>
                                </section>
                            </article>
                            <article class="col-6 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="blkDate">Date *</label>
                                    <input type="date" id="blkDate" name="block_date" min="<?php echo $today_ymd; ?>" value="<?php echo $today_ymd; ?>" required>
                                </section>
                            </article>
                            <article class="col-6 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="blkTime">Hour Slot *</label>
                                    <select id="blkTime" name="start_time" required>
                                        <?php
                                        $h = 6;
                                        while ($h <= 21) {
                                            $val_24 = $h . ":00:00";
                                            if ($h < 10) {
                                                $val_24 = "0" . $h . ":00:00";
                                            }
                                            $next = $h + 1;
                                            $from_lbl = $h . ":00 AM";
                                            if ($h == 12) {
                                                $from_lbl = "12:00 PM";
                                            } else if ($h > 12) {
                                                $from_lbl = ($h - 12) . ":00 PM";
                                            }
                                            $to_lbl = $next . ":00 AM";
                                            if ($next == 12) {
                                                $to_lbl = "12:00 PM";
                                            } else if ($next > 12) {
                                                $to_lbl = ($next - 12) . ":00 PM";
                                            }
                                            echo '<option value="' . $val_24 . '">' . $from_lbl . ' – ' . $to_lbl . '</option>';
                                            $h = $h + 1;
                                        }
                                        ?>
                                    </select>
                                </section>
                            </article>
                            <article class="col-12 col-sm-8">
                                <section class="pb-mgr-field">
                                    <label for="blkReason">Reason</label>
                                    <input type="text" id="blkReason" name="reason" placeholder="e.g. Net Replacement / Holiday Closure">
                                </section>
                            </article>
                            <article class="col-12 col-sm-4">
                                <button type="submit" class="btn btn-picklebook w-100 h-100 py-2" <?php if ($court_count == 0) { echo "disabled"; } ?>>
                                    Block Slot
                                </button>
                            </article>
                        </form>

                        <?php if ($blocked_count > 0) { ?>
                            <section class="table-responsive pb-mgr-table-shell">
                                <table class="table pb-mgr-table">
                                    <thead>
                                        <tr>
                                            <th>Court &amp; Date</th>
                                            <th>Hour</th>
                                            <th>Reason</th>
                                            <th class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        while ($bh = sqlsrv_fetch_array($res_bh)) {
                                            $bh_reason = $bh['reason'];
                                            if ($bh_reason == "") {
                                                $bh_reason = "Maintenance";
                                            }
                                        ?>
                                            <tr>
                                                <td>
                                                    <strong class="d-block"><?php echo $bh['court_name']; ?></strong>
                                                    <span class="small" style="color: #ACA69C;"><?php echo $bh['d_str']; ?></span>
                                                </td>
                                                <td class="fw-semibold"><?php echo $bh['t_lbl']; ?></td>
                                                <td class="small" style="color: #ACA69C;"><?php echo $bh_reason; ?></td>
                                                <td class="text-end">
                                                    <form method="POST" action="admin.php" class="d-inline">
                                                        <?php echo $hidden; ?>
                                                        <input type="hidden" name="pageaction" value="unblock_hour">
                                                        <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                                                        <input type="hidden" name="block_id" value="<?php echo $bh['BLOCK_ID']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-light rounded-pill px-3">Unblock</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </section>
                        <?php } else { ?>
                            <p class="small mb-0" style="color: #9D978E;">No blocked maintenance or holiday hours for this venue.</p>
                        <?php } ?>
                    </section>
                </article>

                <article class="col-12 col-lg-6">
                    <section class="pb-mgr-card h-100 d-flex flex-column">
                        <header class="d-flex justify-content-between align-items-center mb-3">
                            <article>
                                <span class="pb-eyebrow mb-1">COMMUNITY ROTATIONS</span>
                                <h2 class="h4 fw-bold text-light mb-0">Open Play Sessions</h2>
                            </article>
                            <span class="pb-count-pill"><?php echo $openplay_count; ?> session<?php if ($openplay_count != 1) { echo "s"; } ?></span>
                        </header>

                        <form method="POST" action="admin.php" enctype="multipart/form-data" class="row g-2 mb-4">
                            <?php echo $hidden; ?>
                            <input type="hidden" name="pageaction" value="add_openplay">
                            <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                            <article class="col-12 col-sm-7">
                                <section class="pb-mgr-field">
                                    <label for="opTitle">Session Title *</label>
                                    <input type="text" id="opTitle" name="title" placeholder="e.g. Friday Night Paddle Stack" required>
                                </section>
                            </article>
                            <article class="col-12 col-sm-5">
                                <section class="pb-mgr-field">
                                    <label for="opSkill">Skill Level</label>
                                    <select id="opSkill" name="skill_level">
                                        <option value="All Levels">All Levels</option>
                                        <option value="Beginner">Beginner</option>
                                        <option value="Intermediate">Intermediate</option>
                                        <option value="Advanced">Advanced</option>
                                    </select>
                                </section>
                            </article>
                            <article class="col-12 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="opDate">Play Date *</label>
                                    <input type="date" id="opDate" name="play_date" min="<?php echo $today_ymd; ?>" value="<?php echo $tomorrow_ymd; ?>" required>
                                </section>
                            </article>
                            <article class="col-6 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="opStart">Start Time</label>
                                    <input type="time" id="opStart" name="start_time" value="18:00" required>
                                </section>
                            </article>
                            <article class="col-6 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="opEnd">End Time</label>
                                    <input type="time" id="opEnd" name="end_time" value="21:00" required>
                                </section>
                            </article>
                            <article class="col-6 col-sm-6">
                                <section class="pb-mgr-field">
                                    <label for="opSlots">Max Slots *</label>
                                    <input type="number" id="opSlots" name="max_slots" min="2" max="64" value="16" required>
                                </section>
                            </article>
                            <article class="col-6 col-sm-6">
                                <section class="pb-mgr-field">
                                    <label for="opPrice">Fee / Player (&#8369;)</label>
                                    <input type="number" id="opPrice" name="price" min="0" step="10" value="300" required>
                                </section>
                            </article>
                            <article class="col-12 col-sm-8">
                                <section class="pb-mgr-field">
                                    <label for="opPhoto">Session Cover Photo (Optional)</label>
                                    <input type="file" id="opPhoto" name="openplay_photo" accept="image/*">
                                </section>
                            </article>
                            <article class="col-12 col-sm-4">
                                <button type="submit" class="btn btn-picklebook w-100 h-100 py-2">Host Session</button>
                            </article>
                        </form>

                        <?php if ($openplay_count > 0) { ?>
                            <section class="pb-media-list">
                                <?php
                                while ($op = sqlsrv_fetch_array($res_ops)) {
                                    $opid = $op['OPENPLAY_ID'];
                                    $sqlTaken = "SELECT SUM(slots_reserved) AS taken FROM OPEN_PLAY_ROSTER WHERE OPENPLAY_ID = '$opid'";
                                    $ansTaken = sqlsrv_query($connected, $sqlTaken);
                                    $TAKEN = sqlsrv_fetch_array($ansTaken);
                                    $taken_slots = $TAKEN['taken'];
                                    if ($taken_slots == null) {
                                        $taken_slots = 0;
                                    }
                                    $op_thumb = $venue_fallback_photo;
                                    if ($op['photo_path'] != "") {
                                        $op_thumb = $op['photo_path'];
                                    }
                                ?>
                                    <article class="pb-media-item">
                                        <figure class="pb-media-thumb-box m-0">
                                            <img src="<?php echo $op_thumb; ?>" alt="<?php echo $op['title']; ?>">
                                        </figure>

                                        <section class="pb-media-info">
                                            <h3 class="h5 fw-bold text-light mb-1"><?php echo $op['title']; ?></h3>
                                            <p class="small mb-2" style="color: #ACA69C;">
                                                <?php echo $op['skill_level'] . ' • ' . $op['pd_lbl'] . ' (' . $op['time_lbl'] . ')'; ?>
                                            </p>
                                            <section class="d-flex flex-wrap align-items-center gap-2">
                                                <span class="badge rounded-pill px-3 py-1" style="background-color: rgba(74, 222, 128, 0.14); color: #4ADE80; border: 1px solid rgba(74, 222, 128, 0.35); font-size: 0.78rem;">
                                                    <?php echo $taken_slots . ' / ' . $op['max_slots']; ?> players
                                                </span>
                                                <span class="badge rounded-pill px-3 py-1" style="background-color: #262322; color: #F4F2EC; border: 1px solid #3C3936; font-size: 0.78rem;">
                                                    &#8369;<?php echo $op['price_text']; ?> / player
                                                </span>
                                            </section>
                                        </section>

                                        <nav class="pb-media-actions">
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-light rounded-pill px-3"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editOpenPlayModal"
                                                    data-opid="<?php echo $op['OPENPLAY_ID']; ?>"
                                                    data-title="<?php echo $op['title']; ?>"
                                                    data-skill="<?php echo $op['skill_level']; ?>"
                                                    data-date="<?php echo $op['pd_ymd']; ?>"
                                                    data-start="<?php echo $op['st_hm']; ?>"
                                                    data-end="<?php echo $op['et_hm']; ?>"
                                                    data-slots="<?php echo $op['max_slots']; ?>"
                                                    data-price="<?php echo $op['price']; ?>"
                                                    data-opphoto="<?php echo $op_thumb; ?>">
                                                Edit
                                            </button>
                                            <form method="POST" action="admin.php" class="m-0" onsubmit="return confirm('Delete this Open Play session?');">
                                                <?php echo $hidden; ?>
                                                <input type="hidden" name="pageaction" value="delete_openplay">
                                                <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                                                <input type="hidden" name="openplay_id" value="<?php echo $op['OPENPLAY_ID']; ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3 w-100">Delete</button>
                                            </form>
                                        </nav>
                                    </article>
                                <?php } ?>
                            </section>
                        <?php } else { ?>
                            <p class="small mb-0" style="color: #9D978E;">No Open Play sessions scheduled for this venue yet.</p>
                        <?php } ?>
                    </section>
                </article>

                <article class="col-12 col-lg-6">
                    <section class="pb-mgr-card h-100 d-flex flex-column">
                        <?php ?>
                        <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <article>
                                <span class="pb-eyebrow mb-1">RESERVATIONS FEED</span>
                                <h2 class="h4 fw-bold text-light mb-0">Live Court Bookings</h2>
                            </article>
                            <section class="d-flex align-items-center gap-2">
                                <?php if ($cancelled_count > 0) { ?>
                                    <form method="POST" action="admin.php" class="m-0" onsubmit="return confirm('Permanently remove all cancelled court bookings for this venue?');">
                                        <?php echo $hidden; ?>
                                        <input type="hidden" name="pageaction" value="clear_cancelled_bookings">
                                        <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                            Clear Cancelled (<?php echo $cancelled_count; ?>)
                                        </button>
                                    </form>
                                <?php } ?>
                                <span class="pb-count-pill"><?php echo $booking_count; ?> total</span>
                            </section>
                        </header>

                        <?php if ($booking_count > 0) { ?>
                            <section class="table-responsive pb-mgr-table-shell">
                                <table class="table pb-mgr-table">
                                    <thead>
                                        <tr>
                                            <th>Player</th>
                                            <th>Court &amp; Slot</th>
                                            <th>Status</th>
                                            <th class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        while ($vb = sqlsrv_fetch_array($res_vb)) {
                                            $pname = $vb['first_name'] . " " . $vb['last_name'];
                                            if ($vb['first_name'] == "" && $vb['last_name'] == "") {
                                                $pname = $vb['email'];
                                            }
                                            $contact = $vb['mobile_no'];
                                            if ($contact == "") {
                                                $contact = $vb['email'];
                                            }
                                            $is_conf = 0;
                                            if ($vb['status'] == "Confirmed") {
                                                $is_conf = 1;
                                            }
                                        ?>
                                            <tr>
                                                <td>
                                                    <strong class="d-block"><?php echo $pname; ?></strong>
                                                    <span class="small" style="color: #ACA69C;"><?php echo $contact; ?></span>
                                                </td>
                                                <td>
                                                    <strong class="d-block"><?php echo $vb['court_name']; ?></strong>
                                                    <span class="small" style="color: #ACA69C;"><?php echo $vb['bd_str'] . ' • ' . $vb['st_lbl']; ?></span>
                                                </td>
                                                <td>
                                                    <?php if ($is_conf == 1) { ?>
                                                        <span class="badge rounded-pill" style="background-color: rgba(34, 197, 94, 0.18); color: #4ADE80; border: 1px solid rgba(34, 197, 94, 0.4);">Confirmed</span>
                                                    <?php } else { ?>
                                                        <span class="badge rounded-pill" style="background-color: rgba(221, 46, 40, 0.18); color: #FF8A85; border: 1px solid rgba(221, 46, 40, 0.45);">Cancelled</span>
                                                    <?php } ?>
                                                </td>
                                                <td class="text-end">
                                                    <?php if ($is_conf == 1) { ?>
                                                        <form method="POST" action="admin.php" class="d-inline" onsubmit="return confirm('Cancel this player reservation?');">
                                                            <?php echo $hidden; ?>
                                                            <input type="hidden" name="pageaction" value="manager_cancel_booking">
                                                            <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                                                            <input type="hidden" name="booking_id" value="<?php echo $vb['BOOKING_ID']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3">Cancel</button>
                                                        </form>
                                                    <?php } else { ?>
                                                        <span class="small" style="color: #6B655E;">—</span>
                                                    <?php } ?>
                                                </td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </section>
                        <?php } else { ?>
                            <p class="small mb-0" style="color: #9D978E;">No player court bookings recorded yet for <?php echo $active_venue['venue_name']; ?>.</p>
                        <?php } ?>
                    </section>
                </article>
            </section>
        <?php } ?>
    </section>
</section>

<section class="modal fade pb-mgr-modal" id="addVenueModal" tabindex="-1" aria-hidden="true">
    <section class="modal-dialog modal-dialog-centered modal-lg">
        <section class="modal-content p-2">
            <header class="modal-header border-0">
                <article>
                    <span class="pb-eyebrow d-block mb-1">MULTI-VENUE MANAGEMENT</span>
                    <h3 class="h5 fw-bold text-light mb-0">Add Another Pickleball Venue</h3>
                </article>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </header>
            <form method="POST" action="admin.php" enctype="multipart/form-data">
                <?php echo $hidden; ?>
                <input type="hidden" name="pageaction" value="add_venue">
                <input type="hidden" name="venue_id" value="0">
                <section class="modal-body">
                    <section class="row g-3 mb-3">
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="addVName">Venue Name *</label>
                                <input type="text" id="addVName" name="venue_name" placeholder="e.g. Cavite Kitchen Club" required>
                            </section>
                        </article>
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="addVCity">City / Province *</label>
                                <input type="text" id="addVCity" name="city" placeholder="e.g. Imus, Cavite" required>
                            </section>
                        </article>
                    </section>
                    <section class="row g-3">
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="addVAddr">Street / Barangay Address</label>
                                <input type="text" id="addVAddr" name="address_line" placeholder="e.g. Buhay na Tubig, Imus">
                            </section>
                        </article>
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="addVPhoto">Cover Photo</label>
                                <input type="file" id="addVPhoto" name="venue_photo" accept="image/*">
                            </section>
                        </article>
                    </section>
                </section>
                <footer class="modal-footer border-0">
                    <button type="button" class="pb-btn-ghost-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-picklebook px-4">Create Venue</button>
                </footer>
            </form>
        </section>
    </section>
</section>

<?php if ($active_venue_id > 0) { ?>
<section class="modal fade pb-mgr-modal" id="editVenueModal" tabindex="-1" aria-hidden="true">
    <section class="modal-dialog modal-dialog-centered modal-lg">
        <section class="modal-content p-2">
            <header class="modal-header border-0">
                <article>
                    <span class="pb-eyebrow d-block mb-1">FACILITY DETAILS</span>
                    <h3 class="h5 fw-bold text-light mb-0">Edit Venue Information</h3>
                </article>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </header>
            <form method="POST" action="admin.php" enctype="multipart/form-data">
                <?php echo $hidden; ?>
                <input type="hidden" name="pageaction" value="update_venue">
                <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                <section class="modal-body">
                    <section class="row g-3 mb-3">
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="editVName">Venue Name *</label>
                                <input type="text" id="editVName" name="venue_name" value="<?php echo $active_venue['venue_name']; ?>" required>
                            </section>
                        </article>
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="editVCity">City *</label>
                                <input type="text" id="editVCity" name="city" value="<?php echo $active_venue['city']; ?>" required>
                            </section>
                        </article>
                    </section>
                    <section class="row g-3">
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="editVAddr">Address Line</label>
                                <input type="text" id="editVAddr" name="address_line" value="<?php echo $active_venue['address_line']; ?>">
                            </section>
                        </article>
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="editVPhoto">Replace Photo (Optional)</label>
                                <input type="file" id="editVPhoto" name="venue_photo" accept="image/*">
                            </section>
                        </article>
                    </section>
                </section>
                <footer class="modal-footer border-0">
                    <button type="button" class="pb-btn-ghost-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-picklebook px-4">Save Changes</button>
                </footer>
            </form>
        </section>
    </section>
</section>
<?php } ?>

<section class="modal fade pb-mgr-modal" id="editCourtModal" tabindex="-1" aria-hidden="true">
    <section class="modal-dialog modal-dialog-centered">
        <section class="modal-content p-2">
            <header class="modal-header border-0">
                <h3 class="h5 fw-bold text-light mb-0">Edit Court &amp; Rate</h3>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </header>
            <form method="POST" action="admin.php" enctype="multipart/form-data">
                <?php echo $hidden; ?>
                <input type="hidden" name="pageaction" value="edit_court">
                <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                <input type="hidden" id="editCourtId" name="court_id" value="0">
                <section class="modal-body d-flex flex-column gap-3">
                    <figure class="m-0 overflow-hidden" style="height: 165px; border-radius: 14px; border: 1px solid #3B3835; background-color: #161413;">
                        <img id="editCourtPreviewImg" src="<?php echo $venue_fallback_photo; ?>" alt="Court Preview" style="width: 100%; height: 100%; object-fit: cover;">
                    </figure>
                    <section class="pb-mgr-field">
                        <label for="editCourtName">Court Name *</label>
                        <input type="text" id="editCourtName" name="court_name" required>
                    </section>
                    <section class="pb-mgr-field">
                        <label for="editCourtType">Surface Type</label>
                        <select id="editCourtType" name="court_type">
                            <option value="Indoor Acrylic">Indoor Acrylic</option>
                            <option value="Indoor Cushion">Indoor Cushion</option>
                            <option value="Outdoor Hardcourt">Outdoor Hardcourt</option>
                        </select>
                    </section>
                    <section class="pb-mgr-field">
                        <label for="editCourtRate">Hourly Rate (&#8369;) *</label>
                        <input type="number" id="editCourtRate" name="price_per_hour" min="50" step="10" required>
                    </section>
                    <section class="pb-mgr-field">
                        <label for="editCourtPhoto">Replace Court Photo (Optional)</label>
                        <input type="file" id="editCourtPhoto" name="court_photo" accept="image/*">
                    </section>
                </section>
                <footer class="modal-footer border-0">
                    <button type="button" class="pb-btn-ghost-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-picklebook px-4">Update Court</button>
                </footer>
            </form>
        </section>
    </section>
</section>

<section class="modal fade pb-mgr-modal" id="editOpenPlayModal" tabindex="-1" aria-hidden="true">
    <section class="modal-dialog modal-dialog-centered">
        <section class="modal-content p-2">
            <header class="modal-header border-0">
                <h3 class="h5 fw-bold text-light mb-0">Edit Open Play Session</h3>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </header>
            <form method="POST" action="admin.php" enctype="multipart/form-data">
                <?php echo $hidden; ?>
                <input type="hidden" name="pageaction" value="edit_openplay">
                <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                <input type="hidden" id="editOpId" name="openplay_id" value="0">
                <section class="modal-body d-flex flex-column gap-3">
                    <figure class="m-0 overflow-hidden" style="height: 165px; border-radius: 14px; border: 1px solid #3B3835; background-color: #161413;">
                        <img id="editOpPreviewImg" src="<?php echo $venue_fallback_photo; ?>" alt="Open Play Preview" style="width: 100%; height: 100%; object-fit: cover;">
                    </figure>
                    <section class="pb-mgr-field">
                        <label for="editOpTitle">Session Title *</label>
                        <input type="text" id="editOpTitle" name="title" required>
                    </section>
                    <section class="row g-2">
                        <article class="col-6">
                            <section class="pb-mgr-field">
                                <label for="editOpSkill">Skill Level</label>
                                <select id="editOpSkill" name="skill_level">
                                    <option value="All Levels">All Levels</option>
                                    <option value="Beginner">Beginner</option>
                                    <option value="Intermediate">Intermediate</option>
                                    <option value="Advanced">Advanced</option>
                                </select>
                            </section>
                        </article>
                        <article class="col-6">
                            <section class="pb-mgr-field">
                                <label for="editOpDate">Play Date *</label>
                                <input type="date" id="editOpDate" name="play_date" required>
                            </section>
                        </article>
                    </section>
                    <section class="row g-2">
                        <article class="col-6">
                            <section class="pb-mgr-field">
                                <label for="editOpStart">Start Time</label>
                                <input type="time" id="editOpStart" name="start_time" required>
                            </section>
                        </article>
                        <article class="col-6">
                            <section class="pb-mgr-field">
                                <label for="editOpEnd">End Time</label>
                                <input type="time" id="editOpEnd" name="end_time" required>
                            </section>
                        </article>
                    </section>
                    <section class="row g-2">
                        <article class="col-6">
                            <section class="pb-mgr-field">
                                <label for="editOpSlots">Max Slots *</label>
                                <input type="number" id="editOpSlots" name="max_slots" min="2" max="64" required>
                            </section>
                        </article>
                        <article class="col-6">
                            <section class="pb-mgr-field">
                                <label for="editOpPrice">Fee / Player (&#8369;)</label>
                                <input type="number" id="editOpPrice" name="price" min="0" step="10" required>
                            </section>
                        </article>
                    </section>
                    <section class="pb-mgr-field">
                        <label for="editOpPhoto">Replace Session Photo (Optional)</label>
                        <input type="file" id="editOpPhoto" name="openplay_photo" accept="image/*">
                    </section>
                </section>
                <footer class="modal-footer border-0">
                    <button type="button" class="pb-btn-ghost-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-picklebook px-4">Save Session</button>
                </footer>
            </form>
        </section>
    </section>
</section>

<script>
(function() {
    var editCourtModal = document.getElementById('editCourtModal');
    if (editCourtModal) {
        editCourtModal.addEventListener('show.bs.modal', function(event) {
            var btn = event.relatedTarget;
            if (!btn) return;
            document.getElementById('editCourtId').value = btn.getAttribute('data-cid') || '0';
            document.getElementById('editCourtName').value = btn.getAttribute('data-cname') || '';
            document.getElementById('editCourtType').value = btn.getAttribute('data-ctype') || 'Indoor Acrylic';
            document.getElementById('editCourtRate').value = btn.getAttribute('data-crate') || '450';
            var previewImg = document.getElementById('editCourtPreviewImg');
            if (previewImg) {
                previewImg.src = btn.getAttribute('data-cphoto') || 'images/pickle-yard.jpg';
            }
        });
    }

    var editOpModal = document.getElementById('editOpenPlayModal');
    if (editOpModal) {
        editOpModal.addEventListener('show.bs.modal', function(event) {
            var btn = event.relatedTarget;
            if (!btn) return;
            document.getElementById('editOpId').value = btn.getAttribute('data-opid') || '0';
            document.getElementById('editOpTitle').value = btn.getAttribute('data-title') || '';
            document.getElementById('editOpSkill').value = btn.getAttribute('data-skill') || 'All Levels';
            document.getElementById('editOpDate').value = btn.getAttribute('data-date') || '';
            document.getElementById('editOpStart').value = btn.getAttribute('data-start') || '18:00';
            document.getElementById('editOpEnd').value = btn.getAttribute('data-end') || '21:00';
            document.getElementById('editOpSlots').value = btn.getAttribute('data-slots') || '16';
            document.getElementById('editOpPrice').value = btn.getAttribute('data-price') || '300';
            var opPreviewImg = document.getElementById('editOpPreviewImg');
            if (opPreviewImg) {
                opPreviewImg.src = btn.getAttribute('data-opphoto') || 'images/pickle-yard.jpg';
            }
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
