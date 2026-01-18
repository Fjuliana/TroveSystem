<?php
require_once '../config/config.php';
require_once '../processing/gmail_notifications.php';

// Check if user is logged in and is an admin
requireLogin();
checkRole('admin');

// Get admin info
$admin_name = $_SESSION['name'];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = $_POST['title'] ?? '';
    $message = $_POST['message'] ?? '';
    $recipient_type = $_POST['recipient_type'] ?? 'all';
    
    if (!empty($title) && !empty($message)) {
        try {
            $sent_count = 0;
            $errors = [];
            
            // Send to students who are members of clubs AND have email notifications enabled
            if ($recipient_type === 'all' || $recipient_type === 'students') {
                $stmt = $pdo->query("
                    SELECT DISTINCT s.id, s.email, s.full_name 
                    FROM students s
                    INNER JOIN imported_data id ON s.email = id.email
                    WHERE s.email IS NOT NULL 
                    AND s.email != '' 
                    AND s.email_notifications_enabled = 1
                    AND id.club_org IN (SELECT club_name FROM clubs)
                ");
                $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($students as $student) {
                    // Insert notification into database
                    $stmt = $pdo->prepare("INSERT INTO notifications (user_id, user_type, title, message) VALUES (?, 'student', ?, ?)");
                    $stmt->execute([$student['id'], $title, $message]);
                    
                    // Send email notification
                    if (defined('EMAIL_NOTIFICATIONS_ENABLED') && EMAIL_NOTIFICATIONS_ENABLED) {
                        sendGmailUserNotification('student', $student['id'], $title, $message, $pdo);
                    }
                    $sent_count++;
                }
            }
            
            // Send to students who are members of SSG AND have email notifications enabled
            if ($recipient_type === 'all' || $recipient_type === 'treasurers') {
                $stmt = $pdo->query("
                    SELECT DISTINCT s.id, s.email, s.full_name 
                    FROM students s
                    INNER JOIN imported_data id ON s.email = id.email
                    WHERE s.email IS NOT NULL 
                    AND s.email != '' 
                    AND s.email_notifications_enabled = 1
                    AND (id.club_org = 'SSG' OR id.club_org LIKE '%SSG%')
                ");
                $ssg_members = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($ssg_members as $member) {
                    // Insert notification into database
                    $stmt = $pdo->prepare("INSERT INTO notifications (user_id, user_type, title, message) VALUES (?, 'student', ?, ?)");
                    $stmt->execute([$member['id'], $title, $message]);
                    
                    // Send email notification
                    if (defined('EMAIL_NOTIFICATIONS_ENABLED') && EMAIL_NOTIFICATIONS_ENABLED) {
                        sendGmailUserNotification('student', $member['id'], $title, $message, $pdo);
                    }
                    $sent_count++;
                }
            }
            
            // Send to all admins (except current admin)
            // Removed as per user request - only students and SSG should receive announcements
            
            $success_message = "Announcement sent successfully to $sent_count recipients!";
        } catch (Exception $e) {
            $error_message = "Error sending announcement: " . $e->getMessage();
        }
    } else {
        $error_message = "Please fill in all required fields.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Send Announcement - Trove</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #4F46E5;
            --secondary-color: #7C3AED;
            --dark-color: #1F2937;
            --light-color: #F9FAFB;
        }
        
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .sidebar {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            min-height: 100vh;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }
        
        .sidebar:hover {
            box-shadow: 0 0 25px rgba(0, 0, 0, 0.2);
        }
        
        .nav-link {
            color: rgba(255, 255, 255, 0.8);
            margin: 5px 0;
            border-radius: 5px;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .nav-link::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.1), transparent);
            transition: 0.5s;
        }
        
        .nav-link:hover::before {
            left: 100%;
        }
        
        .nav-link:hover, .nav-link.active {
            color: white;
            background-color: rgba(255, 255, 255, 0.1);
            transform: translateX(5px);
        }
        
        .main-content {
            padding: 20px;
        }
        
        .card {
            border-radius: 15px;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            border: none;
            margin-bottom: 25px;
        }
        
        .card-header {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            border-radius: 15px 15px 0 0 !important;
            font-weight: 600;
            padding: 15px 20px;
        }
        
        .form-control, .form-select {
            border-radius: 10px;
            padding: 12px 15px;
            border: 2px solid #e2e8f0;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(79, 70, 229, 0.25);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            border: none;
            padding: 12px 25px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.2);
        }
        
        .alert {
            border-radius: 10px;
        }
        
        textarea.form-control {
            min-height: 150px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-lg-2 sidebar p-4">
                <div class="text-center mb-4">
                    <h3><i class="fas fa-wallet me-2"></i>Trove</h3>
                    <p class="text-white-50">Admin Dashboard</p>
                </div>
                
                <nav class="nav flex-column">
                    <a class="nav-link" href="dashboard.php">
                        <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                    </a>
                    <a class="nav-link" href="clubs.php">
                        <i class="fas fa-graduation-cap me-2"></i>Clubs
                    </a>
                    <a class="nav-link" href="organizations.php">
                        <i class="fas fa-building me-2"></i>Organizations
                    </a>
                    <a class="nav-link" href="LEDGER.php">
                        <i class="fas fa-book me-2"></i>Ledger
                    </a>
                    <a class="nav-link active" href="send_announcement.php">
                        <i class="fas fa-bullhorn me-2"></i>Send Announcement
                    </a>
                    <a class="nav-link" href="settings.php">
                        <i class="fas fa-cog me-2"></i>Settings
                    </a>
                    <a class="nav-link" href="../logout.php">
                        <i class="fas fa-sign-out-alt me-2"></i>Logout
                    </a>
                </nav>
            </div>
            
            <!-- Main Content -->
            <div class="col-lg-10 main-content">
                <div class="row">
                    <div class="col-12">
                        <h2 class="mb-4"><i class="fas fa-bullhorn me-2"></i>Send Announcement</h2>
                    </div>
                </div>
                
                <?php if (isset($success_message)): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success_message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($error_message)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error_message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <div class="row">
                    <div class="col-md-8">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-paper-plane me-2"></i>Create New Announcement</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST">
                                    <div class="mb-3">
                                        <label for="title" class="form-label">Announcement Title</label>
                                        <input type="text" class="form-control" id="title" name="title" placeholder="Enter announcement title" required>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="recipient_type" class="form-label">Recipients</label>
                                        <select class="form-select" id="recipient_type" name="recipient_type" required>
                                            <option value="all">All Users (Students and SSG)</option>
                                            <option value="students">Students Only</option>
                                            <option value="treasurers">SSG Only</option>
                                        </select>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="message" class="form-label">Message</label>
                                        <textarea class="form-control" id="message" name="message" placeholder="Enter your announcement message" required></textarea>
                                    </div>
                                    
                                    <div class="d-flex justify-content-end">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-paper-plane me-2"></i>Send Announcement
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>Information</h5>
                            </div>
                            <div class="card-body">
                                <p>This form allows you to send announcements to users in the system.</p>
                                <ul>
                                    <li>All announcements will be saved in the notifications system</li>
                                    <li>Email notifications will be sent if enabled</li>
                                    <li>Users can view announcements in their notifications panel</li>
                                </ul>
                                <div class="alert alert-info">
                                    <i class="fas fa-lightbulb me-2"></i>
                                    <strong>Tip:</strong> Be clear and concise in your announcements.
                                </div>
                            </div>
                        </div>
                        
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-cogs me-2"></i>Email Configuration</h5>
                            </div>
                            <div class="card-body">
                                <?php if (defined('EMAIL_NOTIFICATIONS_ENABLED') && EMAIL_NOTIFICATIONS_ENABLED): ?>
                                    <div class="alert alert-success">
                                        <i class="fas fa-check-circle me-2"></i>
                                        Email notifications are <strong>enabled</strong>.
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-warning">
                                        <i class="fas fa-exclamation-triangle me-2"></i>
                                        Email notifications are <strong>disabled</strong>. 
                                        Enable them in <code>email_config.php</code> to send email alerts.
                                    </div>
                                <?php endif; ?>
                                
                                <p>To enable email notifications:</p>
                                <ol>
                                    <li>Edit <code>processing/email_config.php</code></li>
                                    <li>Set <code>EMAIL_NOTIFICATIONS_ENABLED</code> to <code>true</code></li>
                                    <li>Configure Gmail SMTP settings</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>