<?php
require_once '../config/config.php';

// Prevent browser caching of protected pages
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");
header("Expires: 0");

// Check if user is logged in and is an admin
requireLogin();
checkRole('admin');

// Additional security: Regenerate session ID periodically
if (!isset($_SESSION['created_at'])) {
    $_SESSION['created_at'] = time();
} else if (time() - $_SESSION['created_at'] > 1800) { // 30 minutes
    session_regenerate_id(true);
    $_SESSION['created_at'] = time();
}

// Get admin info
$admin_id = $_SESSION['user_id'];
$admin_name = $_SESSION['name'];

// Get admin profile photo
try {
    $stmt = $pdo->prepare("SELECT profile_photo FROM admins WHERE id = ?");
    $stmt->execute([$admin_id]);
    $admin_profile_photo = $stmt->fetchColumn();
    $admin_profile_photo = $admin_profile_photo ?? 'uploads/profile_photos/default_admin.png';
    
    // Add '../' prefix for proper path resolution from admin folder
    if (substr($admin_profile_photo, 0, 3) !== '../' && substr($admin_profile_photo, 0, 4) !== 'http') {
        $admin_profile_photo = '../' . $admin_profile_photo;
    }
} catch(PDOException $e) {
    $admin_profile_photo = '../uploads/profile_photos/default_admin.png';
}

$notifications = [];

// Get notifications for this admin
try {
    $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? AND user_type = 'admin' ORDER BY created_at DESC");
    $stmt->execute([$admin_id]);
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Mark all notifications as read
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND user_type = 'admin'");
    $stmt->execute([$admin_id]);
} catch(PDOException $e) {
    $error = "Error fetching notifications: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications - Trove</title>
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
                    <h3><i class="fas fa-wallet me-2"></i>Trove</h3>
                    <div class="mt-3">
                        <img src="<?php echo htmlspecialchars($admin_profile_photo); ?>" alt="Profile" class="rounded-circle" width="80" height="80" style="border: 3px solid rgba(255, 255, 255, 0.3); object-fit: cover;">
                    </div>
                    <div class="mt-2">
                        <h6 class="mb-0 text-white"><?php echo htmlspecialchars($admin_name); ?></h6>
                    </div>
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
                    <a class="nav-link" href="send_announcement.php">
                        <i class="fas fa-bullhorn me-2"></i>Send Announcement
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
                    <a class="nav-link" href="../logout.php">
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
                            <h4 class="mb-0">Notifications</h4>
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
                        
                        <div class="col-12">
                            <?php if (empty($notifications)): ?>
                                <div class="text-center py-5">
                                    <i class="fas fa-bell-slash fa-3x text-muted mb-3"></i>
                                    <h5>No notifications yet</h5>
                                    <p class="text-muted">You don't have any notifications at the moment.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($notifications as $notification): ?>
                                    <div class="card notification-card <?php echo $notification['is_read'] ? 'notification-read' : 'notification-unread'; ?>">
                                        <div class="card-body">
                                            <div class="d-flex justify-content-between align-items-start">
                                                <div>
                                                    <h5 class="card-title"><?php echo htmlspecialchars($notification['title']); ?></h5>
                                                    <p class="card-text"><?php echo htmlspecialchars($notification['message']); ?></p>
                                                    <small class="text-muted">
                                                        <i class="fas fa-clock me-1"></i>
                                                        <?php echo date('M j, Y g:i A', strtotime($notification['created_at'])); ?>
                                                    </small>
                                                </div>
                                                <?php if (!$notification['is_read']): ?>
                                                    <span class="badge bg-primary">New</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>