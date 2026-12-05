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
$today = $TodayArray['TODAY'];

$search = "";
$surface = "";
$price_tier = "";
$live = "";
$mode = "venues";
$play_date = "";
$slot_time = "";
if ($_POST) {
    $search     = $_POST['search'];
    $surface    = $_POST['surface'];
    $price_tier = $_POST['price'];
    $live       = $_POST['live'];
    $mode       = $_POST['mode'];
    $play_date  = $_POST['date'];
    $slot_time  = $_POST['time'];
}

if ($mode == "reset") {
    $search = "";
    $surface = "";
    $price_tier = "";
    $live = "";
    $mode = "venues";
    $slot_time = "";
}
if ($mode != "times") {
    $mode = "venues";
    $slot_time = "";
}
if ($play_date == "") {
    $play_date = $today;
}

$currentFilters = $hidden . '<input type="hidden" name="search" value="' . $search . '">
           <input type="hidden" name="price" value="' . $price_tier . '">
           <input type="hidden" name="live" value="' . $live . '">
           <input type="hidden" name="mode" value="' . $mode . '">
           <input type="hidden" name="date" value="' . $play_date . '">
           <input type="hidden" name="time" value="' . $slot_time . '">';

$where = "WHERE VENUE_ID IN (SELECT VENUE_ID FROM COURTS)";
if ($search != "") {
    $where = $where . " AND (venue_name LIKE '%$search%' OR city LIKE '%$search%' OR address_line LIKE '%$search%'
                         OR VENUE_ID IN (SELECT VENUE_ID FROM COURTS WHERE court_type LIKE '%$search%'))";
}
if ($surface != "") {
    $where = $where . " AND VENUE_ID IN (SELECT VENUE_ID FROM COURTS WHERE court_type = '$surface')";
}
if ($price_tier == "under400") {
    $where = $where . " AND VENUE_ID IN (SELECT VENUE_ID FROM COURTS WHERE price_per_hour <= 400)";
} else if ($price_tier == "400to600") {
    $where = $where . " AND VENUE_ID IN (SELECT VENUE_ID FROM COURTS WHERE price_per_hour BETWEEN 401 AND 600)";
} else if ($price_tier == "above600") {
    $where = $where . " AND VENUE_ID IN (SELECT VENUE_ID FROM COURTS WHERE price_per_hour > 600)";
}
if ($mode == "times" && $slot_time != "") {
    $where = $where . " AND VENUE_ID IN (SELECT VENUE_ID FROM COURTS
                            WHERE COURT_ID NOT IN (SELECT COURT_ID FROM COURT_BOOKINGS
                                                   WHERE booking_date = '$play_date' AND start_time = '$slot_time' AND status = 'Confirmed')
                              AND COURT_ID NOT IN (SELECT COURT_ID FROM BLOCKED_HOURS
                                                   WHERE block_date = '$play_date' AND start_time = '$slot_time'))";
}

$sql_bookable = "SELECT * FROM VENUES $where ORDER BY VENUE_ID DESC";
$res_bookable = sqlsrv_query($connected, $sql_bookable);
if ($res_bookable == false) {
    die(print_r(sqlsrv_errors(), true));
}
$sqlCount1 = "SELECT COUNT(VENUE_ID) AS bookable_count FROM VENUES $where";
$ansCount1 = sqlsrv_query($connected, $sqlCount1);
$Count1Array = sqlsrv_fetch_array($ansCount1);
$bookable_count = $Count1Array['bookable_count'];

$other_count = 0;
$res_other = false;
if ($live != "1" && $surface == "" && $price_tier == "" && $slot_time == "") {
    $where2 = "WHERE VENUE_ID NOT IN (SELECT VENUE_ID FROM COURTS)";
    if ($search != "") {
        $where2 = $where2 . " AND (venue_name LIKE '%$search%' OR city LIKE '%$search%' OR address_line LIKE '%$search%')";
    }
    $sql_other = "SELECT * FROM VENUES $where2 ORDER BY VENUE_ID DESC";
    $res_other = sqlsrv_query($connected, $sql_other);
    $sqlCount2 = "SELECT COUNT(VENUE_ID) AS other_count FROM VENUES $where2";
    $ansCount2 = sqlsrv_query($connected, $sqlCount2);
    $Count2Array = sqlsrv_fetch_array($ansCount2);
    $other_count = $Count2Array['other_count'];
}

$total_results = $bookable_count + $other_count;
$resultWord = " results";
if ($total_results == 1) {
    $resultWord = " result";
}
$bookableWord = " results";
if ($bookable_count == 1) {
    $bookableWord = " result";
}
$otherWord = " results";
if ($other_count == 1) {
    $otherWord = " result";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Browse Venues | PickleBook</title>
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

<section class="pb-dir-header">
    <section class="container">
        <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <article>
                <span class="pb-eyebrow mb-2">BROWSE VENUES</span>
                <h1 class="display-5 fw-bold mb-2">Find the right place to play</h1>
                <p class="pb-subcopy mb-0">
                    Search PickleBook venues, court surfaces, and Cavite areas, then compare the listings that suit you.
                </p>
            </article>

            <?php if ($user_role == "player") { ?>
            <form class="pb-link-form" action="open_play.php" method="POST">
                <?php echo $toOpenPlay; ?>
                <button type="submit" class="pb-btn-ghost-pill pb-link-button">
            <?php } else { ?>
            <form class="pb-link-form" action="index.php#openplay" method="POST">
                <?php echo $hidden; ?>
                <button type="submit" class="pb-btn-ghost-pill pb-link-button">
            <?php } ?>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                    <line x1="16" y1="2" x2="16" y2="6"></line>
                    <line x1="8" y1="2" x2="8" y2="6"></line>
                    <line x1="3" y1="10" x2="21" y2="10"></line>
                </svg>
                <span>Explore open play</span>
                </button>
            </form>
        </header>

        <form method="POST" action="player_home.php" class="pb-dir-console">
            <?php echo $hidden; ?>
            <input type="hidden" name="surface" value="<?php echo $surface; ?>">
            <input type="hidden" name="price" value="<?php echo $price_tier; ?>">
            <input type="hidden" name="live" value="<?php echo $live; ?>">
            <input type="hidden" name="mode" value="<?php echo $mode; ?>">
            <?php if ($mode != "times") { ?>
                <input type="hidden" name="time" value="">
            <?php } ?>
            <button type="submit" class="d-none" tabindex="-1" aria-hidden="true"></button>

            <header class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                <article>
                    <h2 class="h6 fw-bold text-light mb-1" style="font-family: 'Inter', Arial, sans-serif;">Explore the venue directory</h2>
                    <p class="small mb-0" style="color: #9D978E;">Search broadly by venue, court surface, or area.</p>
                </article>

                <nav class="pb-mode-switch" aria-label="Directory mode">
                    <button type="submit" name="mode" value="venues" class="pb-mode-btn pb-link-button <?php if ($mode == "venues") { echo "active"; } ?>">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"></circle>
                            <polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon>
                        </svg>
                        <span>Explore venues</span>
                    </button>

                    <button type="submit" name="mode" value="times" class="pb-mode-btn pb-link-button <?php if ($mode == "times") { echo "active"; } ?>">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                            <line x1="16" y1="2" x2="16" y2="6"></line>
                            <line x1="8" y1="2" x2="8" y2="6"></line>
                            <line x1="3" y1="10" x2="21" y2="10"></line>
                        </svg>
                        <span>Find available times</span>
                    </button>
                </nav>
            </header>

            <section class="pb-dir-searchbar mb-3">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#8A847C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>

                <input type="text" name="search" placeholder="Venue, area, or court surface" value="<?php echo $search; ?>" aria-label="Search venues">

                <?php if ($search != "" || $surface != "" || $price_tier != "" || $slot_time != "" || $live == "1") { ?>
                    <button type="submit" name="mode" value="reset" class="pb-dir-clear pb-link-button" title="Clear all filters">&times;</button>
                <?php } ?>
            </section>

            <?php if ($mode == "times") { ?>
                <section class="row g-2 align-items-end mb-3 p-3 rounded-3" style="background-color: #252322; border: 1px solid #383533;">
                    <article class="col-12 col-sm-4">
                        <section class="pb-search-field">
                            <label for="dirDate">Play Date</label>
                            <input type="date" id="dirDate" name="date" min="<?php echo $today; ?>" value="<?php echo $play_date; ?>">
                        </section>
                    </article>

                    <article class="col-12 col-sm-5">
                        <section class="pb-search-field">
                            <label for="dirTime">Preferred Hour</label>
                            <select id="dirTime" name="time">
                                <option value="">Any playable hour (6:00 AM – 9:00 PM)</option>
                                <?php
                                $h = 6;
                                while ($h <= 20) {
                                    $val = $h . ":00:00";
                                    if ($h < 10) {
                                        $val = "0" . $h . ":00:00";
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
                                    $label = $start12 . ":00 " . $startAmPm . " – " . $end12 . ":00 " . $endAmPm;

                                    $selected = "";
                                    if ($slot_time == $val) {
                                        $selected = "selected";
                                    }
                                    echo '<option value="' . $val . '" ' . $selected . '>' . $label . '</option>';
                                    $h = $h + 1;
                                }
                                ?>
                            </select>
                        </section>
                    </article>

                    <article class="col-12 col-sm-3">
                        <button type="submit" class="btn btn-picklebook w-100 py-3">Check availability</button>
                    </article>
                </section>
            <?php } else { ?>
                <input type="hidden" name="date" value="<?php echo $play_date; ?>">
            <?php } ?>

            <footer class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-1" style="background: transparent;">
                <nav class="d-flex flex-wrap align-items-center gap-2" aria-label="Venue filters">
                    <article class="dropdown">
                        <button class="pb-dir-pill <?php if ($price_tier != "") { echo "active"; } ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?php if ($price_tier != "") { ?>
                                <span class="pb-pill-check">&#10003;</span>
                            <?php } ?>
                            <span class="pb-pill-badge-icon">&#8369;</span>
                            <span>
                                <?php
                                if ($price_tier == "under400") {
                                    echo "Under ₱400/hr";
                                } else if ($price_tier == "400to600") {
                                    echo "₱400 – ₱600/hr";
                                } else if ($price_tier == "above600") {
                                    echo "Above ₱600/hr";
                                } else {
                                    echo "Price";
                                }
                                ?>
                            </span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-pb">
                            <li><button type="submit" name="price" value="" class="dropdown-item">All hourly rates</button></li>
                            <li><button type="submit" name="price" value="under400" class="dropdown-item">Under &#8369;400 / hr</button></li>
                            <li><button type="submit" name="price" value="400to600" class="dropdown-item">&#8369;400 – &#8369;600 / hr</button></li>
                            <li><button type="submit" name="price" value="above600" class="dropdown-item">Above &#8369;600 / hr</button></li>
                        </ul>
                    </article>

                    <?php
                    $next_live = "1";
                    if ($live == "1") {
                        $next_live = "";
                    }
                    ?>
                    <button type="submit" name="live" value="<?php echo $next_live; ?>" class="pb-dir-pill pb-link-button <?php if ($live == "1") { echo "active"; } ?>">
                        <?php if ($live == "1") { ?>
                            <span class="pb-pill-check">&#10003;</span>
                        <?php } ?>
                        <span class="pb-pill-badge-icon">
                            <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                        </span>
                        <span>Live Booking</span>
                    </button>

                    <?php
                    $surfaces_list = array('Indoor Cushion', 'Indoor Acrylic', 'Outdoor Hardcourt');
                    $i = 0;
                    while ($i < 3) {
                        $s_opt = $surfaces_list[$i];
                        $next_surf = $s_opt;
                        $activeClass = "";
                        $check = "";
                        if ($surface == $s_opt) {
                            $next_surf = "";
                            $activeClass = "active";
                            $check = '<span class="pb-pill-check">&#10003;</span>';
                        }
                        echo '<button type="submit" name="surface" value="' . $next_surf . '" class="pb-dir-pill pb-link-button ' . $activeClass . '">
                            ' . $check . '
                            <span class="pb-pill-badge-icon">&#9679;</span>
                            <span>' . $s_opt . '</span>
                        </button>';
                        $i = $i + 1;
                    }
                    ?>
                </nav>

                <span class="small fw-medium d-inline-flex align-items-center gap-2" style="color: #9D978E;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                    <span><?php echo $total_results . $resultWord; ?></span>
                </span>
            </footer>
        </form>
    </section>
</section>

<section class="pb-dark-band">
    <section class="container">
        <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <article>
                <span class="pb-eyebrow mb-2">BOOK ON PICKLEBOOK</span>
                <h2 class="h2 fw-bold mb-1">Venues to book</h2>
                <p class="pb-subcopy small mb-0">
                    Choose a venue, then compare its published courts and live hourly slots.
                </p>
            </article>

            <span class="pb-count-pill">
                <?php echo $bookable_count . $bookableWord; ?>
            </span>
        </header>

        <section class="row g-4">
            <?php
            $bookableshown = 0;
            while ($v = sqlsrv_fetch_array($res_bookable)) {
                $bookableshown = $bookableshown + 1;
                $vid = $v['VENUE_ID'];

                $sqlCounts = "SELECT COUNT(COURT_ID) AS total_courts, FORMAT(MIN(price_per_hour), 'N0') AS min_rate_text
                              FROM COURTS WHERE VENUE_ID = '$vid'";
                $ansCounts = sqlsrv_query($connected, $sqlCounts);
                $COUNTS = sqlsrv_fetch_array($ansCounts);
                $court_count = $COUNTS['total_courts'];
                $courtWord = " Courts";
                $courtWordSmall = "courts";
                if ($court_count == 1) {
                    $courtWord = " Court";
                    $courtWordSmall = "court";
                }
            ?>
                    <article class="col-12 col-md-6 col-lg-4">
                        <section class="pb-venue-card h-100 d-flex flex-column">
                            <figure class="pb-venue-media mb-0">
                                <?php if ($v['photo_path'] != null && $v['photo_path'] != "") { ?>
                                    <img src="<?php echo $v['photo_path']; ?>" alt="<?php echo $v['venue_name']; ?>">
                                <?php } else { ?>
                                    <img src="images/picklebook-logo.jpg" alt="<?php echo $v['venue_name']; ?>" style="object-fit: contain; padding: 28px;">
                                <?php } ?>

                                <span class="pb-media-status">
                                    <span class="pb-media-status-icon">
                                        <svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6">
                                            <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                                            <line x1="3" y1="10" x2="21" y2="10"></line>
                                        </svg>
                                    </span>
                                    <span>Live Booking</span>
                                </span>

                                <span class="pb-media-count">
                                    <?php echo $court_count . $courtWord; ?>
                                </span>
                            </figure>

                            <section class="pb-venue-body d-flex flex-column flex-grow-1">
                                <h3 class="pb-venue-title mb-1"><?php echo $v['venue_name']; ?></h3>

                                <p class="pb-venue-loc mb-2">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                                        <circle cx="12" cy="10" r="3"></circle>
                                    </svg>
                                    <span><?php echo $v['city']; ?></span>
                                </p>

                                <p class="pb-venue-desc mb-3">
                                    <?php
                                    if ($v['address_line'] != null && $v['address_line'] != "") {
                                        echo $v['address_line'];
                                    } else {
                                        echo "Verified pickleball facility with real-time hourly court reservations.";
                                    }
                                    ?>
                                </p>

                                <p class="pb-venue-meta mb-3">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                                        <line x1="12" y1="3" x2="12" y2="21"></line>
                                    </svg>
                                    <span><?php echo $court_count; ?> playable <?php echo $courtWordSmall; ?> &bull; 6:00 AM – 9:00 PM</span>
                                </p>

                                <nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Court surfaces">
                                    <?php
                                    $sqlSurf = "SELECT DISTINCT court_type FROM COURTS
                                                WHERE VENUE_ID = '$vid' AND court_type IS NOT NULL AND court_type <> ''";
                                    $ansSurf = sqlsrv_query($connected, $sqlSurf);
                                    $surfacecount = 0;
                                    while ($SURF = sqlsrv_fetch_array($ansSurf)) {
                                        $surfacecount = $surfacecount + 1;
                                        echo '<span class="pb-surface-pill">
                                            <span class="pb-media-dot"></span>
                                            <span>' . $SURF['court_type'] . '</span>
                                        </span>';
                                    }
                                    if ($surfacecount == 0) {
                                        echo '<span class="pb-surface-pill">
                                            <span class="pb-media-dot"></span>
                                            <span>Pickleball</span>
                                        </span>';
                                    }
                                    ?>
                                </nav>

                                <footer class="pb-venue-footer mt-auto">
                                    <span class="small" style="color: #ACA69C;">
                                        From <strong class="text-light">&#8369;<?php echo $COUNTS['min_rate_text']; ?></strong>/hour
                                    </span>

                                    <?php if ($user_role == "player") { ?>
                                        <form class="pb-link-form" action="book_court.php" method="POST">
                                            <?php echo $hidden; ?>
                                            <input type="hidden" name="venue_id" value="<?php echo $vid; ?>">
                                            <input type="hidden" name="date" value="<?php echo $play_date; ?>">
                                            <button type="submit" class="pb-view-link pb-link-button">
                                                <span>View venue</span>
                                                <span aria-hidden="true">&rarr;</span>
                                            </button>
                                        </form>
                                    <?php } else { ?>
                                        <a href="login.php" class="pb-view-link">
                                            <span>View venue</span>
                                            <span aria-hidden="true">&rarr;</span>
                                        </a>
                                    <?php } ?>
                                </footer>
                            </section>
                        </section>
                    </article>
            <?php
            }
            if ($bookableshown == 0) {
            ?>
                <article class="col-12">
                    <section class="pb-feature-card text-center py-5">
                        <h3 class="h5 fw-bold mb-2">No matching bookable venues</h3>
                        <p class="pb-subcopy small mb-3">Try clearing one of your surface, price, or time filters to view all active courts.</p>
                        <form class="pb-link-form" action="player_home.php" method="POST">
                            <?php echo $toBrowse; ?>
                            <button type="submit" class="btn btn-picklebook">Reset all filters</button>
                        </form>
                    </section>
                </article>
            <?php } ?>
        </section>
    </section>
</section>

<?php if ($live != "1") { ?>
    <section class="pb-dark-band-alt">
        <section class="container">
            <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
                <article>
                    <span class="pb-eyebrow mb-2">OTHER VENUE LISTINGS</span>
                    <h2 class="h2 fw-bold mb-1">More places to explore</h2>
                    <p class="pb-subcopy small mb-0">
                        Recently onboarded venues preparing court schedules or quick-browse by court surface.
                    </p>
                </article>

                <span class="pb-count-pill-neutral">
                    <?php
                    if ($other_count > 0) {
                        echo $other_count . $otherWord;
                    } else {
                        echo "3 surfaces";
                    }
                    ?>
                </span>
            </header>

            <?php if ($other_count > 0) { ?>
                <section class="row g-4">
                    <?php while ($ov = sqlsrv_fetch_array($res_other)) { ?>
                        <article class="col-12 col-md-6 col-lg-4">
                            <section class="pb-venue-card h-100 d-flex flex-column">
                                <figure class="pb-venue-media mb-0">
                                    <?php if ($ov['photo_path'] != null && $ov['photo_path'] != "") { ?>
                                        <img src="<?php echo $ov['photo_path']; ?>" alt="<?php echo $ov['venue_name']; ?>">
                                    <?php } else { ?>
                                        <img src="images/picklebook-logo.jpg" alt="<?php echo $ov['venue_name']; ?>" style="object-fit: contain; padding: 28px;">
                                    <?php } ?>

                                    <span class="pb-media-status">
                                        <span class="pb-media-status-icon" style="background-color: #6B655E;">&#9679;</span>
                                        <span>Venue</span>
                                    </span>
                                </figure>

                                <section class="pb-venue-body d-flex flex-column flex-grow-1">
                                    <h3 class="pb-venue-title mb-1"><?php echo $ov['venue_name']; ?></h3>
                                    <p class="pb-venue-loc mb-2">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                                            <circle cx="12" cy="10" r="3"></circle>
                                        </svg>
                                        <span><?php echo $ov['city']; ?></span>
                                    </p>
                                    <p class="pb-venue-desc mb-4">
                                        <?php
                                        if ($ov['address_line'] != null && $ov['address_line'] != "") {
                                            echo $ov['address_line'];
                                        } else {
                                            echo "Court schedules coming soon on PickleBook.";
                                        }
                                        ?>
                                    </p>

                                    <footer class="pb-venue-footer mt-auto">
                                        <span class="small" style="color: #9D978E;">Courts publishing soon</span>
                                        <span class="pb-chip-pill">Upcoming</span>
                                    </footer>
                                </section>
                            </section>
                        </article>
                    <?php } ?>
                </section>
            <?php } else { ?>
                <section class="row g-4">
                    <article class="col-12 col-md-4">
                        <section class="pb-feature-card d-flex flex-column justify-content-between">
                            <section>
                                <span class="pb-eyebrow mb-2">SURFACE GUIDE</span>
                                <h3 class="h5 fw-bold mb-2">Indoor Cushion Courts</h3>
                                <p class="small mb-4" style="color: #9D978E; line-height: 1.6;">
                                    Shock-absorbing multi-layer acrylic surfaces built for longer rallies and lower joint impact.
                                </p>
                            </section>
                            <footer class="pb-venue-footer">
                                <span class="small" style="color: #ACA69C;">Filter directory</span>
                                <form class="pb-link-form" action="player_home.php" method="POST">
                                    <?php echo $currentFilters; ?>
                                    <input type="hidden" name="surface" value="Indoor Cushion">
                                    <button type="submit" class="pb-view-link pb-link-button">Browse Indoor Cushion &rarr;</button>
                                </form>
                            </footer>
                        </section>
                    </article>

                    <article class="col-12 col-md-4">
                        <section class="pb-feature-card d-flex flex-column justify-content-between">
                            <section>
                                <span class="pb-eyebrow mb-2">SURFACE GUIDE</span>
                                <h3 class="h5 fw-bold mb-2">Indoor Acrylic Courts</h3>
                                <p class="small mb-4" style="color: #9D978E; line-height: 1.6;">
                                    Tournament-grade covered courts with consistent ball bounce and weather-proof lighting.
                                </p>
                            </section>
                            <footer class="pb-venue-footer">
                                <span class="small" style="color: #ACA69C;">Filter directory</span>
                                <form class="pb-link-form" action="player_home.php" method="POST">
                                    <?php echo $currentFilters; ?>
                                    <input type="hidden" name="surface" value="Indoor Acrylic">
                                    <button type="submit" class="pb-view-link pb-link-button">Browse Indoor Acrylic &rarr;</button>
                                </form>
                            </footer>
                        </section>
                    </article>

                    <article class="col-12 col-md-4">
                        <section class="pb-feature-card d-flex flex-column justify-content-between">
                            <section>
                                <span class="pb-eyebrow mb-2">FOR VENUE OWNERS</span>
                                <h3 class="h5 fw-bold mb-2">List your facility on PickleBook</h3>
                                <p class="small mb-4" style="color: #9D978E; line-height: 1.6;">
                                    Publish your pickleball courts, hourly pricing, and Open Play rotations to local players.
                                </p>
                            </section>
                            <footer class="pb-venue-footer">
                                <span class="small" style="color: #ACA69C;">Owner workspace</span>
                                <?php if ($user_role == "manager") { ?>
                                    <form class="pb-link-form" action="admin.php" method="POST">
                                        <?php echo $toAdmin; ?>
                                        <button type="submit" class="pb-view-link pb-link-button">Manage venue &rarr;</button>
                                    </form>
                                <?php } else { ?>
                                    <form class="pb-link-form" action="register.php" method="POST">
                                        <?php echo $hidden; ?>
                                        <input type="hidden" name="role" value="manager">
                                        <button type="submit" class="pb-view-link pb-link-button">Create venue &rarr;</button>
                                    </form>
                                <?php } ?>
                            </footer>
                        </section>
                    </article>
                </section>
            <?php } ?>
        </section>
    </section>
<?php } ?>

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
