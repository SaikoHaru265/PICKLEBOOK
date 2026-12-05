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

$alert_type = "";
$alert_msg = "";
if ($pageaction == "save") {
    $sqlWho = "SELECT * FROM ACCOUNTS WHERE email = '$loginemail' AND password = '$loginpassword'";
    $ansWho = sqlsrv_query($connected, $sqlWho);
    $WHO = sqlsrv_fetch_array($ansWho);

    if ($WHO != null) {
        $save_id = $WHO['ACCOUNT_ID'];

        $first_name = $_POST['first_name'];
        $last_name = $_POST['last_name'];
        $username = $_POST['username'];
        $mobile_no = $_POST['mobile_no'];
        $city = $_POST['city'];
        $preferred_sport = $_POST['preferred_sport'];
        $skill_level = $_POST['skill_level'];
        $new_password = $_POST['new_password'];

        $sqlOld = "SELECT avatar_path FROM PROFILES WHERE ACCOUNT_ID = '$save_id'";
        $ansOld = sqlsrv_query($connected, $sqlOld);
        $OLD = sqlsrv_fetch_array($ansOld);
        $avatar_path = "";
        if ($OLD != null) {
            $avatar_path = $OLD['avatar_path'];
        }

        $sqlDup = "SELECT COUNT(ACCOUNT_ID) AS taken FROM ACCOUNTS WHERE username = '$username' AND ACCOUNT_ID <> '$save_id'";
        $ansDup = sqlsrv_query($connected, $sqlDup);
        $DUP = sqlsrv_fetch_array($ansDup);

        if ($first_name == "" || $last_name == "" || $username == "" || $mobile_no == "" || $city == "") {
            $alert_type = "danger";
            $alert_msg = "First name, last name, username, mobile number, and city are required.";
        } else if ($DUP['taken'] > 0) {
            $alert_type = "danger";
            $alert_msg = "That username is already taken by another account.";
        } else {
            if ($_FILES['avatar_photo']['name'] != "") {
                $allowed = array("jpg", "jpeg", "png", "webp", "gif");
                $filename = basename($_FILES['avatar_photo']['name']);
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                if (in_array($ext, $allowed)) {
                    $dest = "uploads/avatar_" . $save_id . "_" . $filename;
                    if (move_uploaded_file($_FILES['avatar_photo']['tmp_name'], $dest)) {
                        $avatar_path = $dest;
                    }
                } else {
                    $alert_type = "danger";
                    $alert_msg = "Avatar must be a JPG, PNG, WEBP, or GIF image.";
                }
            }

            if ($alert_type == "") {
                if ($new_password != "") {
                    $sql = "UPDATE ACCOUNTS SET username = '$username', password = '$new_password' WHERE ACCOUNT_ID = '$save_id'";
                } else {
                    $sql = "UPDATE ACCOUNTS SET username = '$username' WHERE ACCOUNT_ID = '$save_id'";
                }
                $result = sqlsrv_query($connected, $sql);
                if ($result == false) {
                    die(print_r(sqlsrv_errors(), true));
                }

                if ($OLD != null) {
                    $sql = "UPDATE PROFILES
                            SET first_name = '$first_name',
                                last_name = '$last_name',
                                mobile_no = '$mobile_no',
                                city = '$city',
                                preferred_sport = '$preferred_sport',
                                skill_level = '$skill_level',
                                avatar_path = '$avatar_path'
                            WHERE ACCOUNT_ID = '$save_id'";
                } else {
                    $sql = "INSERT INTO PROFILES (ACCOUNT_ID, first_name, last_name, mobile_no, city, preferred_sport, skill_level, avatar_path)
                            VALUES ('$save_id', '$first_name', '$last_name', '$mobile_no', '$city', '$preferred_sport', '$skill_level', '$avatar_path')";
                }
                $result = sqlsrv_query($connected, $sql);
                if ($result) {
                    $alert_type = "success";
                    $alert_msg = "Your profile settings and avatar have been updated.";
                    if ($new_password != "") {
                        $loginpassword = $new_password;
                    }
                } else {
                    $alert_type = "danger";
                    $alert_msg = "Could not update profile in database.";
                }
            }
        }
    }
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

if ($is_logged_in == 0) {
    header("Location: login.php");
    exit;
}
$role = $user_role;

$sql_user = "SELECT A.ACCOUNT_ID, A.email, A.username, A.role,
                    P.first_name, P.last_name, P.mobile_no, P.city,
                    P.preferred_sport, P.skill_level, P.avatar_path,
                    UPPER(LEFT(P.first_name, 1)) AS fn_initial,
                    UPPER(LEFT(A.username, 1)) AS un_initial
             FROM ACCOUNTS A
             LEFT JOIN PROFILES P ON A.ACCOUNT_ID = P.ACCOUNT_ID
             WHERE A.ACCOUNT_ID = '$account_id'";
$res_user = sqlsrv_query($connected, $sql_user);
$user_data = sqlsrv_fetch_array($res_user);

$profile_name = $user_data['first_name'] . " " . $user_data['last_name'];
$initials = $user_data['fn_initial'];
if ($user_data['first_name'] == "" && $user_data['last_name'] == "") {
    $profile_name = $user_data['username'];
    $initials = $user_data['un_initial'];
    if ($profile_name == "") {
        $profile_name = "PickleBook User";
        $initials = "P";
    }
}
$avatar_src = $user_data['avatar_path'];

$show_city = $user_data['city'];
if ($show_city == "") {
    $show_city = "Not set";
}
$cur_fmt = $user_data['preferred_sport'];
if ($cur_fmt == "") {
    $cur_fmt = "Pickleball - Doubles";
}
$cur_lvl = $user_data['skill_level'];
if ($cur_lvl == "") {
    $cur_lvl = "Kitchen Rookie (Beginner)";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | PickleBook</title>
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
                                <button type="submit" class="dropdown-item active">My Profile</button>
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
.pb-prof-card {
    background-color: #242221;
    border: 1px solid #363331;
    border-radius: 22px;
    padding: 32px;
}

.pb-prof-avatar-ring {
    width: 96px;
    height: 96px;
    border-radius: 50%;
    overflow: hidden;
    background-color: #DD2E28;
    border: 3px solid #3A3735;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2rem;
    font-weight: 800;
    color: #FFFFFF;
    margin: 0 auto 16px;
}

.pb-prof-avatar-ring img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.pb-prof-field {
    background-color: #181615;
    border: 1px solid #363331;
    border-radius: 14px;
    padding: 11px 16px;
    transition: border-color 0.2s ease;
}

.pb-prof-field:focus-within {
    border-color: #DD2E28;
}

.pb-prof-field label {
    display: block;
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #8A847C;
    margin-bottom: 4px;
}

.pb-prof-field input,
.pb-prof-field select {
    width: 100%;
    background: transparent;
    border: none;
    outline: none;
    color: #F4F2EC;
    font-size: 0.92rem;
    font-weight: 500;
    color-scheme: dark;
}

.pb-prof-field select option {
    background-color: #211F1E;
    color: #F4F2EC;
}

.pb-prof-field input[type="file"] {
    font-size: 0.82rem;
    color: #ACA69C;
}

.pb-prof-field input[type="file"]::file-selector-button {
    background-color: #2A2726;
    border: 1px solid #3F3C39;
    border-radius: 8px;
    color: #F4F2EC;
    padding: 4px 10px;
    margin-right: 10px;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
}
</style>

<section class="pb-dir-header">
    <section class="container">
        <header class="d-flex flex-wrap justify-content-between align-items-end gap-3">
            <article>
                <span class="pb-eyebrow mb-2">ACCOUNT SETTINGS</span>
                <h1 class="display-5 fw-bold mb-2">Player &amp; Member Profile</h1>
                <p class="pb-subcopy mb-0">
                    Manage your personal details, avatar, preferred pickleball format, and skill rating.
                </p>
            </article>

            <?php if ($role == "manager") { ?>
                <form class="pb-link-form" action="admin.php" method="POST">
                    <?php echo $toAdmin; ?>
                    <button type="submit" class="pb-btn-ghost-pill pb-link-button">
                        <span>Back to Owner Workspace</span>
                        <span aria-hidden="true">&rarr;</span>
                    </button>
                </form>
            <?php } else { ?>
                <form class="pb-link-form" action="my_bookings.php" method="POST">
                    <?php echo $hidden; ?>
                    <button type="submit" class="pb-btn-ghost-pill pb-link-button">
                        <span>View My bookings</span>
                        <span aria-hidden="true">&rarr;</span>
                    </button>
                </form>
            <?php } ?>
        </header>
    </section>
</section>

<section class="pb-dark-band">
    <section class="container">
        <?php if ($alert_msg != "") { ?>
            <section class="alert alert-<?php echo $alert_type; ?> rounded-4 mb-4" role="alert">
                <?php echo $alert_msg; ?>
            </section>
        <?php } ?>

        <section class="row g-4 align-items-start">
            <article class="col-12 col-lg-4">
                <section class="pb-prof-card text-center">
                    <figure class="pb-prof-avatar-ring">
                        <?php if ($avatar_src != "") { ?>
                            <img src="<?php echo $avatar_src; ?>" alt="<?php echo $profile_name; ?>">
                        <?php } else { ?>
                            <span><?php echo $initials; ?></span>
                        <?php } ?>
                    </figure>

                    <span class="pb-surface-pill mb-2">
                        <span class="pb-media-dot"></span>
                        <span><?php if ($role == "manager") { echo "Venue Manager"; } else { echo "Verified Player"; } ?></span>
                    </span>

                    <h2 class="h4 fw-bold text-light mt-2 mb-1"><?php echo $profile_name; ?></h2>
                    <p class="small mb-3" style="color: #9D978E;">@<?php echo $user_data['username']; ?></p>

                    <hr style="border-color: #34312F;">

                    <section class="text-start small d-flex flex-column gap-2 mt-3" style="color: #C9C3B8;">
                        <p class="mb-0 d-flex justify-content-between">
                            <span style="color: #8A847C;">Email</span>
                            <strong><?php echo $user_data['email']; ?></strong>
                        </p>
                        <p class="mb-0 d-flex justify-content-between">
                            <span style="color: #8A847C;">City</span>
                            <strong><?php echo $show_city; ?></strong>
                        </p>
                        <p class="mb-0 d-flex justify-content-between">
                            <span style="color: #8A847C;">Format</span>
                            <strong><?php echo $cur_fmt; ?></strong>
                        </p>
                        <p class="mb-0 d-flex justify-content-between">
                            <span style="color: #8A847C;">Skill</span>
                            <strong><?php echo $cur_lvl; ?></strong>
                        </p>
                    </section>
                </section>
            </article>

            <article class="col-12 col-lg-8">
                <section class="pb-prof-card">
                    <header class="mb-4">
                        <span class="pb-eyebrow mb-1">EDIT DETAILS</span>
                        <h3 class="h4 fw-bold text-light mb-0">Profile &amp; Preferences</h3>
                    </header>

                    <form method="POST" action="profile.php" enctype="multipart/form-data">
                        <?php echo $hidden; ?>
                        <input type="hidden" name="pageaction" value="save">
                        <section class="row g-3 mb-3">
                            <article class="col-12 col-md-6">
                                <section class="pb-prof-field">
                                    <label for="profFirstName">First Name *</label>
                                    <input type="text" id="profFirstName" name="first_name" value="<?php echo $user_data['first_name']; ?>" required>
                                </section>
                            </article>

                            <article class="col-12 col-md-6">
                                <section class="pb-prof-field">
                                    <label for="profLastName">Last Name *</label>
                                    <input type="text" id="profLastName" name="last_name" value="<?php echo $user_data['last_name']; ?>" required>
                                </section>
                            </article>
                        </section>

                        <section class="row g-3 mb-3">
                            <article class="col-12 col-md-6">
                                <section class="pb-prof-field">
                                    <label for="profUsername">Username *</label>
                                    <input type="text" id="profUsername" name="username" value="<?php echo $user_data['username']; ?>" required>
                                </section>
                            </article>

                            <article class="col-12 col-md-6">
                                <section class="pb-prof-field">
                                    <label for="profMobile">Mobile Number *</label>
                                    <input type="text" id="profMobile" name="mobile_no" value="<?php echo $user_data['mobile_no']; ?>" required>
                                </section>
                            </article>
                        </section>

                        <section class="row g-3 mb-3">
                            <article class="col-12 col-md-6">
                                <section class="pb-prof-field">
                                    <label for="profCity">City / Location *</label>
                                    <input type="text" id="profCity" name="city" value="<?php echo $user_data['city']; ?>" required>
                                </section>
                            </article>

                            <article class="col-12 col-md-6">
                                <section class="pb-prof-field">
                                    <label for="profAvatar">Update Profile Photo</label>
                                    <input type="file" id="profAvatar" name="avatar_photo" accept="image/*">
                                </section>
                            </article>
                        </section>

                        <section class="row g-3 mb-3">
                            <article class="col-12 col-md-6">
                                <section class="pb-prof-field">
                                    <label for="profFormat">Preferred Format</label>
                                    <select id="profFormat" name="preferred_sport">
                                        <?php
                                        $formats = array('Pickleball - Doubles', 'Pickleball - Singles', 'Mixed Doubles', 'All Formats');
                                        $i = 0;
                                        while ($i < 4) {
                                            $selected = "";
                                            if ($cur_fmt == $formats[$i]) {
                                                $selected = "selected";
                                            }
                                            echo '<option value="' . $formats[$i] . '" ' . $selected . '>' . $formats[$i] . '</option>';
                                            $i = $i + 1;
                                        }
                                        ?>
                                    </select>
                                </section>
                            </article>

                            <article class="col-12 col-md-6">
                                <section class="pb-prof-field">
                                    <label for="profSkill">Skill Level</label>
                                    <select id="profSkill" name="skill_level">
                                        <?php
                                        $levels = array('Kitchen Rookie (Beginner)', 'Intermediate (3.0 - 3.5)', 'Advanced (4.0+)', 'All Levels');
                                        $i = 0;
                                        while ($i < 4) {
                                            $selected = "";
                                            if ($cur_lvl == $levels[$i]) {
                                                $selected = "selected";
                                            }
                                            echo '<option value="' . $levels[$i] . '" ' . $selected . '>' . $levels[$i] . '</option>';
                                            $i = $i + 1;
                                        }
                                        ?>
                                    </select>
                                </section>
                            </article>
                        </section>

                        <section class="pb-prof-field mb-4">
                            <label for="profNewPass">New Password (Leave blank to keep current password)</label>
                            <input type="password" id="profNewPass" name="new_password" placeholder="Enter new password only if changing">
                        </section>

                        <button type="submit" class="btn btn-picklebook px-4 py-3">
                            Save Profile Changes
                        </button>
                    </form>
                </section>
            </article>
        </section>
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
