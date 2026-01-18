<?php
require_once '../config/config.php';

// Check if user is logged in and is a student
requireLogin();
checkRole('student');

// Get student info
$student_id = $_SESSION['user_id'];
$student_name = $_SESSION['name'];
$student_db_id = $_SESSION['user_id'];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'delete_selected':
                $notification_ids = $_POST['notification_ids'] ?? [];
                
                if (!empty($notification_ids) && is_array($notification_ids)) {
                    try {
                        // Delete only if the notifications belong to this student
                        $placeholders = str_repeat('?,', count($notification_ids) - 1) . '?';
                        $stmt = $pdo->prepare("DELETE FROM notifications WHERE id IN ($placeholders) AND user_id = ? AND user_type = 'student'");
                        $params = array_merge($notification_ids, [$student_id]);
                        $stmt->execute($params);
                        
                        $deleted_count = $stmt->rowCount();
                        $success_message = "$deleted_count announcement(s) deleted successfully!";
                    } catch(PDOException $e) {
                        $error_message = "Error deleting announcements: " . $e->getMessage();
                    }
                } else {
                    $error_message = "No announcements selected for deletion.";
                }
                break;
        }
    }
}

// Get student profile photo
try {
    $stmt = $pdo->prepare("SELECT profile_photo FROM students WHERE id = ?");
    $stmt->execute([$student_db_id]);
    $student_profile_photo = $stmt->fetchColumn();
    
    // If no photo or empty, use default
    if (empty($student_profile_photo)) {
        $student_profile_photo = 'uploads/profile_photos/default.png';
    }
    
    // Add '../' prefix for proper path resolution from student folder
    if (substr($student_profile_photo, 0, 3) !== '../' && substr($student_profile_photo, 0, 4) !== 'http') {
        $student_profile_photo = '../' . $student_profile_photo;
    }
} catch(PDOException $e) {
    $student_profile_photo = '../uploads/profile_photos/default.png';
}

$notifications = [];

// Get notifications for this student
try {
    $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? AND user_type = 'student' ORDER BY created_at DESC");
    $stmt->execute([$student_id]);
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Mark all notifications as read
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND user_type = 'student'");
    $stmt->execute([$student_id]);
} catch(PDOException $e) {
    $error = "Error fetching notifications: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - TROVE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #4d45e1;
            --secondary-color: #210fab;
            --dark-color: #1F2937;
            --light-color: #F9FAFB;
        }
        
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            overflow: hidden; /* Prevent body scroll */
        }
        
        .sidebar {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            min-height: 100vh;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            z-index: 1000;
        }
        
        /* Make main content scrollable */
        .main-content {
            height: 100vh;
            overflow-y: auto;
            padding: 0;
        }
        
        .content-area {
            flex: 1;
            overflow-y: auto;
            padding: 20px;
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
        
        .notification-card {
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border: none;
            margin-bottom: 20px;
            transition: all 0.3s ease;
        }
        
        .notification-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.15);
        }
        
        .notification-unread {
            background-color: rgba(79, 70, 229, 0.05);
            border-left: 4px solid var(--primary-color);
        }
        
        .notification-read {
            background-color: white;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            border: none;
            border-radius: 10px;
            padding: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }
        
        .section-header {
            border-bottom: 2px solid var(--primary-color);
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
        
        /* Responsive improvements */
        @media (max-width: 991.98px) {
            .sidebar {
                min-height: auto;
            }
            
            .main-content {
                height: calc(100vh - 60px);
            }
        }
        
        @media (max-width: 767.98px) {
            .content-area {
                padding: 15px;
            }
            
            .notification-card {
                margin-bottom: 15px;
            }
            
            .section-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .section-header .badge {
                margin-top: 10px;
            }
        }
        
        @media (max-width: 575.98px) {
            .content-area {
                padding: 10px;
            }
            
            .card-body {
                padding: 15px;
            }
            
            .btn {
                padding: 8px 12px;
                font-size: 0.9rem;
            }
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-lg-2 sidebar p-4">
                <div class="text-center mb-4">
                    <h3>TROVE</h3>
                    <div class="mt-2 mt-lg-3">
                        <img src="<?php echo isset($student_profile_photo) ? htmlspecialchars($student_profile_photo) : 'uploads/profile_photos/default.png'; ?>" alt="Profile" class="rounded-circle" width="80" height="80" style="border: 3px solid rgba(255, 255, 255, 0.3); object-fit: cover;">
                    </div>
                    <div class="mt-3 text-white">
                        <h5>Hi, <?php echo $student_name; ?>!</h5>
                    </div>
                </div>
                
                <nav class="nav flex-column">
                    <a class="nav-link" href="dashboard.php">
                        <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                    </a>
                    <a class="nav-link" href="my_clubs.php">
                        <i class="fas fa-graduation-cap me-2"></i>My Clubs
                    </a>
                    <a class="nav-link" href="organizations.php">
                        <i class="fas fa-building me-2"></i>Organizations
                    </a>
                    <a class="nav-link active" href="notifications.php">
                        <i class="fas fa-bell me-2"></i>Notifications
                        <?php if (count(array_filter($notifications, function($n) { return !$n['is_read']; })) > 0): ?>
                            <span class="badge bg-danger ms-1"><?php echo count(array_filter($notifications, function($n) { return !$n['is_read']; })); ?></span>
                        <?php endif; ?>
                    </a>
                    <a class="nav-link" href="settings.php">
                        <i class="fas fa-cog me-2"></i>Settings
                    </a>
                    <a class="nav-link" href="logout.php">
                        <i class="fas fa-sign-out-alt me-2"></i>Logout
                    </a>
                </nav>
            </div>
            
            <!-- Main Content -->
            <div class="col-lg-10 p-0 main-content">
                <!-- Top Bar -->
                <div class="bg-white shadow-sm">
                    <div class="container-fluid">
                        <div class="d-flex justify-content-between align-items-center py-3">
                            <h4 class="mb-0"></h4>
                            <div class="d-flex align-items-center">
                                <div class="dropdown">
                                    <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <img src="<?php echo isset($student_profile_photo) ? htmlspecialchars($student_profile_photo) : 'uploads/profile_photos/default.png'; ?>" alt="Profile" class="rounded-circle me-2" width="30" height="30">
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="#"><i class="fas fa-user me-2"></i>Profile</a></li>
                                        <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i>Settings</a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i>Logout</a></li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Content Area -->
                <div class="container-fluid content-area">
                    <div class="row">
                        <div class="col-12">
                            <div class="d-flex justify-content-between align-items-center section-header">
                                <h5>Notifications</h5>
                                <span class="badge bg-primary"><?php echo count($notifications); ?> notifications</span>
                            </div>
                        </div>
                        
                        <div class="col-12 mb-3">
                            <?php if (isset($error_message)): ?>
                                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                    <i class="fas fa-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error_message); ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (isset($success_message)): ?>
                                <div class="alert alert-success alert-dismissible fade show" role="alert">
                                    <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success_message); ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="col-12">
                            <?php if (empty($notifications)): ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-bell-slash fa-3x text-muted mb-3"></i>
                                    <h5>No notifications yet</h5>
                                    <p class="text-muted">You don't have any notifications at the moment.</p>
                                </div>
                            <?php else: ?>
                                <form method="POST" id="deleteForm">
                                    <input type="hidden" name="action" value="delete_selected">
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="selectAll">
                                            <label class="form-check-label" for="selectAll">
                                                Select All
                                            </label>
                                        </div>
                                        <button type="submit" class="btn btn-danger" id="deleteSelectedBtn" disabled>
                                            <i class="fas fa-trash me-1"></i>Delete Selected
                                        </button>
                                    </div>
                                    
                                    <?php foreach ($notifications as $notification): ?>
                                        <div class="card notification-card <?php echo $notification['is_read'] ? 'notification-read' : 'notification-unread'; ?> mb-3">
                                            <div class="card-body">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <div class="d-flex align-items-start">
                                                        <div class="form-check me-3 mt-1">
                                                            <input class="form-check-input notification-checkbox" type="checkbox" name="notification_ids[]" value="<?php echo $notification['id']; ?>" id="notification_<?php echo $notification['id']; ?>">
                                                        </div>
                                                        <div>
                                                            <h5 class="card-title"><?php echo htmlspecialchars($notification['title']); ?></h5>
                                                            <?php if (!empty($notification['club_org'])): ?>
                                                                <span class="badge bg-info mb-2"><?php echo htmlspecialchars($notification['club_org']); ?></span>
                                                            <?php endif; ?>
                                                            <p class="card-text"><?php echo htmlspecialchars($notification['message']); ?></p>
                                                            <small class="text-muted">
                                                                <i class="fas fa-clock me-1"></i>
                                                                <?php echo date('M j, Y g:i A', strtotime($notification['created_at'])); ?>
                                                            </small>
                                                        </div>
                                                    </div>
                                                    <?php if (!$notification['is_read']): ?>
                                                        <span class="badge bg-primary">New</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const selectAllCheckbox = document.getElementById('selectAll');
            const notificationCheckboxes = document.querySelectorAll('.notification-checkbox');
            const deleteSelectedBtn = document.getElementById('deleteSelectedBtn');
            const deleteForm = document.getElementById('deleteForm');
            
            // Select all functionality
            selectAllCheckbox.addEventListener('change', function() {
                notificationCheckboxes.forEach(checkbox => {
                    checkbox.checked = this.checked;
                });
                updateDeleteButton();
            });
            
            // Update select all when individual checkboxes change
            notificationCheckboxes.forEach(checkbox => {
                checkbox.addEventListener('change', function() {
                    updateSelectAll();
                    updateDeleteButton();
                });
            });
            
            // Update delete button state
            function updateDeleteButton() {
                const checkedCount = document.querySelectorAll('.notification-checkbox:checked').length;
                deleteSelectedBtn.disabled = checkedCount === 0;
            }
            
            // Update select all checkbox state
            function updateSelectAll() {
                const totalCheckboxes = notificationCheckboxes.length;
                const checkedCount = document.querySelectorAll('.notification-checkbox:checked').length;
                selectAllCheckbox.checked = totalCheckboxes > 0 && checkedCount === totalCheckboxes;
                selectAllCheckbox.indeterminate = checkedCount > 0 && checkedCount < totalCheckboxes;
            }
            
            // Confirm before deleting
            deleteForm.addEventListener('submit', function(e) {
                const checkedCount = document.querySelectorAll('.notification-checkbox:checked').length;
                if (checkedCount === 0) {
                    e.preventDefault();
                    alert('Please select at least one announcement to delete.');
                    return false;
                }
                
                if (!confirm(`Are you sure you want to delete ${checkedCount} announcement(s)?`)) {
                    e.preventDefault();
                    return false;
                }
            });
        });
    </script>
</body>
</html>