<?php
session_start();
require_once "db_connect.php";

// Redirect to login if user is not authenticated
if (!isset($_SESSION['user_email'])) {
    header("Location: login.php");
    exit;
}

$user_email = $_SESSION['user_email'];

// Fetch customer info
$stmt = $conn->prepare("SELECT id, full_name, email FROM customers WHERE email = ? LIMIT 1");
$stmt->bind_param("s", $user_email);
$stmt->execute();
$result = $stmt->get_result();
$customer = $result->fetch_assoc();

if (!$customer) {
    echo "Customer not found!";
    exit;
}

// Fetch consumption data for the chart
// Order by reading_date ASC to show chronological progression
$chart_labels = [];
$chart_data = [];
$chart_data_bills = [];
$table_data = [];

$check = $conn->query("SHOW TABLES LIKE 'meter_readings'");
if ($check && $check->num_rows > 0) {
    $chart_stmt = $conn->prepare("
        SELECT mr.month, mr.consumption, mr.reading_date, b.amount 
        FROM meter_readings mr
        LEFT JOIN bills b ON mr.customer_id = b.customer_id AND mr.month = b.month
        WHERE mr.customer_id = ? 
        ORDER BY mr.reading_date DESC
    ");
    $chart_stmt->bind_param("i", $customer['id']);
    $chart_stmt->execute();
    $chart_result = $chart_stmt->get_result();

    if ($chart_result->num_rows > 0) {
        $all_rows = $chart_result->fetch_all(MYSQLI_ASSOC);
        $table_data = $all_rows; // Keep data for the table
        foreach (array_reverse($all_rows) as $row) { // Reverse for chronological chart
            $chart_labels[] = $row['month'];
            $chart_data[] = (float)$row['consumption'];
            $chart_data_bills[] = isset($row['amount']) ? (float)$row['amount'] : 0;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <title>Consumption Report — AquaBill</title>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
  <style>
    :root {
      --bg: #f6fbff;
      --card: #ffffff;
      --accent: #0ea5a9;
      --accent-dark: #0369a1;
      --muted: #6b7280;
      --radius: 12px;
      --shadow: 0 6px 18px rgba(11,22,39,0.06);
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
    main.container { max-width: 1100px; margin: 20px auto; width: calc(100% - 40px); flex: 1; }
    .panel { background: var(--card); border-radius: var(--radius); padding: 24px; box-shadow: var(--shadow); }
    h1 { margin: 0 0 20px 0; font-size: 1.5rem; color: var(--accent-dark); font-weight: 700; }
    .btn { background: var(--accent); color: #fff; border: none; padding: 10px 16px; border-radius: 8px; cursor: pointer; font-weight: 600; font-size: 0.95rem; text-decoration: none; display: inline-block; }
    .btn:hover { filter: brightness(0.95); }
    footer { text-align: center; padding: 14px 0; color: var(--muted); border-top: 1px solid #e0e8f0; }
    .btn-group { display: flex; gap: 10px; }
    table { width: 100%; border-collapse: collapse; font-size: 0.95rem; margin-top: 24px; }
    thead { background: #f0fbfd; }
    th { padding: 12px 10px; color: var(--accent-dark); font-weight: 600; text-align: left; border-bottom: 2px solid #dde8f0; }
    td { padding: 12px 10px; border-bottom: 1px solid #eef3f6; vertical-align: middle; }
    tr:hover { background: #fbfeff; }
  </style>
</head>
<body>
  <header>
    <div class="brand">AquaBill</div>
    <div class="header-right">
      <div class="user-info">Signed in as <strong><?= htmlspecialchars($customer['email']); ?></strong></div>
      <a href="login.php?action=logout" class="logout-btn" style="text-decoration:none;">Logout</a>
    </div>
  </header>

  <main class="container">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
        <h1>Monthly Consumption Report</h1>
        <div class="btn-group">
            <button class="btn" onclick="downloadPDF()" <?php if (empty($chart_data)) echo 'disabled'; ?>>Download PDF</button>
            <a href="customers.php" class="btn">← Back to Dashboard</a>
        </div>
    </div>
    <div class="panel" id="reportPanel">
      <?php if (empty($chart_data)): ?>
        <p style="text-align: center; color: var(--muted); padding: 40px 0;">No consumption data available to display a chart.</p>
      <?php else: ?>
        <canvas id="consumptionChart"></canvas>
        
        <h2 style="margin-top: 32px; border-top: 1px solid #eef3f6; padding-top: 24px; font-size: 1.15rem;">Detailed Readings</h2>
        <table>
            <thead>
                <tr>
                    <th>Month</th>
                    <th>Consumption (m³)</th>
                    <th>Bill Amount (Ksh)</th>
                    <th>Reading Date</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($table_data as $reading): ?>
                <tr>
                    <td><?= htmlspecialchars($reading['month']) ?></td>
                    <td><?= htmlspecialchars(number_format($reading['consumption'], 2)) ?></td>
                    <td><?= isset($reading['amount']) ? htmlspecialchars(number_format($reading['amount'], 2)) : 'N/A' ?></td>
                    <td><?= htmlspecialchars(date("F j, Y", strtotime($reading['reading_date']))) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
      <?php endif; ?>
    </div>
  </main>

  <footer>© <span id="year"></span> AquaBill Customer Portal</footer>

  <script>
    document.getElementById('year').textContent = new Date().getFullYear();

    <?php if (!empty($chart_data)): ?>// Chart.js rendering
    const ctx = document.getElementById('consumptionChart').getContext('2d');
    const consumptionChart = new Chart(ctx, {
        type: 'bar', // This will be a mixed chart
        data: {
            labels: <?= json_encode($chart_labels); ?>,
            datasets: [{
                label: 'Water Consumption (m³)',
                data: <?php echo json_encode($chart_data); ?>,
                type: 'bar',
                backgroundColor: 'rgba(14, 165, 169, 0.6)',
                borderColor: 'rgba(14, 165, 169, 1)',
                borderWidth: 1,
                borderRadius: 4,
                yAxisID: 'y',
            }, {
                label: 'Bill Amount (Ksh)',
                data: <?= json_encode($chart_data_bills); ?>,
                type: 'line',
                backgroundColor: 'rgba(220, 38, 38, 0.8)',
                borderColor: 'rgba(220, 38, 38, 1)',
                tension: 0.3,
                yAxisID: 'y1',
            }]
        },
        options: {
            animation: {
                // Disable animations for PDF capture to prevent blank charts
                duration: 0
            },
            responsive: true,
            scales: {
                y: {
                    beginAtZero: true,
                    type: 'linear',
                    position: 'left',
                    title: { display: true, text: 'Consumption (m³)' },
                },
                y1: {
                    beginAtZero: true,
                    type: 'linear',
                    position: 'right',
                    title: { display: true, text: 'Bill Amount (Ksh)' },
                    grid: { drawOnChartArea: false } // only draw grid for the first Y axis
                },
            }
        }
    });
    <?php endif; ?>

    // PDF Download Functionality
    function downloadPDF() {
        const { jsPDF } = window.jspdf;
        const reportPanel = document.getElementById('reportPanel');
        const customerName = "<?= addslashes(htmlspecialchars($customer['full_name'])) ?>";
        const reportDate = new Date().toLocaleDateString();
        const fileName = `AquaBill_Consumption_Report_${customerName.replace(/ /g, '_')}.pdf`;

        // Use html2canvas to capture the panel as an image
        html2canvas(reportPanel, {
            scale: 2, // Increase scale for better quality
            useCORS: true
        }).then(canvas => {
            const imgData = canvas.toDataURL('image/png');
            const pdf = new jsPDF({
                orientation: 'portrait',
                unit: 'mm',
                format: 'a4'
            });

            const pdfWidth = pdf.internal.pageSize.getWidth();
            const pdfHeight = (canvas.height * pdfWidth) / canvas.width;
            
            pdf.addImage(imgData, 'PNG', 10, 10, pdfWidth - 20, pdfHeight - 10);
            pdf.save(fileName);
        });
    }
  </script>
</body>
</html>