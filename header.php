<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_page = basename($_SERVER['PHP_SELF']);
$is_logged_in = isset($_SESSION['account_id']);
$user_role = $_SESSION['role'] ?? 'guest';
$account_id = $is_logged_in ? (int)$_SESSION['account_id'] : 0;

$display_name = trim(($_SESSION['first_name'] ?? '') . ' ' . ($_SESSION['last_name'] ?? ''));
if ($display_name === '') {
    $display_name = $_SESSION['username'] ?? 'Player';
}
$avatar_initial = strtoupper(substr($_SESSION['first_name'] ?? $display_name, 0, 1));
$nav_avatar_path = $_SESSION['avatar_path'] ?? '';
$has_upcoming_notif = false;

// Sync latest profile avatar and upcoming booking indicator
if ($is_logged_in && isset($connected) && $connected) {
    $res_nav_prof = sqlsrv_query(
        $connected,
        "SELECT first_name, last_name, avatar_path FROM PROFILES WHERE ACCOUNT_ID = $account_id"
    );
    if ($res_nav_prof && $np = sqlsrv_fetch_array($res_nav_prof, SQLSRV_FETCH_ASSOC)) {
        $fn = trim($np['first_name'] ?? '');
        $ln = trim($np['last_name'] ?? '');
        if ($fn !== '' || $ln !== '') {
            $display_name = trim($fn . ' ' . $ln);
            $avatar_initial = strtoupper(substr($fn !== '' ? $fn : $display_name, 0, 1));
        }
        $nav_avatar_path = $np['avatar_path'] ?? '';
        $_SESSION['avatar_path'] = $nav_avatar_path;
    }

    if ($user_role === 'player') {
        $res_notif = sqlsrv_query(
            $connected,
            "SELECT TOP 1 BOOKING_ID
             FROM COURT_BOOKINGS
             WHERE ACCOUNT_ID = $account_id
               AND status = 'Confirmed'
               AND CAST(booking_date AS DATE) >= CAST(GETDATE() AS DATE)"
        );
        if ($res_notif && sqlsrv_fetch_array($res_notif, SQLSRV_FETCH_ASSOC)) {
            $has_upcoming_notif = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pagetitle) ? htmlspecialchars($pagetitle) : 'PickleBook'; ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Syne:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="picklebook.css">
</head>
<body>

<nav class="navbar navbar-expand-lg site-navbar sticky-top">
    <section class="container d-flex flex-wrap align-items-center justify-content-between gap-3">
        <!-- Brand Logo -->
        <a class="navbar-brand d-inline-flex align-items-center m-0" href="index.php">
            <img src="images/picklebook-logo.jpg" alt="PickleBook" style="height: 38px; width: auto; border-radius: 6px;">
        </a>

        <!-- Center Navigation Pill Dock -->
        <ul class="nav nav-pill-group align-items-center mx-auto">
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page === 'index.php') ? 'active' : ''; ?>" href="index.php">Home</a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page === 'player_home.php' || $current_page === 'book_court.php') ? 'active' : ''; ?>" href="player_home.php">Browse venues</a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page === 'open_play.php') ? 'active' : ''; ?>" href="open_play.php">Open play</a>
            </li>

            <?php if ($is_logged_in && $user_role === 'player'): ?>
                <li class="nav-item">
                    <a class="nav-link <?php echo ($current_page === 'my_bookings.php') ? 'active' : ''; ?>" href="my_bookings.php">My bookings</a>
                </li>
            <?php elseif ($is_logged_in && $user_role === 'manager'): ?>
                <li class="nav-item">
                    <a class="nav-link <?php echo ($current_page === 'admin.php') ? 'active' : ''; ?>" href="admin.php">Admin workspace</a>
                </li>
            <?php else: ?>
                <li class="nav-item">
                    <a class="nav-link <?php echo ($current_page === 'register.php' && (($_GET['role'] ?? '') === 'manager')) ? 'active' : ''; ?>" href="register.php?role=manager">For owners</a>
                </li>
            <?php endif; ?>
        </ul>

        <!-- Right Utility & Profile Controls -->
        <section class="d-flex align-items-center gap-2">
            <a href="index.php" class="btn-nav-circle" title="Public storefront" aria-label="Public storefront">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                    <line x1="8" y1="21" x2="16" y2="21"></line>
                    <line x1="12" y1="17" x2="12" y2="21"></line>
                </svg>
            </a>

            <?php if ($is_logged_in): ?>
                <a href="<?php echo ($user_role === 'manager') ? 'admin.php' : 'my_bookings.php'; ?>"
                   class="btn-nav-circle position-relative"
                   title="<?php echo ($user_role === 'manager') ? 'Manage schedule' : 'Upcoming bookings'; ?>"
                   aria-label="Notifications">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                        <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                    </svg>
                    <?php if ($has_upcoming_notif): ?>
                        <span class="position-absolute top-0 end-0 translate-middle p-1 rounded-circle" style="background-color: #DD2E28;" aria-hidden="true"></span>
                    <?php endif; ?>
                </a>

                <!-- Circular Avatar Button & Dropdown Menu -->
                <section class="dropdown">
                    <button type="button"
                            class="btn-nav-circle border-0 overflow-hidden p-0"
                            data-bs-toggle="dropdown"
                            aria-expanded="false"
                            aria-label="Account menu"
                            style="background-color: #DD2E28; color: #FFFFFF; font-weight: 700; font-size: 0.9rem;">
                        <?php if ($nav_avatar_path !== '' && file_exists($nav_avatar_path)): ?>
                            <img src="<?php echo htmlspecialchars($nav_avatar_path); ?>" alt="<?php echo htmlspecialchars($display_name); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                        <?php else: ?>
                            <span><?php echo htmlspecialchars($avatar_initial); ?></span>
                        <?php endif; ?>
                    </button>

                    <ul class="dropdown-menu dropdown-menu-end dropdown-menu-pb mt-2">
                        <li class="px-3 py-2">
                            <strong class="d-block text-light small"><?php echo htmlspecialchars($display_name); ?></strong>
                            <span class="small" style="color: #8A847C;"><?php echo ($user_role === 'manager') ? 'Venue Manager' : 'Player Account'; ?></span>
                        </li>
                        <li><hr class="dropdown-divider" style="border-color: #363331;"></li>
                        <li>
                            <a class="dropdown-item <?php echo ($current_page === 'profile.php') ? 'active' : ''; ?>" href="profile.php">My Profile</a>
                        </li>
                        <?php if ($user_role === 'manager'): ?>
                            <li>
                                <a class="dropdown-item <?php echo ($current_page === 'admin.php') ? 'active' : ''; ?>" href="admin.php">Admin Workspace</a>
                            </li>
                        <?php else: ?>
                            <li>
                                <a class="dropdown-item <?php echo ($current_page === 'my_bookings.php') ? 'active' : ''; ?>" href="my_bookings.php">My Bookings</a>
                            </li>
                            <li>
                                <a class="dropdown-item <?php echo ($current_page === 'open_play.php') ? 'active' : ''; ?>" href="open_play.php">Open Play</a>
                            </li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider" style="border-color: #363331;"></li>
                        <li>
                            <a class="dropdown-item text-danger fw-semibold" href="logout.php">Sign Out</a>
                        </li>
                    </ul>
                </section>
            <?php else: ?>
                <a href="login.php" class="pb-btn-ghost-pill py-2 px-3">Sign in</a>
                <a href="register.php" class="btn btn-picklebook py-2 px-3">Get started</a>
            <?php endif; ?>
        </section>
    </section>
</nav>

<main>