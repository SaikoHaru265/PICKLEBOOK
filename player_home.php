<?php
include 'connect.php';

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$surface = isset($_GET['surface']) ? trim($_GET['surface']) : '';
$price_tier = isset($_GET['price']) ? trim($_GET['price']) : '';
$live_only = (isset($_GET['live']) && $_GET['live'] === '1');
$mode = (isset($_GET['mode']) && $_GET['mode'] === 'times') ? 'times' : 'venues';
$play_date = (isset($_GET['date']) && $_GET['date'] != '') ? $_GET['date'] : date('Y-m-d');
$slot_time = isset($_GET['time']) ? trim($_GET['time']) : '';

$is_player = (isset($_SESSION['account_id']) && $_SESSION['role'] == 'player');
$is_manager = (isset($_SESSION['account_id']) && $_SESSION['role'] == 'manager');

// Map distinct court surfaces per venue (compatible with all SQL Server Express versions)
$venue_surfaces = [];
$res_surf = sqlsrv_query($connected, "SELECT DISTINCT VENUE_ID, court_type FROM COURTS WHERE court_type IS NOT NULL AND court_type <> ''");
while ($res_surf && $sr = sqlsrv_fetch_array($res_surf)) {
    $venue_surfaces[$sr['VENUE_ID']][] = $sr['court_type'];
}

// Build dynamic WHERE filters
$conditions = [];
if ($search != '') {
    $safe_search = str_replace("'", "''", $search);
    $conditions[] = "(V.venue_name LIKE '%$safe_search%' OR V.city LIKE '%$safe_search%' OR V.address_line LIKE '%$safe_search%' OR C.court_type LIKE '%$safe_search%')";
}
if ($surface != '') {
    $safe_surface = str_replace("'", "''", $surface);
    $conditions[] = "EXISTS (SELECT 1 FROM COURTS C2 WHERE C2.VENUE_ID = V.VENUE_ID AND C2.court_type = '$safe_surface')";
}
if ($price_tier === 'under400') {
    $conditions[] = "EXISTS (SELECT 1 FROM COURTS C3 WHERE C3.VENUE_ID = V.VENUE_ID AND C3.price_per_hour <= 400)";
} elseif ($price_tier === '400to600') {
    $conditions[] = "EXISTS (SELECT 1 FROM COURTS C3 WHERE C3.VENUE_ID = V.VENUE_ID AND C3.price_per_hour BETWEEN 401 AND 600)";
} elseif ($price_tier === 'above600') {
    $conditions[] = "EXISTS (SELECT 1 FROM COURTS C3 WHERE C3.VENUE_ID = V.VENUE_ID AND C3.price_per_hour > 600)";
}
if ($mode === 'times' && $slot_time != '') {
    $safe_date = str_replace("'", "''", $play_date);
    $safe_time = str_replace("'", "''", $slot_time);
    $conditions[] = "EXISTS (
        SELECT 1 FROM COURTS C4
        WHERE C4.VENUE_ID = V.VENUE_ID
          AND NOT EXISTS (
              SELECT 1 FROM COURT_BOOKINGS B
              WHERE B.COURT_ID = C4.COURT_ID
                AND B.booking_date = '$safe_date'
                AND B.start_time = '$safe_time'
                AND B.status <> 'Cancelled'
          )
          AND NOT EXISTS (
              SELECT 1 FROM BLOCKED_HOURS BH
              WHERE BH.COURT_ID = C4.COURT_ID
                AND BH.block_date = '$safe_date'
                AND BH.start_time = '$safe_time'
          )
    )";
}

$where_clause = (count($conditions) > 0) ? "WHERE " . implode(" AND ", $conditions) : "";

// Primary list: Bookable venues with active courts ("Venues to book")
$sql_bookable = "SELECT V.*, COUNT(C.COURT_ID) AS total_courts, MIN(C.price_per_hour) AS min_rate
                 FROM VENUES V
                 JOIN COURTS C ON V.VENUE_ID = C.VENUE_ID
                 $where_clause
                 GROUP BY V.VENUE_ID, V.ACCOUNT_ID, V.venue_name, V.city, V.address_line, V.photo_path
                 ORDER BY V.VENUE_ID DESC";
$res_bookable = sqlsrv_query($connected, $sql_bookable);

$bookable_venues = [];
while ($res_bookable && $row = sqlsrv_fetch_array($res_bookable)) {
    $bookable_venues[] = $row;
}

// Secondary list: Newly listed venues without courts yet ("More places to explore")
$other_venues = [];
if (!$live_only && $surface === '' && $price_tier === '' && !($mode === 'times' && $slot_time !== '')) {
    $other_conditions = ["NOT EXISTS (SELECT 1 FROM COURTS C0 WHERE C0.VENUE_ID = V.VENUE_ID)"];
    if ($search != '') {
        $safe_search = str_replace("'", "''", $search);
        $other_conditions[] = "(V.venue_name LIKE '%$safe_search%' OR V.city LIKE '%$safe_search%' OR V.address_line LIKE '%$safe_search%')";
    }
    $sql_other = "SELECT V.* FROM VENUES V WHERE " . implode(" AND ", $other_conditions) . " ORDER BY V.VENUE_ID DESC";
    $res_other = sqlsrv_query($connected, $sql_other);

    while ($res_other && $row = sqlsrv_fetch_array($res_other)) {
        $other_venues[] = $row;
    }
}

$total_results = count($bookable_venues) + count($other_venues);

// Helper to preserve query parameters across filter pills
function buildBrowseUrl($overrides = []) {
    $params = [
        'search' => isset($_GET['search']) ? trim($_GET['search']) : '',
        'surface' => isset($_GET['surface']) ? trim($_GET['surface']) : '',
        'price' => isset($_GET['price']) ? trim($_GET['price']) : '',
        'live' => isset($_GET['live']) ? trim($_GET['live']) : '',
        'mode' => isset($_GET['mode']) ? trim($_GET['mode']) : 'venues',
        'date' => isset($_GET['date']) ? trim($_GET['date']) : '',
        'time' => isset($_GET['time']) ? trim($_GET['time']) : '',
    ];
    foreach ($overrides as $k => $v) {
        $params[$k] = $v;
    }
    $clean = [];
    foreach ($params as $k => $v) {
        if ($v !== '' && !($k === 'mode' && $v === 'venues')) {
            $clean[$k] = $v;
        }
    }
    return 'player_home.php' . (count($clean) > 0 ? '?' . http_build_query($clean) : '');
}

$pagetitle = "Browse Venues | PickleBook";
include 'header.php';
?>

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

            <a href="<?php echo $is_player ? 'open_play.php' : 'index.php#openplay'; ?>" class="pb-btn-ghost-pill">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                    <line x1="16" y1="2" x2="16" y2="6"></line>
                    <line x1="8" y1="2" x2="8" y2="6"></line>
                    <line x1="3" y1="10" x2="21" y2="10"></line>
                </svg>
                <span>Explore open play</span>
            </a>
        </header>

        <form method="GET" action="player_home.php" class="pb-dir-console">
            <input type="hidden" name="surface" value="<?php echo htmlspecialchars($surface); ?>">
            <input type="hidden" name="price" value="<?php echo htmlspecialchars($price_tier); ?>">
            <input type="hidden" name="live" value="<?php echo $live_only ? '1' : ''; ?>">
            <input type="hidden" name="mode" value="<?php echo htmlspecialchars($mode); ?>">

            <header class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                <article>
                    <h2 class="h6 fw-bold text-light mb-1" style="font-family: 'Inter', Arial, sans-serif;">Explore the venue directory</h2>
                    <p class="small mb-0" style="color: #9D978E;">Search broadly by venue, court surface, or area.</p>
                </article>

                <nav class="pb-mode-switch" aria-label="Directory mode">
                    <a href="<?php echo buildBrowseUrl(['mode' => 'venues', 'time' => '']); ?>" class="pb-mode-btn <?php echo ($mode === 'venues') ? 'active' : ''; ?>">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="12" cy="12" r="10"></circle>
                            <polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon>
                        </svg>
                        <span>Explore venues</span>
                    </a>

                    <a href="<?php echo buildBrowseUrl(['mode' => 'times']); ?>" class="pb-mode-btn <?php echo ($mode === 'times') ? 'active' : ''; ?>">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                            <line x1="16" y1="2" x2="16" y2="6"></line>
                            <line x1="8" y1="2" x2="8" y2="6"></line>
                            <line x1="3" y1="10" x2="21" y2="10"></line>
                        </svg>
                        <span>Find available times</span>
                    </a>
                </nav>
            </header>

            <section class="pb-dir-searchbar mb-3">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#8A847C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>

                <input type="text" name="search" placeholder="Venue, area, or court surface" value="<?php echo htmlspecialchars($search); ?>" aria-label="Search venues">

                <?php if ($search != '' || $surface != '' || $price_tier != '' || $slot_time != '' || $live_only): ?>
                    <a href="player_home.php" class="pb-dir-clear" title="Clear all filters">&times;</a>
                <?php endif; ?>
            </section>

            <?php if ($mode === 'times'): ?>
                <section class="row g-2 align-items-end mb-3 p-3 rounded-3" style="background-color: #252322; border: 1px solid #383533;">
                    <article class="col-12 col-sm-4">
                        <section class="pb-search-field">
                            <label for="dirDate">Play Date</label>
                            <input type="date" id="dirDate" name="date" min="<?php echo date('Y-m-d'); ?>" value="<?php echo htmlspecialchars($play_date); ?>">
                        </section>
                    </article>

                    <article class="col-12 col-sm-5">
                        <section class="pb-search-field">
                            <label for="dirTime">Preferred Hour</label>
                            <select id="dirTime" name="time">
                                <option value="">Any playable hour (6:00 AM – 9:00 PM)</option>
                                <?php
                                for ($h = 6; $h <= 20; $h++):
                                    $val = sprintf("%02d:00:00", $h);
                                    $label = date("g:00 A", strtotime($val)) . " – " . date("g:00 A", strtotime(sprintf("%02d:00:00", $h + 1)));
                                ?>
                                    <option value="<?php echo $val; ?>" <?php if ($slot_time === $val) echo 'selected'; ?>>
                                        <?php echo $label; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </section>
                    </article>

                    <article class="col-12 col-sm-3">
                        <button type="submit" class="btn btn-picklebook w-100 py-3">Check availability</button>
                    </article>
                </section>
            <?php else: ?>
                <input type="hidden" name="date" value="<?php echo htmlspecialchars($play_date); ?>">
            <?php endif; ?>

            <footer class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-1" style="background: transparent;">
                <nav class="d-flex flex-wrap align-items-center gap-2" aria-label="Venue filters">
                    <!-- Price Dropdown Filter Pill -->
                    <article class="dropdown">
                        <button class="pb-dir-pill <?php echo ($price_tier != '') ? 'active' : ''; ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?php if ($price_tier != ''): ?>
                                <span class="pb-pill-check">&#10003;</span>
                            <?php endif; ?>
                            <span class="pb-pill-badge-icon">&#8369;</span>
                            <span>
                                <?php
                                if ($price_tier === 'under400') echo 'Under ₱400/hr';
                                elseif ($price_tier === '400to600') echo '₱400 – ₱600/hr';
                                elseif ($price_tier === 'above600') echo 'Above ₱600/hr';
                                else echo 'Price';
                                ?>
                            </span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-pb">
                            <li><a class="dropdown-item" href="<?php echo buildBrowseUrl(['price' => '']); ?>">All hourly rates</a></li>
                            <li><a class="dropdown-item" href="<?php echo buildBrowseUrl(['price' => 'under400']); ?>">Under &#8369;400 / hr</a></li>
                            <li><a class="dropdown-item" href="<?php echo buildBrowseUrl(['price' => '400to600']); ?>">&#8369;400 – &#8369;600 / hr</a></li>
                            <li><a class="dropdown-item" href="<?php echo buildBrowseUrl(['price' => 'above600']); ?>">Above &#8369;600 / hr</a></li>
                        </ul>
                    </article>

                    <!-- Interactive Live Booking Toggle Pill -->
                    <?php $next_live = $live_only ? '' : '1'; ?>
                    <a href="<?php echo buildBrowseUrl(['live' => $next_live]); ?>" class="pb-dir-pill <?php echo $live_only ? 'active' : ''; ?>">
                        <?php if ($live_only): ?>
                            <span class="pb-pill-check">&#10003;</span>
                        <?php endif; ?>
                        <span class="pb-pill-badge-icon">
                            <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                        </span>
                        <span>Live Booking</span>
                    </a>

                    <!-- Surface Filter Toggle Pills -->
                    <?php
                    $surfaces_list = ['Indoor Cushion', 'Indoor Acrylic', 'Outdoor Hardcourt'];
                    foreach ($surfaces_list as $s_opt):
                        $is_active_surf = ($surface === $s_opt);
                        $next_surf = $is_active_surf ? '' : $s_opt;
                    ?>
                        <a href="<?php echo buildBrowseUrl(['surface' => $next_surf]); ?>" class="pb-dir-pill <?php echo $is_active_surf ? 'active' : ''; ?>">
                            <?php if ($is_active_surf): ?>
                                <span class="pb-pill-check">&#10003;</span>
                            <?php endif; ?>
                            <span class="pb-pill-badge-icon">&#9679;</span>
                            <span><?php echo htmlspecialchars($s_opt); ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <span class="small fw-medium d-inline-flex align-items-center gap-2" style="color: #9D978E;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                    <span><?php echo $total_results . ($total_results === 1 ? ' result' : ' results'); ?></span>
                </span>
            </footer>
        </form>
    </section>
</section>

<!-- Primary Venyu-Style Bookable Venues Band -->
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
                <?php echo count($bookable_venues) . (count($bookable_venues) === 1 ? ' result' : ' results'); ?>
            </span>
        </header>

        <section class="row g-4">
            <?php if (count($bookable_venues) > 0): ?>
                <?php foreach ($bookable_venues as $v):
                    $vid = $v['VENUE_ID'];
                    $court_count = (int)$v['total_courts'];
                    $surfaces = isset($venue_surfaces[$vid]) ? $venue_surfaces[$vid] : ['Pickleball'];
                    $book_url = $is_player
                        ? "book_court.php?venue_id=" . $vid . "&date=" . urlencode($play_date)
                        : "login.php";
                ?>
                    <article class="col-12 col-md-6 col-lg-4">
                        <section class="pb-venue-card h-100 d-flex flex-column">
                            <figure class="pb-venue-media mb-0">
                                <?php if (!empty($v['photo_path'])): ?>
                                    <img src="<?php echo htmlspecialchars($v['photo_path']); ?>" alt="<?php echo htmlspecialchars($v['venue_name']); ?>">
                                <?php else: ?>
                                    <img src="images/picklebook-logo.jpg" alt="<?php echo htmlspecialchars($v['venue_name']); ?>" style="object-fit: contain; padding: 28px;">
                                <?php endif; ?>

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
                                    <?php echo $court_count . ($court_count === 1 ? ' Court' : ' Courts'); ?>
                                </span>
                            </figure>

                            <section class="pb-venue-body d-flex flex-column flex-grow-1">
                                <h3 class="pb-venue-title mb-1"><?php echo htmlspecialchars($v['venue_name']); ?></h3>

                                <p class="pb-venue-loc mb-2">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                                        <circle cx="12" cy="10" r="3"></circle>
                                    </svg>
                                    <span><?php echo htmlspecialchars($v['city']); ?></span>
                                </p>

                                <p class="pb-venue-desc mb-3">
                                    <?php
                                    echo !empty($v['address_line'])
                                        ? htmlspecialchars($v['address_line'])
                                        : 'Verified pickleball facility with real-time hourly court reservations.';
                                    ?>
                                </p>

                                <p class="pb-venue-meta mb-3">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                                        <line x1="12" y1="3" x2="12" y2="21"></line>
                                    </svg>
                                    <span><?php echo $court_count; ?> playable <?php echo $court_count === 1 ? 'court' : 'courts'; ?> &bull; 6:00 AM – 9:00 PM</span>
                                </p>

                                <nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Court surfaces">
                                    <?php foreach ($surfaces as $s_tag): ?>
                                        <span class="pb-surface-pill">
                                            <span class="pb-media-dot"></span>
                                            <span><?php echo htmlspecialchars($s_tag); ?></span>
                                        </span>
                                    <?php endforeach; ?>
                                </nav>

                                <footer class="pb-venue-footer mt-auto">
                                    <span class="small" style="color: #ACA69C;">
                                        From <strong class="text-light">&#8369;<?php echo number_format($v['min_rate'], 0); ?></strong>/hour
                                    </span>

                                    <a href="<?php echo $book_url; ?>" class="pb-view-link">
                                        <span>View venue</span>
                                        <span aria-hidden="true">&rarr;</span>
                                    </a>
                                </footer>
                            </section>
                        </section>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <article class="col-12">
                    <section class="pb-feature-card text-center py-5">
                        <h3 class="h5 fw-bold mb-2">No matching bookable venues</h3>
                        <p class="pb-subcopy small mb-3">Try clearing one of your surface, price, or time filters to view all active courts.</p>
                        <a href="player_home.php" class="btn btn-picklebook">Reset all filters</a>
                    </section>
                </article>
            <?php endif; ?>
        </section>
    </section>
</section>

<!-- Secondary Venyu-Style Directory Section ("More places to explore") -->
<?php if (!$live_only): ?>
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
                    <?php echo count($other_venues) > 0 ? count($other_venues) . (count($other_venues) === 1 ? ' result' : ' results') : '3 surfaces'; ?>
                </span>
            </header>

            <?php if (count($other_venues) > 0): ?>
                <section class="row g-4">
                    <?php foreach ($other_venues as $ov): ?>
                        <article class="col-12 col-md-6 col-lg-4">
                            <section class="pb-venue-card h-100 d-flex flex-column">
                                <figure class="pb-venue-media mb-0">
                                    <?php if (!empty($ov['photo_path'])): ?>
                                        <img src="<?php echo htmlspecialchars($ov['photo_path']); ?>" alt="<?php echo htmlspecialchars($ov['venue_name']); ?>">
                                    <?php else: ?>
                                        <img src="images/picklebook-logo.jpg" alt="<?php echo htmlspecialchars($ov['venue_name']); ?>" style="object-fit: contain; padding: 28px;">
                                    <?php endif; ?>

                                    <span class="pb-media-status">
                                        <span class="pb-media-status-icon" style="background-color: #6B655E;">&#9679;</span>
                                        <span>Venue</span>
                                    </span>
                                </figure>

                                <section class="pb-venue-body d-flex flex-column flex-grow-1">
                                    <h3 class="pb-venue-title mb-1"><?php echo htmlspecialchars($ov['venue_name']); ?></h3>
                                    <p class="pb-venue-loc mb-2">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                                            <circle cx="12" cy="10" r="3"></circle>
                                        </svg>
                                        <span><?php echo htmlspecialchars($ov['city']); ?></span>
                                    </p>
                                    <p class="pb-venue-desc mb-4">
                                        <?php echo !empty($ov['address_line']) ? htmlspecialchars($ov['address_line']) : 'Court schedules coming soon on PickleBook.'; ?>
                                    </p>

                                    <footer class="pb-venue-footer mt-auto">
                                        <span class="small" style="color: #9D978E;">Courts publishing soon</span>
                                        <span class="pb-chip-pill">Upcoming</span>
                                    </footer>
                                </section>
                            </section>
                        </article>
                    <?php endforeach; ?>
                </section>
            <?php else: ?>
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
                                <a href="<?php echo buildBrowseUrl(['surface' => 'Indoor Cushion']); ?>" class="pb-view-link">Browse Indoor Cushion &rarr;</a>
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
                                <a href="<?php echo buildBrowseUrl(['surface' => 'Indoor Acrylic']); ?>" class="pb-view-link">Browse Indoor Acrylic &rarr;</a>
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
                                <a href="<?php echo $is_manager ? 'admin.php' : 'register.php?role=manager'; ?>" class="pb-view-link">
                                    <?php echo $is_manager ? 'Manage venue' : 'Create venue'; ?> &rarr;
                                </a>
                            </footer>
                        </section>
                    </article>
                </section>
            <?php endif; ?>
        </section>
    </section>
<?php endif; ?>

<?php include 'footer.php'; ?>