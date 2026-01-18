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
$folderName = isset($_POST['folderName']) ? trim($_POST['folderName']) : '';
$folderType = isset($_POST['folderType']) ? trim($_POST['folderType']) : '';

// Validate input
if (empty($folderName) || empty($folderType)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Folder name and type are required']);
    exit();
}

if (!in_array($folderType, ['club', 'organization'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid folder type']);
    exit();
}

try {
    if ($folderType === 'club') {
        // Check if club already exists
        $stmt = $pdo->prepare("SELECT id FROM clubs WHERE club_name = ?");
        $stmt->execute([$folderName]);
        if ($stmt->fetch()) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'A club with this name already exists']);
            exit();
        }
        
        // Insert new club
        $stmt = $pdo->prepare("INSERT INTO clubs (club_name, description, fee_amount, created_at) VALUES (?, ?, ?, NOW())");
        $result = $stmt->execute([$folderName, 'New club created via admin panel', 0.00]);
        
        if ($result) {
            $newId = $pdo->lastInsertId();
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'Club created successfully', 'id' => $newId]);
        } else {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Failed to create club']);
        }
    } else {
        // Check if organization already exists
        $stmt = $pdo->prepare("SELECT id FROM organizations WHERE org_name = ?");
        $stmt->execute([$folderName]);
        if ($stmt->fetch()) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'An organization with this name already exists']);
            exit();
        }
        
        // Generate org_code (first 10 characters of org_name, uppercase, no spaces)
        $orgCode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $folderName), 0, 10));
        
        // Insert new organization
        $stmt = $pdo->prepare("INSERT INTO organizations (org_name, org_code, description, fee_amount, created_at) VALUES (?, ?, ?, ?, NOW())");
        $result = $stmt->execute([$folderName, $orgCode, 'New organization created via admin panel', 0.00]);
        
        if ($result) {
            $newId = $pdo->lastInsertId();
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'Organization created successfully', 'id' => $newId]);
        } else {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Failed to create organization']);
        }
    }
} catch (PDOException $e) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}