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

$selected_role = "player";
$pageaction = "";
if ($_POST) {
    $pageaction = $_POST['pageaction'];
    if ($_POST['role'] == "manager") {
        $selected_role = "manager";
    }
}

$error = "";

if ($pageaction == "register") {
    $role       = $_POST['role'];
    $username   = $_POST['username'];
    $email      = $_POST['email'];
    $password   = $_POST['password'];
    $first_name = $_POST['first_name'];
    $last_name  = $_POST['last_name'];
    $mobile_no  = $_POST['mobile_no'];
    $city       = $_POST['city'];
    $preferred_sport = $_POST['preferred_sport'];
    $skill_level     = $_POST['skill_level'];

    $check_sql = "SELECT COUNT(ACCOUNT_ID) AS emailcount FROM ACCOUNTS WHERE email = '$email'";
    $check_res = sqlsrv_query($connected, $check_sql);
    $CheckArray = sqlsrv_fetch_array($check_res);

    if ($CheckArray['emailcount'] > 0) {
        $error = "That email address is already registered.";
    } else {
        $avatar_path = "";
        if ($_FILES['avatar']['name'] != "") {
            $destination = "uploads/";

            $filename = basename($_FILES['avatar']['name']);

            $targetfilepath = $destination . $filename;

            $allowfile = array('jpg', 'jpeg', 'png', 'gif');

            $filetype = pathinfo($targetfilepath, PATHINFO_EXTENSION);

            if (in_array(strtolower($filetype), $allowfile)) {
                $finalfolder = move_uploaded_file($_FILES['avatar']['tmp_name'], $targetfilepath);
                if ($finalfolder) {
                    $avatar_path = $targetfilepath;
                }
            }
        }

        $sql_acc = "INSERT INTO ACCOUNTS (email, password, username, role)
                    VALUES ('$email', '$password', '$username', '$role')";
        $res_acc = sqlsrv_query($connected, $sql_acc);

        if ($res_acc) {
            $sql_max = "SELECT MAX(ACCOUNT_ID) AS NEW_ID FROM ACCOUNTS";
            $res_max = sqlsrv_query($connected, $sql_max);
            $row_max = sqlsrv_fetch_array($res_max);
            $accountid = $row_max['NEW_ID'];

            if ($role == "player") {
                $sport_val = "'$preferred_sport'";
                $skill_val = "'$skill_level'";
            } else {
                $sport_val = "NULL";
                $skill_val = "NULL";
            }
            if ($avatar_path != "") {
                $avatar_val = "'$avatar_path'";
            } else {
                $avatar_val = "NULL";
            }

            $sql_prof = "INSERT INTO PROFILES (ACCOUNT_ID, first_name, last_name, mobile_no, city, preferred_sport, skill_level, avatar_path)
                         VALUES ('$accountid', '$first_name', '$last_name', '$mobile_no', '$city', $sport_val, $skill_val, $avatar_val)";
            $res_prof = sqlsrv_query($connected, $sql_prof);

            if ($res_prof) {
                header("Location: login.php");
                exit;
            } else {
                $error = "Profile creation failed. Please check your inputs.";
            }
        } else {
            $error = "Account registration failed. Username or email may already exist.";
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
    <title>Create Account | PickleBook</title>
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

<section class="container py-5">
    <section class="row justify-content-center">
        <article class="col-12 col-md-9 col-lg-7">
            <section class="card p-4 p-md-5 shadow-sm">
                <header class="text-center mb-4">
                    <span class="badge-live d-inline-block mb-2">Join PickleBook</span>
                    <h2 class="mb-1">Create your account</h2>
                    <p class="text-muted small mb-0">Book indoor courts, join open plays, or list your venue.</p>
                </header>

                <?php if ($error != "") { ?>
                    <p class="alert alert-danger py-2 small fw-semibold"><?php echo $error; ?></p>
                <?php } ?>

                <form method="POST" action="register.php" enctype="multipart/form-data">
                    <?php echo $hidden; ?>
                    <input type="hidden" name="pageaction" value="register">
                    <fieldset class="mb-4">
                        <legend class="fs-6 fw-bold mb-2">Select Account Type *</legend>
                        <section class="row g-2">
                            <article class="col-6">
                                <input type="radio" class="btn-check" name="role" id="rolePlayer" value="player" <?php if ($selected_role == "player") { echo "checked"; } ?> onchange="togglePlayerFields()">
                                <label class="btn btn-outline-dark w-100 py-2" for="rolePlayer">Player</label>
                            </article>
                            <article class="col-6">
                                <input type="radio" class="btn-check" name="role" id="roleManager" value="manager" <?php if ($selected_role == "manager") { echo "checked"; } ?> onchange="togglePlayerFields()">
                                <label class="btn btn-outline-dark w-100 py-2" for="roleManager">Venue Manager</label>
                            </article>
                        </section>
                    </fieldset>

                    <section class="row g-3 mb-3">
                        <article class="col-md-6">
                            <label for="first_name" class="form-label">First Name *</label>
                            <input type="text" class="form-control" id="first_name" name="first_name" placeholder="e.g. John" required>
                        </article>
                        <article class="col-md-6">
                            <label for="last_name" class="form-label">Last Name *</label>
                            <input type="text" class="form-control" id="last_name" name="last_name" placeholder="e.g. Reyes" required>
                        </article>
                    </section>

                    <section class="row g-3 mb-3">
                        <article class="col-md-6">
                            <label for="username" class="form-label">Username *</label>
                            <input type="text" class="form-control" id="username" name="username" placeholder="e.g. johnreyes" required>
                        </article>
                        <article class="col-md-6">
                            <label for="email" class="form-label">Email Address *</label>
                            <input type="email" class="form-control" id="email" name="email" placeholder="name@example.com" required>
                        </article>
                    </section>

                    <section class="row g-3 mb-3">
                        <article class="col-md-6">
                            <label for="password" class="form-label">Password *</label>
                            <input type="password" class="form-control" id="password" name="password" minlength="6" placeholder="At least 6 characters" required>
                        </article>
                        <article class="col-md-6">
                            <label for="mobile_no" class="form-label">Mobile Number *</label>
                            <input type="text" class="form-control" id="mobile_no" name="mobile_no" placeholder="09XX-XXX-XXXX" required>
                        </article>
                    </section>

                    <section class="row g-3 mb-3">
                        <article class="col-md-6">
                            <label for="city" class="form-label">City / Location *</label>
                            <input type="text" class="form-control" id="city" name="city" placeholder="e.g. Imus, Cavite" required>
                        </article>
                        <article class="col-md-6">
                            <label for="avatar" class="form-label">Profile Photo (Optional)</label>
                            <input type="file" class="form-control" id="avatar" name="avatar" accept=".jpg, .jpeg, .png, .gif">
                        </article>
                    </section>

                    <section id="playerOnlyFields" class="row g-3 mb-4">
                        <article class="col-md-6">
                            <label for="preferred_sport" class="form-label">Preferred Format</label>
                            <select class="form-select" id="preferred_sport" name="preferred_sport">
                                <option value="Pickleball - Doubles">Pickleball - Doubles</option>
                                <option value="Pickleball - Singles">Pickleball - Singles</option>
                                <option value="Pickleball - Mixed">Pickleball - Mixed</option>
                            </select>
                        </article>
                        <article class="col-md-6">
                            <label for="skill_level" class="form-label">Skill Level</label>
                            <select class="form-select" id="skill_level" name="skill_level">
                                <option value="Kitchen Rookie (Beginner)">Kitchen Rookie (Beginner)</option>
                                <option value="Third-Shotter (Intermediate)">Third-Shotter (Intermediate)</option>
                                <option value="Baseline Banger (Advanced)">Baseline Banger (Advanced)</option>
                            </select>
                        </article>
                    </section>

                    <button type="submit" name="btnregister" class="btn btn-picklebook w-100 py-2">Create Account</button>
                </form>

                <p class="text-center small text-muted mt-4 mb-0">
                    Already have an account? <a href="login.php" class="fw-bold text-decoration-none" style="color: #DD2E28;">Sign in here</a>
                </p>
            </section>
        </article>
    </section>
</section>

<script>
function togglePlayerFields() {
    var isManager = document.getElementById("roleManager").checked;
    var box = document.getElementById("playerOnlyFields");
    if (isManager) {
        box.style.display = "none";
    } else {
        box.style.display = "flex";
    }
}
togglePlayerFields();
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
