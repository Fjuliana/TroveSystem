<?php
require_once '../config/config.php';

// Check if user is logged in and is a treasurer
requireLogin();
checkRole('treasurer');

// Get treasurer info
$treasurer_db_id = $_SESSION['user_id'];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'] ?? '';
    $title = $_POST['title'] ?? '';
    $message = $_POST['message'] ?? '';
    
    if (!empty($id) && !empty($title) && !empty($message)) {
        try {
            // Get the original notification details
            $stmt = $pdo->prepare("SELECT club_org, title as original_title, message as original_message FROM notifications WHERE id = ? AND user_type = 'student'");
            $stmt->execute([$id]);
            $notification = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($notification) {
                $club_org = $notification['club_org'];
                $original_title = $notification['original_title'];
                $original_message = $notification['original_message'];
                
                // Simply update all notifications with the same club_org, original title, and original message
                // This ensures we only update the specific announcement that was sent
                $stmt = $pdo->prepare("UPDATE notifications SET title = ?, message = ? WHERE club_org = ? AND user_type = 'student' AND title = ? AND message = ?");
                $stmt->execute([$title, $message, $club_org, $original_title, $original_message]);
                
                // Redirect back to announcement page with success message
                header('Location: announcement.php?success=Announcement updated successfully');
                exit();
            } else {
                // Announcement not found
                header('Location: announcement.php?error=Announcement not found');
                exit();
            }
        } catch (Exception $e) {
            header('Location: announcement.php?error=Error updating announcement: ' . urlencode($e->getMessage()));
            exit();
        }
    } else {
        header('Location: announcement.php?error=Please fill in all required fields');
        exit();
    }
}

// If we get here, redirect back to announcement page
header('Location: announcement.php');
exit();
?>