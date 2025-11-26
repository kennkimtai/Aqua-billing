<?php
session_start();
require_once "db_connect.php";
$user_email = $_SESSION['user_email'];

// Fetch customer info
$stmt = $conn->prepare("SELECT * FROM customers WHERE email = ? LIMIT 1");
$stmt->bind_param("s", $user_email);
$stmt->execute();
$result = $stmt->get_result();
$customer = $result->fetch_assoc();
if (!$customer) {
    echo "Customer not found!";
    exit;
}

// Fetch meter readings history if the table exists (avoid fatal error when table missing)
$usage_result = null;
$check = $conn->query("SHOW TABLES LIKE 'meter_readings'");
if ($check && $check->num_rows > 0) {
  $usage_stmt = $conn->prepare("SELECT month, consumption, reading_date, from_reading, to_reading FROM meter_readings WHERE customer_id = ? ORDER BY reading_date DESC");
  $usage_stmt->bind_param("i", $customer['id']);
  $usage_stmt->execute();
  $usage_result = $usage_stmt->get_result();
} else {
  // meter_readings table not present; continue with empty usage data
  $usage_result = null;
}

// Fetch bills
$bill_stmt = $conn->prepare("SELECT month, amount, status, due_date FROM bills WHERE customer_id = ? ORDER BY STR_TO_DATE(CONCAT('01-', month), '%d-%M %Y') DESC");
$bill_stmt->bind_param("i", $customer['id']);
$bill_stmt->execute();
$bill_result = $bill_stmt->get_result();

// Buffer usage and bills into arrays for rendering and stats
$usage_data = array();
if ($usage_result) {
  while ($u = $usage_result->fetch_assoc()) {
    $usage_data[$u['month']] = $u;
  }
}
$bills = array();
$outstanding = 0.0;
while ($b = $bill_result->fetch_assoc()) {
  $bills[] = $b;
  if (strtolower($b['status']) !== 'paid') {
    $outstanding += (float)$b['amount'];
  }
}

$next_due = '--';
if (!empty($bills) && isset($usage_data[$bills[0]['month']]['reading_date'])) {
    // Calculate next due date as 1 month after the latest bill's reading date
    $latest_reading_date = $usage_data[$bills[0]['month']]['reading_date'];
    $next_due = date('Y-m-d', strtotime($latest_reading_date . ' +1 month'));
}

// Determine this month usage (by month name)
$currentMonthName = date('F');
$this_month_usage = isset($usage_data[$currentMonthName]) ? $usage_data[$currentMonthName]['consumption'] : '--';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <title>Customer Dashboard — AquaBill</title>
  <style>
    :root {
      --bg: #f6fbff;
      --card: #ffffff;
      --accent: #0ea5a9;
      --accent-dark: #0369a1;
      --muted: #6b7280;
      --radius: 12px;
      --shadow: 0 6px 18px rgba(11,22,39,0.06);
      --success: #10b981;
      --warning: #f59e0b;
      --danger: #dc2626;
    }
    * { box-sizing: border-box; }
    html,body { height: 100%; }
    body {
      margin: 0;
      font-family: 'Inter', 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
      background: linear-gradient(180deg, var(--bg) 0%, #eef7fb 100%);
      color: #07203a;
      display: flex;
      flex-direction: column;
      min-height: 100vh;
    }
    header {
      background: linear-gradient(90deg, var(--accent) 0%, var(--accent-dark) 100%);
      color: white;
      padding: 14px 20px;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }
    .brand { font-weight: 700; font-size: 1.25rem; }
    .header-right { display:flex; gap:12px; align-items:center; }
    .user-info { font-size: 0.95rem; opacity: 0.95; }
    .logout-btn { background: #fff; color: var(--accent-dark); border: none; padding: 8px 12px; border-radius: 8px; cursor: pointer; font-weight: 600; }
    .logout-btn { transition: filter 0.2s; }
    .logout-btn:hover { filter: brightness(0.92); }
    main.container { max-width: 1100px; margin: 20px auto; width: calc(100% - 40px); flex: 1; }
    .stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px; margin-bottom: 20px; }
    .stat { background: var(--card); padding: 18px; border-radius: var(--radius); box-shadow: var(--shadow); text-align: center; }
    .stat .num { font-size: 1.8rem; font-weight: 700; color: var(--accent-dark); margin-bottom: 6px; }
    .stat .label { color: var(--muted); font-size: 0.9rem; }
    .panel { background: var(--card); border-radius: var(--radius); padding: 18px; box-shadow: var(--shadow); margin-bottom: 20px; transition: box-shadow 0.2s; }
    .panel:hover { box-shadow: 0 8px 25px rgba(11,22,39,0.08); }
    h2 { margin: 0 0 16px 0; font-size: 1.15rem; color: var(--accent-dark); font-weight: 600; }
    table { width: 100%; border-collapse: collapse; font-size: 0.95rem; }
    thead { background: #f0fbfd; }
    th { padding: 12px 10px; color: var(--accent-dark); font-weight: 600; text-align: left; border-bottom: 2px solid #dde8f0; }
    td { padding: 12px 10px; border-bottom: 1px solid #eef3f6; vertical-align: middle; }
    tr:hover { background: #fbfeff; }
    .status { padding: 6px 10px; border-radius: 6px; font-weight: 600; font-size: 0.85rem; display: inline-block; }
    .status.paid { background:#d1fae5; color:#065f46 }
    .status.pending { background:#fff6dc; color:#92400e }
    .btn { background: var(--accent); color: #fff; border: none; padding: 8px 12px; border-radius: 8px; cursor: pointer; font-weight: 600; font-size: 0.9rem; transition: all 0.2s; display: inline-flex; align-items: center; gap: 6px; }
    .btn:hover { filter: brightness(0.95); transform: translateY(-1px); }
    .btn.ghost { background: transparent; color: var(--accent-dark); border: 1px solid #cde4eb; }
    .btn .icon { font-size: 1.1em; }
    .btn.ghost:hover { background: #f0f8fa; border-color: #b8d8e2; }
    .btn:disabled { opacity: 0.6; cursor: not-allowed; }
    .modal-backdrop { position: fixed; inset: 0; background: rgba(2, 6, 23, 0.45); display: flex; align-items: center; justify-content: center; z-index: 1200; opacity: 0; transition: opacity 0.2s ease-in-out; }
    .modal-backdrop.visible { opacity: 1; }
    .modal { width: 100%; max-width: 420px; background: #fff; border-radius: 14px; padding: 20px; box-shadow: 0 10px 40px rgba(2, 6, 23, 0.18); transform: translateY(10px); transition: transform 0.25s ease-out; }
    .modal-backdrop.visible .modal { transform: translateY(0); }
    .modal h3 { margin-top:0; color:var(--accent-dark) }
    .modal-close { float: right; background: none; border: none; font-size: 20px; cursor: pointer; color: var(--muted); }
    .modal-close:hover { color: var(--accent-dark); }
    .pay-method { display: block; width: 100%; padding: 10px; margin: 8px 0; border-radius: 8px; border: none; font-weight: 600; cursor: pointer; }
    .pay-method { transition: filter 0.2s; }
    .pay-method:hover { filter: brightness(0.92); }
    .pay-method.mpesa { background: var(--accent); color: #fff; }
    .pay-method.airtel { background: #e11d48; color: #fff; }
    .pay-method.card { background: var(--accent-dark); color: #fff; }
    .pay-method.cash { background: #f59e42; color: #fff; }
    footer { text-align: center; padding: 14px 0; color: var(--muted); border-top: 1px solid #e0e8f0; }
    /* New Profile Design */
    .profile-header { display: flex; align-items: center; gap: 16px; margin-bottom: 18px; }
    .avatar { width: 56px; height: 56px; border-radius: 50%; background: var(--accent-dark); color: white; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; font-weight: 600; }
    .profile-name { font-size: 1.4rem; font-weight: 700; margin: 0; color: #07203a; }
    .profile-email { font-size: 0.95rem; margin: 4px 0 0 0; color: var(--muted); }
    .profile-details-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; border-top: 1px solid #f0f3f6; padding-top: 18px; }
    .detail-item { display: flex; align-items: center; gap: 12px; background: #f9fafb; padding: 12px; border-radius: 10px; }
    .detail-icon { color: var(--accent); }
    .detail-label { font-size: 0.85rem; color: var(--muted); font-weight: 500; margin-bottom: 2px; display: block; }
    .detail-value { font-size: 0.95rem; font-weight: 600; color: #07203a; }
    /* Hide old profile elements if they exist */
    .modal-form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .modal-form-grid .full-width { grid-column: 1 / -1; }
    .form-group label { display:block; margin-bottom:6px; font-weight:600; color:var(--muted); }
    .form-group input, .form-group select { width:100%; padding:8px; border-radius:8px; border:1px solid #e6eef5; }

    /* Receipt Styles */
    #receiptContent { border: 1px solid #eee; padding: 20px; font-family: 'Courier New', Courier, monospace; }
    #receiptContent h4 { margin: 0 0 20px 0; text-align: center; }
    #receiptContent p { margin: 4px 0; }
    #receiptContent .receipt-footer { margin-top: 20px; text-align: center; font-size: 0.8em; color: #777; }

    .profile p, .profile strong, .panel > h2:first-child {
        display: none;
    }
    @media (max-width: 900px) { 
      .grid, .stats, .profile-details-grid { grid-template-columns: 1fr; } 
    }
  </style>
</head>
<body>
  <header>
    <div class="brand">AquaBill</div>
    <div class="header-right">
      <div class="user-info">Signed in as <strong id="userEmail"><?php echo htmlspecialchars($customer['email']); ?></strong></div>
      <button class="logout-btn" onclick="logout()">Logout</button>
    </div>
  </header>
  <main class="container">
      <div class="panel profile-panel">
          <div class="profile-header">
              <div class="avatar" id="avatar">--</div>
              <div>
                  <h2 class="profile-name" id="custName"><?php echo htmlspecialchars($customer['full_name']); ?></h2>
                  <p class="profile-email" id="custEmail"><?php echo htmlspecialchars($customer['email']); ?></p>
              </div>
          </div>
          <div class="profile-details-grid">
              <div class="detail-item">
                  <div class="detail-icon"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg></div>
                  <div>
                      <span class="detail-label">Meter No.</span>
                      <span class="detail-value" id="custMeter"><?php echo htmlspecialchars($customer['meter_number']); ?></span>
                  </div>
              </div>
              <div class="detail-item">
                  <div class="detail-icon"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg></div>
                  <div>
                      <span class="detail-label">Address</span>
                      <span class="detail-value" id="custAddress"><?php echo htmlspecialchars($customer['address']); ?></span>
                  </div>
              </div>
          </div>
      </div>
      <div class="panel" style="margin-top: -10px;">
          <div class="stats" style="margin-top: -10px;">
              <div class="stat"><div class="num" id="statUsage">-- m³</div><div class="label">This Month Usage</div></div>
              <div class="stat"><div class="num" id="statOutstanding">Ksh --</div><div class="label">Outstanding Bill</div></div>
              <div class="stat"><div class="num" id="statNextDue">--</div><div class="label">Next Due Date</div></div>
          </div>
          <h2 style="margin-top: 24px; border-top: 1px solid #eef3f6; padding-top: 18px; display: block;">Billing History</h2>
          <div style="display: flex; justify-content: flex-end; margin-bottom: 12px;">
            <button class="btn" onclick="openNewBillModal()"><span class="icon">+</span> New Bill</button>
          </div>
          <div style="overflow-x: auto; margin-top: 12px;">
              <table aria-label="Usage and Bills">
                  <thead>
                      <tr>
                          <th>Month</th>
                          <th>Consumption (m³)</th>
                          <th>Reading Date</th>
                          <th>Amount</th>
                          <th>Status</th>
                          <th>Action</th>
                      </tr>
                  </thead>
                  <tbody id="usageBillTable">
                      <!-- Rows will be rendered here by JavaScript -->
                  </tbody>
                  <?php
                  // Prepare combined data for client-side rendering.
                  $combined = array();
                  // $usage_data and $bills were prepared earlier when fetching results above.
                  // Use $bills if available, otherwise attempt to pull bills again.
                  if (empty($bills)) {
                      // fallback: try to fetch bills again
                      $bills = array();
                      $tmp_stmt = $conn->prepare("SELECT month, amount, status, due_date FROM bills WHERE customer_id = ? ORDER BY month DESC");
                      $tmp_stmt->bind_param("i", $customer['id']);
                      $tmp_stmt->execute();
                      $tmp_res = $tmp_stmt->get_result();
                      while ($r = $tmp_res->fetch_assoc()) { $bills[] = $r; }
                  }

                  foreach ($bills as $b) {
                      $month = $b['month'];
                      $consumption = isset($usage_data[$month]['consumption']) ? $usage_data[$month]['consumption'] : null;
                      $reading_date = isset($usage_data[$month]['reading_date']) ? $usage_data[$month]['reading_date'] : '';
                      $combined[] = array(
                          'month' => $month,
                          'consumption' => $consumption !== null ? (float)$consumption : 0,
                          'from_reading' => isset($usage_data[$month]['from_reading']) ? $usage_data[$month]['from_reading'] : null,
                          'to_reading' => isset($usage_data[$month]['to_reading']) ? $usage_data[$month]['to_reading'] : null,
                          'reading_date' => $reading_date,
                          'amount' => (float)$b['amount'],
                          'status' => $b['status']
                      );
                  }
                  ?>
                  <script>
                    window.__SERVER_DATA = <?php echo json_encode($combined, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP); ?>;
                  </script>
              </table>
          </div>
      </div>
      <div class="panel reports-panel">
        <h2 style="display: block;">Reports</h2>
        <p style="color: var(--muted); margin-top: -12px; margin-bottom: 16px;">Access detailed reports on your consumption history.</p>
        <div style="text-align: left;">
            <a href="customer_reports.php" class="btn">View Consumption Report</a>
        </div>
      </div>
  </main>
  <footer>© <span id="year"></span> AquaBill Customer Portal</footer>
  <!-- Modals -->
  <div id="modals-container"></div>
  <script>
    document.getElementById('year').textContent = new Date().getFullYear();

    // Set avatar initials from PHP-rendered name
    const fullName = document.getElementById('custName').textContent;
    const avatar = document.getElementById('avatar');
    if (fullName && avatar) {
        const initials = fullName.split(' ').map(n => n[0]).slice(0, 2).join('').toUpperCase();
        avatar.textContent = initials || '??';
    }

    // Client-side UI and editable readings — adapted from customers.html
    const SERVER_DATA = window.__SERVER_DATA || null;
    const STORAGE_KEY = 'aquaUsageBills_<?php echo $customer['id']; ?>'; // Make storage key user-specific

    // This is our client-side representation of the data, initially populated from the server.
    let clientData = [];

    function loadData() {
      // In the PHP version, we exclusively use server-provided data.
      // The data is loaded once into `clientData` and then managed in memory.
      clientData = SERVER_DATA ? JSON.parse(JSON.stringify(SERVER_DATA)) : [];
      return clientData;
    }

    function saveData(arr) {
      // In a real application, this function would send the updated array or the specific change
      // to the server via an AJAX (fetch) call to a PHP endpoint that handles database updates.
      // For this demonstration, we will log the action to the console and update the local `clientData`.
    console.log("Simulating save. In a real app, this would be an AJAX call.", arr);
      clientData = arr;
      // No localStorage interaction in the dynamic version.
      // localStorage.setItem(STORAGE_KEY, JSON.stringify(arr));
    }

    function escapeHtml(text) {
      if (text === null || text === undefined) return '';
      return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function updateStats() {
        const data = clientData;
        let outstanding = 0;
        const currentMonthName = new Date().toLocaleString('default', { month: 'long' });
        let thisMonthUsage = data.find(d => d.month === currentMonthName)?.consumption || '--';

        data.filter(d => d.status === 'Pending').forEach(d => outstanding += d.amount);

        // Calculate next due date as 1 month after the latest bill's reading date
        let nextDue = '<?= htmlspecialchars($next_due) ?>'; // Use server-calculated date as default
        if (data.length > 0) {
            const latestBill = data.sort((a, b) => new Date(b.reading_date) - new Date(a.reading_date))[0];
            const nextDueDate = new Date(latestBill.reading_date);
            nextDueDate.setMonth(nextDueDate.getMonth() + 1);
            nextDue = nextDueDate.toISOString().split('T')[0];
        }

        document.getElementById('statUsage').textContent = `${thisMonthUsage} m³`;
        document.getElementById('statOutstanding').textContent = `Ksh ${outstanding.toFixed(2)}`;
        document.getElementById('statNextDue').textContent = nextDue;
    }

    function renderTable() {
      const tbody = document.getElementById('usageBillTable');
      tbody.innerHTML = '';
      const data = clientData; // Use the in-memory clientData
      if (!data || data.length === 0) {
        tbody.innerHTML = '<tr><td colspan="6" style="text-align:center; padding: 20px; color: var(--muted);">No billing history found.</td></tr>';
        updateStats();
        return;
      }
      data.forEach((row, idx) => {
        const tr = document.createElement('tr');
        tr.innerHTML = `
          <td>${escapeHtml(row.month)}</td>
          <td>${escapeHtml(row.consumption)}</td>
          <td>${escapeHtml(row.reading_date)}</td>
          <td>Ksh ${Number(row.amount).toFixed(2)}</td>
          <td>${row.status === 'Paid' ? '<span class="status paid">Paid</span>' : '<span class="status pending">Pending</span>'}</td>
          <td>
            <div style="display: flex; gap: 6px;">
              <button class="btn ghost" onclick="openEditModal(this, ${idx})">
                <span class="icon">✎</span> Edit
              </button>
              ${row.status === 'Paid' 
                ? `<button class="btn ghost" onclick="openReceiptModal(${idx})">📄 View Receipt</button>`
                : `<button class="btn" onclick="openPayModal(this)">Pay Now</button>` }
            </div>
          </td>
        `;
        tbody.appendChild(tr);
      });
      updateStats();
    }

    // Payment modal functions
    let currentPayRow = null;
    function openPayModal(btn) {
      currentPayRow = btn.closest('tr');
      const month = currentPayRow.cells[0].textContent;
      const amount = currentPayRow.cells[3].textContent;
      const modalContainer = document.getElementById('modals-container');
      modalContainer.innerHTML = `
        <div id="paymentModal" class="modal-backdrop">
          <div class="modal" role="dialog" aria-modal="true" aria-labelledby="payTitle">
            <button class="modal-close" onclick="closePayModal()">&times;</button>
            <h3 id="payTitle">Pay Bill</h3>
            <p id="payInfo">Pay ${amount} for ${month}?</p>
            <div id="payOptions">
                <button class="pay-method mpesa" onclick="handlePayment('M-Pesa')">Pay with M-Pesa</button>
                <button class="pay-method airtel" onclick="handlePayment('Airtel Money')">Pay with Airtel Money</button>
                <button class="pay-method card" onclick="handlePayment('Card')">Pay with Card</button>
                <button class="pay-method cash" onclick="handlePayment('Cash')">Pay with Cash</button>
            </div>
          </div>
        </div>
      `;
      const modalBackdrop = document.getElementById('paymentModal');
      setTimeout(() => modalBackdrop.classList.add('visible'), 10);
      modalBackdrop.addEventListener('click', function(e) {
        if (e.target === this) closePayModal();
      });
    }
    function closePayModal() {
        document.getElementById('modals-container').innerHTML = '';
        currentPayRow = null;
    }
    function handlePayment(method) {
      if (!currentPayRow) return closePayModal();
      const amount = currentPayRow.cells[3].textContent;
      const month = currentPayRow.cells[0].textContent;
      closePayModal();

      fetch('ajax_mark_paid.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ month: month })
      })
      .then(response => response.json())
      .then(result => {
          if (result.success) {
              const data = clientData;
              const rowData = data.find(d => d.month === month);
              if (rowData) { rowData.status = 'Paid'; }
              saveData(data);
              renderTable(); // Re-render to update the row
              alert(`Payment of ${amount} for ${month} completed via ${method}. Thank you!`);
          } else {
              alert('Error processing payment: ' + (result.error || 'Unknown error'));
          }
      }).catch(error => {
          console.error('Payment fetch error:', error);
          alert('An error occurred while processing the payment.');
      });
    }

    // Edit modal
    let currentEditIndex = null;
    function openEditModal(btn, index) {
      const data = clientData;
      const row = data[index];
      currentEditIndex = index;
      const modalContainer = document.getElementById('modals-container');
      modalContainer.innerHTML = `
        <div id="editModal" class="modal-backdrop">
          <div class="modal" role="dialog" aria-modal="true" aria-labelledby="editTitle">
            <button class="modal-close" onclick="closeEditModal()">&times;</button>
            <h3 id="editTitle">Edit Bill for ${escapeHtml(row.month)}</h3>
            <div style="margin-top:8px; text-align: left;">
              <label style="display:block; margin-bottom:6px; font-weight:600; color:var(--muted);">Consumption (m³)</label>
              <input id="editConsumption" type="number" step="0.1" value="${escapeHtml(row.consumption)}" style="width:100%; padding:8px; border-radius:8px; border:1px solid #e6eef5; margin-bottom:8px;" />
              
              <label style="display:block; margin-bottom:6px; font-weight:600; color:var(--muted);">Reading Date</label>
              <input id="editReadingDate" type="date" value="${escapeHtml(row.reading_date)}" style="width:100%; padding:8px; border-radius:8px; border:1px solid #e6eef5; margin-bottom:8px;" />
              
              <label style="display:block; margin-bottom:6px; font-weight:600; color:var(--muted);">Amount (Ksh)</label>
              <input id="editAmount" type="number" step="0.01" value="${Number(row.amount).toFixed(2)}" style="width:100%; padding:8px; border-radius:8px; border:1px solid #e6eef5; margin-bottom:8px;" />
              
              <label style="display:block; margin-bottom:6px; font-weight:600; color:var(--muted);">Status</label>
              <select id="editStatus" style="width:100%; padding:8px; border-radius:8px; border:1px solid #e6eef5; margin-bottom:12px;">
                <option ${row.status === 'Pending' ? 'selected' : ''}>Pending</option>
                <option ${row.status === 'Paid' ? 'selected' : ''}>Paid</option>
              </select>
              <div style="display:flex; gap:8px; justify-content:flex-end;">
                <button class="btn ghost" onclick="closeEditModal()">Cancel</button>
                <button class="btn" onclick="saveEdit()">Save</button>
              </div>
            </div>
          </div>
        </div>
      `;
      const modalBackdrop = document.getElementById('editModal');
      setTimeout(() => modalBackdrop.classList.add('visible'), 10);
      modalBackdrop.addEventListener('click', function(e) {
        if (e.target === this) closeEditModal();
      });
    }
    function closeEditModal() {
        document.getElementById('modals-container').innerHTML = '';
        currentEditIndex = null;
    }
    function saveEdit() {
      const data = clientData;
      if (currentEditIndex === null) return closeEditModal();
      const consumption = parseFloat(document.getElementById('editConsumption').value) || 0;
      const reading_date = document.getElementById('editReadingDate').value.trim();
      const amount = parseFloat(document.getElementById('editAmount').value) || 0;
      const status = document.getElementById('editStatus').value;
      data[currentEditIndex] = { ...data[currentEditIndex], consumption, reading_date, amount, status };

      fetch('ajax_edit_bill.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(data[currentEditIndex])
      })
      .then(response => response.json())
      .then(result => {
          if (result.success) {
              saveData(data);
              renderTable();
              closeEditModal();
          } else {
              alert('Error saving changes: ' + (result.error || 'Unknown error'));
          }
      }).catch(error => {
          console.error('Edit fetch error:', error);
          alert('An error occurred while saving changes.');
      });
    }

    // --- Receipt Modal ---
    function openReceiptModal(index) {
        const bill = clientData[index];
        if (!bill) return;

        const customerName = "<?= htmlspecialchars(addslashes($customer['full_name'])) ?>";
        const meterNumber = "<?= htmlspecialchars(addslashes($customer['meter_number'])) ?>";
        // In a real app, payment date and transaction ID would come from the database.
        const nextDueDate = "<?= htmlspecialchars($next_due) ?>";
        const paymentDate = new Date().toLocaleDateString(); 
        const transactionId = `TRX${Date.now().toString().slice(-6)}${index}`;

        const modalContainer = document.getElementById('modals-container');
        modalContainer.innerHTML = `
        <div id="receiptModal" class="modal-backdrop">
          <div class="modal" role="dialog" style="max-width: 480px;">
            <button class="modal-close" onclick="closeReceiptModal()">&times;</button>
            <h3>Payment Receipt</h3>
            <div id="receiptContent" style="margin-top: 16px;">
                <h4>*** OFFICIAL RECEIPT ***</h4>
                <p><strong>AquaBill Inc.</strong></p>
                <p>------------------------------------</p>
                <p><strong>Customer:</strong> ${escapeHtml(customerName)}</p>
                <p><strong>Meter No:</strong> ${escapeHtml(meterNumber)}</p>
                <p><strong>Bill Month:</strong> ${escapeHtml(bill.month)}</p>
                <p><strong>Amount Paid:</strong> Ksh ${Number(bill.amount).toFixed(2)}</p>
                <p><strong>Payment Date:</strong> ${paymentDate}</p>
                <p><strong>Transaction ID:</strong> ${transactionId}</p>
                <p><strong>Next Bill Due:</strong> ${escapeHtml(nextDueDate)}</p>
                <p>------------------------------------</p>
                <div class="receipt-footer">Thank you for your payment!</div>
            </div>
            <div style="display:flex; gap:8px; justify-content:flex-end; margin-top: 16px;">
                <button class="btn ghost" onclick="closeReceiptModal()">Close</button>
                <button class="btn" onclick="printReceipt()">Print Receipt</button>
            </div>
          </div>
        </div>
      `;
      const modalBackdrop = document.getElementById('receiptModal');
      setTimeout(() => modalBackdrop.classList.add('visible'), 10);
    }

    function closeReceiptModal() {
        document.getElementById('modals-container').innerHTML = '';
    }

    function printReceipt() {
        const receiptContent = document.getElementById('receiptContent').innerHTML;
        const printWindow = window.open('', '', 'height=600,width=800');
        printWindow.document.write('<html><head><title>AquaBill Receipt</title>');
        printWindow.document.write('<style>body { font-family: "Courier New", monospace; } h4, .receipt-footer { text-align: center; } p { margin: 5px 0; }</style>');
        printWindow.document.write('</head><body>');
        printWindow.document.write(receiptContent);
        printWindow.document.write('</body></html>');
        printWindow.document.close();
        printWindow.focus();
        printWindow.print();
        printWindow.close();
    }

    // New Bill Modal
    function getNextMonth(latestMonth) {
        const months = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
        if (!latestMonth) {
            return months[new Date().getMonth()]; // Current month if no data
        }
        const lastIndex = months.indexOf(latestMonth);
        return months[(lastIndex + 1) % 12];
    }

    function openNewBillModal() {
        const data = clientData;
        const lastEntry = data.length > 0 ? data[0] : null; // Assumes data is sorted descending by date
        const nextMonth = getNextMonth(lastEntry?.month);
        const fromReading = lastEntry?.to_reading || 0;

        const modalContainer = document.getElementById('modals-container');
        modalContainer.innerHTML = `
        <div id="newBillModal" class="modal-backdrop">
          <div class="modal" role="dialog" aria-modal="true" aria-labelledby="newBillTitle">
            <button class="modal-close" onclick="closeNewBillModal()">&times;</button>
            <h3 id="newBillTitle">Create New Bill</h3>
            <div style="margin-top:8px; text-align: left;">
              <div class="modal-form-grid">
                <div class="form-group full-width">
                  <label for="newMonth">Month</label>
                  <input id="newMonth" type="text" value="${escapeHtml(nextMonth)}" />
                </div>
                <div class="form-group">
                  <label for="newFromReading">From Reading</label>
                  <input id="newFromReading" type="number" value="${escapeHtml(fromReading)}" placeholder="e.g., ${fromReading}" oninput="updateCalculatedAmount()" />
                </div>
                <div class="form-group">
                  <label for="newToReading">To Reading</label>
                  <input id="newToReading" type="number" step="0.1" placeholder="e.g., ${fromReading + 15}" oninput="updateCalculatedAmount()" />
                </div>
                <div class="form-group">
                  <label for="newReadingDate">Reading Date</label>
                  <input id="newReadingDate" type="date" value="${new Date().toISOString().split('T')[0]}" />
                </div>
                <div class="form-group full-width" style="margin-top: 8px; background: #f9fafb; padding: 10px; border-radius: 8px;">
                  <label style="color: var(--muted); font-size: 0.85rem;">Calculated Amount</label>
                  <div id="newCalculatedAmount" style="font-weight: 700; font-size: 1.2rem; color: var(--accent-dark);">Ksh 0.00</div>
                </div>
              </div>
              <div style="display:flex; gap:8px; justify-content:flex-end; margin-top: 16px;">
                <button class="btn ghost" onclick="closeNewBillModal()">Cancel</button>
                <button class="btn" onclick="saveNewBill()">Save Bill</button>
              </div>
            </div>
          </div>
        </div>
      `;
      const modalBackdrop = document.getElementById('newBillModal');
      setTimeout(() => modalBackdrop.classList.add('visible'), 10);
      modalBackdrop.addEventListener('click', function(e) { if (e.target === this) closeNewBillModal(); });
    }

    function closeNewBillModal() {
        document.getElementById('modals-container').innerHTML = '';
    }

    function updateCalculatedAmount() {
        const RATE_PER_CUBIC_METER = 180;
        const fromReading = parseFloat(document.getElementById('newFromReading').value) || 0;
        const toReading = parseFloat(document.getElementById('newToReading').value) || 0;
        const consumption = Math.max(0, toReading - fromReading);
        const amount = consumption * RATE_PER_CUBIC_METER;
        const amountDisplay = document.getElementById('newCalculatedAmount');
        if (amountDisplay) amountDisplay.textContent = `Ksh ${amount.toFixed(2)}`;
    }

    function saveNewBill() {
        const data = clientData;
        const RATE_PER_CUBIC_METER = 180;
        const from_reading = parseFloat(document.getElementById('newFromReading').value) || 0;
        const to_reading = parseFloat(document.getElementById('newToReading').value) || 0;
        const consumption = Math.max(0, to_reading - from_reading);
        const newBill = {
            month: document.getElementById('newMonth').value.trim(),
            consumption: consumption,
            from_reading: from_reading,
            to_reading: to_reading,
            reading_date: document.getElementById('newReadingDate').value.trim(),
            amount: consumption * RATE_PER_CUBIC_METER,
            status: 'Pending'
        };
        data.unshift(newBill); // Add to the beginning of the array

        // --- Send data to server via AJAX ---
        fetch('ajax_save_bill.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(newBill)
        })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                // On success, update the UI and close the modal
                saveData(data); // Update client-side array
                renderTable();
                closeNewBillModal();
            } else {
                alert('Error saving bill: ' + (result.error || 'Unknown error'));
            }
        })
        .catch(error => {
            console.error('Fetch error:', error);
            alert('An error occurred while trying to save the bill.');
        });
    }

    // Initialize table on load
    loadData();
    renderTable();

    function logout() {
      window.location.href = 'customers.php?action=logout';
    }
  </script>
</body>
</html>
