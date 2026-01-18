<?php
session_start();
require_once '../config/config.php';

// Check if user is admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

// Check if it's a POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

// Get the POST data
$membershipId = isset($_POST['membership_id']) ? (int)$_POST['membership_id'] : 0;
$controlNo = isset($_POST['control_no']) ? trim($_POST['control_no']) : '';

// Validate input
if (empty($membershipId)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Membership ID is required']);
    exit();
}

try {
    // Update the control number in the database
    $stmt = $pdo->prepare("UPDATE memberships SET control_no = ? WHERE id = ?");
    $result = $stmt->execute([$controlNo, $membershipId]);
    
    if ($result) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => 'Control number updated successfully']);
    } else {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Failed to update control number']);
    }
} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Error updating control number: ' . $e->getMessage()]);
}