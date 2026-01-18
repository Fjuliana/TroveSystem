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

// Check if request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

// Check if required parameters are provided
if (!isset($input['import_id']) || !isset($input['control_numbers'])) {
    echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
    exit();
}

$importId = (int)$input['import_id'];
$controlNumbers = $input['control_numbers'];

try {
    // Get all records for this import_id ordered by id
    $stmt = $pdo->prepare("SELECT id FROM imported_data WHERE import_id = ? ORDER BY id");
    $stmt->execute([$importId]);
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Update each control number
    foreach ($controlNumbers as $control) {
        $rowIndex = (int)$control['row_index'];
        $controlNo = $control['control_no'];
        
        // Check if row_index is valid
        if (isset($records[$rowIndex])) {
            $recordId = $records[$rowIndex]['id'];
            
            // Update the control_no for this specific record
            $stmt = $pdo->prepare("UPDATE imported_data SET control_no = ? WHERE id = ?");
            $stmt->execute([$controlNo, $recordId]);
        }
    }
    
    echo json_encode(['success' => true, 'message' => 'All control numbers updated successfully']);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>