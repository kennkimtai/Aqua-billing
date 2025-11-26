<?php
session_start();
require_once "db_connect.php";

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

if (!$data || !isset($data['month'])) {
    echo json_encode(['success' => false, 'error' => 'Invalid data received.']);
    exit;
}

// --- Update Database ---
// We assume a bill for a given month is unique per customer.
$stmt_update_bill = $conn->prepare("UPDATE bills SET amount = ?, status = ? WHERE customer_id = ? AND month = ?");
$stmt_update_bill->bind_param("dsis", $data['amount'], $data['status'], $customer_id, $data['month']);

$stmt_update_reading = $conn->prepare("UPDATE meter_readings SET consumption = ?, reading_date = ? WHERE customer_id = ? AND month = ?");
$stmt_update_reading->bind_param("dsis", $data['consumption'], $data['reading_date'], $customer_id, $data['month']);

if ($stmt_update_bill->execute() && $stmt_update_reading->execute()) {
    echo json_encode(['success' => true, 'message' => 'Bill updated successfully.']);
} else {
    echo json_encode(['success' => false, 'error' => 'Failed to update bill in the database.']);
}
?>