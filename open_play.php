<?php
include 'connect.php';

$is_player = (isset($_SESSION['account_id']) && $_SESSION['role'] === 'player');
$current_account_id = isset($_SESSION['account_id']) ? (int)$_SESSION['account_id'] : 0;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$skill_filter = isset($_GET['skill']) ? trim($_GET['skill']) : '';
$venue_filter = isset($_GET['venue_id']) ? (int)$_GET['venue_id'] : 0;
$date_filter = isset($_GET['date_cat']) ? trim($_GET['date_cat']) : '';

$alert_type = '';
$alert_msg = '';

// Handle Join Open Play Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['join_openplay'])) {
    if (!$is_player) {
        header("Location: login.php");
        exit;
    }

    $openplay_id = isset($_POST['openplay_id']) ? (int)$_POST['openplay_id'] : 0;
    $slots_req = isset($_POST['slots_reserved']) ? (int)$_POST['slots_reserved'] : 1;
    if ($slots_req < 1) {
        $slots_req = 1;
    }

    $res_op_chk = sqlsrv_query(
        $connected,
        "SELECT OP.*, V.venue_name,
                ISNULL((SELECT SUM(R.slots_reserved) FROM OPEN_PLAY_ROSTER R WHERE R.OPENPLAY_ID = OP.OPENPLAY_ID), 0) AS taken_slots
         FROM OPEN_PLAYS OP
         JOIN VENUES V ON OP.VENUE_ID = V.VENUE_ID
         WHERE OP.OPENPLAY_ID = $openplay_id"
    );
    $op_row = ($res_op_chk) ? sqlsrv_fetch_array($res_op_chk, SQLSRV_FETCH_ASSOC) : null;

    if (!$op_row) {
        $alert_type = 'danger';
        $alert_msg = 'Open Play session not found.';
    } else {
        $remaining = (int)$op_row['max_slots'] - (int)$op_row['taken_slots'];
        if ($slots_req > $remaining) {
            $alert_type = 'warning';
            $alert_msg = "Only $remaining spot(s) remaining for " . htmlspecialchars($op_row['title']) . ".";
        } else {
            $res_existing = sqlsrv_query(
                $connected,
                "SELECT ROSTER_ID, slots_reserved
                 FROM OPEN_PLAY_ROSTER
                 WHERE OPENPLAY_ID = $openplay_id
                   AND ACCOUNT_ID = $current_account_id"
            );
            $existing_spot = ($res_existing) ? sqlsrv_fetch_array($res_existing, SQLSRV_FETCH_ASSOC) : null;

            if ($existing_spot) {
                $rid = (int)$existing_spot['ROSTER_ID'];
                $new_total = (int)$existing_spot['slots_reserved'] + $slots_req;
                $sql_save = "UPDATE OPEN_PLAY_ROSTER
                             SET slots_reserved = $new_total, date_joined = GETDATE()
                             WHERE ROSTER_ID = $rid";
            } else {
                $sql_save = "INSERT INTO OPEN_PLAY_ROSTER (OPENPLAY_ID, ACCOUNT_ID, slots_reserved)
                             VALUES ($openplay_id, $current_account_id, $slots_req)";
            }

            if (sqlsrv_query($connected, $sql_save)) {
                $alert_type = 'success';
                $alert_msg = "Reserved $slots_req spot(s) for " . htmlspecialchars($op_row['title']) . " at " . htmlspecialchars($op_row['venue_name']) . ".";
            } else {
                $alert_type = 'danger';
                $alert_msg = "Could not join Open Play session.";
            }
        }
    }
}

// Handle Direct Leave Open Play Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['leave_openplay'])) {
    if (!$is_player) {
        header("Location: login.php");
        exit;
    }

    $openplay_id = isset($_POST['openplay_id']) ? (int)$_POST['openplay_id'] : 0;
    $sql_leave = "DELETE FROM OPEN_PLAY_ROSTER WHERE OPENPLAY_ID = $openplay_id AND ACCOUNT_ID = $current_account_id";
    if (sqlsrv_query($connected, $sql_leave)) {
        $alert_type = 'info';
        $alert_msg = 'You left the Open Play roster and your reserved spot(s) were released.';
    } else {
        $alert_type = 'danger';
        $alert_msg = 'Could not remove your roster entry.';
    }
}

// Fetch venues list for Venue categorization dropdown
$all_venues = [];
$res_vlist = sqlsrv_query($connected, "SELECT DISTINCT V.VENUE_ID, V.venue_name FROM VENUES V JOIN OPEN_PLAYS OP ON V.VENUE_ID = OP.VENUE_ID ORDER BY V.venue_name ASC");
while ($res_vlist && $vr = sqlsrv_fetch_array($res_vlist, SQLSRV_FETCH_ASSOC)) {
    $all_venues[] = $vr;
}

// Build filter conditions
$conditions = [];
if ($search !== '') {
    $safe_search = str_replace("'", "''", $search);
    $conditions[] = "(OP.title LIKE '%$safe_search%' OR V.venue_name LIKE '%$safe_search%' OR V.city LIKE '%$safe_search%' OR OP.skill_level LIKE '%$safe_search%')";
}
if ($skill_filter !== '') {
    $safe_skill = str_replace("'", "''", $skill_filter);
    $conditions[] = "OP.skill_level = '$safe_skill'";
}
if ($venue_filter > 0) {
    $conditions[] = "OP.VENUE_ID = $venue_filter";
}
if ($date_filter === 'today') {
    $conditions[] = "CAST(OP.play_date AS DATE) = CAST(GETDATE() AS DATE)";
} elseif ($date_filter === 'week') {
    $conditions[] = "CAST(OP.play_date AS DATE) BETWEEN CAST(GETDATE() AS DATE) AND DATEADD(day, 7, CAST(GETDATE() AS DATE))";
} elseif ($date_filter === 'upcoming') {
    $conditions[] = "CAST(OP.play_date AS DATE) >= CAST(GETDATE() AS DATE)";
}

$where_clause = (count($conditions) > 0) ? "WHERE " . implode(" AND ", $conditions) : "";

// Fetch Open Play sessions
$sessions = [];
$sql_sessions = "SELECT OP.*, V.venue_name, V.city, V.photo_path
                 FROM OPEN_PLAYS OP
                 JOIN VENUES V ON OP.VENUE_ID = V.VENUE_ID
                 $where_clause
                 ORDER BY OP.play_date ASC, OP.start_time ASC";
$res_sessions = sqlsrv_query($connected, $sql_sessions);
while ($res_sessions && $row = sqlsrv_fetch_array($res_sessions, SQLSRV_FETCH_ASSOC)) {
    $sessions[] = $row;
}

// Fetch Confirmed Roster Players mapped by OPENPLAY_ID
$roster_map = [];
$slots_taken_map = [];
$my_slots_map = [];

$sql_roster_all = "SELECT R.OPENPLAY_ID, R.ACCOUNT_ID, R.slots_reserved, P.first_name, P.last_name
                   FROM OPEN_PLAY_ROSTER R
                   LEFT JOIN PROFILES P ON R.ACCOUNT_ID = P.ACCOUNT_ID
                   ORDER BY R.ROSTER_ID ASC";
$res_roster_all = sqlsrv_query($connected, $sql_roster_all);
while ($res_roster_all && $r = sqlsrv_fetch_array($res_roster_all, SQLSRV_FETCH_ASSOC)) {
    $opid = (int)$r['OPENPLAY_ID'];
    $aid = (int)$r['ACCOUNT_ID'];
    $cnt = (int)$r['slots_reserved'];

    if (!isset($slots_taken_map[$opid])) {
        $slots_taken_map[$opid] = 0;
    }
    $slots_taken_map[$opid] += $cnt;

    if ($aid === $current_account_id) {
        if (!isset($my_slots_map[$opid])) {
            $my_slots_map[$opid] = 0;
        }
        $my_slots_map[$opid] += $cnt;
    }

    $full_name = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
    if ($full_name === '') {
        $full_name = 'Player #' . $aid;
    }

    $roster_map[$opid][] = [
        'name' => $full_name,
        'slots' => $cnt,
        'is_me' => ($aid === $current_account_id)
    ];
}

function buildOpenPlayUrl($overrides = []) {
    $params = [
        'search' => isset($_GET['search']) ? trim($_GET['search']) : '',
        'skill' => isset($_GET['skill']) ? trim($_GET['skill']) : '',
        'venue_id' => isset($_GET['venue_id']) ? (int)$_GET['venue_id'] : 0,
        'date_cat' => isset($_GET['date_cat']) ? trim($_GET['date_cat']) : '',
    ];
    foreach ($overrides as $k => $v) {
        $params[$k] = $v;
    }
    $clean = [];
    foreach ($params as $k => $v) {
        if ($v !== '' && $v !== 0) {
            $clean[$k] = $v;
        }
    }
    return 'open_play.php' . (count($clean) > 0 ? '?' . http_build_query($clean) : '');
}

$pagetitle = "Open Play Sessions | PickleBook";
include 'header.php';
?>

<style>
.pb-op-card {
    background-color: #242221 !important;
    border: 1px solid #363331 !important;
    border-radius: 20px;
    padding: 24px;
    transition: transform 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
}

.pb-op-card:hover {
    transform: translateY(-2px);
    border-color: #4D4845 !important;
    box-shadow: 0 16px 36px rgba(0, 0, 0, 0.3);
}

.pb-op-roster-box {
    background-color: #1B1918 !important;
    border: 1px solid #322F2D !important;
    border-radius: 14px;
    padding: 16px 18px;
}

.pb-op-select {
    background-color: #181615 !important;
    border: 1px solid #3A3735 !important;
    border-radius: 12px !important;
    color: #F4F2EC !important;
    font-size: 0.88rem;
    font-weight: 600;
    padding: 10px 14px;
    color-scheme: dark;
}

.pb-op-select:focus {
    border-color: #DD2E28 !important;
    box-shadow: none !important;
}

.pb-op-select option {
    background-color: #211F1E;
    color: #F4F2EC;
}

.pb-player-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 11px;
    border-radius: 999px;
    background-color: #262422;
    border: 1px solid #3A3735;
    color: #E6E2D8;
    font-size: 0.78rem;
    font-weight: 600;
}

.pb-player-chip.me {
    background-color: rgba(221, 46, 40, 0.16);
    border-color: rgba(221, 46, 40, 0.45);
    color: #FF8A85;
}

.pb-btn-leave {
    background-color: rgba(221, 46, 40, 0.14);
    border: 1px solid rgba(221, 46, 40, 0.45);
    color: #FF8A85;
    border-radius: 12px;
    font-weight: 700;
    font-size: 0.88rem;
    transition: all 0.2s ease;
}

.pb-btn-leave:hover {
    background-color: #DD2E28;
    color: #FFFFFF;
}
</style>

<section class="pb-dir-header">
    <section class="container">
        <header class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <article>
                <span class="pb-eyebrow mb-2">COMMUNITY QUEUE</span>
                <h1 class="display-5 fw-bold mb-2">Open Play Sessions</h1>
                <p class="pb-subcopy mb-0">
                    Filter sessions by venue or date, inspect live player rosters, and join or leave paddle rotations.
                </p>
            </article>

            <a href="<?php echo $is_player ? 'my_bookings.php' : 'player_home.php'; ?>" class="pb-btn-ghost-pill">
                <span><?php echo $is_player ? 'View My bookings' : 'Browse courts'; ?></span>
                <span aria-hidden="true">&rarr;</span>
            </a>
        </header>

        <!-- Search, Venue, Date & Skill Categorization Console -->
        <form method="GET" action="open_play.php" class="pb-dir-console">
            <input type="hidden" name="skill" value="<?php echo htmlspecialchars($skill_filter); ?>">

            <section class="row g-2 mb-3">
                <article class="col-12 col-lg-5">
                    <section class="pb-dir-searchbar h-100">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="#8A847C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <input type="text" name="search" placeholder="Search session title or city" value="<?php echo htmlspecialchars($search); ?>">
                    </section>
                </article>

                <article class="col-12 col-sm-6 col-lg-3">
                    <select name="venue_id" class="form-select pb-op-select h-100" onchange="this.form.submit()" aria-label="Filter by Venue">
                        <option value="0">All Venues</option>
                        <?php foreach ($all_venues as $vn): ?>
                            <option value="<?php echo (int)$vn['VENUE_ID']; ?>" <?php echo ($venue_filter === (int)$vn['VENUE_ID']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($vn['venue_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </article>

                <article class="col-12 col-sm-6 col-lg-2">
                    <select name="date_cat" class="form-select pb-op-select h-100" onchange="this.form.submit()" aria-label="Categorize by Date">
                        <option value="" <?php echo ($date_filter === '') ? 'selected' : ''; ?>>All Dates</option>
                        <option value="today" <?php echo ($date_filter === 'today') ? 'selected' : ''; ?>>Today</option>
                        <option value="week" <?php echo ($date_filter === 'week') ? 'selected' : ''; ?>>Next 7 Days</option>
                        <option value="upcoming" <?php echo ($date_filter === 'upcoming') ? 'selected' : ''; ?>>Upcoming Only</option>
                    </select>
                </article>

                <article class="col-12 col-lg-2">
                    <button type="submit" class="btn btn-picklebook w-100 h-100 py-2">Filter</button>
                </article>
            </section>

            <footer class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-1" style="background: transparent;">
                <nav class="d-flex flex-wrap align-items-center gap-2" aria-label="Skill level filters">
                    <?php
                    $skills = ['All Levels', 'Beginner', 'Intermediate', 'Advanced'];
                    foreach ($skills as $sk):
                        $is_active = ($skill_filter === $sk);
                        $next_sk = $is_active ? '' : $sk;
                    ?>
                        <a href="<?php echo buildOpenPlayUrl(['skill' => $next_sk]); ?>" class="pb-dir-pill <?php echo $is_active ? 'active' : ''; ?>">
                            <?php if ($is_active): ?>
                                <span class="pb-pill-check">&#10003;</span>
                            <?php endif; ?>
                            <span class="pb-pill-badge-icon">&#9679;</span>
                            <span><?php echo htmlspecialchars($sk); ?></span>
                        </a>
                    <?php endforeach; ?>

                    <?php if ($search !== '' || $skill_filter !== '' || $venue_filter > 0 || $date_filter !== ''): ?>
                        <a href="open_play.php" class="small text-decoration-none ms-2" style="color: #FF8A85;">Reset all</a>
                    <?php endif; ?>
                </nav>

                <span class="small fw-medium" style="color: #9D978E;">
                    <?php echo count($sessions) . (count($sessions) === 1 ? ' session' : ' sessions'); ?>
                </span>
            </footer>
        </form>
    </section>
</section>

<section class="pb-dark-band">
    <section class="container">
        <?php if ($alert_msg !== ''): ?>
            <section class="alert alert-<?php echo $alert_type; ?> d-flex flex-wrap justify-content-between align-items-center gap-3 rounded-4 mb-4" role="alert">
                <span><?php echo $alert_msg; ?></span>
                <?php if ($alert_type === 'success'): ?>
                    <a href="my_bookings.php" class="btn btn-sm btn-picklebook">View My bookings</a>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if (count($sessions) > 0): ?>
            <section class="row g-4">
                <?php foreach ($sessions as $op):
                    $opid = (int)$op['OPENPLAY_ID'];
                    $max_slots = (int)$op['max_slots'];
                    $taken = isset($slots_taken_map[$opid]) ? $slots_taken_map[$opid] : 0;
                    $remaining = max(0, $max_slots - $taken);
                    $my_spots = isset($my_slots_map[$opid]) ? $my_slots_map[$opid] : 0;
                    $roster_list = isset($roster_map[$opid]) ? $roster_map[$opid] : [];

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

                    $price = (float)$op['price'];
                    $max_selectable = min(4, $remaining);
                ?>
                    <article class="col-12 col-lg-6">
                        <section class="pb-op-card h-100 d-flex flex-column">
                            <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <nav class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="pb-surface-pill">
                                        <span class="pb-media-dot"></span>
                                        <span><?php echo htmlspecialchars($op['skill_level']); ?></span>
                                    </span>

                                    <?php if ($my_spots > 0): ?>
                                        <span class="badge rounded-pill" style="background-color: rgba(34, 197, 94, 0.16); color: #4ADE80; border: 1px solid rgba(34, 197, 94, 0.35);">
                                            You reserved <?php echo $my_spots; ?> spot<?php echo $my_spots === 1 ? '' : 's'; ?>
                                        </span>
                                    <?php endif; ?>
                                </nav>

                                <span class="pb-count-pill">
                                    &#8369;<?php echo number_format($price, 2); ?> / player
                                </span>
                            </header>

                            <h3 class="h4 fw-bold text-light mb-1"><?php echo htmlspecialchars($op['title']); ?></h3>

                            <p class="pb-venue-loc mb-3">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#DD2E28" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path>
                                    <circle cx="12" cy="10" r="3"></circle>
                                </svg>
                                <span><?php echo htmlspecialchars($op['venue_name']); ?> &bull; <?php echo htmlspecialchars($op['city']); ?></span>
                            </p>

                            <p class="small fw-semibold mb-3 d-flex flex-wrap align-items-center gap-2" style="color: #D8D3C8;">
                                <span>Date: <?php echo htmlspecialchars($date_str); ?></span>
                                <span style="color: #6B655E;">&bull;</span>
                                <span><?php echo $st_label . ' – ' . $et_label; ?></span>
                                <span style="color: #6B655E;">&bull;</span>
                                <span style="color: <?php echo ($remaining > 0) ? '#4ADE80' : '#FF7B76'; ?>;">
                                    Spots: <?php echo $taken . ' / ' . $max_slots; ?>
                                </span>
                            </p>

                            <!-- Confirmed Player Roster -->
                            <section class="pb-op-roster-box mb-4 flex-grow-1">
                                <header class="d-flex justify-content-between align-items-center mb-2">
                                    <h4 class="small fw-bold text-light mb-0" style="font-family: 'Inter', Arial, sans-serif;">Confirmed Player Roster</h4>
                                    <span class="small" style="color: #8A847C;"><?php echo $remaining; ?> left</span>
                                </header>

                                <?php if (count($roster_list) > 0): ?>
                                    <nav class="d-flex flex-wrap gap-2 mt-2">
                                        <?php foreach ($roster_list as $p_item): ?>
                                            <span class="pb-player-chip <?php echo $p_item['is_me'] ? 'me' : ''; ?>">
                                                <span><?php echo htmlspecialchars($p_item['name']); ?></span>
                                                <?php if ($p_item['slots'] > 1): ?>
                                                    <span style="opacity: 0.8;">(+<?php echo $p_item['slots'] - 1; ?>)</span>
                                                <?php endif; ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </nav>
                                <?php else: ?>
                                    <p class="small mb-0" style="color: #8A847C;">
                                        No players on the roster yet. Be the first to join!
                                    </p>
                                <?php endif; ?>
                            </section>

                            <!-- Join / Leave Actions Footer -->
                            <footer class="mt-auto d-flex flex-column gap-2" style="background: transparent;">
                                <?php if ($is_player): ?>
                                    <?php if ($remaining > 0): ?>
                                        <form method="POST" action="open_play.php" class="row g-2 align-items-center" onsubmit="return confirm('Join <?php echo htmlspecialchars($op['title'], ENT_QUOTES); ?>?');">
                                            <input type="hidden" name="openplay_id" value="<?php echo $opid; ?>">

                                            <article class="col-5 col-sm-4">
                                                <select name="slots_reserved" class="form-select pb-op-select" aria-label="Number of players">
                                                    <?php for ($s = 1; $s <= $max_selectable; $s++): ?>
                                                        <option value="<?php echo $s; ?>"><?php echo $s; ?> Player(s)</option>
                                                    <?php endfor; ?>
                                                </select>
                                            </article>

                                            <article class="col-7 col-sm-8">
                                                <button type="submit" name="join_openplay" class="btn btn-picklebook w-100 py-2">
                                                    <?php echo ($my_spots > 0) ? 'Add More Spots' : 'Join Open Play'; ?>
                                                </button>
                                            </article>
                                        </form>
                                    <?php else: ?>
                                        <button type="button" class="btn w-100 py-2" disabled style="background-color: #2A2726; border: 1px solid #3D3A37; color: #8A847C; border-radius: 12px; font-weight: 600;">
                                            Session Full
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($my_spots > 0): ?>
                                        <form method="POST" action="open_play.php" onsubmit="return confirm('Leave this Open Play session and release your <?php echo $my_spots; ?> spot(s)?');">
                                            <input type="hidden" name="openplay_id" value="<?php echo $opid; ?>">
                                            <button type="submit" name="leave_openplay" class="btn pb-btn-leave w-100 py-2">
                                                Leave Open Play (Release <?php echo $my_spots; ?> spot<?php echo $my_spots === 1 ? '' : 's'; ?>)
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <a href="login.php" class="btn btn-picklebook w-100 py-2">Sign in to Join Open Play</a>
                                <?php endif; ?>
                            </footer>
                        </section>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php else: ?>
            <section class="pb-feature-card text-center py-5">
                <h3 class="h5 fw-bold mb-2">No Open Play sessions found</h3>
                <p class="pb-subcopy small mb-3">Try clearing your venue, date, or skill filters.</p>
                <a href="open_play.php" class="btn btn-picklebook">Reset filters</a>
            </section>
        <?php endif; ?>
    </section>
</section>

<?php include 'footer.php'; ?>