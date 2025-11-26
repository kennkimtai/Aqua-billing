<?php
$message = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    // In a real-world application, you would add logic here to:
    // 1. Validate the email format.
    // 2. Check if the email exists in your 'customers' or 'admin' table.
    // 3. Generate a secure, unique, time-limited token.
    // 4. Store the token and its expiry date associated with the user account.
    // 5. Send an email to the user containing a link with the token (e.g., reset-password.php?token=...).

    // As requested, we display a generic confirmation message regardless of whether the email exists.
    // This is a security best practice to prevent user enumeration.
    $message = "If an account associated with that email address exists, a password reset link has been sent.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Forgot Password — AquaBill</title>
    <style>
        :root {
            --bg: #f6fbff;
            --card: #ffffff;
            --muted: #6b7280;
            --accent: #0ea5a9;
            --accent-dark: #0369a1;
            --radius: 12px;
            --shadow: 0 6px 18px rgba(11,22,39,0.06);
            --success: #10b981;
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
        .form-header { text-align: center; margin-bottom: 24px; }
        .form-header .brand { font-size: 1.8rem; font-weight: 700; color: var(--accent-dark); text-decoration: none; }
        .form-header p { margin: 8px 0 0; color: var(--muted); }
        label { display: block; font-size: 0.9rem; font-weight: 600; color: var(--muted); margin-top: 16px; margin-bottom: 6px; }
        input {
            width: 100%; padding: 12px; border-radius: 10px; border: 1px solid #e6eef5; background: #fdfdff;
            outline: none; font-size: 1rem; transition: border-color 0.2s, box-shadow 0.2s;
        }
        input:focus { box-shadow: 0 0 0 4px rgba(14,165,169,0.08); border-color: var(--accent-dark); }
        .btn {
            display: block; width: 100%; padding: 14px; border-radius: 10px; background: var(--accent); color: white;
            font-weight: 600; border: none; cursor: pointer; margin-top: 24px; font-size: 1rem;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(14,165,169,0.2); }
        .form-footer { font-size: 0.9rem; text-align: center; margin-top: 20px; }
        .form-footer a { color: var(--accent-dark); text-decoration: none; font-weight: 600; }
        .form-footer a:hover { text-decoration: underline; }
        .success-message {
            color: #059669; background: #d1fae5; padding: 14px; border-radius: 8px;
            text-align: center; margin-bottom: 16px; font-weight: 500;
        }
        @keyframes fade-in { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
    </style>
</head>
<body>
    <div class="form-card">
        <div class="form-header">
            <a href="index.php" class="brand">AquaBill</a>
            <p>Reset your password</p>
        </div>

        <?php if ($message): ?>
            <div class="success-message"><?php echo htmlspecialchars($message); ?></div>
            <div class="form-footer">
                <a href="login.php">Back to Login</a>
            </div>
        <?php else: ?>
            <form method="POST" action="forgot-password.php">
                <p style="text-align: center; color: var(--muted); margin-top: -10px; margin-bottom: 20px;">
                    Enter your registered email address below.
                </p>
                <label for="email">Email Address</label>
                <input id="email" name="email" type="email" placeholder="you@example.com" required>
                
                <button class="btn" type="submit">Send Reset Link</button>

                <div class="form-footer">
                    <a href="login.php">Remembered your password?</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>