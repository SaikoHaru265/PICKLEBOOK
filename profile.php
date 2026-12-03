<?php
include 'connect.php';

if (!isset($_SESSION['account_id'])) {
    header("Location: login.php");
    exit;
}

$account_id = (int)$_SESSION['account_id'];
$role = $_SESSION['role'] ?? 'player';

$alert_type = '';
$alert_msg = '';

// Fetch current account & profile details
$sql_user = "SELECT A.ACCOUNT_ID, A.email, A.username, A.role,
                    P.first_name, P.last_name, P.mobile_no, P.city,
                    P.preferred_sport, P.skill_level, P.avatar_path
             FROM ACCOUNTS A
             LEFT JOIN PROFILES P ON A.ACCOUNT_ID = P.ACCOUNT_ID
             WHERE A.ACCOUNT_ID = $account_id";
$res_user = sqlsrv_query($connected, $sql_user);
$user_data = ($res_user) ? sqlsrv_fetch_array($res_user, SQLSRV_FETCH_ASSOC) : [];

// Handle Profile Update Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_profile'])) {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $mobile_no = trim($_POST['mobile_no'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $preferred_sport = trim($_POST['preferred_sport'] ?? 'Pickleball - Doubles');
    $skill_level = trim($_POST['skill_level'] ?? 'Kitchen Rookie (Beginner)');
    $new_password = $_POST['new_password'] ?? '';

    if ($first_name === '' || $last_name === '' || $username === '' || $mobile_no === '' || $city === '') {
        $alert_type = 'danger';
        $alert_msg = 'First name, last name, username, mobile number, and city are required.';
    } else {
        $safe_username = str_replace("'", "''", $username);
        $res_dup = sqlsrv_query(
            $connected,
            "SELECT ACCOUNT_ID FROM ACCOUNTS WHERE username = '$safe_username' AND ACCOUNT_ID <> $account_id"
        );
        if ($res_dup && sqlsrv_fetch_array($res_dup, SQLSRV_FETCH_ASSOC)) {
            $alert_type = 'danger';
            $alert_msg = 'That username is already taken by another account.';
        } else {
            $avatar_path = $user_data['avatar_path'] ?? '';

            // Handle optional avatar replacement
            if (isset($_FILES['avatar_photo']) && $_FILES['avatar_photo']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = 'uploads/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                $ext = strtolower(pathinfo($_FILES['avatar_photo']['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
                if (in_array($ext, $allowed)) {
                    $new_file = 'avatar_' . $account_id . '_' . time() . '.' . $ext;
                    $dest = $upload_dir . $new_file;
                    if (move_uploaded_file($_FILES['avatar_photo']['tmp_name'], $dest)) {
                        $avatar_path = $dest;
                    }
                } else {
                    $alert_type = 'danger';
                    $alert_msg = 'Avatar must be a JPG, PNG, WEBP, or GIF image.';
                }
            }

            if ($alert_type === '') {
                // Update ACCOUNTS table
                if ($new_password !== '') {
                    $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                    $safe_pass = str_replace("'", "''", $hashed);
                    $sql_upd_acc = "UPDATE ACCOUNTS SET username = '$safe_username', password = '$safe_pass' WHERE ACCOUNT_ID = $account_id";
                } else {
                    $sql_upd_acc = "UPDATE ACCOUNTS SET username = '$safe_username' WHERE ACCOUNT_ID = $account_id";
                }
                sqlsrv_query($connected, $sql_upd_acc);

                $safe_fn = str_replace("'", "''", $first_name);
                $safe_ln = str_replace("'", "''", $last_name);
                $safe_mob = str_replace("'", "''", $mobile_no);
                $safe_city = str_replace("'", "''", $city);
                $safe_sport = str_replace("'", "''", $preferred_sport);
                $safe_skill = str_replace("'", "''", $skill_level);
                $safe_av = str_replace("'", "''", $avatar_path);

                // Check if PROFILES row exists
                $res_chk_prof = sqlsrv_query($connected, "SELECT ACCOUNT_ID FROM PROFILES WHERE ACCOUNT_ID = $account_id");
                if ($res_chk_prof && sqlsrv_fetch_array($res_chk_prof, SQLSRV_FETCH_ASSOC)) {
                    $sql_upd_prof = "UPDATE PROFILES
                                     SET first_name = '$safe_fn',
                                         last_name = '$safe_ln',
                                         mobile_no = '$safe_mob',
                                         city = '$safe_city',
                                         preferred_sport = '$safe_sport',
                                         skill_level = '$safe_skill',
                                         avatar_path = '$safe_av'
                                     WHERE ACCOUNT_ID = $account_id";
                } else {
                    $sql_upd_prof = "INSERT INTO PROFILES (ACCOUNT_ID, first_name, last_name, mobile_no, city, preferred_sport, skill_level, avatar_path)
                                     VALUES ($account_id, '$safe_fn', '$safe_ln', '$safe_mob', '$safe_city', '$safe_sport', '$safe_skill', '$safe_av')";
                }

                if (sqlsrv_query($connected, $sql_upd_prof)) {
                    $_SESSION['username'] = $username;
                    $_SESSION['first_name'] = $first_name;
                    $_SESSION['last_name'] = $last_name;
                    $_SESSION['avatar_path'] = $avatar_path;

                    $alert_type = 'success';
                    $alert_msg = 'Your profile settings and avatar have been updated.';

                    // Refresh user data
                    $res_user = sqlsrv_query($connected, $sql_user);
                    $user_data = ($res_user) ? sqlsrv_fetch_array($res_user, SQLSRV_FETCH_ASSOC) : [];
                } else {
                    $alert_type = 'danger';
                    $alert_msg = 'Could not update profile in database.';
                }
            }
        }
    }
}

$display_name = trim(($user_data['first_name'] ?? '') . ' ' . ($user_data['last_name'] ?? ''));
if ($display_name === '') {
    $display_name = $user_data['username'] ?? 'PickleBook User';
}
$initials = strtoupper(substr($user_data['first_name'] ?? $display_name, 0, 1));
$avatar_src = $user_data['avatar_path'] ?? '';

$pagetitle = "My Profile | PickleBook";
include 'header.php';
?>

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

            <a href="<?php echo ($role === 'manager') ? 'admin.php' : 'my_bookings.php'; ?>" class="pb-btn-ghost-pill">
                <span><?php echo ($role === 'manager') ? 'Back to Owner Workspace' : 'View My bookings'; ?></span>
                <span aria-hidden="true">&rarr;</span>
            </a>
        </header>
    </section>
</section>

<section class="pb-dark-band">
    <section class="container">
        <?php if ($alert_msg !== ''): ?>
            <section class="alert alert-<?php echo $alert_type; ?> rounded-4 mb-4" role="alert">
                <?php echo htmlspecialchars($alert_msg); ?>
            </section>
        <?php endif; ?>

        <section class="row g-4 align-items-start">
            <!-- Left Identity Summary Card -->
            <article class="col-12 col-lg-4">
                <section class="pb-prof-card text-center">
                    <figure class="pb-prof-avatar-ring">
                        <?php if ($avatar_src !== '' && file_exists($avatar_src)): ?>
                            <img src="<?php echo htmlspecialchars($avatar_src); ?>" alt="<?php echo htmlspecialchars($display_name); ?>">
                        <?php else: ?>
                            <span><?php echo htmlspecialchars($initials); ?></span>
                        <?php endif; ?>
                    </figure>

                    <span class="pb-surface-pill mb-2">
                        <span class="pb-media-dot"></span>
                        <span><?php echo ($role === 'manager') ? 'Venue Manager' : 'Verified Player'; ?></span>
                    </span>

                    <h2 class="h4 fw-bold text-light mt-2 mb-1"><?php echo htmlspecialchars($display_name); ?></h2>
                    <p class="small mb-3" style="color: #9D978E;">@<?php echo htmlspecialchars($user_data['username'] ?? ''); ?></p>

                    <hr style="border-color: #34312F;">

                    <section class="text-start small d-flex flex-column gap-2 mt-3" style="color: #C9C3B8;">
                        <p class="mb-0 d-flex justify-content-between">
                            <span style="color: #8A847C;">Email</span>
                            <strong><?php echo htmlspecialchars($user_data['email'] ?? ''); ?></strong>
                        </p>
                        <p class="mb-0 d-flex justify-content-between">
                            <span style="color: #8A847C;">City</span>
                            <strong><?php echo htmlspecialchars($user_data['city'] ?? 'Not set'); ?></strong>
                        </p>
                        <p class="mb-0 d-flex justify-content-between">
                            <span style="color: #8A847C;">Format</span>
                            <strong><?php echo htmlspecialchars($user_data['preferred_sport'] ?? 'Pickleball - Doubles'); ?></strong>
                        </p>
                        <p class="mb-0 d-flex justify-content-between">
                            <span style="color: #8A847C;">Skill</span>
                            <strong><?php echo htmlspecialchars($user_data['skill_level'] ?? 'Kitchen Rookie (Beginner)'); ?></strong>
                        </p>
                    </section>
                </section>
            </article>

            <!-- Right Editable Profile Form -->
            <article class="col-12 col-lg-8">
                <section class="pb-prof-card">
                    <header class="mb-4">
                        <span class="pb-eyebrow mb-1">EDIT DETAILS</span>
                        <h3 class="h4 fw-bold text-light mb-0">Profile &amp; Preferences</h3>
                    </header>

                    <form method="POST" action="profile.php" enctype="multipart/form-data">
                        <section class="row g-3 mb-3">
                            <article class="col-12 col-md-6">
                                <section class="pb-prof-field">
                                    <label for="profFirstName">First Name *</label>
                                    <input type="text" id="profFirstName" name="first_name" value="<?php echo htmlspecialchars($user_data['first_name'] ?? ''); ?>" required>
                                </section>
                            </article>

                            <article class="col-12 col-md-6">
                                <section class="pb-prof-field">
                                    <label for="profLastName">Last Name *</label>
                                    <input type="text" id="profLastName" name="last_name" value="<?php echo htmlspecialchars($user_data['last_name'] ?? ''); ?>" required>
                                </section>
                            </article>
                        </section>

                        <section class="row g-3 mb-3">
                            <article class="col-12 col-md-6">
                                <section class="pb-prof-field">
                                    <label for="profUsername">Username *</label>
                                    <input type="text" id="profUsername" name="username" value="<?php echo htmlspecialchars($user_data['username'] ?? ''); ?>" required>
                                </section>
                            </article>

                            <article class="col-12 col-md-6">
                                <section class="pb-prof-field">
                                    <label for="profMobile">Mobile Number *</label>
                                    <input type="text" id="profMobile" name="mobile_no" value="<?php echo htmlspecialchars($user_data['mobile_no'] ?? ''); ?>" required>
                                </section>
                            </article>
                        </section>

                        <section class="row g-3 mb-3">
                            <article class="col-12 col-md-6">
                                <section class="pb-prof-field">
                                    <label for="profCity">City / Location *</label>
                                    <input type="text" id="profCity" name="city" value="<?php echo htmlspecialchars($user_data['city'] ?? ''); ?>" required>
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
                                        $formats = ['Pickleball - Doubles', 'Pickleball - Singles', 'Mixed Doubles', 'All Formats'];
                                        $cur_fmt = $user_data['preferred_sport'] ?? 'Pickleball - Doubles';
                                        foreach ($formats as $fmt):
                                        ?>
                                            <option value="<?php echo htmlspecialchars($fmt); ?>" <?php echo ($cur_fmt === $fmt) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($fmt); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </section>
                            </article>

                            <article class="col-12 col-md-6">
                                <section class="pb-prof-field">
                                    <label for="profSkill">Skill Level</label>
                                    <select id="profSkill" name="skill_level">
                                        <?php
                                        $levels = ['Kitchen Rookie (Beginner)', 'Intermediate (3.0 - 3.5)', 'Advanced (4.0+)', 'All Levels'];
                                        $cur_lvl = $user_data['skill_level'] ?? 'Kitchen Rookie (Beginner)';
                                        foreach ($levels as $lvl):
                                        ?>
                                            <option value="<?php echo htmlspecialchars($lvl); ?>" <?php echo ($cur_lvl === $lvl) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($lvl); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </section>
                            </article>
                        </section>

                        <section class="pb-prof-field mb-4">
                            <label for="profNewPass">New Password (Leave blank to keep current password)</label>
                            <input type="password" id="profNewPass" name="new_password" placeholder="Enter new password only if changing">
                        </section>

                        <button type="submit" name="save_profile" class="btn btn-picklebook px-4 py-3">
                            Save Profile Changes
                        </button>
                    </form>
                </section>
            </article>
        </section>
    </section>
</section>

<?php include 'footer.php'; ?>