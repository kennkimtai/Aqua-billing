<?php
session_start();
require_once 'db_connect.php';

$conn = db_connect();
$error = "";

// Handle logout action
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_destroy();
    header("Location: login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = trim($_POST['email']);
        $password = $_POST['password'];
        $role = $_POST['role'] ?? '';

        if (!$email || !$password || !$role) {
                $error = "Please fill in all fields, including your role.";
        } else {
                $table = ($role === 'admin') ? 'admin' : 'customers';
                $redirect_page = ($role === 'admin') ? 'admin.php' : 'customers.php';

                $stmt = $conn->prepare("SELECT * FROM $table WHERE email = ? LIMIT 1");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $result = $stmt->get_result();

                if ($result->num_rows > 0) {
                        $user = $result->fetch_assoc();
                        if (password_verify($password, $user['password'])) {
                            $_SESSION['user_email'] = $user['email'];
                            $_SESSION['user_role'] = $role;
                            $_SESSION['user_name'] = $user['full_name'];

                            if ($role === 'admin') {
                                $_SESSION['admin_id'] = $user['id'];
                            }

                            header("Location: $redirect_page");
                            exit;
                        } else {
                                $error = "Invalid password.";
                        }
                } else {
                        $error = "No account found with that email for the selected role.";
                }
        }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Login — AquaBill</title>
    <style>
        :root {
            --bg: #f6fbff;
            --card: #ffffff;
            --muted: #6b7280;
            --accent: #0ea5a9;
            --accent-dark: #0369a1;
            --radius: 12px;
            --shadow: 0 6px 18px rgba(11,22,39,0.06);
            --danger: #dc2626;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background: linear-gradient(135deg, #eef7fb 0%, #f6fbff 100%);
            color: #07203a;
            display: grid;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 40px;
        }
        .form-card {
            width: 100%;
            max-width: 400px;
            background: var(--card);
            padding: 40px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            animation: fade-in 0.5s ease-out;
        }
        .form-header {
            text-align: center;
            margin-bottom: 24px;
        }
        .form-header .brand {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--accent-dark);
            text-decoration: none;
        }
        .form-header p {
            margin: 8px 0 0;
            color: var(--muted);
        }
        label {
            display: block;
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--muted);
            margin-top: 16px;
            margin-bottom: 6px;
        }
        input, select {
            width: 100%;
            padding: 12px;
            border-radius: 10px;
            border: 1px solid #e6eef5;
            background: #fdfdff;
            outline: none;
            font-size: 1rem;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        input:focus, select:focus {
            box-shadow: 0 0 0 4px rgba(14,165,169,0.08);
            border-color: var(--accent-dark);
        }
        .btn {
            display: block;
            width: 100%;
            padding: 14px;
            border-radius: 10px;
            background: var(--accent);
            color: white;
            font-weight: 600;
            border: none;
            cursor: pointer;
            margin-top: 24px;
            font-size: 1rem;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(14,165,169,0.2); }
        .form-footer {
            font-size: 0.9rem;
            text-align: center;
            margin-top: 20px;
            display: flex;
            justify-content: space-between;
        }
        .form-footer a { color: var(--accent-dark); text-decoration: none; font-weight: 600; }
        .form-footer a:hover { text-decoration: underline; }
        .error-message { color: var(--danger); background: rgba(220, 38, 38, 0.08); padding: 12px; border-radius: 8px; text-align: center; margin-bottom: 16px; font-weight: 500; }
        @keyframes fade-in { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
    </style>
</head>
<body>
    <div class="form-card">
        <div class="form-header">
            <a href="index.php" class="brand">AquaBill</a>
            <p>Sign in to access your dashboard</p>
        </div>

        <?php if($error): ?>
            <div class="error-message"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" placeholder="you@example.com" required>

            <label for="role">I am a...</label>
            <select id="role" name="role" required>
                <option value="" disabled selected>-- Select Role --</option>
                <option value="customer">Customer</option>
                <option value="admin">Admin</option>
            </select>

            <label for="password">Password</label>
            <input id="password" name="password" type="password" placeholder="Enter your password" required>
            
            <button class="btn" type="submit">Login</button>

            <div class="form-footer">
                <a href="forgot-password.php">Forgot Password?</a>
                <a href="register.php">Create Account</a>
            </div>
        </form>
    </div>
</body>
</html>