<?php
session_start();
require_once '../config/config.php';

// Check if user is admin or SSG admin
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'adminssg')) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

header('Content-Type: application/json');

// Check if required parameters are provided
if (!isset($_POST['import_id']) || !isset($_POST['row_index']) || !isset($_POST['control_no'])) {
    echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
    exit();
}

$importId = (int)$_POST['import_id'];
$rowIndex = (int)$_POST['row_index'];
$controlNo = $_POST['control_no'];

try {
    // Get all records for this import_id ordered by id
    $stmt = $pdo->prepare("SELECT id FROM imported_data WHERE import_id = ? ORDER BY id");
    $stmt->execute([$importId]);
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Check if row_index is valid
    if (!isset($records[$rowIndex])) {
        echo json_encode(['success' => false, 'message' => 'Invalid row index']);
        exit();
    }
    
    // Get the record ID for the specified row index
    $recordId = $records[$rowIndex]['id'];
    
    // Update the control_no for this specific record
    $stmt = $pdo->prepare("UPDATE imported_data SET control_no = ? WHERE id = ?");
    $stmt->execute([$controlNo, $recordId]);
    
    echo json_encode(['success' => true, 'message' => 'Control number updated successfully']);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>