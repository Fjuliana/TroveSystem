<?php
require_once '../config/config.php';

header('Content-Type: application/json');

// Check if folder_id and folder_type are provided
if (!isset($_GET['folder_id']) || !isset($_GET['folder_type'])) {
    echo json_encode(['success' => false, 'message' => 'Missing folder information']);
    exit();
}

$folderId = (int)$_GET['folder_id'];
$folderType = $_GET['folder_type'];

// Validate folder_type
if (!in_array($folderType, ['club', 'organization'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid folder type']);
    exit();
}

try {
    $stmt = $pdo->prepare("SELECT id, file_name, file_type, records_imported, semester, import_date FROM import_history WHERE folder_id = ? AND folder_type = ? ORDER BY import_date DESC");
    $stmt->execute([$folderId, $folderType]);
    $files = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Add import_id to each file for consistency
    foreach ($files as &$file) {
        $file['import_id'] = $file['id'];
        // Ensure we have a consistent field name for record count
        $file['recordCount'] = $file['records_imported'];
    }
    
    echo json_encode(['success' => true, 'files' => $files]);
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>