<?php
include 'connect.php';

if (!isset($_SESSION['account_id']) || $_SESSION['role'] !== 'manager') {
    header("Location: login.php");
    exit;
}

$account_id = (int)$_SESSION['account_id'];
$alert_type = '';
$alert_msg = '';

// Helper for safe file uploads
function handleVenuePhotoUpload($file_key) {
    if (isset($_FILES[$file_key]) && $_FILES[$file_key]['error'] === UPLOAD_ERR_OK) {
        $upload_dir = 'uploads/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        $ext = strtolower(pathinfo($_FILES[$file_key]['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if (in_array($ext, $allowed)) {
            $filename = 'venue_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
            $dest = $upload_dir . $filename;
            if (move_uploaded_file($_FILES[$file_key]['tmp_name'], $dest)) {
                return $dest;
            }
        }
    }
    return '';
}

// 1. Handle Add New Venue
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_venue'])) {
    $v_name = trim($_POST['venue_name'] ?? '');
    $v_city = trim($_POST['city'] ?? '');
    $v_addr = trim($_POST['address_line'] ?? '');

    if ($v_name === '' || $v_city === '') {
        $alert_type = 'danger';
        $alert_msg = 'Venue name and city are required.';
    } else {
        $photo_path = handleVenuePhotoUpload('venue_photo');
        $safe_name = str_replace("'", "''", $v_name);
        $safe_city = str_replace("'", "''", $v_city);
        $safe_addr = str_replace("'", "''", $v_addr);
        $safe_photo = str_replace("'", "''", $photo_path);

        $sql_ins_v = "INSERT INTO VENUES (ACCOUNT_ID, venue_name, city, address_line, photo_path)
                      OUTPUT INSERTED.VENUE_ID
                      VALUES ($account_id, '$safe_name', '$safe_city', '$safe_addr', '$safe_photo')";
        $res_ins_v = sqlsrv_query($connected, $sql_ins_v);
        $new_v = ($res_ins_v) ? sqlsrv_fetch_array($res_ins_v, SQLSRV_FETCH_ASSOC) : null;

        if ($new_v && isset($new_v['VENUE_ID'])) {
            $_SESSION['active_venue_id'] = (int)$new_v['VENUE_ID'];
            $alert_type = 'success';
            $alert_msg = 'New venue "' . htmlspecialchars($v_name) . '" has been published!';
        } else {
            $errs = sqlsrv_errors();
            $detail = ($errs && isset($errs[0]['message'])) ? $errs[0]['message'] : 'Database error.';
            $alert_type = 'danger';
            $alert_msg = 'Could not create venue: ' . htmlspecialchars($detail);
        }
    }
}

// Fetch all venues owned by this manager
$manager_venues = [];
$res_mv = sqlsrv_query($connected, "SELECT * FROM VENUES WHERE ACCOUNT_ID = $account_id ORDER BY VENUE_ID ASC");
while ($res_mv && $vrow = sqlsrv_fetch_array($res_mv, SQLSRV_FETCH_ASSOC)) {
    $manager_venues[(int)$vrow['VENUE_ID']] = $vrow;
}

// Determine active venue
$requested_vid = 0;
if (isset($_GET['venue_id'])) {
    $requested_vid = (int)$_GET['venue_id'];
} elseif (isset($_POST['venue_id'])) {
    $requested_vid = (int)$_POST['venue_id'];
} elseif (isset($_SESSION['active_venue_id'])) {
    $requested_vid = (int)$_SESSION['active_venue_id'];
}

$active_venue = null;
$active_venue_id = 0;
if (count($manager_venues) > 0) {
    if ($requested_vid > 0 && isset($manager_venues[$requested_vid])) {
        $active_venue = $manager_venues[$requested_vid];
    } else {
        $active_venue = reset($manager_venues);
    }
    $active_venue_id = (int)$active_venue['VENUE_ID'];
    $_SESSION['active_venue_id'] = $active_venue_id;
}

// Process Venue-Specific CRUD Operations
if ($active_venue_id > 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // 2. Update Active Venue Details
    if (isset($_POST['update_venue'])) {
        $v_name = trim($_POST['venue_name'] ?? '');
        $v_city = trim($_POST['city'] ?? '');
        $v_addr = trim($_POST['address_line'] ?? '');

        if ($v_name !== '' && $v_city !== '') {
            $new_photo = handleVenuePhotoUpload('venue_photo');
            $final_photo = ($new_photo !== '') ? $new_photo : ($active_venue['photo_path'] ?? '');

            $safe_name = str_replace("'", "''", $v_name);
            $safe_city = str_replace("'", "''", $v_city);
            $safe_addr = str_replace("'", "''", $v_addr);
            $safe_photo = str_replace("'", "''", $final_photo);

            $sql_upd_v = "UPDATE VENUES
                          SET venue_name = '$safe_name',
                              city = '$safe_city',
                              address_line = '$safe_addr',
                              photo_path = '$safe_photo'
                          WHERE VENUE_ID = $active_venue_id AND ACCOUNT_ID = $account_id";
            if (sqlsrv_query($connected, $sql_upd_v)) {
                $alert_type = 'success';
                $alert_msg = 'Venue profile and photo updated.';
            } else {
                $alert_type = 'danger';
                $alert_msg = 'Could not update venue details.';
            }
        }
    }

    // 3. Add Court
    if (isset($_POST['add_court'])) {
        $c_name = trim($_POST['court_name'] ?? '');
        $c_type = trim($_POST['court_type'] ?? 'Indoor Acrylic');
        $c_rate = (float)($_POST['price_per_hour'] ?? 0);

        if ($c_name === '' || $c_rate <= 0) {
            $alert_type = 'danger';
            $alert_msg = 'Please enter a valid court name and hourly rate.';
        } else {
            $safe_cname = str_replace("'", "''", $c_name);
            $safe_ctype = str_replace("'", "''", $c_type);
            $sql_c = "INSERT INTO COURTS (VENUE_ID, court_name, court_type, price_per_hour)
                      VALUES ($active_venue_id, '$safe_cname', '$safe_ctype', $c_rate)";
            if (sqlsrv_query($connected, $sql_c)) {
                $alert_type = 'success';
                $alert_msg = 'Court "' . htmlspecialchars($c_name) . '" added to ' . htmlspecialchars($active_venue['venue_name']) . '.';
            } else {
                $alert_type = 'danger';
                $alert_msg = 'Could not add court.';
            }
        }
    }

    // 4. Edit Court
    if (isset($_POST['edit_court'])) {
        $cid = (int)($_POST['court_id'] ?? 0);
        $c_name = trim($_POST['court_name'] ?? '');
        $c_type = trim($_POST['court_type'] ?? 'Indoor Acrylic');
        $c_rate = (float)($_POST['price_per_hour'] ?? 0);

        if ($cid > 0 && $c_name !== '' && $c_rate > 0) {
            $safe_cname = str_replace("'", "''", $c_name);
            $safe_ctype = str_replace("'", "''", $c_type);
            $sql_ec = "UPDATE COURTS
                       SET court_name = '$safe_cname',
                           court_type = '$safe_ctype',
                           price_per_hour = $c_rate
                       WHERE COURT_ID = $cid AND VENUE_ID = $active_venue_id";
            if (sqlsrv_query($connected, $sql_ec)) {
                $alert_type = 'success';
                $alert_msg = 'Court details and hourly rate updated.';
            }
        }
    }

    // 5. Delete Court
    if (isset($_POST['delete_court'])) {
        $cid = (int)($_POST['court_id'] ?? 0);
        $res_chk_b = sqlsrv_query($connected, "SELECT TOP 1 BOOKING_ID FROM COURT_BOOKINGS WHERE COURT_ID = $cid");
        if ($res_chk_b && sqlsrv_fetch_array($res_chk_b, SQLSRV_FETCH_ASSOC)) {
            $alert_type = 'warning';
            $alert_msg = 'Cannot delete this court because it has historical booking records.';
        } else {
            sqlsrv_query($connected, "DELETE FROM BLOCKED_HOURS WHERE COURT_ID = $cid");
            if (sqlsrv_query($connected, "DELETE FROM COURTS WHERE COURT_ID = $cid AND VENUE_ID = $active_venue_id")) {
                $alert_type = 'info';
                $alert_msg = 'Court removed from venue.';
            }
        }
    }

    // 6. Block Maintenance / Holiday Hour
    if (isset($_POST['block_hour'])) {
        $cid = (int)($_POST['court_id'] ?? 0);
        $b_date = trim($_POST['block_date'] ?? '');
        $b_time = trim($_POST['start_time'] ?? '');
        $b_reason = trim($_POST['reason'] ?? 'Maintenance');

        if ($cid <= 0 || $b_date === '' || $b_time === '') {
            $alert_type = 'danger';
            $alert_msg = 'Select a court, date, and hour to block.';
        } else {
            $safe_date = str_replace("'", "''", $b_date);
            $safe_time = str_replace("'", "''", $b_time);
            $safe_reason = str_replace("'", "''", $b_reason !== '' ? $b_reason : 'Maintenance');

            $chk_dup = sqlsrv_query(
                $connected,
                "SELECT BLOCK_ID FROM BLOCKED_HOURS WHERE COURT_ID = $cid AND block_date = '$safe_date' AND start_time = '$safe_time'"
            );
            if ($chk_dup && sqlsrv_fetch_array($chk_dup, SQLSRV_FETCH_ASSOC)) {
                $alert_type = 'warning';
                $alert_msg = 'That court and hour is already blocked on that date.';
            } else {
                $sql_blk = "INSERT INTO BLOCKED_HOURS (COURT_ID, block_date, start_time, reason)
                            VALUES ($cid, '$safe_date', '$safe_time', '$safe_reason')";
                if (sqlsrv_query($connected, $sql_blk)) {
                    $alert_type = 'success';
                    $alert_msg = 'Time slot blocked on live player schedule.';
                } else {
                    $alert_type = 'danger';
                    $alert_msg = 'Could not block time slot.';
                }
            }
        }
    }

    // 7. Unblock Hour
    if (isset($_POST['unblock_hour'])) {
        $bid = (int)($_POST['block_id'] ?? 0);
        $sql_unblk = "DELETE BH FROM BLOCKED_HOURS BH
                      JOIN COURTS C ON BH.COURT_ID = C.COURT_ID
                      WHERE BH.BLOCK_ID = $bid AND C.VENUE_ID = $active_venue_id";
        if (sqlsrv_query($connected, $sql_unblk)) {
            $alert_type = 'info';
            $alert_msg = 'Blocked hour removed and reopened for player booking.';
        }
    }

    // 8. Create Open Play Session
    if (isset($_POST['add_openplay'])) {
        $op_title = trim($_POST['title'] ?? '');
        $op_skill = trim($_POST['skill_level'] ?? 'All Levels');
        $op_date = trim($_POST['play_date'] ?? '');
        $op_start = trim($_POST['start_time'] ?? '18:00:00');
        $op_end = trim($_POST['end_time'] ?? '21:00:00');
        $op_slots = (int)($_POST['max_slots'] ?? 16);
        $op_price = (float)($_POST['price'] ?? 0);

        if ($op_title === '' || $op_date === '' || $op_slots < 2) {
            $alert_type = 'danger';
            $alert_msg = 'Please fill in Open Play title, date, and valid slot capacity.';
        } else {
            $safe_t = str_replace("'", "''", $op_title);
            $safe_s = str_replace("'", "''", $op_skill);
            $safe_d = str_replace("'", "''", $op_date);
            $safe_st = str_replace("'", "''", $op_start);
            $safe_et = str_replace("'", "''", $op_end);

            $sql_op = "INSERT INTO OPEN_PLAYS (VENUE_ID, title, skill_level, play_date, start_time, end_time, max_slots, price)
                       VALUES ($active_venue_id, '$safe_t', '$safe_s', '$safe_d', '$safe_st', '$safe_et', $op_slots, $op_price)";
            if (sqlsrv_query($connected, $sql_op)) {
                $alert_type = 'success';
                $alert_msg = 'Open Play session "' . htmlspecialchars($op_title) . '" published!';
            } else {
                $alert_type = 'danger';
                $alert_msg = 'Could not create Open Play session.';
            }
        }
    }

    // 9. Edit Open Play Session
    if (isset($_POST['edit_openplay'])) {
        $opid = (int)($_POST['openplay_id'] ?? 0);
        $op_title = trim($_POST['title'] ?? '');
        $op_skill = trim($_POST['skill_level'] ?? 'All Levels');
        $op_date = trim($_POST['play_date'] ?? '');
        $op_start = trim($_POST['start_time'] ?? '18:00:00');
        $op_end = trim($_POST['end_time'] ?? '21:00:00');
        $op_slots = (int)($_POST['max_slots'] ?? 16);
        $op_price = (float)($_POST['price'] ?? 0);

        if ($opid > 0 && $op_title !== '' && $op_date !== '') {
            $safe_t = str_replace("'", "''", $op_title);
            $safe_s = str_replace("'", "''", $op_skill);
            $safe_d = str_replace("'", "''", $op_date);
            $safe_st = str_replace("'", "''", $op_start);
            $safe_et = str_replace("'", "''", $op_end);

            $sql_eop = "UPDATE OPEN_PLAYS
                        SET title = '$safe_t',
                            skill_level = '$safe_s',
                            play_date = '$safe_d',
                            start_time = '$safe_st',
                            end_time = '$safe_et',
                            max_slots = $op_slots,
                            price = $op_price
                        WHERE OPENPLAY_ID = $opid AND VENUE_ID = $active_venue_id";
            if (sqlsrv_query($connected, $sql_eop)) {
                $alert_type = 'success';
                $alert_msg = 'Open Play session updated.';
            }
        }
    }

    // 10. Delete Open Play Session
    if (isset($_POST['delete_openplay'])) {
        $opid = (int)($_POST['openplay_id'] ?? 0);
        sqlsrv_query($connected, "DELETE FROM OPEN_PLAY_ROSTER WHERE OPENPLAY_ID = $opid");
        if (sqlsrv_query($connected, "DELETE FROM OPEN_PLAYS WHERE OPENPLAY_ID = $opid AND VENUE_ID = $active_venue_id")) {
            $alert_type = 'info';
            $alert_msg = 'Open Play session deleted.';
        }
    }

    // 11. Cancel Player Court Booking (Manager Override)
    if (isset($_POST['manager_cancel_booking'])) {
        $bkid = (int)($_POST['booking_id'] ?? 0);
        $sql_mcb = "UPDATE CB
                    SET CB.status = 'Cancelled'
                    FROM COURT_BOOKINGS CB
                    JOIN COURTS C ON CB.COURT_ID = C.COURT_ID
                    WHERE CB.BOOKING_ID = $bkid AND C.VENUE_ID = $active_venue_id";
        if (sqlsrv_query($connected, $sql_mcb)) {
            $alert_type = 'info';
            $alert_msg = 'Court reservation cancelled and time slot freed.';
        }
    }

    // Refresh venues after updates
    $manager_venues = [];
    $res_mv = sqlsrv_query($connected, "SELECT * FROM VENUES WHERE ACCOUNT_ID = $account_id ORDER BY VENUE_ID ASC");
    while ($res_mv && $vrow = sqlsrv_fetch_array($res_mv, SQLSRV_FETCH_ASSOC)) {
        $manager_venues[(int)$vrow['VENUE_ID']] = $vrow;
    }
    if (isset($manager_venues[$active_venue_id])) {
        $active_venue = $manager_venues[$active_venue_id];
    }
}

// Fetch Data for Active Venue
$courts = [];
$blocked_hours = [];
$open_plays = [];
$venue_bookings = [];

if ($active_venue_id > 0) {
    // Courts
    $res_c = sqlsrv_query($connected, "SELECT * FROM COURTS WHERE VENUE_ID = $active_venue_id ORDER BY COURT_ID ASC");
    while ($res_c && $crow = sqlsrv_fetch_array($res_c, SQLSRV_FETCH_ASSOC)) {
        $courts[] = $crow;
    }

    // Blocked Hours
    $sql_bh = "SELECT BH.BLOCK_ID, BH.COURT_ID, BH.block_date, BH.start_time, BH.reason, C.court_name
               FROM BLOCKED_HOURS BH
               JOIN COURTS C ON BH.COURT_ID = C.COURT_ID
               WHERE C.VENUE_ID = $active_venue_id
               ORDER BY BH.block_date DESC, BH.start_time ASC";
    $res_bh = sqlsrv_query($connected, $sql_bh);
    while ($res_bh && $brow = sqlsrv_fetch_array($res_bh, SQLSRV_FETCH_ASSOC)) {
        $blocked_hours[] = $brow;
    }

    // Open Plays
    $sql_ops = "SELECT OP.*,
                       ISNULL((SELECT SUM(R.slots_reserved) FROM OPEN_PLAY_ROSTER R WHERE R.OPENPLAY_ID = OP.OPENPLAY_ID), 0) AS taken_slots
                FROM OPEN_PLAYS OP
                WHERE OP.VENUE_ID = $active_venue_id
                ORDER BY OP.play_date DESC, OP.start_time ASC";
    $res_ops = sqlsrv_query($connected, $sql_ops);
    while ($res_ops && $orow = sqlsrv_fetch_array($res_ops, SQLSRV_FETCH_ASSOC)) {
        $open_plays[] = $orow;
    }

    // Live Court Bookings
    $sql_vb = "SELECT CB.BOOKING_ID, CB.booking_date, CB.start_time, CB.amount, CB.status,
                      C.court_name, P.first_name, P.last_name, P.mobile_no, A.email
               FROM COURT_BOOKINGS CB
               JOIN COURTS C ON CB.COURT_ID = C.COURT_ID
               JOIN ACCOUNTS A ON CB.ACCOUNT_ID = A.ACCOUNT_ID
               LEFT JOIN PROFILES P ON A.ACCOUNT_ID = P.ACCOUNT_ID
               WHERE C.VENUE_ID = $active_venue_id
               ORDER BY CB.booking_date DESC, CB.start_time DESC";
    $res_vb = sqlsrv_query($connected, $sql_vb);
    while ($res_vb && $vkrow = sqlsrv_fetch_array($res_vb, SQLSRV_FETCH_ASSOC)) {
        $venue_bookings[] = $vkrow;
    }
}

$pagetitle = "Venue Manager Workspace | PickleBook";
include 'header.php';
?>

<style>
.pb-mgr-card {
    background-color: #242221;
    border: 1px solid #363331;
    border-radius: 22px;
    padding: 26px;
}

.pb-mgr-field {
    background-color: #181615;
    border: 1px solid #363331;
    border-radius: 13px;
    padding: 10px 14px;
    transition: border-color 0.2s ease;
}

.pb-mgr-field:focus-within {
    border-color: #DD2E28;
}

.pb-mgr-field label {
    display: block;
    font-size: 0.66rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #8A847C;
    margin-bottom: 3px;
}

.pb-mgr-field input,
.pb-mgr-field select,
.pb-mgr-field textarea {
    width: 100%;
    background: transparent;
    border: none;
    outline: none;
    color: #F4F2EC;
    font-size: 0.9rem;
    font-weight: 500;
    color-scheme: dark;
}

.pb-mgr-field select option {
    background-color: #211F1E;
    color: #F4F2EC;
}

.pb-mgr-field input[type="file"] {
    font-size: 0.8rem;
    color: #ACA69C;
}

.pb-mgr-field input[type="file"]::file-selector-button {
    background-color: #2A2726;
    border: 1px solid #3F3C39;
    border-radius: 8px;
    color: #F4F2EC;
    padding: 4px 10px;
    margin-right: 10px;
    font-size: 0.76rem;
    font-weight: 600;
    cursor: pointer;
}

.pb-venue-switcher {
    background-color: #181615;
    border: 1px solid #3D3A37;
    border-radius: 14px;
    color: #F4F2EC;
    font-weight: 700;
    font-size: 0.92rem;
    padding: 10px 16px;
    min-width: 260px;
    color-scheme: dark;
}

.pb-venue-switcher:focus {
    border-color: #DD2E28;
    outline: none;
}

.pb-mgr-table-shell {
    border: 1px solid #353230;
    border-radius: 14px;
    overflow: hidden;
    background-color: #1D1B1A;
}

.pb-mgr-table {
    --bs-table-bg: #1D1B1A;
    --bs-table-color: #F4F2EC;
    --bs-table-border-color: #302D2B;
    background-color: #1D1B1A !important;
    color: #F4F2EC !important;
    margin-bottom: 0;
}

.pb-mgr-table > :not(caption) > * > * {
    background-color: #1D1B1A !important;
    color: #F4F2EC !important;
    border-bottom: 1px solid #302D2B !important;
    padding: 13px 14px;
    vertical-align: middle;
    font-size: 0.88rem;
}

.pb-mgr-table thead th {
    background-color: #161413 !important;
    color: #ACA69C !important;
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.pb-mgr-table tbody tr:last-child > * {
    border-bottom: none !important;
}

.pb-mgr-modal .modal-content {
    background-color: #211F1E;
    border: 1px solid #3B3835;
    border-radius: 22px;
    color: #F4F2EC;
}
</style>

<section class="pb-dir-header">
    <section class="container">
        <section class="pb-mgr-card d-flex flex-wrap justify-content-between align-items-center gap-4">
            <article class="d-flex flex-wrap align-items-center gap-4">
                <?php if ($active_venue):
                    $v_thumb = (!empty($active_venue['photo_path']) && file_exists($active_venue['photo_path']))
                        ? $active_venue['photo_path']
                        : 'images/pickle-yard.jpg';
                ?>
                    <figure class="m-0 overflow-hidden" style="width: 300px; max-width: 100%; height: 185px; border-radius: 18px; border: 1px solid #3B3835; background-color: #181615; flex-shrink: 0;">
                        <img src="<?php echo htmlspecialchars($v_thumb); ?>" alt="<?php echo htmlspecialchars($active_venue['venue_name']); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                    </figure>
                <?php endif; ?>

                <article>
                    <span class="pb-eyebrow mb-2">OWNER WORKSPACE &bull; <?php echo count($manager_venues); ?> VENUE<?php echo count($manager_venues) === 1 ? '' : 'S'; ?></span>
                    <h1 class="display-5 fw-bold mb-2">
                        <?php echo $active_venue ? htmlspecialchars($active_venue['venue_name']) : 'Register Your First Venue'; ?>
                    </h1>
                    <p class="pb-subcopy mb-3">
                        <?php if ($active_venue): ?>
                            <?php echo htmlspecialchars($active_venue['city']); ?>
                            <?php echo !empty($active_venue['address_line']) ? ' &bull; ' . htmlspecialchars($active_venue['address_line']) : ''; ?>
                        <?php else: ?>
                            Publish your pickleball facility to start listing courts, blocking maintenance hours, and hosting Open Play.
                        <?php endif; ?>
                    </p>

                    <nav class="d-flex flex-wrap align-items-center gap-2">
                        <?php if (count($manager_venues) > 0): ?>
                            <form method="GET" action="admin.php" class="m-0">
                                <select name="venue_id" class="pb-venue-switcher" onchange="this.form.submit()" aria-label="Switch Active Venue">
                                    <?php foreach ($manager_venues as $vid => $mv): ?>
                                        <option value="<?php echo $vid; ?>" <?php echo ($vid === $active_venue_id) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($mv['venue_name'] . ' (' . $mv['city'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>

                            <button type="button" class="pb-btn-ghost-pill" data-bs-toggle="modal" data-bs-target="#editVenueModal">
                                Edit Venue &amp; Photo
                            </button>
                        <?php endif; ?>

                        <button type="button" class="btn btn-picklebook" data-bs-toggle="modal" data-bs-target="#addVenueModal">
                            + Add New Venue
                        </button>
                    </nav>
                </article>
            </article>
        </section>
    </section>
</section>

<section class="pb-dark-band">
    <section class="container">
        <?php if ($alert_msg !== ''): ?>
            <section class="alert alert-<?php echo $alert_type; ?> rounded-4 mb-4" role="alert">
                <?php echo htmlspecialchars($alert_msg); ?>
            </section>
        <?php endif; ?>

        <?php if (!$active_venue): ?>
            <!-- First-Time Venue Onboarding Card -->
            <section class="pb-mgr-card" style="max-width: 720px; margin: 0 auto;">
                <header class="mb-4">
                    <span class="pb-eyebrow mb-1">FACILITY SETUP</span>
                    <h2 class="h4 fw-bold text-light mb-1">Publish your pickleball venue</h2>
                    <p class="pb-subcopy small mb-0">Once created, you can add courts, set hourly rates, and post Open Play schedules.</p>
                </header>

                <form method="POST" action="admin.php" enctype="multipart/form-data">
                    <section class="row g-3 mb-3">
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="initVenueName">Venue Name *</label>
                                <input type="text" id="initVenueName" name="venue_name" placeholder="e.g. Dasma Smash Club" required>
                            </section>
                        </article>
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="initVenueCity">City / Province *</label>
                                <input type="text" id="initVenueCity" name="city" placeholder="e.g. Dasmariñas, Cavite" required>
                            </section>
                        </article>
                    </section>

                    <section class="row g-3 mb-4">
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="initVenueAddr">Street / Barangay Address</label>
                                <input type="text" id="initVenueAddr" name="address_line" placeholder="e.g. Aguinaldo Highway, Salitran">
                            </section>
                        </article>
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="initVenuePhoto">Venue Cover Photo</label>
                                <input type="file" id="initVenuePhoto" name="venue_photo" accept="image/*">
                            </section>
                        </article>
                    </section>

                    <button type="submit" name="add_venue" class="btn btn-picklebook w-100 py-3">Publish Venue</button>
                </form>
            </section>
        <?php else: ?>
            <!-- 2x2 Manager Operations Grid -->
            <section class="row g-4">
                <!-- Panel 1: Court Rentals & Pricing -->
                <article class="col-12 col-lg-6">
                    <section class="pb-mgr-card h-100 d-flex flex-column">
                        <header class="d-flex justify-content-between align-items-center mb-3">
                            <article>
                                <span class="pb-eyebrow mb-1">COURT INVENTORY</span>
                                <h2 class="h4 fw-bold text-light mb-0">Courts &amp; Hourly Rates</h2>
                            </article>
                            <span class="pb-count-pill"><?php echo count($courts); ?> court<?php echo count($courts) === 1 ? '' : 's'; ?></span>
                        </header>

                        <form method="POST" action="admin.php" class="row g-2 mb-4">
                            <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                            <article class="col-12 col-sm-5">
                                <section class="pb-mgr-field">
                                    <label for="newCourtName">Court Name *</label>
                                    <input type="text" id="newCourtName" name="court_name" placeholder="e.g. Court 1" required>
                                </section>
                            </article>
                            <article class="col-7 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="newCourtType">Surface</label>
                                    <select id="newCourtType" name="court_type">
                                        <option value="Indoor Acrylic">Indoor Acrylic</option>
                                        <option value="Indoor Cushion">Indoor Cushion</option>
                                        <option value="Outdoor Hardcourt">Outdoor Hardcourt</option>
                                    </select>
                                </section>
                            </article>
                            <article class="col-5 col-sm-3">
                                <section class="pb-mgr-field">
                                    <label for="newCourtRate">Rate (&#8369;/hr) *</label>
                                    <input type="number" id="newCourtRate" name="price_per_hour" min="50" step="10" placeholder="450" required>
                                </section>
                            </article>
                            <article class="col-12">
                                <button type="submit" name="add_court" class="btn btn-picklebook w-100 py-2">Add Court</button>
                            </article>
                        </form>

                        <?php if (count($courts) > 0): ?>
                            <section class="table-responsive pb-mgr-table-shell mt-auto">
                                <table class="table pb-mgr-table">
                                    <thead>
                                        <tr>
                                            <th>Court</th>
                                            <th>Surface</th>
                                            <th>Rate</th>
                                            <th class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($courts as $c): ?>
                                            <tr>
                                                <td class="fw-bold"><?php echo htmlspecialchars($c['court_name']); ?></td>
                                                <td class="small" style="color: #ACA69C;"><?php echo htmlspecialchars($c['court_type']); ?></td>
                                                <td class="fw-bold">&#8369;<?php echo number_format((float)$c['price_per_hour'], 0); ?>/hr</td>
                                                <td class="text-end">
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-light rounded-pill px-3 me-1"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#editCourtModal"
                                                            data-cid="<?php echo (int)$c['COURT_ID']; ?>"
                                                            data-cname="<?php echo htmlspecialchars($c['court_name'], ENT_QUOTES); ?>"
                                                            data-ctype="<?php echo htmlspecialchars($c['court_type'], ENT_QUOTES); ?>"
                                                            data-crate="<?php echo (float)$c['price_per_hour']; ?>">
                                                        Edit
                                                    </button>
                                                    <form method="POST" action="admin.php" class="d-inline" onsubmit="return confirm('Delete this court?');">
                                                        <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                                                        <input type="hidden" name="court_id" value="<?php echo (int)$c['COURT_ID']; ?>">
                                                        <button type="submit" name="delete_court" class="btn btn-sm btn-outline-danger rounded-pill px-3">Delete</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </section>
                        <?php else: ?>
                            <p class="small mb-0" style="color: #9D978E;">No courts added yet for this venue. Add your first court above.</p>
                        <?php endif; ?>
                    </section>
                </article>

                <!-- Panel 2: Block Unavailable Hours (Maintenance / Holidays) -->
                <article class="col-12 col-lg-6">
                    <section class="pb-mgr-card h-100 d-flex flex-column">
                        <header class="d-flex justify-content-between align-items-center mb-3">
                            <article>
                                <span class="pb-eyebrow mb-1">SCHEDULE OVERRIDE</span>
                                <h2 class="h4 fw-bold text-light mb-0">Block Maintenance / Holiday Hours</h2>
                            </article>
                            <span class="pb-count-pill"><?php echo count($blocked_hours); ?> blocked</span>
                        </header>

                        <form method="POST" action="admin.php" class="row g-2 mb-4">
                            <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                            <article class="col-12 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="blkCourt">Court *</label>
                                    <select id="blkCourt" name="court_id" required>
                                        <?php if (count($courts) > 0): ?>
                                            <?php foreach ($courts as $c): ?>
                                                <option value="<?php echo (int)$c['COURT_ID']; ?>"><?php echo htmlspecialchars($c['court_name']); ?></option>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <option value="0">Add a court first</option>
                                        <?php endif; ?>
                                    </select>
                                </section>
                            </article>
                            <article class="col-6 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="blkDate">Date *</label>
                                    <input type="date" id="blkDate" name="block_date" min="<?php echo date('Y-m-d'); ?>" value="<?php echo date('Y-m-d'); ?>" required>
                                </section>
                            </article>
                            <article class="col-6 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="blkTime">Hour Slot *</label>
                                    <select id="blkTime" name="start_time" required>
                                        <?php for ($h = 6; $h <= 21; $h++):
                                            $val_24 = str_pad((string)$h, 2, '0', STR_PAD_LEFT) . ':00:00';
                                            $lbl_12 = date('g:i A', strtotime($val_24)) . ' – ' . date('g:i A', strtotime('+1 hour', strtotime($val_24)));
                                        ?>
                                            <option value="<?php echo $val_24; ?>"><?php echo $lbl_12; ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </section>
                            </article>
                            <article class="col-12 col-sm-8">
                                <section class="pb-mgr-field">
                                    <label for="blkReason">Reason</label>
                                    <input type="text" id="blkReason" name="reason" placeholder="e.g. Net Replacement / Holiday Closure">
                                </section>
                            </article>
                            <article class="col-12 col-sm-4">
                                <button type="submit" name="block_hour" class="btn btn-picklebook w-100 h-100 py-2" <?php echo (count($courts) === 0) ? 'disabled' : ''; ?>>
                                    Block Slot
                                </button>
                            </article>
                        </form>

                        <?php if (count($blocked_hours) > 0): ?>
                            <section class="table-responsive pb-mgr-table-shell mt-auto">
                                <table class="table pb-mgr-table">
                                    <thead>
                                        <tr>
                                            <th>Court &amp; Date</th>
                                            <th>Hour</th>
                                            <th>Reason</th>
                                            <th class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($blocked_hours as $bh):
                                            $raw_d = $bh['block_date'];
                                            $d_str = ($raw_d instanceof DateTime) ? $raw_d->format('M d, Y') : date('M d, Y', strtotime((string)$raw_d));
                                            $raw_t = $bh['start_time'];
                                            $t_24 = ($raw_t instanceof DateTime) ? $raw_t->format('H:i:s') : substr((string)$raw_t, 0, 8);
                                            $t_lbl = date('g:i A', strtotime($t_24));
                                        ?>
                                            <tr>
                                                <td>
                                                    <strong class="d-block"><?php echo htmlspecialchars($bh['court_name']); ?></strong>
                                                    <span class="small" style="color: #ACA69C;"><?php echo htmlspecialchars($d_str); ?></span>
                                                </td>
                                                <td class="fw-semibold"><?php echo $t_lbl; ?></td>
                                                <td class="small" style="color: #ACA69C;"><?php echo htmlspecialchars($bh['reason'] ?? 'Maintenance'); ?></td>
                                                <td class="text-end">
                                                    <form method="POST" action="admin.php" class="d-inline">
                                                        <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                                                        <input type="hidden" name="block_id" value="<?php echo (int)$bh['BLOCK_ID']; ?>">
                                                        <button type="submit" name="unblock_hour" class="btn btn-sm btn-outline-light rounded-pill px-3">Unblock</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </section>
                        <?php else: ?>
                            <p class="small mb-0" style="color: #9D978E;">No blocked maintenance or holiday hours for this venue.</p>
                        <?php endif; ?>
                    </section>
                </article>

                <!-- Panel 3: Manage Open Play Sessions -->
                <article class="col-12 col-lg-6">
                    <section class="pb-mgr-card h-100 d-flex flex-column">
                        <header class="d-flex justify-content-between align-items-center mb-3">
                            <article>
                                <span class="pb-eyebrow mb-1">COMMUNITY ROTATIONS</span>
                                <h2 class="h4 fw-bold text-light mb-0">Open Play Sessions</h2>
                            </article>
                            <span class="pb-count-pill"><?php echo count($open_plays); ?> session<?php echo count($open_plays) === 1 ? '' : 's'; ?></span>
                        </header>

                        <form method="POST" action="admin.php" class="row g-2 mb-4">
                            <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                            <article class="col-12 col-sm-7">
                                <section class="pb-mgr-field">
                                    <label for="opTitle">Session Title *</label>
                                    <input type="text" id="opTitle" name="title" placeholder="e.g. Friday Night Paddle Stack" required>
                                </section>
                            </article>
                            <article class="col-12 col-sm-5">
                                <section class="pb-mgr-field">
                                    <label for="opSkill">Skill Level</label>
                                    <select id="opSkill" name="skill_level">
                                        <option value="All Levels">All Levels</option>
                                        <option value="Beginner">Beginner</option>
                                        <option value="Intermediate">Intermediate</option>
                                        <option value="Advanced">Advanced</option>
                                    </select>
                                </section>
                            </article>
                            <article class="col-12 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="opDate">Play Date *</label>
                                    <input type="date" id="opDate" name="play_date" min="<?php echo date('Y-m-d'); ?>" value="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" required>
                                </section>
                            </article>
                            <article class="col-6 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="opStart">Start Time</label>
                                    <input type="time" id="opStart" name="start_time" value="18:00" required>
                                </section>
                            </article>
                            <article class="col-6 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="opEnd">End Time</label>
                                    <input type="time" id="opEnd" name="end_time" value="21:00" required>
                                </section>
                            </article>
                            <article class="col-6 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="opSlots">Max Slots *</label>
                                    <input type="number" id="opSlots" name="max_slots" min="2" max="64" value="16" required>
                                </section>
                            </article>
                            <article class="col-6 col-sm-4">
                                <section class="pb-mgr-field">
                                    <label for="opPrice">Fee / Player (&#8369;)</label>
                                    <input type="number" id="opPrice" name="price" min="0" step="10" value="300" required>
                                </section>
                            </article>
                            <article class="col-12 col-sm-4">
                                <button type="submit" name="add_openplay" class="btn btn-picklebook w-100 h-100 py-2">Host Session</button>
                            </article>
                        </form>

                        <?php if (count($open_plays) > 0): ?>
                            <section class="table-responsive pb-mgr-table-shell mt-auto">
                                <table class="table pb-mgr-table">
                                    <thead>
                                        <tr>
                                            <th>Session</th>
                                            <th>Date &amp; Roster</th>
                                            <th>Fee</th>
                                            <th class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($open_plays as $op):
                                            $raw_pd = $op['play_date'];
                                            $pd_ymd = ($raw_pd instanceof DateTime) ? $raw_pd->format('Y-m-d') : date('Y-m-d', strtotime((string)$raw_pd));
                                            $pd_lbl = ($raw_pd instanceof DateTime) ? $raw_pd->format('M d, Y') : date('M d, Y', strtotime((string)$raw_pd));

                                            $raw_st = $op['start_time'];
                                            $st_hm = ($raw_st instanceof DateTime) ? $raw_st->format('H:i') : substr((string)$raw_st, 0, 5);
                                            $raw_et = $op['end_time'];
                                            $et_hm = ($raw_et instanceof DateTime) ? $raw_et->format('H:i') : substr((string)$raw_et, 0, 5);
                                        ?>
                                            <tr>
                                                <td>
                                                    <strong class="d-block"><?php echo htmlspecialchars($op['title']); ?></strong>
                                                    <span class="small" style="color: #ACA69C;"><?php echo htmlspecialchars($op['skill_level']); ?></span>
                                                </td>
                                                <td>
                                                    <strong class="d-block"><?php echo htmlspecialchars($pd_lbl); ?></strong>
                                                    <span class="small" style="color: #4ADE80;"><?php echo (int)$op['taken_slots'] . ' / ' . (int)$op['max_slots']; ?> players</span>
                                                </td>
                                                <td class="fw-bold">&#8369;<?php echo number_format((float)$op['price'], 0); ?></td>
                                                <td class="text-end">
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-light rounded-pill px-3 me-1"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#editOpenPlayModal"
                                                            data-opid="<?php echo (int)$op['OPENPLAY_ID']; ?>"
                                                            data-title="<?php echo htmlspecialchars($op['title'], ENT_QUOTES); ?>"
                                                            data-skill="<?php echo htmlspecialchars($op['skill_level'], ENT_QUOTES); ?>"
                                                            data-date="<?php echo $pd_ymd; ?>"
                                                            data-start="<?php echo $st_hm; ?>"
                                                            data-end="<?php echo $et_hm; ?>"
                                                            data-slots="<?php echo (int)$op['max_slots']; ?>"
                                                            data-price="<?php echo (float)$op['price']; ?>">
                                                        Edit
                                                    </button>
                                                    <form method="POST" action="admin.php" class="d-inline" onsubmit="return confirm('Delete this Open Play session?');">
                                                        <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                                                        <input type="hidden" name="openplay_id" value="<?php echo (int)$op['OPENPLAY_ID']; ?>">
                                                        <button type="submit" name="delete_openplay" class="btn btn-sm btn-outline-danger rounded-pill px-3">Delete</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </section>
                        <?php else: ?>
                            <p class="small mb-0" style="color: #9D978E;">No Open Play sessions scheduled for this venue yet.</p>
                        <?php endif; ?>
                    </section>
                </article>

                <!-- Panel 4: Live Court Bookings Monitor -->
                <article class="col-12 col-lg-6">
                    <section class="pb-mgr-card h-100 d-flex flex-column">
                        <header class="d-flex justify-content-between align-items-center mb-3">
                            <article>
                                <span class="pb-eyebrow mb-1">RESERVATIONS FEED</span>
                                <h2 class="h4 fw-bold text-light mb-0">Live Court Bookings</h2>
                            </article>
                            <span class="pb-count-pill"><?php echo count($venue_bookings); ?> total</span>
                        </header>

                        <?php if (count($venue_bookings) > 0): ?>
                            <section class="table-responsive pb-mgr-table-shell">
                                <table class="table pb-mgr-table">
                                    <thead>
                                        <tr>
                                            <th>Player</th>
                                            <th>Court &amp; Slot</th>
                                            <th>Status</th>
                                            <th class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($venue_bookings as $vb):
                                            $pname = trim(($vb['first_name'] ?? '') . ' ' . ($vb['last_name'] ?? ''));
                                            if ($pname === '') $pname = $vb['email'];

                                            $raw_bd = $vb['booking_date'];
                                            $bd_str = ($raw_bd instanceof DateTime) ? $raw_bd->format('M d, Y') : date('M d, Y', strtotime((string)$raw_bd));
                                            $raw_st = $vb['start_time'];
                                            $st_24 = ($raw_st instanceof DateTime) ? $raw_st->format('H:i:s') : substr((string)$raw_st, 0, 8);
                                            $st_lbl = date('g:i A', strtotime($st_24));
                                            $is_conf = (strtolower($vb['status'] ?? '') === 'confirmed');
                                        ?>
                                            <tr>
                                                <td>
                                                    <strong class="d-block"><?php echo htmlspecialchars($pname); ?></strong>
                                                    <span class="small" style="color: #ACA69C;"><?php echo htmlspecialchars($vb['mobile_no'] ?? $vb['email']); ?></span>
                                                </td>
                                                <td>
                                                    <strong class="d-block"><?php echo htmlspecialchars($vb['court_name']); ?></strong>
                                                    <span class="small" style="color: #ACA69C;"><?php echo htmlspecialchars($bd_str . ' • ' . $st_lbl); ?></span>
                                                </td>
                                                <td>
                                                    <?php if ($is_conf): ?>
                                                        <span class="badge rounded-pill" style="background-color: rgba(34, 197, 94, 0.18); color: #4ADE80; border: 1px solid rgba(34, 197, 94, 0.4);">Confirmed</span>
                                                    <?php else: ?>
                                                        <span class="badge rounded-pill" style="background-color: rgba(221, 46, 40, 0.18); color: #FF8A85; border: 1px solid rgba(221, 46, 40, 0.45);">Cancelled</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-end">
                                                    <?php if ($is_conf): ?>
                                                        <form method="POST" action="admin.php" class="d-inline" onsubmit="return confirm('Cancel this player reservation?');">
                                                            <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                                                            <input type="hidden" name="booking_id" value="<?php echo (int)$vb['BOOKING_ID']; ?>">
                                                            <button type="submit" name="manager_cancel_booking" class="btn btn-sm btn-outline-danger rounded-pill px-3">Cancel</button>
                                                        </form>
                                                    <?php else: ?>
                                                        <span class="small" style="color: #6B655E;">—</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </section>
                        <?php else: ?>
                            <p class="small mb-0" style="color: #9D978E;">No player court bookings recorded yet for <?php echo htmlspecialchars($active_venue['venue_name']); ?>.</p>
                        <?php endif; ?>
                    </section>
                </article>
            </section>
        <?php endif; ?>
    </section>
</section>

<!-- Modal: Add New Venue -->
<section class="modal fade pb-mgr-modal" id="addVenueModal" tabindex="-1" aria-hidden="true">
    <section class="modal-dialog modal-dialog-centered modal-lg">
        <section class="modal-content p-2">
            <header class="modal-header border-0">
                <article>
                    <span class="pb-eyebrow d-block mb-1">MULTI-VENUE MANAGEMENT</span>
                    <h3 class="h5 fw-bold text-light mb-0">Add Another Pickleball Venue</h3>
                </article>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </header>
            <form method="POST" action="admin.php" enctype="multipart/form-data">
                <section class="modal-body">
                    <section class="row g-3 mb-3">
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="addVName">Venue Name *</label>
                                <input type="text" id="addVName" name="venue_name" placeholder="e.g. Cavite Kitchen Club" required>
                            </section>
                        </article>
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="addVCity">City / Province *</label>
                                <input type="text" id="addVCity" name="city" placeholder="e.g. Imus, Cavite" required>
                            </section>
                        </article>
                    </section>
                    <section class="row g-3">
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="addVAddr">Street / Barangay Address</label>
                                <input type="text" id="addVAddr" name="address_line" placeholder="e.g. Buhay na Tubig, Imus">
                            </section>
                        </article>
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="addVPhoto">Cover Photo</label>
                                <input type="file" id="addVPhoto" name="venue_photo" accept="image/*">
                            </section>
                        </article>
                    </section>
                </section>
                <footer class="modal-footer border-0">
                    <button type="button" class="pb-btn-ghost-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_venue" class="btn btn-picklebook px-4">Create Venue</button>
                </footer>
            </form>
        </section>
    </section>
</section>

<!-- Modal: Edit Active Venue -->
<?php if ($active_venue): ?>
<section class="modal fade pb-mgr-modal" id="editVenueModal" tabindex="-1" aria-hidden="true">
    <section class="modal-dialog modal-dialog-centered modal-lg">
        <section class="modal-content p-2">
            <header class="modal-header border-0">
                <article>
                    <span class="pb-eyebrow d-block mb-1">FACILITY DETAILS</span>
                    <h3 class="h5 fw-bold text-light mb-0">Edit Venue Information</h3>
                </article>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </header>
            <form method="POST" action="admin.php" enctype="multipart/form-data">
                <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                <section class="modal-body">
                    <section class="row g-3 mb-3">
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="editVName">Venue Name *</label>
                                <input type="text" id="editVName" name="venue_name" value="<?php echo htmlspecialchars($active_venue['venue_name']); ?>" required>
                            </section>
                        </article>
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="editVCity">City *</label>
                                <input type="text" id="editVCity" name="city" value="<?php echo htmlspecialchars($active_venue['city']); ?>" required>
                            </section>
                        </article>
                    </section>
                    <section class="row g-3">
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="editVAddr">Address Line</label>
                                <input type="text" id="editVAddr" name="address_line" value="<?php echo htmlspecialchars($active_venue['address_line'] ?? ''); ?>">
                            </section>
                        </article>
                        <article class="col-12 col-md-6">
                            <section class="pb-mgr-field">
                                <label for="editVPhoto">Replace Photo (Optional)</label>
                                <input type="file" id="editVPhoto" name="venue_photo" accept="image/*">
                            </section>
                        </article>
                    </section>
                </section>
                <footer class="modal-footer border-0">
                    <button type="button" class="pb-btn-ghost-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_venue" class="btn btn-picklebook px-4">Save Changes</button>
                </footer>
            </form>
        </section>
    </section>
</section>
<?php endif; ?>

<!-- Modal: Edit Court -->
<section class="modal fade pb-mgr-modal" id="editCourtModal" tabindex="-1" aria-hidden="true">
    <section class="modal-dialog modal-dialog-centered">
        <section class="modal-content p-2">
            <header class="modal-header border-0">
                <h3 class="h5 fw-bold text-light mb-0">Edit Court &amp; Rate</h3>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </header>
            <form method="POST" action="admin.php">
                <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                <input type="hidden" id="editCourtId" name="court_id" value="0">
                <section class="modal-body d-flex flex-column gap-3">
                    <section class="pb-mgr-field">
                        <label for="editCourtName">Court Name *</label>
                        <input type="text" id="editCourtName" name="court_name" required>
                    </section>
                    <section class="pb-mgr-field">
                        <label for="editCourtType">Surface Type</label>
                        <select id="editCourtType" name="court_type">
                            <option value="Indoor Acrylic">Indoor Acrylic</option>
                            <option value="Indoor Cushion">Indoor Cushion</option>
                            <option value="Outdoor Hardcourt">Outdoor Hardcourt</option>
                        </select>
                    </section>
                    <section class="pb-mgr-field">
                        <label for="editCourtRate">Hourly Rate (&#8369;) *</label>
                        <input type="number" id="editCourtRate" name="price_per_hour" min="50" step="10" required>
                    </section>
                </section>
                <footer class="modal-footer border-0">
                    <button type="button" class="pb-btn-ghost-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_court" class="btn btn-picklebook px-4">Update Court</button>
                </footer>
            </form>
        </section>
    </section>
</section>

<!-- Modal: Edit Open Play -->
<section class="modal fade pb-mgr-modal" id="editOpenPlayModal" tabindex="-1" aria-hidden="true">
    <section class="modal-dialog modal-dialog-centered">
        <section class="modal-content p-2">
            <header class="modal-header border-0">
                <h3 class="h5 fw-bold text-light mb-0">Edit Open Play Session</h3>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </header>
            <form method="POST" action="admin.php">
                <input type="hidden" name="venue_id" value="<?php echo $active_venue_id; ?>">
                <input type="hidden" id="editOpId" name="openplay_id" value="0">
                <section class="modal-body d-flex flex-column gap-3">
                    <section class="pb-mgr-field">
                        <label for="editOpTitle">Session Title *</label>
                        <input type="text" id="editOpTitle" name="title" required>
                    </section>
                    <section class="row g-2">
                        <article class="col-6">
                            <section class="pb-mgr-field">
                                <label for="editOpSkill">Skill Level</label>
                                <select id="editOpSkill" name="skill_level">
                                    <option value="All Levels">All Levels</option>
                                    <option value="Beginner">Beginner</option>
                                    <option value="Intermediate">Intermediate</option>
                                    <option value="Advanced">Advanced</option>
                                </select>
                            </section>
                        </article>
                        <article class="col-6">
                            <section class="pb-mgr-field">
                                <label for="editOpDate">Play Date *</label>
                                <input type="date" id="editOpDate" name="play_date" required>
                            </section>
                        </article>
                    </section>
                    <section class="row g-2">
                        <article class="col-6">
                            <section class="pb-mgr-field">
                                <label for="editOpStart">Start Time</label>
                                <input type="time" id="editOpStart" name="start_time" required>
                            </section>
                        </article>
                        <article class="col-6">
                            <section class="pb-mgr-field">
                                <label for="editOpEnd">End Time</label>
                                <input type="time" id="editOpEnd" name="end_time" required>
                            </section>
                        </article>
                    </section>
                    <section class="row g-2">
                        <article class="col-6">
                            <section class="pb-mgr-field">
                                <label for="editOpSlots">Max Slots *</label>
                                <input type="number" id="editOpSlots" name="max_slots" min="2" max="64" required>
                            </section>
                        </article>
                        <article class="col-6">
                            <section class="pb-mgr-field">
                                <label for="editOpPrice">Fee / Player (&#8369;)</label>
                                <input type="number" id="editOpPrice" name="price" min="0" step="10" required>
                            </section>
                        </article>
                    </section>
                </section>
                <footer class="modal-footer border-0">
                    <button type="button" class="pb-btn-ghost-pill" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_openplay" class="btn btn-picklebook px-4">Save Session</button>
                </footer>
            </form>
        </section>
    </section>
</section>

<script>
(function() {
    var editCourtModal = document.getElementById('editCourtModal');
    if (editCourtModal) {
        editCourtModal.addEventListener('show.bs.modal', function(event) {
            var btn = event.relatedTarget;
            if (!btn) return;
            document.getElementById('editCourtId').value = btn.getAttribute('data-cid') || '0';
            document.getElementById('editCourtName').value = btn.getAttribute('data-cname') || '';
            document.getElementById('editCourtType').value = btn.getAttribute('data-ctype') || 'Indoor Acrylic';
            document.getElementById('editCourtRate').value = btn.getAttribute('data-crate') || '450';
        });
    }

    var editOpModal = document.getElementById('editOpenPlayModal');
    if (editOpModal) {
        editOpModal.addEventListener('show.bs.modal', function(event) {
            var btn = event.relatedTarget;
            if (!btn) return;
            document.getElementById('editOpId').value = btn.getAttribute('data-opid') || '0';
            document.getElementById('editOpTitle').value = btn.getAttribute('data-title') || '';
            document.getElementById('editOpSkill').value = btn.getAttribute('data-skill') || 'All Levels';
            document.getElementById('editOpDate').value = btn.getAttribute('data-date') || '';
            document.getElementById('editOpStart').value = btn.getAttribute('data-start') || '18:00';
            document.getElementById('editOpEnd').value = btn.getAttribute('data-end') || '21:00';
            document.getElementById('editOpSlots').value = btn.getAttribute('data-slots') || '16';
            document.getElementById('editOpPrice').value = btn.getAttribute('data-price') || '300';
        });
    }
})();
</script>

<?php include 'footer.php'; ?>