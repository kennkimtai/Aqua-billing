<?php
session_start();
require_once "db_connect.php";

// Set content type to JSON
header('Content-Type: application/json');

// --- Security & Session Check ---
if (!isset($_SESSION['user_email'])) {
    echo json_encode(['success' => false, 'error' => 'User not authenticated.']);
    exit;
}

$user_email = $_SESSION['user_email'];

// --- Get Customer ID ---
$stmt = $conn->prepare("SELECT id FROM customers WHERE email = ? LIMIT 1");
$stmt->bind_param("s", $user_email);
$stmt->execute();
$result = $stmt->get_result();
$customer = $result->fetch_assoc();

if (!$customer) {
    echo json_encode(['success' => false, 'error' => 'Customer not found.']);
    exit;
}
$customer_id = $customer['id'];

// --- Get POST data ---
$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['success' => false, 'error' => 'Invalid data received.']);
    exit;
}

// --- Use a transaction for data integrity ---
$conn->begin_transaction();

try {
    // 1. Insert into meter_readings table
    $stmt_reading = $conn->prepare("INSERT INTO meter_readings (customer_id, month, consumption, from_reading, to_reading, reading_date) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt_reading->bind_param("isddds", $customer_id, $data['month'], $data['consumption'], $data['from_reading'], $data['to_reading'], $data['reading_date']);
    $stmt_reading->execute();

    // 2. Insert into bills table
    $stmt_bill = $conn->prepare("INSERT INTO bills (customer_id, month, amount, status, due_date) VALUES (?, ?, ?, ?, ?)");
    $due_date = date('Y-m-d', strtotime($data['reading_date'] . ' +15 days')); // Example due date logic
    $stmt_bill->bind_param("isdss", $customer_id, $data['month'], $data['amount'], $data['status'], $due_date);
    $stmt_bill->execute();

    // If both queries succeed, commit the transaction
    $conn->commit();

    echo json_encode(['success' => true, 'message' => 'Bill and reading saved successfully.']);

} catch (mysqli_sql_exception $exception) {
    $conn->rollback(); // Rollback on error
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $exception->getMessage()]);
}

?>