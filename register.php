<?php
session_start();
require_once 'db_connect.php';

$conn = db_connect();
$error = "";
$success_message_to_pass = null;

// --- Notification System ---
function set_notification($message, $type = 'success') {
    $_SESSION['notification'] = ['message' => $message, 'type' => $type];
}

if (isset($_SESSION['success_message'])) {
    $success_message_to_pass = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['fullname']);
    $address = trim($_POST['address']);
    $meter = trim($_POST['meter']);
    $phone = trim($_POST['phone']);
    $role = $_POST['role'];
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirmPassword = $_POST['confirmPassword'];

    if (!$fullname || !$address || !$meter || !$phone || !$role || !$email || !$password || !$confirmPassword) {
        $error = "Please fill in all fields.";
    } elseif ($password !== $confirmPassword) {
        $error = "Passwords do not match.";
    } else {
        $table = $role === 'admin' ? 'admin' : 'customers';
        $stmt = $conn->prepare("SELECT id FROM $table WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            // Email exists, so show an error instead of updating
            $error = "An account with this email already exists. Please <a href='login.php'>login</a>.";
        } else {
            // Email does not exist, so INSERT a new record
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            if ($role === 'admin') {
                $stmt = $conn->prepare("INSERT INTO admin (full_name, email, phone_number, password, address) VALUES (?, ?, ?, ?, ?)");
                $stmt->bind_param("sssss", $fullname, $email, $phone, $passwordHash, $address);
            } else {
                $stmt = $conn->prepare("INSERT INTO customers (full_name, email, phone, meter_number, password, address) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssss", $fullname, $email, $phone, $meter, $passwordHash, $address);
            }
            $success_message_to_pass = "Registration successful. You are now logged in.";

            if ($stmt->execute()) {
                $_SESSION['user_role'] = $role;
                $_SESSION['user_name'] = $fullname;
                $_SESSION['user_email'] = $email;
                set_notification($success_message_to_pass);
                header("Location: " . ($role === 'admin' ? "admin.php" : "customers.php"));
                exit;
            } else {
                $error = "Operation failed: " . $stmt->error;
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Register — AquaBill</title>

    <style>
        :root {
            --bg: #f6fbff;
            --card: #ffffff;
            --muted: #6b7280;
            --accent: #0ea5a9;
            --accent-2: #0369a1;
            --radius: 12px;
            --shadow: 0 6px 18px rgba(11,22,39,0.06);
            --max-w: 1000px;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background: linear-gradient(180deg, #f6fbff 0%, #eef7fb 100%);
            color: #07203a;
        }

        .container {
            max-width: var(--max-w);
            margin: 0 auto;
            padding: 24px;
        }
        .site-header {
            background: transparent;
            padding: 12px 0;
        }
        .header-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .brand {
            font-weight: 700;
            color: var(--accent-2);
            text-decoration: none;
            font-size: 1.25rem;
        }
        .main-nav a {
            margin-left: 18px;
            color: inherit;
            text-decoration: none;
            font-size: 0.95rem;
        }
        .form-page {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 80vh;
        }

        .form-card {
            width: 100%;
            max-width: 460px;
            background: var(--card);
            padding: 26px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
        }

        .form-card h1 { margin-top: 0; text-align: center; }

        label { display:block; font-size:0.9rem; margin-top:10px; margin-bottom:6px; }

        input[type=text], input[type=email], input[type=password], input[type=tel], textarea, select {
            width:100%; padding:10px 12px; border-radius:10px; border:1px solid #e6eef5; background:#fff; outline:none; font-size:0.95rem;
        }

        input:focus, select:focus, textarea:focus { box-shadow: 0 0 0 4px rgba(14,165,169,0.08); border-color:var(--accent-2); }

        .password-wrapper { position:relative; }
        .toggle-eye { position:absolute; top:50%; right:12px; transform:translateY(-50%); cursor:pointer; color:var(--muted); font-size:1.1rem; }

        .btn { display:block; width:100%; padding:10px 16px; border-radius:10px; background:var(--accent); color:white; font-weight:600; border:none; cursor:pointer; margin-top:18px; }
        .btn:hover { filter: brightness(0.97); }
        .muted { color:var(--muted); font-size:0.9rem; text-align:center; margin-top:14px; }
        .muted a { color:var(--accent-2); text-decoration:none; }
        .site-footer { padding:18px 0; margin-top:24px; border-top:1px solid rgba(3,105,161,0.04); }
        .footer-inner { display:flex; justify-content:center; }
        @media (max-width:520px) { .main-nav a { margin-left:10px; font-size:0.85rem; } }
    </style>
</head>
<body>
    <main class="container form-page">
        <section class="form-card">
            <h1>Create an Account</h1>
            <p class="muted" style="margin-top: -10px; margin-bottom: 20px;">
                New here? Fill out the form to create an account.
            </p>
            <?php if($error): ?>
                <p style="color:red; text-align:center;"><?php echo $error; // Allow HTML for the login link ?></p>
            <?php endif; ?>
            <form id="registerForm" method="POST" action="">

                <label for="fullname">Full Name</label>
                <input type="text" id="fullname" name="fullname" placeholder="John Doe" required value="<?php echo isset($fullname) ? htmlspecialchars($fullname) : ''; ?>">

                <label for="address">Address</label>
                <textarea id="address" name="address" rows="2" placeholder="123 Main Street, City" required><?php echo isset($address) ? htmlspecialchars($address) : ''; ?></textarea>

                <label for="meter">Meter Number</label>
                <input type="text" id="meter" name="meter" placeholder="e.g. MTR-123456" required value="<?php echo isset($meter) ? htmlspecialchars($meter) : ''; ?>">

                <label for="phone">Phone Number</label>
                <input type="tel" id="phone" name="phone" placeholder="+1234567890" required value="<?php echo isset($phone) ? htmlspecialchars($phone) : ''; ?>">

                <label for="role">Select Role</label>
                <select id="role" name="role" required>
                    <option value="">-- Select Role --</option>
                    <option value="admin" <?php echo (isset($role) && $role === 'admin') ? 'selected' : ''; ?>>Admin</option>
                    <option value="customer" <?php echo (isset($role) && $role === 'customer') ? 'selected' : ''; ?>>Customer</option>
                </select>

                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" placeholder="you@example.com" required value="<?php echo isset($email) ? htmlspecialchars($email) : ''; ?>">

                <label for="password">Password</label>
                <div class="password-wrapper">
                    <input type="password" id="password" name="password" placeholder="Enter password" required>
                    <span class="toggle-eye" onclick="togglePassword('password', this)">👁️</span>
                </div>

                <label for="confirmPassword">Confirm Password</label>
                <div class="password-wrapper">
                    <input type="password" id="confirmPassword" name="confirmPassword" placeholder="Re-enter password" required>
                    <span class="toggle-eye" onclick="togglePassword('confirmPassword', this)">👁️</span>
                </div>

                <button type="submit" class="btn">Register</button>
                <p class="muted">Already have an account? <a href="login.php">Login</a></p>
            </form>
        </section>
    </main>
    <footer class="site-footer">
        <div class="container footer-inner">
            <p>© <span id="year"></span> AquaBill</p>
        </div>
    </footer>
    <script>
        document.getElementById('year').textContent = new Date().getFullYear();
        function togglePassword(id, el) {
            const input = document.getElementById(id);
            if (input.type === "password") {
                input.type = "text";
                el.textContent = "🙈";
            } else {
                input.type = "password";
                el.textContent = "👁️";
            }
        }
    </script>
</body>
</html>
