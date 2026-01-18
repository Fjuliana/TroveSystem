<?php
require_once '../config/config.php';

header('Content-Type: application/json');

// Check if import_id is provided
if (!isset($_GET['import_id'])) {
    echo json_encode(['success' => false, 'message' => 'Missing import ID']);
    exit();
}

$importId = (int)$_GET['import_id'];

try {
    // Get the imported data for this import
    $stmt = $pdo->prepare("SELECT club_org, student_name, course, year_level_section, email, semester, control_no, created_at FROM imported_data WHERE import_id = ? ORDER BY id");
    $stmt->execute([$importId]);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'data' => $data]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>