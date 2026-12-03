<?php
include 'connect.php';

$venue_id = isset($_REQUEST['venue_id']) ? (int)$_REQUEST['venue_id'] : 0;
if ($venue_id <= 0) {
    header("Location: player_home.php");
    exit;
}

$play_date = (isset($_REQUEST['date']) && $_REQUEST['date'] !== '') ? trim($_REQUEST['date']) : date('Y-m-d');
$safe_date = str_replace("'", "''", $play_date);

$is_player = (isset($_SESSION['account_id']) && $_SESSION['role'] === 'player');
$current_account_id = isset($_SESSION['account_id']) ? (int)$_SESSION['account_id'] : 0;

$alert_type = '';
$alert_msg = '';

// Fetch venue details
$res_venue = sqlsrv_query($connected, "SELECT * FROM VENUES WHERE VENUE_ID = $venue_id");
$venue = ($res_venue) ? sqlsrv_fetch_array($res_venue, SQLSRV_FETCH_ASSOC) : null;

if (!$venue) {
    header("Location: player_home.php");
    exit;
}

// Fetch all courts for this venue
$courts = [];
$distinct_surfaces = [];
$min_rate = null;
$max_rate = null;

$res_courts = sqlsrv_query($connected, "SELECT * FROM COURTS WHERE VENUE_ID = $venue_id ORDER BY COURT_ID ASC");
while ($res_courts && $c = sqlsrv_fetch_array($res_courts, SQLSRV_FETCH_ASSOC)) {
    $courts[] = $c;
    if (!empty($c['court_type']) && !in_array($c['court_type'], $distinct_surfaces, true)) {
        $distinct_surfaces[] = $c['court_type'];
    }
    $r = (float)$c['price_per_hour'];
    if ($min_rate === null || $r < $min_rate) {
        $min_rate = $r;
    }
    if ($max_rate === null || $r > $max_rate) {
        $max_rate = $r;
    }
}

$primary_photo = !empty($venue['photo_path']) ? $venue['photo_path'] : 'images/picklebook-logo.jpg';
$is_logo_fallback = empty($venue['photo_path']);

// Fetch blocked maintenance hours from BLOCKED_HOURS
$maint_map = [];
$res_maint = sqlsrv_query(
    $connected,
    "SELECT BH.COURT_ID, BH.start_time, BH.reason
     FROM BLOCKED_HOURS BH
     JOIN COURTS C ON BH.COURT_ID = C.COURT_ID
     WHERE C.VENUE_ID = $venue_id
       AND BH.block_date = '$safe_date'"
);
while ($res_maint && $m = sqlsrv_fetch_array($res_maint, SQLSRV_FETCH_ASSOC)) {
    $raw_st = $m['start_time'];
    $t_key = ($raw_st instanceof DateTime) ? $raw_st->format('H:i:s') : substr((string)$raw_st, 0, 8);
    $maint_map[(int)$m['COURT_ID']][$t_key] = !empty($m['reason']) ? $m['reason'] : 'Maintenance';
}

// Handle hourly court booking submission into COURT_BOOKINGS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book_slot'])) {
    if (!$is_player) {
        header("Location: login.php");
        exit;
    }

    $court_id = isset($_POST['court_id']) ? (int)$_POST['court_id'] : 0;
    $start_time = isset($_POST['start_time']) ? trim($_POST['start_time']) : '';
    $safe_time = str_replace("'", "''", $start_time);

    $res_c = sqlsrv_query($connected, "SELECT * FROM COURTS WHERE COURT_ID = $court_id AND VENUE_ID = $venue_id");
    $court_row = ($res_c) ? sqlsrv_fetch_array($res_c, SQLSRV_FETCH_ASSOC) : null;

    if (!$court_row || $start_time === '') {
        $alert_type = 'danger';
        $alert_msg = 'Invalid court or time slot selected.';
    } else {
        $chk_any = sqlsrv_query(
            $connected,
            "SELECT BOOKING_ID, status FROM COURT_BOOKINGS
             WHERE COURT_ID = $court_id
               AND booking_date = '$safe_date'
               AND start_time = '$safe_time'"
        );
        $existing_row = ($chk_any) ? sqlsrv_fetch_array($chk_any, SQLSRV_FETCH_ASSOC) : null;

        if (($existing_row && $existing_row['status'] !== 'Cancelled') || isset($maint_map[$court_id][$start_time])) {
            $alert_type = 'warning';
            $alert_msg = 'That slot is already reserved or blocked for maintenance. Please choose another hour.';
        } else {
            $end_time = date("H:i:s", strtotime($start_time . " +1 hour"));
            $rate = (float)$court_row['price_per_hour'];

            if ($existing_row && $existing_row['status'] === 'Cancelled') {
                $bid = (int)$existing_row['BOOKING_ID'];
                $sql_save = "UPDATE COURT_BOOKINGS
                             SET ACCOUNT_ID = $current_account_id, amount = $rate, status = 'Confirmed', date_booked = GETDATE()
                             WHERE BOOKING_ID = $bid";
            } else {
                $sql_save = "INSERT INTO COURT_BOOKINGS (COURT_ID, ACCOUNT_ID, booking_date, start_time, amount, status)
                             VALUES ($court_id, $current_account_id, '$safe_date', '$safe_time', $rate, 'Confirmed')";
            }

            $ins = sqlsrv_query($connected, $sql_save);

            if ($ins) {
                $formatted_hour = date("g:i A", strtotime($start_time)) . " – " . date("g:i A", strtotime($end_time));
                $formatted_date = date("M d, Y", strtotime($play_date));
                $alert_type = 'success';
                $alert_msg = "Court reserved for $formatted_date ($formatted_hour). You can view it anytime in My bookings.";
            } else {
                $errs = sqlsrv_errors();
                $detail = ($errs && isset($errs[0]['message'])) ? $errs[0]['message'] : 'Database insert error.';
                $alert_type = 'danger';
                $alert_msg = "Could not complete booking: " . htmlspecialchars($detail);
            }
        }
    }
}

// Fetch confirmed bookings from COURT_BOOKINGS
$booked_map = [];
$res_bookings = sqlsrv_query(
    $connected,
    "SELECT B.COURT_ID, B.ACCOUNT_ID, B.start_time
     FROM COURT_BOOKINGS B
     JOIN COURTS C ON B.COURT_ID = C.COURT_ID
     WHERE C.VENUE_ID = $venue_id
       AND B.booking_date = '$safe_date'
       AND B.status <> 'Cancelled'"
);
while ($res_bookings && $b = sqlsrv_fetch_array($res_bookings, SQLSRV_FETCH_ASSOC)) {
    $raw_t = $b['start_time'];
    $t_key = ($raw_t instanceof DateTime) ? $raw_t->format('H:i:s') : substr((string)$raw_t, 0, 8);
    $booked_map[(int)$b['COURT_ID']][$t_key] = (int)$b['ACCOUNT_ID'];
}

$surface_summary = (count($distinct_surfaces) > 0) ? implode(', ', $distinct_surfaces) : 'Regulation Pickleball';
$full_address = trim(
    (!empty($venue['address_line']) ? $venue['address_line'] . ', ' : '') .
    (!empty($venue['city']) ? $venue['city'] : 'Philippines')
);

$venue_features = [
    $surface_summary . ' surface',
    count($courts) . (count($courts) === 1 ? ' dedicated pickleball court' : ' dedicated pickleball courts'),
    '6:00 AM – 9:00 PM daily hours',
    'Instant hourly slot lock',
    'Open Play session hosting',
    'On-site parking & access',
    'Player seating & waiting area',
    'Verified PickleBook venue'
];

$pagetitle = htmlspecialchars($venue['venue_name']) . " | PickleBook";
include 'header.php';
?>

<style>
.pb-gallery-shell {
    background-color: #242221;
    border: 1px solid #383533;
    border-radius: 20px;
    padding: 14px;
    box-shadow: 0 20px 44px rgba(0, 0, 0, 0.3);
}

.pb-gallery-main {
    position: relative;
    width: 100%;
    height: 410px;
    border-radius: 14px;
    overflow: hidden;
    background-color: #181615;
    border: 1px solid #353230;
}

.pb-gallery-main::after {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(to top, rgba(20, 18, 17, 0.92) 0%, rgba(20, 18, 17, 0.28) 46%, rgba(20, 18, 17, 0) 100%);
    pointer-events: none;
}

.pb-gallery-main img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.pb-gallery-caption {
    position: absolute;
    left: 24px;
    right: 24px;
    bottom: 22px;
    z-index: 2;
}

.pb-details-shell {
    background-color: #242221;
    border: 1px solid #383533;
    border-radius: 20px;
    padding: 28px 30px;
    box-shadow: 0 20px 44px rgba(0, 0, 0, 0.25);
}

.pb-inset-box {
    background-color: #1E1C1B;
    border: 1px solid #34312F;
    border-radius: 16px;
    padding: 20px 22px;
}

.pb-rate-tile {
    background-color: #272524;
    border: 1px solid #3A3735;
    border-radius: 12px;
    padding: 14px 18px;
}

.pb-feature-check {
    display: flex;
    align-items: center;
    gap: 10px;
    color: #E6E2D8;
    font-size: 0.86rem;
    font-weight: 500;
}

.pb-feature-check-icon {
    color: #FF7B76;
    font-weight: 700;
    font-size: 0.9rem;
    line-height: 1;
}

@media (max-width: 991px) {
    .pb-gallery-main {
        height: 270px;
    }

    .pb-details-shell {
        padding: 22px 20px;
    }
}
</style>

<section class="pb-dir-header">
    <section class="container">
        <!-- Top Breadcrumb & Venue Context Header -->
        <header class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <a href="player_home.php" class="pb-view-link" style="font-size: 0.85rem;">
                <span aria-hidden="true">&larr;</span>
                <span>Back to Browse venues</span>
            </a>

            <article class="text-md-end">
                <span class="pb-eyebrow d-block" style="font-size: 0.66rem;"><?php echo htmlspecialchars($venue['venue_name']); ?></span>
                <span class="small fw-semibold text-light">Book <?php echo htmlspecialchars($venue['venue_name']); ?></span>
            </article>
        </header>

        <?php if ($alert_msg !== ''): ?>
            <section class="alert alert-<?php echo $alert_type; ?> d-flex flex-wrap justify-content-between align-items-center gap-3 rounded-4 mb-4" role="alert">
                <span><?php echo $alert_msg; ?></span>
                <?php if ($alert_type === 'success'): ?>
                    <a href="my_bookings.php" class="btn btn-sm btn-picklebook">View My bookings</a>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <!-- Full-Width Venue Photo Showcase Card -->
        <section class="pb-gallery-shell mb-4">
            <figure class="pb-gallery-main mb-0">
                <img src="<?php echo htmlspecialchars($primary_photo); ?>"
                     alt="<?php echo htmlspecialchars($venue['venue_name']); ?>"
                     style="<?php echo $is_logo_fallback ? 'object-fit: contain; padding: 48px;' : 'object-position: center center;'; ?>">

                <figcaption class="pb-gallery-caption">
                    <span class="pb-eyebrow mb-1"><?php echo htmlspecialchars($venue['city']); ?></span>
                    <h1 class="h2 fw-bold text-light mb-0"><?php echo htmlspecialchars($venue['venue_name']); ?></h1>
                </figcaption>
            </figure>
        </section>

        <!-- Venue Overview, Pricing & Features Card -->
        <section class="pb-details-shell">
            <header class="mb-4">
                <span class="pb-eyebrow mb-2"><?php echo htmlspecialchars($venue['city']); ?></span>
                <h2 class="h2 fw-bold text-light mb-2"><?php echo htmlspecialchars($venue['venue_name']); ?></h2>

                <p class="pb-venue-loc mb-2" style="font-size: 0.9rem;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#DD2E28" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                        <circle cx="12" cy="10" r="3"></circle>
                    </svg>
                    <span><?php echo htmlspecialchars($full_address); ?></span>
                </p>

                <p class="pb-subcopy small mb-3">
                    <?php
                    echo !empty($venue['description'])
                        ? htmlspecialchars($venue['description'])
                        : 'Verified PickleBook facility offering hourly court reservations, live slot locking, and community Open Play sessions.';
                    ?>
                </p>

                <nav class="d-flex flex-wrap gap-2" aria-label="Sport and court surfaces">
                    <span class="pb-surface-pill">
                        <span class="pb-media-dot"></span>
                        <span>Pickleball</span>
                    </span>
                    <?php foreach ($distinct_surfaces as $surf_tag): ?>
                        <span class="pb-surface-pill">
                            <span class="pb-media-dot"></span>
                            <span><?php echo htmlspecialchars($surf_tag); ?></span>
                        </span>
                    <?php endforeach; ?>
                </nav>
            </header>

            <!-- Pricing Inset Box -->
            <section class="pb-inset-box mb-3">
                <h3 class="h6 fw-bold text-light mb-3" style="font-family: 'Inter', Arial, sans-serif;">Pricing</h3>

                <?php if ($min_rate !== null): ?>
                    <section class="row g-3">
                        <article class="col-12 col-md-6 col-lg-4">
                            <section class="pb-rate-tile">
                                <p class="small mb-2 d-flex align-items-center gap-2" style="color: #ACA69C;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#FF7B76" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                                        <line x1="16" y1="2" x2="16" y2="6"></line>
                                        <line x1="8" y1="2" x2="8" y2="6"></line>
                                        <line x1="3" y1="10" x2="21" y2="10"></line>
                                    </svg>
                                    <span>Regular hours</span>
                                </p>
                                <p class="mb-0">
                                    <strong class="h4 fw-bold text-light">
                                        <?php if ($min_rate === $max_rate): ?>
                                            &#8369;<?php echo number_format($min_rate, 0); ?>
                                        <?php else: ?>
                                            &#8369;<?php echo number_format($min_rate, 0); ?> – &#8369;<?php echo number_format($max_rate, 0); ?>
                                        <?php endif; ?>
                                    </strong>
                                    <span class="small ms-1" style="color: #9D978E;">per hour</span>
                                </p>
                            </section>
                        </article>
                    </section>
                <?php else: ?>
                    <p class="small mb-0" style="color: #9D978E;">Court rates will appear once courts are published.</p>
                <?php endif; ?>
            </section>

            <!-- Features Inset Box -->
            <section class="pb-inset-box mb-4">
                <h3 class="h6 fw-bold text-light mb-3" style="font-family: 'Inter', Arial, sans-serif;">Features</h3>

                <section class="row g-3">
                    <?php foreach ($venue_features as $feat): ?>
                        <article class="col-12 col-sm-6 col-lg-4">
                            <p class="pb-feature-check mb-0">
                                <span class="pb-feature-check-icon" aria-hidden="true">&#10003;</span>
                                <span><?php echo htmlspecialchars($feat); ?></span>
                            </p>
                        </article>
                    <?php endforeach; ?>
                </section>
            </section>

            <!-- Start Booking Smooth-Scroll CTA -->
            <footer class="d-flex flex-wrap justify-content-between align-items-center gap-3" style="background: transparent;">
                <a href="#booking-schedule" class="btn btn-picklebook d-inline-flex align-items-center gap-2 px-4 py-2">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                        <line x1="16" y1="2" x2="16" y2="6"></line>
                        <line x1="8" y1="2" x2="8" y2="6"></line>
                        <line x1="3" y1="10" x2="21" y2="10"></line>
                    </svg>
                    <span>Start booking</span>
                    <span aria-hidden="true">&darr;</span>
                </a>

                <span class="small" style="color: #9D978E;">
                    Viewing schedule for <strong class="text-light"><?php echo date("M d, Y", strtotime($play_date)); ?></strong>
                </span>
            </footer>
        </section>
    </section>
</section>

<!-- Live Hourly Booking Schedule Band -->
<section id="booking-schedule" class="pb-dark-band">
    <section class="container">
        <!-- Date Filter Console -->
        <form method="GET" action="book_court.php#booking-schedule" class="pb-dir-console mb-5">
            <input type="hidden" name="venue_id" value="<?php echo $venue_id; ?>">

            <section class="row g-3 align-items-end">
                <article class="col-12 col-md-5">
                    <h2 class="h6 fw-bold text-light mb-1" style="font-family: 'Inter', Arial, sans-serif;">Select your play date</h2>
                    <p class="small mb-0" style="color: #9D978E;">
                        Showing live hourly court availability for <strong class="text-light"><?php echo date("l, M d, Y", strtotime($play_date)); ?></strong>.
                    </p>
                </article>

                <article class="col-12 col-sm-7 col-md-4">
                    <section class="pb-search-field">
                        <label for="bookingDateInput">Play Date</label>
                        <input type="date" id="bookingDateInput" name="date" min="<?php echo date('Y-m-d'); ?>" value="<?php echo htmlspecialchars($play_date); ?>">
                    </section>
                </article>

                <article class="col-12 col-sm-5 col-md-3">
                    <button type="submit" class="btn btn-picklebook w-100 py-3">Load schedule</button>
                </article>
            </section>
        </form>

        <!-- Legend Bar -->
        <header class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <article>
                <span class="pb-eyebrow mb-1">HOURLY COURT SLOTS</span>
                <h2 class="h3 fw-bold mb-0">Choose an open hour to reserve</h2>
            </article>

            <nav class="d-flex flex-wrap align-items-center gap-2" aria-label="Slot status legend">
                <span class="pb-surface-pill">
                    <span style="width: 8px; height: 8px; border-radius: 50%; background-color: #22C55E; display: inline-block;"></span>
                    <span>Open</span>
                </span>
                <span class="pb-surface-pill">
                    <span style="width: 8px; height: 8px; border-radius: 50%; background-color: #DD2E28; display: inline-block;"></span>
                    <span>Booked</span>
                </span>
                <span class="pb-surface-pill">
                    <span style="width: 8px; height: 8px; border-radius: 50%; background-color: #F59E0B; display: inline-block;"></span>
                    <span>Maintenance</span>
                </span>
            </nav>
        </header>

        <?php if (count($courts) > 0): ?>
            <section class="d-flex flex-column gap-4">
                <?php foreach ($courts as $c):
                    $cid = (int)$c['COURT_ID'];
                    $court_title = !empty($c['court_name']) ? $c['court_name'] : ('Court #' . $cid);
                    $court_surface = !empty($c['court_type']) ? $c['court_type'] : 'Pickleball Court';
                    $hourly_rate = (float)$c['price_per_hour'];
                ?>
                    <article class="pb-feature-card p-4">
                        <header class="d-flex flex-wrap justify-content-between align-items-center gap-3 pb-3 mb-4" style="border-bottom: 1px solid #353230;">
                            <article>
                                <section class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <h3 class="h4 fw-bold mb-0"><?php echo htmlspecialchars($court_title); ?></h3>
                                    <span class="pb-surface-pill">
                                        <span class="pb-media-dot"></span>
                                        <span><?php echo htmlspecialchars($court_surface); ?></span>
                                    </span>
                                </section>
                                <p class="small mb-0" style="color: #9D978E;">1-hour standard pickleball court reservation</p>
                            </article>

                            <article class="text-md-end">
                                <span class="pb-rate-label">HOURLY RATE</span>
                                <span class="pb-rate-value">&#8369;<?php echo number_format($hourly_rate, 0); ?></span>
                                <span class="pb-rate-unit">/ hour</span>
                            </article>
                        </header>

                        <section class="row g-3">
                            <?php
                            for ($h = 6; $h <= 20; $h++):
                                $slot_start = sprintf("%02d:00:00", $h);
                                $slot_end = sprintf("%02d:00:00", $h + 1);
                                $time_label = date("g:i A", strtotime($slot_start)) . " – " . date("g:i A", strtotime($slot_end));

                                $is_maint = isset($maint_map[$cid][$slot_start]);
                                $is_booked = isset($booked_map[$cid][$slot_start]);
                                $booked_by_me = ($is_booked && $booked_map[$cid][$slot_start] === $current_account_id);
                            ?>
                                <article class="col-12 col-sm-6 col-md-4 col-lg-3">
                                    <?php if ($is_maint): ?>
                                        <section class="p-3 rounded-4 h-100 d-flex flex-column justify-content-between" style="background-color: #201E1D; border: 1px solid #4A3B22; opacity: 0.85;">
                                            <section class="mb-3">
                                                <span class="d-block small fw-bold text-light mb-1"><?php echo $time_label; ?></span>
                                                <span class="badge rounded-pill" style="background-color: rgba(245, 158, 11, 0.16); color: #FBBF24; border: 1px solid rgba(245, 158, 11, 0.4);">
                                                    <?php echo htmlspecialchars($maint_map[$cid][$slot_start]); ?>
                                                </span>
                                            </section>
                                            <span class="small" style="color: #8A847C;">Unavailable</span>
                                        </section>

                                    <?php elseif ($is_booked): ?>
                                        <section class="p-3 rounded-4 h-100 d-flex flex-column justify-content-between" style="background-color: #261D1D; border: 1px solid #4D2A29;">
                                            <section class="mb-3">
                                                <span class="d-block small fw-bold text-light mb-1"><?php echo $time_label; ?></span>
                                                <span class="badge rounded-pill" style="background-color: rgba(221, 46, 40, 0.18); color: #FF7B76; border: 1px solid rgba(221, 46, 40, 0.45);">
                                                    <?php echo $booked_by_me ? 'Reserved by you' : 'Booked'; ?>
                                                </span>
                                            </section>
                                            <span class="small" style="color: #9D978E;">Slot taken</span>
                                        </section>

                                    <?php else: ?>
                                        <section class="p-3 rounded-4 h-100 d-flex flex-column justify-content-between" style="background-color: #1F1D1C; border: 1px solid #3B3836;">
                                            <section class="mb-3">
                                                <span class="d-block small fw-bold text-light mb-1"><?php echo $time_label; ?></span>
                                                <span class="badge rounded-pill" style="background-color: rgba(34, 197, 94, 0.14); color: #4ADE80; border: 1px solid rgba(34, 197, 94, 0.35);">
                                                    Available &bull; &#8369;<?php echo number_format($hourly_rate, 0); ?>
                                                </span>
                                            </section>

                                            <?php if ($is_player): ?>
                                                <form method="POST" action="book_court.php#booking-schedule" onsubmit="return confirm('Confirm booking for <?php echo htmlspecialchars($court_title, ENT_QUOTES); ?> on <?php echo date('M d, Y', strtotime($play_date)); ?> (<?php echo $time_label; ?>) for ₱<?php echo number_format($hourly_rate, 0); ?>?');">
                                                    <input type="hidden" name="venue_id" value="<?php echo $venue_id; ?>">
                                                    <input type="hidden" name="date" value="<?php echo htmlspecialchars($play_date); ?>">
                                                    <input type="hidden" name="court_id" value="<?php echo $cid; ?>">
                                                    <input type="hidden" name="start_time" value="<?php echo $slot_start; ?>">
                                                    <button type="submit" name="book_slot" class="btn btn-picklebook btn-sm w-100">Book slot</button>
                                                </form>
                                            <?php else: ?>
                                                <a href="login.php" class="pb-pill-action justify-content-center w-100">Sign in to book</a>
                                            <?php endif; ?>
                                        </section>
                                    <?php endif; ?>
                                </article>
                            <?php endfor; ?>
                        </section>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php else: ?>
            <section class="pb-feature-card text-center py-5">
                <h3 class="h5 fw-bold mb-2">No courts published yet</h3>
                <p class="pb-subcopy small mb-3">This venue has not added any playable courts to its schedule yet.</p>
                <a href="player_home.php" class="btn btn-picklebook">Browse other venues</a>
            </section>
        <?php endif; ?>
    </section>
</section>

<?php include 'footer.php'; ?>