<?php
include 'connect.php';

// Redirect if already signed in
if (isset($_SESSION['account_id']) && isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'manager') {
        header("Location: admin.php");
    } else {
        header("Location: player_home.php");
    }
    exit;
}

$error_msg = '';
$entered_email = '';

// Fetch The Pickle Yard Dasmariñas photo for the left showcase panel
$auth_photo = '';
$auth_venue_name = 'The Pickle Yard Dasmariñas';
$res_auth_photo = sqlsrv_query(
    $connected,
    "SELECT TOP 1 venue_name, photo_path
     FROM VENUES
     WHERE venue_name LIKE '%Pickle Yard%'
       AND photo_path IS NOT NULL
       AND photo_path <> ''"
);
if ($res_auth_photo && $ap = sqlsrv_fetch_array($res_auth_photo, SQLSRV_FETCH_ASSOC)) {
    $auth_photo = $ap['photo_path'];
    $auth_venue_name = $ap['venue_name'];
} else {
    $res_any_photo = sqlsrv_query(
        $connected,
        "SELECT TOP 1 venue_name, photo_path
         FROM VENUES
         WHERE photo_path IS NOT NULL
           AND photo_path <> ''
         ORDER BY VENUE_ID ASC"
    );
    if ($res_any_photo && $ap2 = sqlsrv_fetch_array($res_any_photo, SQLSRV_FETCH_ASSOC)) {
        $auth_photo = $ap2['photo_path'];
        $auth_venue_name = $ap2['venue_name'];
    }
}

// Handle Sign-In Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $entered_email = isset($_POST['email']) ? trim($_POST['email']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';

    if ($entered_email === '' || $password === '') {
        $error_msg = 'Please enter both your email address and password.';
    } else {
        $safe_email = str_replace("'", "''", $entered_email);
        $sql_login = "SELECT A.ACCOUNT_ID, A.email, A.password, A.username, A.role,
                             P.first_name, P.last_name
                      FROM ACCOUNTS A
                      LEFT JOIN PROFILES P ON A.ACCOUNT_ID = P.ACCOUNT_ID
                      WHERE A.email = '$safe_email'";
        $res_login = sqlsrv_query($connected, $sql_login);
        $user = ($res_login) ? sqlsrv_fetch_array($res_login, SQLSRV_FETCH_ASSOC) : null;

        if ($user && (password_verify($password, $user['password']) || $password === $user['password'])) {
            $_SESSION['account_id'] = (int)$user['ACCOUNT_ID'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['username'] = !empty($user['username']) ? $user['username'] : $user['email'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['first_name'] = !empty($user['first_name']) ? $user['first_name'] : (!empty($user['username']) ? $user['username'] : 'Player');
            $_SESSION['last_name'] = !empty($user['last_name']) ? $user['last_name'] : '';

            if ($user['role'] === 'manager') {
                header("Location: admin.php");
            } else {
                header("Location: player_home.php");
            }
            exit;
        } else {
            $error_msg = 'Invalid email address or password. Please try again.';
        }
    }
}

$pagetitle = "Sign In | PickleBook";
include 'header.php';
?>

<style>
.pb-auth-stage {
    position: relative;
    overflow: hidden;
    background:
        radial-gradient(circle at 82% 18%, rgba(221, 46, 40, 0.14) 0%, rgba(25, 23, 22, 0) 42%),
        radial-gradient(circle at 14% 85%, rgba(221, 46, 40, 0.08) 0%, rgba(25, 23, 22, 0) 38%),
        #191716;
    padding: 64px 0 80px;
    border-bottom: 1px solid #2E2B29;
}

.pb-auth-shell {
    max-width: 980px;
    margin: 0 auto;
    background-color: #242221;
    border: 1px solid #383533;
    border-radius: 24px;
    overflow: hidden;
    box-shadow: 0 26px 56px rgba(0, 0, 0, 0.42);
}

.pb-auth-media {
    position: relative;
    height: 100%;
    min-height: 510px;
    background-color: #181615;
    overflow: hidden;
}

.pb-auth-media img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center center;
    display: block;
    z-index: 0;
}

.pb-auth-media::after {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(
        180deg,
        rgba(20, 18, 17, 0.48) 0%,
        rgba(20, 18, 17, 0.32) 45%,
        rgba(20, 18, 17, 0.92) 100%
    );
    z-index: 1;
    pointer-events: none;
}

.pb-auth-media-overlay {
    position: relative;
    z-index: 2;
    height: 100%;
    padding: 32px 28px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.pb-auth-glass-tag {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    align-self: flex-start;
    padding: 7px 14px;
    border-radius: 999px;
    background-color: rgba(25, 23, 22, 0.82);
    border: 1px solid rgba(255, 255, 255, 0.14);
    color: #F4F2EC;
    font-size: 0.76rem;
    font-weight: 600;
    backdrop-filter: blur(8px);
}

.pb-auth-perk {
    display: flex;
    align-items: center;
    gap: 10px;
    color: #E6E2D8;
    font-size: 0.84rem;
    font-weight: 500;
}

.pb-auth-perk-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background-color: #DD2E28;
    flex-shrink: 0;
}

.pb-auth-form-pane {
    padding: 44px 42px;
    background-color: #242221;
}

.pb-auth-field {
    background-color: #181615;
    border: 1px solid #363331;
    border-radius: 14px;
    padding: 11px 16px;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}

.pb-auth-field:focus-within {
    border-color: #DD2E28;
    box-shadow: 0 0 0 3px rgba(221, 46, 40, 0.14);
}

.pb-auth-field label {
    display: block;
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #8A847C;
    margin-bottom: 4px;
}

.pb-auth-input-row {
    display: flex;
    align-items: center;
    gap: 10px;
}

.pb-auth-field input {
    width: 100%;
    background: transparent;
    border: none;
    outline: none;
    color: #F4F2EC;
    font-size: 0.94rem;
    font-weight: 500;
}

.pb-auth-field input::placeholder {
    color: #6B655E;
}

/* Override browser autofill white/blue box to match dark theme */
.pb-auth-field input:-webkit-autofill,
.pb-auth-field input:-webkit-autofill:hover,
.pb-auth-field input:-webkit-autofill:focus {
    -webkit-text-fill-color: #F4F2EC !important;
    -webkit-box-shadow: 0 0 0 1000px #181615 inset !important;
    transition: background-color 5000s ease-in-out 0s;
}

.pb-pass-toggle {
    background: transparent;
    border: none;
    color: #9D978E;
    font-size: 0.76rem;
    font-weight: 600;
    padding: 2px 6px;
    cursor: pointer;
    flex-shrink: 0;
    transition: color 0.2s ease;
}

.pb-pass-toggle:hover {
    color: #F4F2EC;
}

.pb-auth-divider {
    border: 0;
    border-top: 1px solid #33302E;
    margin: 24px 0 20px;
}

@media (max-width: 991px) {
    .pb-auth-media {
        min-height: 250px;
    }

    .pb-auth-form-pane {
        padding: 32px 24px;
    }
}
</style>

<section class="pb-auth-stage">
    <section class="container">
        <section class="pb-auth-shell">
            <section class="row g-0 align-items-stretch">
                <!-- Left Visual Showcase Panel -->
                <article class="col-12 col-lg-5">
                    <figure class="pb-auth-media mb-0">
                        <?php if ($auth_photo !== ''): ?>
                            <img src="<?php echo htmlspecialchars($auth_photo); ?>" alt="<?php echo htmlspecialchars($auth_venue_name); ?>">
                        <?php else: ?>
                            <img src="images/picklebook-logo.jpg" alt="PickleBook Courts" style="object-fit: contain; padding: 48px;">
                        <?php endif; ?>

                        <figcaption class="pb-auth-media-overlay">
                            <span class="pb-auth-glass-tag">
                                <span class="pb-media-dot"></span>
                                <span>Dasmari&#241;as &amp; Cavite Courts</span>
                            </span>

                            <article>
                                <span class="pb-eyebrow mb-2">PICKLEBOOK HUB</span>
                                <h2 class="h4 fw-bold text-light mb-2">Your courts, rotations, and schedules in one place.</h2>
                                <p class="small mb-3" style="color: #C9C3B8; line-height: 1.55;">
                                    Sign in to lock hourly pickleball slots, join community Open Play rosters, or manage your facility.
                                </p>

                                <section class="d-flex flex-column gap-2">
                                    <p class="pb-auth-perk mb-0">
                                        <span class="pb-auth-perk-dot"></span>
                                        <span>Instant hourly court slot locking</span>
                                    </p>
                                    <p class="pb-auth-perk mb-0">
                                        <span class="pb-auth-perk-dot"></span>
                                        <span>Live Open Play paddle-stack rosters</span>
                                    </p>
                                    <p class="pb-auth-perk mb-0">
                                        <span class="pb-auth-perk-dot"></span>
                                        <span>Dedicated venue owner schedule tools</span>
                                    </p>
                                </section>
                            </article>
                        </figcaption>
                    </figure>
                </article>

                <!-- Right Sign-In Form Panel -->
                <article class="col-12 col-lg-7">
                    <section class="pb-auth-form-pane h-100 d-flex flex-column justify-content-center">
                        <header class="mb-4">
                            <span class="pb-eyebrow mb-2">WELCOME BACK</span>
                            <h1 class="h2 fw-bold text-light mb-1">Sign in to PickleBook</h1>
                            <p class="pb-subcopy small mb-0">
                                Access your player bookings or venue workspace.
                            </p>
                        </header>

                        <?php if ($error_msg !== ''): ?>
                            <section class="alert alert-danger rounded-4 py-2 px-3 small mb-4" role="alert" style="background-color: rgba(221, 46, 40, 0.16); border: 1px solid rgba(221, 46, 40, 0.45); color: #FF9E9A;">
                                <?php echo htmlspecialchars($error_msg); ?>
                            </section>
                        <?php endif; ?>

                        <form method="POST" action="login.php">
                            <section class="pb-auth-field mb-3">
                                <label for="loginEmail">Email Address</label>
                                <section class="pb-auth-input-row">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#8A847C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                                        <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"></path>
                                    </svg>
                                    <input type="email" id="loginEmail" name="email" placeholder="player@picklebook.ph" value="<?php echo htmlspecialchars($entered_email); ?>" required>
                                </section>
                            </section>

                            <section class="pb-auth-field mb-4">
                                <label for="loginPassword">Password</label>
                                <section class="pb-auth-input-row">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#8A847C" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                                    </svg>
                                    <input type="password" id="loginPassword" name="password" placeholder="Enter your password" required>
                                    <button type="button" id="toggleLoginPass" class="pb-pass-toggle" aria-label="Show or hide password">Show</button>
                                </section>
                            </section>

                            <button type="submit" name="login" class="btn btn-picklebook w-100 py-3">
                                Sign In
                            </button>
                        </form>

                        <hr class="pb-auth-divider">

                        <footer class="d-flex flex-wrap justify-content-between align-items-center gap-2" style="background: transparent;">
                            <p class="small mb-0" style="color: #9D978E;">
                                New to PickleBook?
                                <a href="register.php" class="pb-view-link ms-1">Create an account</a>
                            </p>

                            <a href="register.php?role=manager" class="small text-decoration-none" style="color: #ACA69C;">
                                Register a venue &rarr;
                            </a>
                        </footer>
                    </section>
                </article>
            </section>
        </section>
    </section>
</section>

<script>
(function() {
    var toggleBtn = document.getElementById('toggleLoginPass');
    var passInput = document.getElementById('loginPassword');
    if (toggleBtn && passInput) {
        toggleBtn.addEventListener('click', function() {
            var isHidden = passInput.type === 'password';
            passInput.type = isHidden ? 'text' : 'password';
            toggleBtn.textContent = isHidden ? 'Hide' : 'Show';
        });
    }
})();
</script>

<?php include 'footer.php'; ?>