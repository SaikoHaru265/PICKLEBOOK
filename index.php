<?php
include 'connect.php';

$is_player = (isset($_SESSION['account_id']) && $_SESSION['role'] === 'player');
$is_manager = (isset($_SESSION['account_id']) && $_SESSION['role'] === 'manager');

// Fetch The Pickle Yard Dasmariñas photo for the right-side hero card
$hero_photo = '';
$hero_venue_name = 'The Pickle Yard Dasmariñas';
$res_hero_photo = sqlsrv_query(
    $connected,
    "SELECT TOP 1 venue_name, photo_path
     FROM VENUES
     WHERE venue_name LIKE '%Pickle Yard%'
       AND photo_path IS NOT NULL
       AND photo_path <> ''"
);
if ($res_hero_photo && $hp = sqlsrv_fetch_array($res_hero_photo, SQLSRV_FETCH_ASSOC)) {
    $hero_photo = $hp['photo_path'];
    $hero_venue_name = $hp['venue_name'];
} else {
    $res_fallback_photo = sqlsrv_query(
        $connected,
        "SELECT TOP 1 venue_name, photo_path
         FROM VENUES
         WHERE photo_path IS NOT NULL
           AND photo_path <> ''
         ORDER BY VENUE_ID ASC"
    );
    if ($res_fallback_photo && $hp2 = sqlsrv_fetch_array($res_fallback_photo, SQLSRV_FETCH_ASSOC)) {
        $hero_photo = $hp2['photo_path'];
        $hero_venue_name = $hp2['venue_name'];
    }
}

// Map distinct court surfaces per venue
$venue_surfaces = [];
$res_surf = sqlsrv_query($connected, "SELECT DISTINCT VENUE_ID, court_type FROM COURTS WHERE court_type IS NOT NULL AND court_type <> ''");
while ($res_surf && $sr = sqlsrv_fetch_array($res_surf, SQLSRV_FETCH_ASSOC)) {
    $venue_surfaces[(int)$sr['VENUE_ID']][] = $sr['court_type'];
}

// Fetch featured bookable venues
$featured_venues = [];
$sql_featured = "SELECT TOP 3 V.VENUE_ID, V.venue_name, V.city, V.address_line, V.photo_path,
                        COUNT(C.COURT_ID) AS total_courts,
                        MIN(C.price_per_hour) AS min_rate
                 FROM VENUES V
                 JOIN COURTS C ON V.VENUE_ID = C.VENUE_ID
                 GROUP BY V.VENUE_ID, V.venue_name, V.city, V.address_line, V.photo_path
                 ORDER BY V.VENUE_ID DESC";
$res_featured = sqlsrv_query($connected, $sql_featured);
while ($res_featured && $row = sqlsrv_fetch_array($res_featured, SQLSRV_FETCH_ASSOC)) {
    $featured_venues[] = $row;
}

// Fetch upcoming Open Play sessions
$open_plays = [];
$sql_openplays = "SELECT TOP 4 OP.OPENPLAY_ID, OP.title, OP.skill_level, OP.play_date, OP.start_time, OP.end_time, OP.max_slots, OP.price,
                         V.venue_name, V.city,
                         ISNULL((SELECT SUM(R.slots_reserved) FROM OPEN_PLAY_ROSTER R WHERE R.OPENPLAY_ID = OP.OPENPLAY_ID), 0) AS taken_slots
                  FROM OPEN_PLAYS OP
                  JOIN VENUES V ON OP.VENUE_ID = V.VENUE_ID
                  ORDER BY OP.play_date ASC, OP.start_time ASC";
$res_openplays = sqlsrv_query($connected, $sql_openplays);
while ($res_openplays && $op = sqlsrv_fetch_array($res_openplays, SQLSRV_FETCH_ASSOC)) {
    $open_plays[] = $op;
}

$pagetitle = "PickleBook | Find, Book & Play Pickleball Courts";
include 'header.php';
?>

<!-- Hero Band -->
<section class="pb-hero-band">
    <span class="pb-ring-left" aria-hidden="true"></span>
    <span class="pb-ring-right-sm" aria-hidden="true"></span>
    <span class="pb-ring-right-lg" aria-hidden="true"></span>

    <section class="container position-relative" style="z-index: 2;">
        <section class="row g-4 g-lg-5 align-items-center">
            <!-- Left Side -->
            <article class="col-12 col-lg-6">
                <span class="pb-eyebrow mb-3">FIND. BOOK. PLAY.</span>
                <h1 class="display-4 fw-bold mb-3">Book the court, join the rotation, and keep the rally going.</h1>
                <p class="pb-subcopy mb-4">
                    PickleBook brings verified pickleball courts, live hourly availability, and community open play rosters into one calm workflow for players and venue owners.
                </p>

                <form method="GET" action="player_home.php" class="pb-dir-console">
                    <section class="row g-2 mb-2">
                        <article class="col-12 col-sm-6">
                            <section class="pb-search-field">
                                <label for="heroSurface">COURT SURFACE</label>
                                <select id="heroSurface" name="surface">
                                    <option value="">All Pickleball Courts</option>
                                    <option value="Indoor Acrylic">Indoor Acrylic</option>
                                    <option value="Indoor Cushion">Indoor Cushion</option>
                                    <option value="Outdoor Hardcourt">Outdoor Hardcourt</option>
                                </select>
                            </section>
                        </article>

                        <article class="col-12 col-sm-6">
                            <section class="pb-search-field">
                                <label for="heroDate">DATE</label>
                                <input type="date" id="heroDate" name="date" min="<?php echo date('Y-m-d'); ?>" value="<?php echo date('Y-m-d'); ?>">
                            </section>
                        </article>
                    </section>

                    <section class="row g-2 mb-3 align-items-stretch">
                        <article class="col-12 col-sm-7">
                            <section class="pb-search-field h-100">
                                <label for="heroArea">AREA OR VENUE</label>
                                <input type="text" id="heroArea" name="search" placeholder="e.g. Dasmariñas City">
                            </section>
                        </article>

                        <article class="col-12 col-sm-5">
                            <button type="submit" class="btn btn-picklebook w-100 h-100 py-3">Find courts</button>
                        </article>
                    </section>

                    <nav class="d-flex flex-wrap gap-2" aria-label="Quick filters">
                        <a href="player_home.php?surface=Indoor+Acrylic" class="pb-chip text-decoration-none" style="padding: 7px 15px; border-radius: 999px; background-color: #242221; border: 1px solid #383533; color: #D8D3C8; font-size: 0.82rem; font-weight: 500;">Indoor Acrylic</a>
                        <a href="player_home.php?surface=Indoor+Cushion" class="pb-chip text-decoration-none" style="padding: 7px 15px; border-radius: 999px; background-color: #242221; border: 1px solid #383533; color: #D8D3C8; font-size: 0.82rem; font-weight: 500;">Indoor Cushion</a>
                        <a href="<?php echo $is_player ? 'open_play.php' : '#openplay'; ?>" class="pb-chip text-decoration-none" style="padding: 7px 15px; border-radius: 999px; background-color: #242221; border: 1px solid #383533; color: #D8D3C8; font-size: 0.82rem; font-weight: 500;">Open Play</a>
                        <a href="player_home.php" class="pb-chip text-decoration-none" style="padding: 7px 15px; border-radius: 999px; background-color: #242221; border: 1px solid #383533; color: #D8D3C8; font-size: 0.82rem; font-weight: 500;">All Venues</a>
                    </nav>
                </form>
            </article>

            <!-- Right Side (Original Card Dimensions & Badges + Venue Photo) -->
            <article class="col-12 col-lg-6">
                <figure class="pb-hero-visual-card position-relative overflow-hidden mb-0" style="min-height: 415px; border-radius: 22px; background-color: #211F1E; border: 1px solid #353230; box-shadow: 0 22px 48px rgba(0, 0, 0, 0.32);">
                    <?php if ($hero_photo !== ''): ?>
                        <img src="<?php echo htmlspecialchars($hero_photo); ?>"
                             alt="<?php echo htmlspecialchars($hero_venue_name); ?>"
                             style="position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; object-position: center; z-index: 0;">
                        <span aria-hidden="true"
                              style="position: absolute; inset: 0; background: linear-gradient(180deg, rgba(20, 18, 17, 0.45) 0%, rgba(20, 18, 17, 0.08) 50%, rgba(20, 18, 17, 0.52) 100%); z-index: 1; pointer-events: none;"></span>
                    <?php endif; ?>

                    <article style="position: absolute; top: 22px; left: 22px; z-index: 2; background-color: rgba(31, 29, 28, 0.9); border: 1px solid #383533; border-radius: 14px; padding: 13px 18px;">
                        <span class="pb-eyebrow d-block mb-1" style="font-size: 0.68rem;">LIVE COURTS</span>
                        <strong class="text-light" style="font-size: 0.98rem;">Dasmari&#241;as &amp; Cavite</strong>
                    </article>

                    <article style="position: absolute; bottom: 22px; right: 22px; z-index: 2; background-color: rgba(31, 29, 28, 0.9); border: 1px solid #383533; border-radius: 14px; padding: 13px 18px;">
                        <span class="pb-eyebrow d-block mb-1" style="font-size: 0.68rem;">INSTANT BOOKING</span>
                        <strong class="text-light" style="font-size: 0.98rem;">Locked in 30 sec</strong>
                    </article>
                </figure>
            </article>
        </section>
    </section>
</section>

<!-- Featured Venues Band -->
<section class="pb-dark-band">
    <section class="container">
        <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <article>
                <span class="pb-eyebrow mb-2">FEATURED VENUES</span>
                <h2 class="h2 fw-bold mb-1">Courts ready for live booking</h2>
                <p class="pb-subcopy small mb-0">
                    Inspect published court surfaces, hourly pricing, and real-time slot availability.
                </p>
            </article>

            <a href="player_home.php" class="pb-view-link">
                <span>View full directory</span>
                <span aria-hidden="true">&rarr;</span>
            </a>
        </header>

        <section class="row g-4">
            <?php if (count($featured_venues) > 0): ?>
                <?php foreach ($featured_venues as $v):
                    $vid = (int)$v['VENUE_ID'];
                    $court_count = (int)$v['total_courts'];
                    $surfaces = isset($venue_surfaces[$vid]) ? $venue_surfaces[$vid] : ['Pickleball'];
                    $book_url = $is_player ? ("book_court.php?venue_id=" . $vid) : "login.php";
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
                                    <span class="pb-media-status-icon">&#9679;</span>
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
                                        From <strong class="text-light">&#8369;<?php echo number_format((float)$v['min_rate'], 0); ?></strong>/hour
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
                        <h3 class="h5 fw-bold mb-2">No venues published yet</h3>
                        <p class="pb-subcopy small mb-3">Check back soon or list your pickleball facility on PickleBook.</p>
                        <a href="register.php?role=manager" class="btn btn-picklebook">List your venue</a>
                    </section>
                </article>
            <?php endif; ?>
        </section>
    </section>
</section>

<!-- Upcoming Open Play Sessions Band -->
<section id="openplay" class="pb-dark-band-alt">
    <section class="container">
        <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <article>
                <span class="pb-eyebrow mb-2">COMMUNITY ROTATIONS</span>
                <h2 class="h2 fw-bold mb-1">Upcoming Open Play sessions</h2>
                <p class="pb-subcopy small mb-0">
                    Drop into hosted paddle-stack queues without needing a full four-player group.
                </p>
            </article>

            <a href="<?php echo $is_player ? 'open_play.php' : 'login.php'; ?>" class="pb-view-link">
                <span>All Open Play sessions</span>
                <span aria-hidden="true">&rarr;</span>
            </a>
        </header>

        <section class="row g-4">
            <?php if (count($open_plays) > 0): ?>
                <?php foreach ($open_plays as $op):
                    $taken = (int)$op['taken_slots'];
                    $max = (int)$op['max_slots'];
                    $left = max(0, $max - $taken);

                    $raw_date = $op['play_date'];
                    $date_str = ($raw_date instanceof DateTime)
                        ? $raw_date->format('M d, Y')
                        : date('M d, Y', strtotime((string)$raw_date));

                    $raw_st = $op['start_time'];
                    $st_24 = ($raw_st instanceof DateTime) ? $raw_st->format('H:i:s') : substr((string)$raw_st, 0, 8);
                    $st_label = date('g:i A', strtotime($st_24));

                    $raw_et = $op['end_time'];
                    $et_24 = ($raw_et instanceof DateTime) ? $raw_et->format('H:i:s') : substr((string)$raw_et, 0, 8);
                    $et_label = date('g:i A', strtotime($et_24));
                ?>
                    <article class="col-12 col-md-6">
                        <section class="pb-feature-card d-flex flex-column justify-content-between">
                            <section>
                                <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                    <span class="pb-surface-pill">
                                        <span class="pb-media-dot"></span>
                                        <span><?php echo htmlspecialchars($op['skill_level']); ?></span>
                                    </span>

                                    <span class="pb-count-pill">
                                        &#8369;<?php echo number_format((float)$op['price'], 0); ?> / player
                                    </span>
                                </header>

                                <h3 class="h4 fw-bold mb-1"><?php echo htmlspecialchars($op['title']); ?></h3>
                                <p class="pb-venue-loc mb-3">
                                    <span><?php echo htmlspecialchars($op['venue_name']); ?> &bull; <?php echo htmlspecialchars($op['city']); ?></span>
                                </p>

                                <p class="small mb-4" style="color: #ACA69C;">
                                    <strong class="text-light"><?php echo htmlspecialchars($date_str); ?></strong>
                                    &bull; <?php echo $st_label . ' – ' . $et_label; ?>
                                    &bull; <span style="color: <?php echo ($left > 0) ? '#4ADE80' : '#FF7B76'; ?>;"><?php echo $taken . ' / ' . $max; ?> spots filled</span>
                                </p>
                            </section>

                            <footer class="pb-venue-footer">
                                <span class="small" style="color: #9D978E;"><?php echo $left; ?> spot<?php echo $left === 1 ? '' : 's'; ?> left</span>
                                <a href="<?php echo $is_player ? 'open_play.php' : 'login.php'; ?>" class="pb-view-link">
                                    <span><?php echo $is_player ? 'Join roster' : 'Sign in to join'; ?></span>
                                    <span aria-hidden="true">&rarr;</span>
                                </a>
                            </footer>
                        </section>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <article class="col-12">
                    <section class="pb-feature-card text-center py-4">
                        <p class="pb-subcopy small mb-0">No upcoming Open Play rotations posted yet.</p>
                    </section>
                </article>
            <?php endif; ?>
        </section>
    </section>
</section>

<!-- FAQ Band -->
<section class="pb-dark-band">
    <section class="container">
        <header class="mb-4">
            <span class="pb-eyebrow mb-2">COMMON QUESTIONS</span>
            <h2 class="h2 fw-bold mb-1">How PickleBook works</h2>
        </header>

        <section class="d-flex flex-column gap-3">
            <details class="pb-feature-card p-4" open>
                <summary class="fw-bold text-light d-flex justify-content-between align-items-center" style="cursor: pointer; list-style: none;">
                    <span>How do hourly court reservations work?</span>
                    <span style="color: #FF5A54;">+</span>
                </summary>
                <p class="small mb-0 mt-3" style="color: #9D978E; line-height: 1.6;">
                    Choose a venue, select your play date, and click any open hour between 6:00 AM and 9:00 PM. Your slot is locked immediately in our live schedule so no one else can double-book that court hour.
                </p>
            </details>

            <details class="pb-feature-card p-4">
                <summary class="fw-bold text-light d-flex justify-content-between align-items-center" style="cursor: pointer; list-style: none;">
                    <span>What is an Open Play session?</span>
                    <span style="color: #FF5A54;">+</span>
                </summary>
                <p class="small mb-0 mt-3" style="color: #9D978E; line-height: 1.6;">
                    Open Play sessions are venue-hosted drop-in rotations grouped by skill level. You can reserve 1 to 4 spots on the live player roster and check who else is queued up before arriving.
                </p>
            </details>

            <details class="pb-feature-card p-4">
                <summary class="fw-bold text-light d-flex justify-content-between align-items-center" style="cursor: pointer; list-style: none;">
                    <span>How can venue managers list courts on PickleBook?</span>
                    <span style="color: #FF5A54;">+</span>
                </summary>
                <p class="small mb-0 mt-3" style="color: #9D978E; line-height: 1.6;">
                    Create a Venue Manager account to register your facility, publish individual courts and hourly rates, post Open Play schedules, and block hours for court maintenance.
                </p>
            </details>
        </section>
    </section>
</section>

<?php include 'footer.php'; ?>