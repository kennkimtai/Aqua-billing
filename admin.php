<?php
session_start();
require_once 'db_connect.php';

$conn = db_connect();

// --- Pre-emptive Security & Session Check ---
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

// --- Notification System ---
$notification = null;
if (isset($_SESSION['notification'])) {
    $notification = $_SESSION['notification'];
    unset($_SESSION['notification']);
}

function set_notification($message, $type = 'success') {
    $_SESSION['notification'] = ['message' => $message, 'type' => $type];
}

// ==================================================================
// --- ACTION HANDLERS (POST/GET requests) ---
// All processing logic is handled here before any HTML is rendered.
// ==================================================================

// --- Handle Logout ---
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_destroy();
    header("Location: login.php");
    exit;
}

// --- Handle Mark as Paid ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_paid') {
    $bill_id = (int)($_POST['bill_id'] ?? 0);
    if ($bill_id > 0) {
        $stmt = $conn->prepare("UPDATE bills SET status = 'Paid' WHERE id = ?");
        $stmt->bind_param("i", $bill_id);
        if ($stmt->execute()) {
            set_notification("Bill #{$bill_id} marked as Paid.");
        } else {
            set_notification("Error updating bill status.", "error");
        }
        $stmt->close();
    }
    header("Location: admin.php#payments"); // Redirect back to the payments tab
    exit;
}

// --- Handle Delete Customer (now uses POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_customer') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        // Use transactions for safe deletion
        $conn->begin_transaction();
        $conn->query("DELETE FROM bills WHERE customer_id = $id");
        $conn->query("DELETE FROM meter_readings WHERE customer_id = $id");
        $conn->query("DELETE FROM customers WHERE id = $id");
        $conn->commit();
        set_notification("Customer and all associated data have been deleted.");
    }
    header("Location: admin.php");
    exit;
}

// --- Handle Add Customer (from form submission) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_customer') {
    $name = trim($_POST['newName'] ?? '');
    $meter = trim($_POST['newMeter'] ?? '');
    $email = trim($_POST['newEmail'] ?? '');
    $address = trim($_POST['newAddress'] ?? '');
    $password = trim($_POST['newPassword'] ?? '');

    if ($name && $meter && $email && $address && $password) {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $conn->prepare("INSERT INTO customers (full_name, email, meter_number, password, address) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssss", $name, $email, $meter, $hashed_password, $address);
        if ($stmt->execute()) {
            set_notification("Customer '{$name}' added successfully.");
        }
        $stmt->close();
    }
    // Redirect to avoid form resubmission on refresh
    header("Location: admin.php");
    exit;
}

// --- Handle Edit Customer ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_customer') {
    $id = (int)($_POST['editId'] ?? 0);
    $name = trim($_POST['editName'] ?? '');
    $meter = trim($_POST['editMeter'] ?? '');
    $phone = trim($_POST['editPhone'] ?? '');
    $password = trim($_POST['editPassword'] ?? '');

    if ($id > 0 && $name && $meter && $phone) {
        if (!empty($password)) {
            // Update with new password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE customers SET full_name = ?, meter_number = ?, phone = ?, password = ? WHERE id = ?");
            $stmt->bind_param("ssssi", $name, $meter, $phone, $hashed_password, $id);
        } else {
            // Update without changing password
            $stmt = $conn->prepare("UPDATE customers SET full_name = ?, meter_number = ?, phone = ? WHERE id = ?");
            $stmt->bind_param("sssi", $name, $meter, $phone, $id);
        }
        if ($stmt->execute()) {
            set_notification("Customer '{$name}' updated successfully.");
        }
        $stmt->close();
    }
    header("Location: admin.php");
    exit;
}

// --- Handle Update Admin Info ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_admin_info') {
    $admin_id = (int)($_SESSION['admin_id'] ?? 0);
    $full_name = trim($_POST['adminName'] ?? '');
    $email = trim($_POST['adminEmail'] ?? '');

    if ($admin_id > 0 && $full_name && $email) {
        $stmt = $conn->prepare("UPDATE admin SET full_name = ?, email = ? WHERE id = ?");
        $stmt->bind_param("ssi", $full_name, $email, $admin_id);
        if ($stmt->execute()) {
            $_SESSION['user_name'] = $full_name; // Update session name
            set_notification("Your profile information has been updated.");
        } else {
            set_notification("Failed to update profile information.", "error");
        }
        $stmt->close();
    }
    header("Location: admin.php#settings");
    exit;
}

// --- Handle Change Admin Password ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_admin_password') {
    $admin_id = (int)($_SESSION['admin_id'] ?? 0);
    $current_password = $_POST['currentPassword'] ?? '';
    $new_password = $_POST['newPassword'] ?? '';
    $confirm_password = $_POST['confirmPassword'] ?? '';

    $stmt = $conn->prepare("SELECT password FROM admin WHERE id = ?");
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();

    if (!$result || !password_verify($current_password, $result['password'])) {
        set_notification("Your current password is not correct.", "error");
    } elseif ($new_password !== $confirm_password) {
        set_notification("The new passwords do not match.", "error");
    } else {
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        $update_stmt = $conn->prepare("UPDATE admin SET password = ? WHERE id = ?");
        $update_stmt->bind_param("si", $hashed_password, $admin_id);
        $update_stmt->execute();
        set_notification("Your password has been changed successfully.");
    }
    header("Location: admin.php#settings");
    exit;
}

// ==================================================================
// --- DATA FETCHING ---
// ==================================================================

// --- FETCH STATS ---
$totalCustomers = $conn->query("SELECT COUNT(*) as count FROM customers")->fetch_assoc()['count'] ?? 0;
$totalUsage = $conn->query("SELECT SUM(consumption) as total FROM meter_readings")->fetch_assoc()['total'] ?? 0;
$pendingAmount = $conn->query("SELECT SUM(amount) as total FROM bills WHERE status='Pending'")->fetch_assoc()['total'] ?? 0;
$collectedAmount = $conn->query("SELECT SUM(amount) as total FROM bills WHERE status='Paid'")->fetch_assoc()['total'] ?? 0;

// --- Fetch current admin info for settings page ---
$admin_id = (int)($_SESSION['admin_id'] ?? 0);
$adminInfoResult = $conn->prepare("SELECT full_name, email FROM admin WHERE id = ?");
$adminInfoResult->bind_param("i", $admin_id);
$adminInfoResult->execute();
$adminInfo = $adminInfoResult->get_result()->fetch_assoc();

// --- Customers (with latest bill status) ---
$customersResult = $conn->query("
    SELECT
        c.id,
        c.full_name,
        c.phone,
        c.meter_number,
        b.status AS bill_status
    FROM customers c
    LEFT JOIN bills b
        ON b.customer_id = c.id
        AND b.month = (
            SELECT MAX(month)
            FROM bills
            WHERE customer_id = c.id
        )
    ORDER BY c.full_name ASC
");

// --- Payments (All bills) ---
$paymentsResult = $conn->query("
    SELECT b.id, c.full_name, c.meter_number, b.amount, b.month, b.status
    FROM bills b
    INNER JOIN customers c ON b.customer_id = c.id
    ORDER BY STR_TO_DATE(CONCAT('01-', b.month), '%d-%M %Y') DESC, c.full_name ASC
");

// --- Reports & Analytics ---
$avgUsage = ($totalCustomers > 0) ? ($totalUsage / $totalCustomers) : 0;
$monthRevenue = $conn->query("
    SELECT SUM(amount) as total 
    FROM bills 
    WHERE status='Paid' AND STR_TO_DATE(CONCAT('01-', month), '%d-%M %Y') BETWEEN DATE_FORMAT(NOW(), '%Y-%m-01') AND LAST_DAY(NOW())
")->fetch_assoc()['total'] ?? 0;
$overdueCount = $conn->query("SELECT COUNT(DISTINCT customer_id) as count FROM bills WHERE status='Pending' AND due_date < CURDATE()")->fetch_assoc()['count'] ?? 0;

// --- Customer Summary Report ---
$customerSummaryResult = $conn->query("
    SELECT
        c.id,
        c.full_name,
        c.meter_number,
        c.email,
        COALESCE(SUM(mr.consumption), 0) as total_consumption,
        COALESCE(SUM(b.amount), 0) as total_billed,
        COALESCE(SUM(CASE WHEN b.status = 'Paid' THEN b.amount ELSE 0 END), 0) as total_paid
    FROM
        customers c
    LEFT JOIN
        meter_readings mr ON c.id = mr.customer_id
    LEFT JOIN
        bills b ON c.id = b.customer_id
    GROUP BY
        c.id
    ORDER BY c.full_name ASC
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin Dashboard - AquaBill</title>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
  <style>
    :root {
      --bg: #f4f8fb;
      --card: #ffffff;
      --accent: #0ea5a9;
      --accent-dark: #0369a1;
      --muted: #6b7280;
      --radius: 12px;
      --shadow: 0 4px 16px rgba(0,0,0,0.08);
      --success: #10b981;
      --warning: #f59e0b;
      --danger: #dc2626;
    }
    /* Notification Styles */
    .notification { padding: 12px 16px; margin: 0 24px 20px; border-radius: 8px; font-weight: 500; color: #fff; }
    .notification.success { background-color: var(--success); }
    .notification.error { background-color: var(--danger); }
    .notification.info { background-color: var(--accent-dark); }

    .dark-mode {
      --bg: #071224;
      --card: #071a2a;
      --accent: #06b6d4;
      --accent-dark: #0891b2;
      --muted: #9fb3c6;
      --shadow: 0 8px 28px rgba(3,6,23,0.6);
      color: #dbeafe;
    }
    body {
      font-family: 'Segoe UI', Arial, sans-serif;
      background: var(--bg);
      color: #07203a;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      margin: 0;
    }
    header {
      background: linear-gradient(135deg, var(--accent) 0%, var(--accent-dark) 100%);
      color: white;
      padding: 16px 24px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      box-shadow: var(--shadow);
    }
    .header-info { display: flex; gap: 16px; align-items: center; }
    .admin-name { font-size: 0.9rem; opacity: 0.95; }
    .logout-btn { background: #fff; color: var(--accent-dark); border: none; padding: 8px 14px; border-radius: 8px; font-weight: 600; cursor: pointer; transition: background 0.2s; }
    .logout-btn:hover { background: #e0f2f5; }
    main.dashboard-main { width: 100%; max-width: 1200px; margin: 24px auto; padding: 0 24px; transition: none; }
    .top-controls { display:flex; gap:12px; align-items:center; margin-bottom:24px; }
    .search { flex:1; display:flex; align-items:center; gap:8px; }
    .search input { width:100%; padding:10px 12px; border-radius:10px; border:1px solid #e6eef2; background:var(--card); }
    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 24px; }
    .stat-card { background: var(--card); padding: 20px; border-radius: var(--radius); box-shadow: var(--shadow); text-align: center; }
    .stat-number { font-size: 2.2rem; font-weight: 700; color: var(--accent-dark); margin: 8px 0; }
    .stat-label { font-size: 0.9rem; color: var(--muted); font-weight: 500; }
    .stat-icon { font-size: 2rem; margin-bottom: 8px; }
    .tabs { display: flex; gap: 8px; margin-bottom: 20px; border-bottom: 2px solid #e5e7eb; }
    .tab-btn { background: none; border: none; padding: 12px 16px; font-size: 1rem; color: var(--muted); cursor: pointer; border-bottom: 3px solid transparent; transition: all 0.2s; font-weight: 500; }
    .tab-btn:hover { color: var(--accent-dark); }
    .tab-btn.active { color: var(--accent-dark); border-bottom-color: var(--accent-dark); }
    .tab-content { display: none; background: var(--card); border-radius: var(--radius); padding: 24px; box-shadow: var(--shadow); }
    .tab-content.active { display: block; }
    h2 { margin-top: 0; margin-bottom: 16px; font-size: 1.3rem; color: #07203a; }
    h3 { margin-top: 20px; margin-bottom: 12px; font-size: 1.05rem; color: var(--accent-dark); }
    .table-container { overflow-x: auto; margin-bottom: 16px; }
    table { width: 100%; border-collapse: collapse; font-size: 0.95rem; }
    th, td { padding: 12px; border-bottom: 1px solid #e5e7eb; text-align: left; }
    th { background: #f0f9fa; font-weight: 600; color: var(--accent-dark); }
    tr:hover { background: #f9fafa; }
    .status-badge { display: inline-block; padding: 4px 8px; border-radius: 4px; font-size: 0.85rem; font-weight: 600; }
    .status-paid { background: #d1fae5; color: #065f46; }
    .status-pending { background: #fef3c7; color: #92400e; }
    .add-form { background: #f9fafa; padding: 16px; border-radius: 8px; margin-top: 16px; }
    .add-form h3 { margin-top: 0; color: var(--accent-dark); }
    .form-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 8px; align-items: center; }
    .add-form input { padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.95rem; }
    .add-form input:focus { outline: none; border-color: var(--accent-dark); box-shadow: 0 0 0 3px rgba(3, 105, 161, 0.1); }
    .add-form button { background: var(--accent-dark); color: white; border: none; padding: 8px 16px; border-radius: 6px; cursor: pointer; font-weight: 600; transition: background 0.2s; }
    .add-form button:hover { background: #025e8c; }
    .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-top: 12px; }
    .info-box { background: #f9fafa; padding: 12px; border-radius: 6px; border-left: 4px solid var(--accent); }
    .info-box strong { color: var(--accent-dark); }
    footer { text-align: center; padding: 16px; background: var(--card); border-top: 1px solid #e5e7eb; font-size: 0.9rem; color: var(--muted); margin-top: 24px; }
    /* Modal Styles */
    .modal-backdrop { position: fixed; inset: 0; background: rgba(7, 18, 36, 0.6); display: none; align-items: center; justify-content: center; z-index: 1000; }
    .modal { background: var(--card); border-radius: var(--radius); padding: 24px; width: 100%; max-width: 450px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }
    .modal h2 { margin-top: 0; color: var(--accent-dark); }
    .modal .form-row { display: flex; flex-direction: column; gap: 4px; margin-bottom: 12px; }
    .modal .form-row label { font-weight: 600; font-size: 0.9rem; color: var(--muted); }
    .modal .form-row input { width: 100%; box-sizing: border-box; }
    .modal-actions { display: flex; gap: 8px; justify-content: flex-end; margin-top: 20px; }
    .modal-actions button { padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer; border: none; }
    .modal-actions .btn-save { background: var(--accent-dark); color: white; }
    .modal-actions .btn-cancel { background: #e5e7eb; color: #374151; }
    /* Action buttons in table */
    .actions button { background: var(--accent); border: none; color: white; padding: 6px 10px; border-radius: 6px; margin-right: 6px; cursor: pointer; font-size: 0.85rem; transition: opacity 0.2s; }
    .actions button:hover { opacity: 0.85; }
    .actions button.delete { background: var(--danger); }
    .actions button.approve { background: var(--success); font-size: 0.8rem; padding: 5px 8px; }

  </style>
</head>
<body>
  <header>
    <h1>Admin Dashboard</h1>
    <div class="header-info">
      <div class="admin-name">Welcome, <strong><?= htmlspecialchars($_SESSION['user_name'] ?? 'Admin') ?></strong></div>
    </div>
  </header>
  <!-- Hidden form for POST-based deletion -->
  <form id="deleteCustomerForm" method="POST" action="admin.php" style="display: none;">
      <input type="hidden" name="action" value="delete_customer">
      <input type="hidden" name="id" id="deleteCustomerId">
  </form>

  <main class="dashboard-main">
    <?php if ($notification): ?>
        <div class="notification <?= htmlspecialchars($notification['type']) ?>">
            <?= htmlspecialchars($notification['message']) ?>
        </div>
    <?php endif; ?>
    <div class="top-controls" style="margin-top: 0;">
      <div class="search"><input id="globalSearch" placeholder="Search customers or meter..." oninput="filterCustomers()"></div>
    </div>
    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-icon">👥</div>
        <div class="stat-number"><?= $totalCustomers ?></div>
        <div class="stat-label">Total Customers</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon">💧</div>
        <div class="stat-number"><?= number_format($totalUsage, 2) ?></div>
        <div class="stat-label">Total Usage (m³)</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon">⏳</div>
        <div class="stat-number">Ksh <?= number_format($pendingAmount, 2) ?></div>
        <div class="stat-label">Pending Payments</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon">💰</div>
        <div class="stat-number">Ksh <?= number_format($collectedAmount, 2) ?></div>
        <div class="stat-label">Collected (Ksh)</div>
      </div>
    </div>
    <div class="tabs">
      <button class="tab-btn active" onclick="switchTab(event, 'customers')"> Customers</button>
      <button class="tab-btn" onclick="switchTab(event, 'reports')"> Reports</button>
      <button class="tab-btn" onclick="switchTab(event, 'settings')"> Settings</button>
    </div>
    <div id="customers" class="tab-content active">
      <h2>Customer Management</h2>
      <div class="table-container">
        <table id="customerTable">
          <thead>
            <tr>
              <th>Customer Name</th>
              <th>Meter No.</th>
              <th>Phone</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($customersResult && $customersResult->num_rows > 0): ?>
              <?php while($row = $customersResult->fetch_assoc()): ?>
                <tr data-id="<?= $row['id'] ?>" data-name="<?= htmlspecialchars($row['full_name']) ?>" data-meter="<?= htmlspecialchars($row['meter_number']) ?>" data-phone="<?= htmlspecialchars($row['phone']) ?>">
                  <td><?= htmlspecialchars($row['full_name']) ?></td>
                  <td><?= htmlspecialchars($row['meter_number'] ?? '-') ?></td>
                  <td><?= htmlspecialchars($row['phone']) ?></td>
                  <td>
                    <span class="status-badge <?= strtolower($row['bill_status'] ?? 'pending') === 'paid' ? 'status-paid' : 'status-pending' ?>"><?= htmlspecialchars($row['bill_status'] ?? 'N/A') ?></span>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="5">No customers found.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
      <div class="add-form">
        <h3> Add New Account</h3>
        <form method="POST" action="admin.php">
            <input type="hidden" name="action" value="add_customer">
            <div class="form-row">
              <input type="text" name="newName" placeholder="Full Name" required style="grid-column: 1 / -1;">
              <input type="text" name="newMeter" placeholder="Meter Number" required>
              <input type="email" name="newEmail" placeholder="Email Address" required>
              <input type="password" name="newPassword" placeholder="Set Password" required style="grid-column: 1 / -1;">
              <textarea name="newAddress" placeholder="Address" rows="2" required style="width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 0.95rem; grid-column: 1 / -1;"></textarea>
              <button type="submit">Add Customer</button>
            </div>
        </form>
      </div>
    </div>
    <div id="reports" class="tab-content">
      <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
        <h2>Reports & Analytics</h2>
        <button class="actions button" onclick="downloadReport()">Download PDF</button>
      </div>
      
      <h3 style="margin-top: 32px; border-top: 1px solid #e5e7eb; padding-top: 24px;">Customer Financial Summary</h3>
      <div class="info-grid">
        <div class="info-box"><strong>Average Usage:</strong> <?= round($avgUsage, 2) ?> m³</div>
        <div class="info-box"><strong>Revenue (This Month):</strong> Ksh <?= number_format($monthRevenue, 2) ?></div>
        <div class="info-box"><strong>Overdue Accounts:</strong> <?= $overdueCount ?></div>
      </div>
      <div class="table-container">
        <table id="customerSummaryTable">
          <thead>
            <tr>
              <th>Customer</th>
              <th>Meter No.</th>
              <th>Total Consumption (m³)</th>
              <th>Total Billed (Ksh)</th>
              <th>Total Paid (Ksh)</th>
              <th>Outstanding (Ksh)</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($customerSummaryResult && $customerSummaryResult->num_rows > 0): ?>
              <?php while($row = $customerSummaryResult->fetch_assoc()): ?>
                <?php $outstanding = $row['total_billed'] - $row['total_paid']; ?>
                <tr>
                  <td><?= htmlspecialchars($row['full_name']) ?></td>
                  <td><?= htmlspecialchars($row['meter_number']) ?></td>
                  <td><?= number_format($row['total_consumption'], 2) ?></td>
                  <td><?= number_format($row['total_billed'], 2) ?></td>
                  <td><?= number_format($row['total_paid'], 2) ?></td>
                  <td style="font-weight: 600; color: <?= $outstanding > 0 ? 'var(--danger)' : 'var(--success)' ?>;">
                    <?= number_format($outstanding, 2) ?>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="6">No customer data to summarize.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <h3 style="margin-top: 32px; border-top: 1px solid #e5e7eb; padding-top: 24px;">All Bills (Payment Log)</h3>
      <div class="table-container">
        <table>
          <thead>
            <tr>
              <th>Customer</th>
              <th>Meter No.</th>
              <th>Amount</th>
              <th>Month</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($paymentsResult && $paymentsResult->num_rows > 0): ?>
              <?php while($row = $paymentsResult->fetch_assoc()): ?>
                <tr>
                  <td><?= htmlspecialchars($row['full_name']) ?></td>
                  <td><?= htmlspecialchars($row['meter_number'] ?? '-') ?></td>
                  <td>Ksh <?= number_format($row['amount'], 2) ?></td>
                  <td><?= htmlspecialchars($row['month']) ?></td>
                  <td>
                    <span class="status-badge <?= strtolower($row['status']) === 'paid' ? 'status-paid' : 'status-pending' ?>">
                      <?= htmlspecialchars($row['status']) ?>
                    </span>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr><td colspan="5">No payments found.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <div id="settings" class="tab-content">
      <h2>Settings</h2>
      <div class="settings-grid">
          <div class="add-form">
              <h3>Your Profile</h3>
              <form method="POST" action="admin.php">
                  <input type="hidden" name="action" value="update_admin_info">
                  <div class="form-row">
                      <label>Full Name</label>
                      <input type="text" name="adminName" value="<?= htmlspecialchars($adminInfo['full_name'] ?? '') ?>" required>
                  </div>
                  <div class="form-row" style="margin-top: 12px;">
                      <label>Email Address</label>
                      <input type="email" name="adminEmail" value="<?= htmlspecialchars($adminInfo['email'] ?? '') ?>" required>
                  </div>
                  <button type="submit" style="margin-top: 16px;">Update Profile</button>
              </form>
          </div>
          <div class="add-form">
              <h3>Change Password</h3>
              <form method="POST" action="admin.php">
                  <input type="hidden" name="action" value="change_admin_password">
                  <div class="form-row">
                      <input type="password" name="currentPassword" placeholder="Current Password" required>
                  </div>
                  <div class="form-row" style="margin-top: 12px;">
                      <input type="password" name="newPassword" placeholder="New Password" required>
                  </div>
                  <div class="form-row" style="margin-top: 12px;">
                      <input type="password" name="confirmPassword" placeholder="Confirm New Password" required>
                  </div>
                  <button type="submit" style="margin-top: 16px;">Change Password</button>
              </form>
          </div>
      </div>
    </div>

    <!-- Edit Customer Modal -->
    <div id="editModal" class="modal-backdrop">
        <div class="modal">
            <h2>Edit Customer</h2>
            <form method="POST" action="admin.php">
                <input type="hidden" name="action" value="edit_customer">
                <input type="hidden" name="editId" id="editId">
                <div class="form-row">
                    <label for="editName">Full Name</label>
                    <input type="text" name="editName" id="editName" required>
                </div>
                <div class="form-row">
                    <label for="editMeter">Meter Number</label>
                    <input type="text" name="editMeter" id="editMeter" required>
                </div>
                <div class="form-row">
                    <label for="editPhone">Phone</label>
                    <input type="text" name="editPhone" id="editPhone" required>
                </div>
                <div class="form-row">
                    <label for="editPassword">New Password (optional)</label>
                    <input type="password" name="editPassword" id="editPassword" placeholder="Leave blank to keep current password">
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn-cancel" onclick="closeEditModal()">Cancel</button>
                    <button type="submit" class="btn-save">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
  </main>
  <footer> <span id="year"></span> AquaBill Admin Panel  Billing Management System</footer>
  <script>
    document.getElementById('year').textContent = new Date().getFullYear();
    function logout() {
      if (confirm('Are you sure you want to logout?')) {
        window.location.href = 'admin.php?action=logout';
      }
    }
    function switchTab(e, tabName) {
      document.querySelectorAll('.tab-content').forEach(tab => tab.classList.remove('active'));
      document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
      document.getElementById(tabName).classList.add('active');
      e.target.classList.add('active');
    }
    function filterCustomers() {
      const q = document.getElementById('globalSearch').value.toLowerCase().trim();
      document.querySelectorAll('#customerTable tbody tr').forEach(tr => {
        const txt = tr.textContent.toLowerCase();
        tr.style.display = q ? (txt.includes(q) ? '' : 'none') : '';
      });
    }
    function deleteCustomer(id, name) {
      if (confirm(`Are you sure you want to delete customer '${name}' and all their data? This cannot be undone.`)) {
        document.getElementById('deleteCustomerId').value = id;
        document.getElementById('deleteCustomerForm').submit();
      }
    }
    function openEditModal(button) {
        const tr = button.closest('tr');
        const id = tr.dataset.id;
        const name = tr.dataset.name;
        const meter = tr.dataset.meter;
        const phone = tr.dataset.phone;

        document.getElementById('editId').value = id;
        document.getElementById('editName').value = name;
        document.getElementById('editMeter').value = meter;
        document.getElementById('editPhone').value = phone;
        document.getElementById('editPassword').value = ''; // Clear password field

        document.getElementById('editModal').style.display = 'flex';
    }
    function closeEditModal() {
        document.getElementById('editModal').style.display = 'none';
    }

    function downloadReport() {
        const { jsPDF } = window.jspdf;
        const reportTab = document.getElementById('reports');
        const reportDate = new Date().toISOString().split('T')[0];
        const fileName = `AquaBill_Admin_Report_${reportDate}.pdf`;

        // Temporarily make the tab visible for capture if it's not active
        const wasActive = reportTab.classList.contains('active');
        if (!wasActive) {
            reportTab.style.display = 'block';
        }

        html2canvas(reportTab, { scale: 2, useCORS: true }).then(canvas => {
            const imgData = canvas.toDataURL('image/png');
            const pdf = new jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' });
            const pdfWidth = pdf.internal.pageSize.getWidth();
            const pdfHeight = (canvas.height * pdfWidth) / canvas.width;
            
            pdf.addImage(imgData, 'PNG', 10, 10, pdfWidth - 20, pdfHeight > 277 ? 277 : pdfHeight); // Limit height to one page
            pdf.save(fileName);

            // Hide the tab again if it wasn't active
            if (!wasActive) reportTab.style.display = 'none';
        });
    }
  </script>
</body>
</html>
