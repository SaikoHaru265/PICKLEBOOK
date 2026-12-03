<?php
include 'connect.php';

$selected_role = $_GET['role'] ?? 'player';
if ($selected_role != 'manager') {
    $selected_role = 'player';
}

$error = "";

if (isset($_POST['btnregister'])) {
    $role = $_POST['role'];
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $mobile_no = trim($_POST['mobile_no']);
    $city = trim($_POST['city']);

    $preferred_sport = ($role == 'player') ? $_POST['preferred_sport'] : NULL;
    $skill_level = ($role == 'player') ? $_POST['skill_level'] : NULL;

    $check_sql = "SELECT ACCOUNT_ID FROM ACCOUNTS WHERE email = '$email'";
    $check_res = sqlsrv_query($connected, $check_sql);

    if ($check_res && sqlsrv_fetch_array($check_res)) {
        $error = "That email address is already registered.";
    } else {
        $avatar_path = "";
        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] == 0) {
            $target_dir = "uploads/";
            $file_name = time() . "_" . basename($_FILES['avatar']['name']);
            $target_file = $target_dir . $file_name;
            $ext = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'gif'];

            if (in_array($ext, $allowed)) {
                if (move_uploaded_file($_FILES['avatar']['tmp_name'], $target_file)) {
                    $avatar_path = $target_file;
                }
            }
        }

        $sql_acc = "INSERT INTO ACCOUNTS (email, password, username, role) VALUES ('$email', '$password', '$username', '$role')";
        $res_acc = sqlsrv_query($connected, $sql_acc);

        if ($res_acc) {
            $sql_max = "SELECT MAX(ACCOUNT_ID) AS NEW_ID FROM ACCOUNTS";
            $res_max = sqlsrv_query($connected, $sql_max);
            $row_max = sqlsrv_fetch_array($res_max);
            $accountid = $row_max['NEW_ID'];

            $sport_val = ($preferred_sport != NULL) ? "'$preferred_sport'" : "NULL";
            $skill_val = ($skill_level != NULL) ? "'$skill_level'" : "NULL";
            $avatar_val = ($avatar_path != "") ? "'$avatar_path'" : "NULL";

            $sql_prof = "INSERT INTO PROFILES (ACCOUNT_ID, first_name, last_name, mobile_no, city, preferred_sport, skill_level, avatar_path)
                         VALUES ($accountid, '$first_name', '$last_name', '$mobile_no', '$city', $sport_val, $skill_val, $avatar_val)";
            $res_prof = sqlsrv_query($connected, $sql_prof);

            if ($res_prof) {
                header("Location: login.php?registered=1");
                exit;
            } else {
                $error = "Profile creation failed. Please check your inputs.";
            }
        } else {
            $error = "Account registration failed. Username or email may already exist.";
        }
    }
}

$pagetitle = "Create Account | PickleBook";
include 'header.php';
?>

<section class="container py-5">
    <section class="row justify-content-center">
        <article class="col-12 col-md-9 col-lg-7">
            <section class="card p-4 p-md-5 shadow-sm">
                <header class="text-center mb-4">
                    <span class="badge-live d-inline-block mb-2">Join PickleBook</span>
                    <h2 class="mb-1">Create your account</h2>
                    <p class="text-muted small mb-0">Book indoor courts, join open plays, or list your venue.</p>
                </header>

                <?php if ($error != ""): ?>
                    <p class="alert alert-danger py-2 small fw-semibold"><?php echo $error; ?></p>
                <?php endif; ?>

                <form method="POST" action="register.php" enctype="multipart/form-data">
                    <fieldset class="mb-4">
                        <legend class="fs-6 fw-bold mb-2">Select Account Type *</legend>
                        <section class="row g-2">
                            <article class="col-6">
                                <input type="radio" class="btn-check" name="role" id="rolePlayer" value="player" <?php if ($selected_role == 'player') echo 'checked'; ?> onchange="togglePlayerFields()">
                                <label class="btn btn-outline-dark w-100 py-2" for="rolePlayer">Player</label>
                            </article>
                            <article class="col-6">
                                <input type="radio" class="btn-check" name="role" id="roleManager" value="manager" <?php if ($selected_role == 'manager') echo 'checked'; ?> onchange="togglePlayerFields()">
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

<?php include 'footer.php'; ?>