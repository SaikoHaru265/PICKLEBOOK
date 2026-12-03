<?php
include 'connect.php';

if (!isset($_SESSION['account_id']) || $_SESSION['role'] !== 'player') {
    header("Location: login.php");
    exit;
}

$account_id = (int)$_SESSION['account_id'];
$player_full_name = trim(($_SESSION['first_name'] ?? '') . ' ' . ($_SESSION['last_name'] ?? ''));
if ($player_full_name === '') {
    $player_full_name = $_SESSION['username'] ?? 'Player #' . $account_id;
}

$alert_type = '';
$alert_msg = '';

// Handle Court Booking Cancellation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_booking'])) {
    $booking_id = isset($_POST['booking_id']) ? (int)$_POST['booking_id'] : 0;
    $sql_cancel = "UPDATE COURT_BOOKINGS
                   SET status = 'Cancelled'
                   WHERE BOOKING_ID = $booking_id
                     AND ACCOUNT_ID = $account_id";
    if (sqlsrv_query($connected, $sql_cancel)) {
        $alert_type = 'info';
        $alert_msg = 'Court reservation cancelled and time slot released.';
    } else {
        $alert_type = 'danger';
        $alert_msg = 'Could not cancel reservation.';
    }
}

// Handle Leave Open Play Roster
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['leave_roster'])) {
    $roster_id = isset($_POST['roster_id']) ? (int)$_POST['roster_id'] : 0;
    $sql_leave = "DELETE FROM OPEN_PLAY_ROSTER
                  WHERE ROSTER_ID = $roster_id
                    AND ACCOUNT_ID = $account_id";
    if (sqlsrv_query($connected, $sql_leave)) {
        $alert_type = 'info';
        $alert_msg = 'You left the Open Play session.';
    } else {
        $alert_type = 'danger';
        $alert_msg = 'Could not leave Open Play session.';
    }
}

$today_ymd = date('Y-m-d');

// Fetch All Court Bookings for Player and split into Upcoming vs Past Activity
$upcoming_courts = [];
$past_activities = [];

$sql_cb = "SELECT CB.BOOKING_ID, CB.booking_date, CB.start_time, CB.amount, CB.status, CB.date_booked,
                  C.court_name, C.court_type, C.price_per_hour,
                  V.venue_name, V.city
           FROM COURT_BOOKINGS CB
           JOIN COURTS C ON CB.COURT_ID = C.COURT_ID
           JOIN VENUES V ON C.VENUE_ID = V.VENUE_ID
           WHERE CB.ACCOUNT_ID = $account_id
           ORDER BY CB.booking_date DESC, CB.start_time DESC";
$res_cb = sqlsrv_query($connected, $sql_cb);
while ($res_cb && $row = sqlsrv_fetch_array($res_cb, SQLSRV_FETCH_ASSOC)) {
    $raw_bd = $row['booking_date'];
    $bd_ymd = ($raw_bd instanceof DateTime) ? $raw_bd->format('Y-m-d') : date('Y-m-d', strtotime((string)$raw_bd));
    $bd_label = ($raw_bd instanceof DateTime) ? $raw_bd->format('M d, Y') : date('M d, Y', strtotime((string)$raw_bd));

    $raw_st = $row['start_time'];
    $st_24 = ($raw_st instanceof DateTime) ? $raw_st->format('H:i:s') : substr((string)$raw_st, 0, 8);
    $st_ts = strtotime($st_24);
    $time_range = date('g:i A', $st_ts) . ' – ' . date('g:i A', strtotime('+1 hour', $st_ts));

    $booked_at = 'Recorded on PickleBook';
    if (!empty($row['date_booked'])) {
        $booked_at = ($row['date_booked'] instanceof DateTime)
            ? $row['date_booked']->format('M d, Y g:i A')
            : date('M d, Y g:i A', strtotime((string)$row['date_booked']));
    }

    $status = $row['status'] ?? 'Confirmed';
    $item = [
        'type' => 'Court Rental',
        'id' => (int)$row['BOOKING_ID'],
        'ref' => 'PB-CB-' . str_pad((string)$row['BOOKING_ID'], 4, '0', STR_PAD_LEFT),
        'venue' => $row['venue_name'],
        'city' => $row['city'],
        'title' => $row['court_name'] . ' (' . $row['court_type'] . ')',
        'date_ymd' => $bd_ymd,
        'date_label' => $bd_label,
        'time_range' => $time_range,
        'qty_label' => '1 Hour Private Court',
        'amount' => (float)$row['amount'],
        'status' => $status,
        'booked_at' => $booked_at
    ];

    if ($bd_ymd >= $today_ymd && strtolower($status) === 'confirmed') {
        $upcoming_courts[] = $item;
    } else {
        if ($bd_ymd < $today_ymd && strtolower($status) === 'confirmed') {
            $item['status'] = 'Completed';
        }
        $past_activities[] = $item;
    }
}

// Fetch All Open Play Entries for Player and split into Upcoming vs Past Activity
$upcoming_openplays = [];

$sql_op = "SELECT R.ROSTER_ID, R.slots_reserved, R.date_joined,
                  OP.OPENPLAY_ID, OP.title, OP.skill_level, OP.play_date, OP.start_time, OP.end_time, OP.price,
                  V.venue_name, V.city
           FROM OPEN_PLAY_ROSTER R
           JOIN OPEN_PLAYS OP ON R.OPENPLAY_ID = OP.OPENPLAY_ID
           JOIN VENUES V ON OP.VENUE_ID = V.VENUE_ID
           WHERE R.ACCOUNT_ID = $account_id
           ORDER BY OP.play_date DESC, OP.start_time DESC";
$res_op = sqlsrv_query($connected, $sql_op);
while ($res_op && $op = sqlsrv_fetch_array($res_op, SQLSRV_FETCH_ASSOC)) {
    $raw_pd = $op['play_date'];
    $pd_ymd = ($raw_pd instanceof DateTime) ? $raw_pd->format('Y-m-d') : date('Y-m-d', strtotime((string)$raw_pd));
    $pd_label = ($raw_pd instanceof DateTime) ? $raw_pd->format('M d, Y') : date('M d, Y', strtotime((string)$raw_pd));

    $raw_st = $op['start_time'];
    $st_24 = ($raw_st instanceof DateTime) ? $raw_st->format('H:i:s') : substr((string)$raw_st, 0, 8);
    $raw_et = $op['end_time'];
    $et_24 = ($raw_et instanceof DateTime) ? $raw_et->format('H:i:s') : substr((string)$raw_et, 0, 8);
    $time_range = date('g:i A', strtotime($st_24)) . ' – ' . date('g:i A', strtotime($et_24));

    $slots = (int)$op['slots_reserved'];
    $total_amt = $slots * (float)$op['price'];

    $joined_at = 'Recorded on PickleBook';
    if (!empty($op['date_joined'])) {
        $joined_at = ($op['date_joined'] instanceof DateTime)
            ? $op['date_joined']->format('M d, Y g:i A')
            : date('M d, Y g:i A', strtotime((string)$op['date_joined']));
    }

    $op_item = [
        'type' => 'Open Play',
        'id' => (int)$op['ROSTER_ID'],
        'ref' => 'PB-OP-' . str_pad((string)$op['ROSTER_ID'], 4, '0', STR_PAD_LEFT),
        'venue' => $op['venue_name'],
        'city' => $op['city'],
        'title' => $op['title'] . ' (' . $op['skill_level'] . ')',
        'date_ymd' => $pd_ymd,
        'date_label' => $pd_label,
        'time_range' => $time_range,
        'qty_label' => $slots . ' Player Slot' . ($slots === 1 ? '' : 's'),
        'amount' => $total_amt,
        'status' => ($pd_ymd >= $today_ymd) ? 'Joined' : 'Completed',
        'booked_at' => $joined_at
    ];

    if ($pd_ymd >= $today_ymd) {
        $upcoming_openplays[] = $op_item;
    } else {
        $past_activities[] = $op_item;
    }
}

$pagetitle = "My Bookings & History | PickleBook";
include 'header.php';
?>

<style>
.pb-dash-panel {
    background-color: #242221;
    border: 1px solid #363331;
    border-radius: 20px;
    padding: 24px;
}

.pb-table-shell {
    border: 1px solid #363331;
    border-radius: 14px;
    overflow: hidden;
    background-color: #1D1B1A;
}

.pb-dash-table {
    --bs-table-bg: #1D1B1A;
    --bs-table-striped-bg: #1D1B1A;
    --bs-table-hover-bg: #262322;
    --bs-table-color: #F4F2EC;
    --bs-table-border-color: #322F2D;
    background-color: #1D1B1A !important;
    color: #F4F2EC !important;
    margin-bottom: 0;
}

.pb-dash-table > :not(caption) > * > * {
    background-color: #1D1B1A !important;
    color: #F4F2EC !important;
    border-bottom: 1px solid #322F2D !important;
    padding: 15px 16px;
    vertical-align: middle;
    font-size: 0.9rem;
}

.pb-dash-table thead th {
    background-color: #161413 !important;
    color: #ACA69C !important;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    border-bottom: 1px solid #383533 !important;
    padding: 13px 16px;
}

.pb-dash-table tbody tr:hover > * {
    background-color: #262322 !important;
}

.pb-dash-table tbody tr:last-child > * {
    border-bottom: none !important;
}

.pb-receipt-btn {
    background-color: #2A2726;
    border: 1px solid #4A4643;
    color: #F4F2EC;
    border-radius: 999px;
    padding: 5px 14px;
    font-size: 0.78rem;
    font-weight: 600;
    transition: all 0.2s ease;
}

.pb-receipt-btn:hover {
    border-color: #DD2E28;
    background-color: rgba(221, 46, 40, 0.16);
    color: #FF8A85;
}

.pb-receipt-modal .modal-content {
    background-color: #211F1E;
    border: 1px solid #3B3835;
    border-radius: 22px;
    color: #F4F2EC;
}

.pb-receipt-slip {
    background-color: #181615;
    border: 1px dashed #45413E;
    border-radius: 16px;
    padding: 20px;
}
</style>

<section class="pb-dir-header">
    <section class="container">
        <header class="d-flex flex-wrap justify-content-between align-items-end gap-3">
            <article>
                <span class="pb-eyebrow mb-2">PLAYER DASHBOARD</span>
                <h1 class="display-5 fw-bold mb-2">My Bookings &amp; Activity</h1>
                <p class="pb-subcopy mb-0">
                    Manage upcoming court rentals, active Open Play spots, and past session receipts.
                </p>
            </article>

            <nav class="d-flex flex-wrap gap-2">
                <a href="player_home.php" class="btn btn-picklebook">Book a court</a>
                <a href="open_play.php" class="pb-btn-ghost-pill">Join open play</a>
            </nav>
        </header>
    </section>
</section>

<section class="pb-dark-band">
    <section class="container d-flex flex-column gap-5">
        <?php if ($alert_msg !== ''): ?>
            <section class="alert alert-<?php echo $alert_type; ?> rounded-4 mb-0" role="alert">
                <?php echo htmlspecialchars($alert_msg); ?>
            </section>
        <?php endif; ?>

        <!-- 1. Upcoming Court Reservations -->
        <section class="pb-dash-panel">
            <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <article>
                    <span class="pb-eyebrow mb-1">UPCOMING RENTALS</span>
                    <h2 class="h4 fw-bold text-light mb-0">Reserved Private Courts</h2>
                </article>
                <span class="pb-count-pill"><?php echo count($upcoming_courts); ?> active</span>
            </header>

            <?php if (count($upcoming_courts) > 0): ?>
                <section class="table-responsive pb-table-shell">
                    <table class="table pb-dash-table">
                        <thead>
                            <tr>
                                <th>Ref #</th>
                                <th>Venue &amp; Court</th>
                                <th>Date &amp; Time</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcoming_courts as $cb): ?>
                                <tr>
                                    <td class="fw-bold" style="color: #FF8A85;"><?php echo htmlspecialchars($cb['ref']); ?></td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;"><?php echo htmlspecialchars($cb['venue']); ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo htmlspecialchars($cb['title']); ?></span>
                                    </td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;"><?php echo htmlspecialchars($cb['date_label']); ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo htmlspecialchars($cb['time_range']); ?></span>
                                    </td>
                                    <td class="fw-bold" style="color: #F4F2EC;">&#8369;<?php echo number_format($cb['amount'], 2); ?></td>
                                    <td>
                                        <span class="badge rounded-pill" style="background-color: rgba(34, 197, 94, 0.18); color: #4ADE80; border: 1px solid rgba(34, 197, 94, 0.4);">
                                            <?php echo htmlspecialchars($cb['status']); ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <section class="d-inline-flex flex-wrap gap-2 justify-content-end">
                                            <button type="button"
                                                    class="pb-receipt-btn"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#receiptModal"
                                                    data-ref="<?php echo htmlspecialchars($cb['ref'], ENT_QUOTES); ?>"
                                                    data-type="<?php echo htmlspecialchars($cb['type'], ENT_QUOTES); ?>"
                                                    data-venue="<?php echo htmlspecialchars($cb['venue'] . ' (' . $cb['city'] . ')', ENT_QUOTES); ?>"
                                                    data-item="<?php echo htmlspecialchars($cb['title'], ENT_QUOTES); ?>"
                                                    data-schedule="<?php echo htmlspecialchars($cb['date_label'] . ' | ' . $cb['time_range'], ENT_QUOTES); ?>"
                                                    data-qty="<?php echo htmlspecialchars($cb['qty_label'], ENT_QUOTES); ?>"
                                                    data-amount="&#8369;<?php echo number_format($cb['amount'], 2); ?>"
                                                    data-status="<?php echo htmlspecialchars($cb['status'], ENT_QUOTES); ?>"
                                                    data-recorded="<?php echo htmlspecialchars($cb['booked_at'], ENT_QUOTES); ?>">
                                                Receipt
                                            </button>

                                            <form method="POST" action="my_bookings.php" class="d-inline" onsubmit="return confirm('Cancel this court reservation?');">
                                                <input type="hidden" name="booking_id" value="<?php echo $cb['id']; ?>">
                                                <button type="submit" name="cancel_booking" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                                    Cancel
                                                </button>
                                            </form>
                                        </section>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>
            <?php else: ?>
                <p class="small mb-0" style="color: #9D978E;">No upcoming private court reservations. <a href="player_home.php" class="pb-view-link ms-1">Browse venues &rarr;</a></p>
            <?php endif; ?>
        </section>

        <!-- 2. Upcoming Open Play Games -->
        <section class="pb-dash-panel">
            <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <article>
                    <span class="pb-eyebrow mb-1">COMMUNITY ROTATIONS</span>
                    <h2 class="h4 fw-bold text-light mb-0">Joined Open Play Sessions</h2>
                </article>
                <span class="pb-count-pill"><?php echo count($upcoming_openplays); ?> active</span>
            </header>

            <?php if (count($upcoming_openplays) > 0): ?>
                <section class="table-responsive pb-table-shell">
                    <table class="table pb-dash-table">
                        <thead>
                            <tr>
                                <th>Ref #</th>
                                <th>Session &amp; Venue</th>
                                <th>Date &amp; Time</th>
                                <th>Slots &amp; Total</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcoming_openplays as $op): ?>
                                <tr>
                                    <td class="fw-bold" style="color: #FF8A85;"><?php echo htmlspecialchars($op['ref']); ?></td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;"><?php echo htmlspecialchars($op['title']); ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo htmlspecialchars($op['venue']); ?></span>
                                    </td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;"><?php echo htmlspecialchars($op['date_label']); ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo htmlspecialchars($op['time_range']); ?></span>
                                    </td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;">&#8369;<?php echo number_format($op['amount'], 2); ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo htmlspecialchars($op['qty_label']); ?></span>
                                    </td>
                                    <td>
                                        <span class="badge rounded-pill" style="background-color: rgba(34, 197, 94, 0.18); color: #4ADE80; border: 1px solid rgba(34, 197, 94, 0.4);">
                                            <?php echo htmlspecialchars($op['status']); ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <section class="d-inline-flex flex-wrap gap-2 justify-content-end">
                                            <button type="button"
                                                    class="pb-receipt-btn"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#receiptModal"
                                                    data-ref="<?php echo htmlspecialchars($op['ref'], ENT_QUOTES); ?>"
                                                    data-type="<?php echo htmlspecialchars($op['type'], ENT_QUOTES); ?>"
                                                    data-venue="<?php echo htmlspecialchars($op['venue'] . ' (' . $op['city'] . ')', ENT_QUOTES); ?>"
                                                    data-item="<?php echo htmlspecialchars($op['title'], ENT_QUOTES); ?>"
                                                    data-schedule="<?php echo htmlspecialchars($op['date_label'] . ' | ' . $op['time_range'], ENT_QUOTES); ?>"
                                                    data-qty="<?php echo htmlspecialchars($op['qty_label'], ENT_QUOTES); ?>"
                                                    data-amount="&#8369;<?php echo number_format($op['amount'], 2); ?>"
                                                    data-status="<?php echo htmlspecialchars($op['status'], ENT_QUOTES); ?>"
                                                    data-recorded="<?php echo htmlspecialchars($op['booked_at'], ENT_QUOTES); ?>">
                                                Receipt
                                            </button>

                                            <form method="POST" action="my_bookings.php" class="d-inline" onsubmit="return confirm('Leave this Open Play roster?');">
                                                <input type="hidden" name="roster_id" value="<?php echo $op['id']; ?>">
                                                <button type="submit" name="leave_roster" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                                    Leave
                                                </button>
                                            </form>
                                        </section>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>
            <?php else: ?>
                <p class="small mb-0" style="color: #9D978E;">No upcoming Open Play games joined yet. <a href="open_play.php" class="pb-view-link ms-1">Explore Open Play &rarr;</a></p>
            <?php endif; ?>
        </section>

        <!-- 3. Past Activity & Historical Log -->
        <section class="pb-dash-panel">
            <header class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <article>
                    <span class="pb-eyebrow mb-1">HISTORICAL LOG</span>
                    <h2 class="h4 fw-bold text-light mb-0">Past Activity &amp; Receipts</h2>
                </article>
                <span class="pb-count-pill"><?php echo count($past_activities); ?> record<?php echo count($past_activities) === 1 ? '' : 's'; ?></span>
            </header>

            <?php if (count($past_activities) > 0): ?>
                <section class="table-responsive pb-table-shell">
                    <table class="table pb-dash-table">
                        <thead>
                            <tr>
                                <th>Ref #</th>
                                <th>Category</th>
                                <th>Venue &amp; Details</th>
                                <th>Session Date</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th class="text-end">Receipt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($past_activities as $hist):
                                $is_cancelled = (strtolower($hist['status']) === 'cancelled');
                            ?>
                                <tr>
                                    <td class="fw-bold" style="color: #D8D3C8;"><?php echo htmlspecialchars($hist['ref']); ?></td>
                                    <td>
                                        <span class="pb-surface-pill">
                                            <span class="pb-media-dot"></span>
                                            <span><?php echo htmlspecialchars($hist['type']); ?></span>
                                        </span>
                                    </td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;"><?php echo htmlspecialchars($hist['venue']); ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo htmlspecialchars($hist['title']); ?></span>
                                    </td>
                                    <td>
                                        <strong class="d-block" style="color: #F4F2EC;"><?php echo htmlspecialchars($hist['date_label']); ?></strong>
                                        <span class="small" style="color: #ACA69C;"><?php echo htmlspecialchars($hist['time_range']); ?></span>
                                    </td>
                                    <td class="fw-bold" style="color: #F4F2EC;">&#8369;<?php echo number_format($hist['amount'], 2); ?></td>
                                    <td>
                                        <?php if ($is_cancelled): ?>
                                            <span class="badge rounded-pill" style="background-color: rgba(221, 46, 40, 0.18); color: #FF8A85; border: 1px solid rgba(221, 46, 40, 0.45);">
                                                Cancelled
                                            </span>
                                        <?php else: ?>
                                            <span class="badge rounded-pill" style="background-color: rgba(255, 255, 255, 0.08); color: #E6E2D8; border: 1px solid rgba(255, 255, 255, 0.2);">
                                                <?php echo htmlspecialchars($hist['status']); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <button type="button"
                                                class="pb-receipt-btn"
                                                data-bs-toggle="modal"
                                                data-bs-target="#receiptModal"
                                                data-ref="<?php echo htmlspecialchars($hist['ref'], ENT_QUOTES); ?>"
                                                data-type="<?php echo htmlspecialchars($hist['type'], ENT_QUOTES); ?>"
                                                data-venue="<?php echo htmlspecialchars($hist['venue'] . ' (' . $hist['city'] . ')', ENT_QUOTES); ?>"
                                                data-item="<?php echo htmlspecialchars($hist['title'], ENT_QUOTES); ?>"
                                                data-schedule="<?php echo htmlspecialchars($hist['date_label'] . ' | ' . $hist['time_range'], ENT_QUOTES); ?>"
                                                data-qty="<?php echo htmlspecialchars($hist['qty_label'], ENT_QUOTES); ?>"
                                                data-amount="&#8369;<?php echo number_format($hist['amount'], 2); ?>"
                                                data-status="<?php echo htmlspecialchars($hist['status'], ENT_QUOTES); ?>"
                                                data-recorded="<?php echo htmlspecialchars($hist['booked_at'], ENT_QUOTES); ?>">
                                            View Receipt
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>
            <?php else: ?>
                <p class="small mb-0" style="color: #9D978E;">Completed or cancelled court bookings and past Open Play sessions will appear here with full receipt details.</p>
            <?php endif; ?>
        </section>
    </section>
</section>

<!-- Official Booking Receipt Modal -->
<section class="modal fade pb-receipt-modal" id="receiptModal" tabindex="-1" aria-labelledby="receiptModalLabel" aria-hidden="true">
    <section class="modal-dialog modal-dialog-centered">
        <section class="modal-content p-2">
            <header class="modal-header border-0 pb-1">
                <article>
                    <span class="pb-eyebrow d-block mb-1">PICKLEBOOK OFFICIAL RECEIPT</span>
                    <h3 class="h5 fw-bold text-light mb-0" id="receiptModalLabel">Reservation Summary</h3>
                </article>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </header>

            <section class="modal-body">
                <section class="pb-receipt-slip d-flex flex-column gap-2 small">
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Reference Code</span>
                        <strong id="recRef" style="color: #FF8A85;">-</strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Player Name</span>
                        <strong><?php echo htmlspecialchars($player_full_name); ?></strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Booking Type</span>
                        <strong id="recType">-</strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Venue</span>
                        <strong id="recVenue" class="text-end">-</strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Court / Session</span>
                        <strong id="recItem" class="text-end">-</strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Schedule</span>
                        <strong id="recSchedule" class="text-end">-</strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Allocation</span>
                        <strong id="recQty">-</strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Status</span>
                        <strong id="recStatus">-</strong>
                    </p>
                    <p class="d-flex justify-content-between mb-1">
                        <span style="color: #8A847C;">Timestamp</span>
                        <span id="recRecorded" style="color: #ACA69C;">-</span>
                    </p>

                    <hr style="border-color: #383533; margin: 8px 0;">

                    <p class="d-flex justify-content-between align-items-center mb-0 fs-6">
                        <span class="fw-semibold" style="color: #C9C3B8;">Total Amount</span>
                        <strong id="recAmount" class="text-light fs-5">-</strong>
                    </p>
                </section>
            </section>

            <footer class="modal-footer border-0 pt-1">
                <button type="button" class="pb-btn-ghost-pill" onclick="window.print()">Print Receipt</button>
                <button type="button" class="btn btn-picklebook px-4" data-bs-dismiss="modal">Done</button>
            </footer>
        </section>
    </section>
</section>

<script>
(function() {
    var receiptModal = document.getElementById('receiptModal');
    if (receiptModal) {
        receiptModal.addEventListener('show.bs.modal', function(event) {
            var btn = event.relatedTarget;
            if (!btn) return;
            document.getElementById('recRef').textContent = btn.getAttribute('data-ref') || '-';
            document.getElementById('recType').textContent = btn.getAttribute('data-type') || '-';
            document.getElementById('recVenue').textContent = btn.getAttribute('data-venue') || '-';
            document.getElementById('recItem').textContent = btn.getAttribute('data-item') || '-';
            document.getElementById('recSchedule').textContent = btn.getAttribute('data-schedule') || '-';
            document.getElementById('recQty').textContent = btn.getAttribute('data-qty') || '-';
            document.getElementById('recAmount').textContent = btn.getAttribute('data-amount') || '-';
            document.getElementById('recStatus').textContent = btn.getAttribute('data-status') || '-';
            document.getElementById('recRecorded').textContent = btn.getAttribute('data-recorded') || '-';
        });
    }
})();
</script>

<?php include 'footer.php'; ?>