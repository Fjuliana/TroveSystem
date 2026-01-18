<?php
session_start();
require_once '../config/config.php';

// Check if user is admin or SSG admin
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'adminssg')) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

// Check if it's a DELETE request
if ($_SERVER['REQUEST_METHOD'] !== 'DELETE' && !isset($_GET['id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

// Get the file ID
$fileId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (empty($fileId)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'File ID is required']);
    exit();
}

try {
    // Delete the imported data first (due to foreign key constraint)
    $dataStmt = $pdo->prepare("DELETE FROM imported_data WHERE import_id = ?");
    $dataStmt->execute([$fileId]);
    
    // Delete the import history record
    $stmt = $pdo->prepare("DELETE FROM import_history WHERE id = ?");
    $result = $stmt->execute([$fileId]);
    
    if ($result) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => 'File deleted successfully']);
    } else {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Failed to delete file']);
    }
} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Error deleting file: ' . $e->getMessage()]);
}
?>