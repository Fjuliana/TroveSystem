<?php
session_start();
require_once '../config/config.php';

// Check if user is admin or SSG admin
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'adminssg')) {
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
$import_id = isset($_POST['import_id']) ? (int)$_POST['import_id'] : 0;
$student_name = isset($_POST['student_name']) ? trim($_POST['student_name']) : '';
$course = isset($_POST['course']) ? trim($_POST['course']) : '';
$year_level_section = isset($_POST['year_level_section']) ? trim($_POST['year_level_section']) : '';
$email = isset($_POST['email']) ? trim($_POST['email']) : '';
$semester = isset($_POST['semester']) ? trim($_POST['semester']) : '';
$control_no = isset($_POST['control_no']) ? trim($_POST['control_no']) : '';

// Validate input
if (empty($import_id) || empty($student_name) || empty($course) || empty($year_level_section) || empty($email) || empty($semester) || empty($control_no)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'All fields are required']);
    exit();
}

try {
    // Get the folder name for club_org field
    $folderName = '';
    $stmt = $pdo->prepare("SELECT ih.folder_id, ih.folder_type, c.club_name, o.org_name 
                          FROM import_history ih 
                          LEFT JOIN clubs c ON ih.folder_id = c.id AND ih.folder_type = 'club'
                          LEFT JOIN organizations o ON ih.folder_id = o.id AND ih.folder_type = 'organization'
                          WHERE ih.id = ?");
    $stmt->execute([$import_id]);
    $importRecord = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($importRecord) {
        if ($importRecord['folder_type'] === 'club') {
            $folderName = $importRecord['club_name'];
        } else if ($importRecord['folder_type'] === 'organization') {
            $folderName = $importRecord['org_name'];
        }
    }
    
    // Insert the new member into imported_data table
    $stmt = $pdo->prepare("INSERT INTO imported_data (import_id, club_org, student_name, course, year_level_section, email, semester, control_no) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $result = $stmt->execute([$import_id, $folderName, $student_name, $course, $year_level_section, $email, $semester, $control_no]);
    
    if ($result) {
        // Update the records_imported count in import_history
        $stmt = $pdo->prepare("UPDATE import_history SET records_imported = records_imported + 1 WHERE id = ?");
        $stmt->execute([$import_id]);
        
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => 'Member added successfully']);
    } else {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Failed to add member']);
    }
} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Error adding member: ' . $e->getMessage()]);
}
?>