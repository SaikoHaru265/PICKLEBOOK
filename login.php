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

$hidden = '<input type="hidden" name="loginemail" value="">
           <input type="hidden" name="loginpassword" value="">
           <input type="hidden" name="pageaction" value="">';

$error_msg = "";
$entered_email = "";
$password = "";
$login_ok = 0;

$auth_photo = "";
$auth_venue_name = "The Pickle Yard Dasmariñas";
$sql1 = "SELECT venue_name, photo_path FROM VENUES
         WHERE venue_name LIKE '%Pickle Yard%' AND photo_path IS NOT NULL AND photo_path <> ''";
$ans1 = sqlsrv_query($connected, $sql1);
$PHOTO = sqlsrv_fetch_array($ans1);
if ($PHOTO == null) {
    $sql2 = "SELECT venue_name, photo_path FROM VENUES
             WHERE photo_path IS NOT NULL AND photo_path <> '' ORDER BY VENUE_ID ASC";
    $ans2 = sqlsrv_query($connected, $sql2);
    $PHOTO = sqlsrv_fetch_array($ans2);
}
if ($PHOTO != null) {
    $auth_photo = $PHOTO['photo_path'];
    $auth_venue_name = $PHOTO['venue_name'];
}

if ($_POST) {
    $entered_email = $_POST['email'];
    $password = $_POST['password'];

    $sql = "SELECT * FROM ACCOUNTS WHERE email = '$entered_email' AND password = '$password'";
    $result = sqlsrv_query($connected, $sql);
    if ($result == false) {
        die(print_r(sqlsrv_errors(), true));
    }
    $user = sqlsrv_fetch_array($result);

    if ($entered_email == "" || $password == "") {
        $error_msg = "Please enter both your email address and password.";
    } else if ($user == null) {
        $error_msg = "Invalid email address or password. Please try again.";
    } else {
        $login_ok = 1;
        $welcome_name = $user['username'];

        if ($user['role'] == "manager") {
            $nextpage = "admin.php";
            $nextfields = '<input type="hidden" name="venue_id" value="0">';
        } else {
            $nextpage = "player_home.php";
            $nextfields = '<input type="hidden" name="search" value="">
                           <input type="hidden" name="surface" value="">
                           <input type="hidden" name="price" value="">
                           <input type="hidden" name="live" value="">
                           <input type="hidden" name="mode" value="venues">
                           <input type="hidden" name="date" value="">
                           <input type="hidden" name="time" value="">';
        }
    }
}

$user_role = "guest";
$is_logged_in = 0;
$has_upcoming_notif = 0;
$nav_avatar_path = "";
$avatar_initial = "";
$display_name = "";
$toBrowse = $hidden . '<input type="hidden" name="search" value="">
           <input type="hidden" name="surface" value="">
           <input type="hidden" name="price" value="">
           <input type="hidden" name="live" value="">
           <input type="hidden" name="mode" value="venues">
           <input type="hidden" name="date" value="">
           <input type="hidden" name="time" value="">';
$toOpenPlay = $hidden . '<input type="hidden" name="skill" value="All">
           <input type="hidden" name="venue_id" value="0">';
$toAdmin = $hidden . '<input type="hidden" name="venue_id" value="0">';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In | PickleBook</title>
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
.pb-auth-stage {
    position: relative;
    overflow: hidden;
    background:
        radial-gradient(circle at 82% 18%, rgba(221, 46, 40, 0.14) 0%, rgba(25, 23, 22, 0) 42%),
        radial-gradient(circle at 14% 85%, rgba(221, 46, 40, 0.08) 0%, rgba(25, 23, 22, 0) 38%),
        #191716;
    padding: 64px 0 80px;
    border-bottom: 1px solid #2E2B29;
}

.pb-auth-shell {
    max-width: 980px;
    margin: 0 auto;
    background-color: #242221;
    border: 1px solid #383533;
    border-radius: 24px;
    overflow: hidden;
    box-shadow: 0 26px 56px rgba(0, 0, 0, 0.42);
}

.pb-auth-media {
    position: relative;
    height: 100%;
    min-height: 510px;
    background-color: #181615;
    overflow: hidden;
}

.pb-auth-media img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center center;
    display: block;
    z-index: 0;
}

.pb-auth-media::after {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(
        180deg,
        rgba(20, 18, 17, 0.48) 0%,
        rgba(20, 18, 17, 0.32) 45%,
        rgba(20, 18, 17, 0.92) 100%
    );
    z-index: 1;
    pointer-events: none;
}

.pb-auth-media-overlay {
    position: relative;
    z-index: 2;
    height: 100%;
    padding: 32px 28px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.pb-auth-glass-tag {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    align-self: flex-start;
    padding: 7px 14px;
    border-radius: 999px;
    background-color: rgba(25, 23, 22, 0.82);
    border: 1px solid rgba(255, 255, 255, 0.14);
    color: #F4F2EC;
    font-size: 0.76rem;
    font-weight: 600;
    backdrop-filter: blur(8px);
}

.pb-auth-perk {
    display: flex;
    align-items: center;
    gap: 10px;
    color: #E6E2D8;
    font-size: 0.84rem;
    font-weight: 500;
}

.pb-auth-perk-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background-color: #DD2E28;
    flex-shrink: 0;
}

.pb-auth-form-pane {
    padding: 44px 42px;
    background-color: #242221;
}

.pb-auth-field {
    background-color: #181615;
    border: 1px solid #363331;
    border-radius: 14px;
    padding: 11px 16px;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.pb-auth-field:focus-within {
    border-color: #DD2E28;
    box-shadow: 0 0 0 3px rgba(221, 46, 40, 0.14);
}

.pb-auth-field label {
    display: block;
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #8A847C;
    margin-bottom: 4px;
}

.pb-auth-input-row {
    display: flex;
    align-items: center;
    gap: 10px;
}

.pb-auth-field input {
    width: 100%;
    background: transparent;
    border: none;
    outline: none;
    color: #F4F2EC;
    font-size: 0.94rem;
    font-weight: 500;
}

.pb-auth-field input::placeholder {
    color: #6B655E;
}

.pb-auth-field input:-webkit-autofill,
.pb-auth-field input:-webkit-autofill:hover,
.pb-auth-field input:-webkit-autofill:focus {
    -webkit-text-fill-color: #F4F2EC !important;
    -webkit-box-shadow: 0 0 0 1000px #181615 inset !important;
    transition: background-color 5000s ease-in-out 0s;
}

.pb-pass-toggle {
    background: transparent;
    border: none;
    color: #9D978E;
    font-size: 0.76rem;
    font-weight: 600;
    padding: 2px 6px;
    cursor: pointer;
    flex-shrink: 0;
    transition: color 0.2s ease;
}

.pb-pass-toggle:hover {
    color: #F4F2EC;
}

.pb-auth-divider {
    border: 0;
    border-top: 1px solid #33302E;
    margin: 24px 0 20px;
}

@media (max-width: 991px) {
    .pb-auth-media {
        min-height: 250px;
    }

    .pb-auth-form-pane {
        padding: 32px 24px;
    }
}
</style>

<section class="pb-auth-stage">
    <section class="container">
        <section class="pb-auth-shell">
            <section class="row g-0 align-items-stretch">
                <article class="col-12 col-lg-5">
                    <figure class="pb-auth-media mb-0">
                        <?php if ($auth_photo != "") { ?>
                            <img src="<?php echo $auth_photo; ?>" alt="<?php echo $auth_venue_name; ?>">
                        <?php } else { ?>
                            <img src="images/picklebook-logo.jpg" alt="PickleBook Courts" style="object-fit: contain; padding: 48px;">
                        <?php } ?>

                        <figcaption class="pb-auth-media-overlay">
                            <span class="pb-auth-glass-tag">
                                <span class="pb-media-dot"></span>
                                <span>Dasmari&#241;as &amp; Cavite Courts</span>
                            </span>

                            <article>
                                <span class="pb-eyebrow mb-2">PICKLEBOOK HUB</span>
                                <h2 class="h4 fw-bold text-light mb-2">Your courts, rotations, and schedules in one place.</h2>
                                <p class="small mb-3" style="color: #C9C3B8; line-height: 1.55;">
                                    Sign in to lock hourly pickleball slots, join community Open Play rosters, or manage your facility.
                                </p>

                                <section class="d-flex flex-column gap-2">
                                    <p class="pb-auth-perk mb-0">
                                        <span class="pb-auth-perk-dot"></span>
                                        <span>Instant hourly court slot locking</span>
                                    </p>
                                    <p class="pb-auth-perk mb-0">
                                        <span class="pb-auth-perk-dot"></span>
                                        <span>Live Open Play paddle-stack rosters</span>
                                    </p>
                                    <p class="pb-auth-perk mb-0">
                                        <span class="pb-auth-perk-dot"></span>
                                        <span>Dedicated venue owner schedule tools</span>
                                    </p>
                                </section>
                            </article>
                        </figcaption>
                    </figure>
                </article>

                <article class="col-12 col-lg-7">
                    <section class="pb-auth-form-pane h-100 d-flex flex-column justify-content-center">
                        <header class="mb-4">
                            <span class="pb-eyebrow mb-2">WELCOME BACK</span>
                            <h1 class="h2 fw-bold text-light mb-1">Sign in to PickleBook</h1>
                            <p class="pb-subcopy small mb-0">
                                Access your player bookings or venue workspace.
                            </p>
                        </header>

                        <?php if ($error_msg != "") { ?>
                            <section class="alert alert-danger rounded-4 py-2 px-3 small mb-4" role="alert" style="background-color: rgba(221, 46, 40, 0.16); border: 1px solid rgba(221, 46, 40, 0.45); color: #FF9E9A;">
                                <?php echo $error_msg; ?>
                            </section>
                        <?php } ?>

                        <?php if ($login_ok == 1) { ?>
                            <form method="POST" action="<?php echo $nextpage; ?>" id="continueForm">
                                <input type="hidden" name="loginemail" value="<?php echo $entered_email; ?>">
                                <input type="hidden" name="loginpassword" value="<?php echo $password; ?>">
                                <input type="hidden" name="pageaction" value="">
                                <?php echo $nextfields; ?>
                                <button type="submit" class="btn btn-picklebook w-100 py-3">Continue as <?php echo $welcome_name; ?></button>
                            </form>
                            <script>document.getElementById('continueForm').submit();</script>
                        <?php } else { ?>
                        <form method="POST" action="login.php">
                            <section class="pb-auth-field mb-3">
                                <label for="loginEmail">Email Address</label>
                                <section class="pb-auth-input-row">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#8A847C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                                        <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"></path>
                                    </svg>
                                    <input type="email" id="loginEmail" name="email" placeholder="player@picklebook.ph" value="<?php echo $entered_email; ?>" required>
                                </section>
                            </section>

                            <section class="pb-auth-field mb-4">
                                <label for="loginPassword">Password</label>
                                <section class="pb-auth-input-row">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#8A847C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                                    </svg>
                                    <input type="password" id="loginPassword" name="password" placeholder="Enter your password" required>
                                    <button type="button" id="toggleLoginPass" class="pb-pass-toggle" aria-label="Show or hide password">Show</button>
                                </section>
                            </section>

                            <button type="submit" name="login" class="btn btn-picklebook w-100 py-3">
                                Sign In
                            </button>
                        </form>
                        <?php } ?>

                        <hr class="pb-auth-divider">

                        <footer class="d-flex flex-wrap justify-content-between align-items-center gap-2" style="background: transparent;">
                            <p class="small mb-0" style="color: #9D978E;">
                                New to PickleBook?
                                <a href="register.php" class="pb-view-link ms-1">Create an account</a>
                            </p>

                            <form class="pb-link-form" action="register.php" method="POST">
                                <?php echo $hidden; ?>
                                <input type="hidden" name="role" value="manager">
                                <button type="submit" class="small text-decoration-none pb-link-button" style="color: #ACA69C;">
                                    Register a venue &rarr;
                                </button>
                            </form>
                        </footer>
                    </section>
                </article>
            </section>
        </section>
    </section>
</section>

<script>
(function() {
    var toggleBtn = document.getElementById('toggleLoginPass');
    var passInput = document.getElementById('loginPassword');
    if (toggleBtn && passInput) {
        toggleBtn.addEventListener('click', function() {
            var isHidden = passInput.type === 'password';
            passInput.type = isHidden ? 'text' : 'password';
            toggleBtn.textContent = isHidden ? 'Hide' : 'Show';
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
