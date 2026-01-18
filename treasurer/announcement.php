<?php
require_once '../config/config.php';

// Include email configuration
require_once '../processing/email_config.php';

// Check if user is logged in and is a treasurer
requireLogin();
checkRole('treasurer');

// Get treasurer info
$treasurer_name = $_SESSION['name'] ?? 'Treasurer';
$treasurer_db_id = $_SESSION['user_id'];

// Get treasurer profile photo
try {
    $stmt = $pdo->prepare("SELECT profile_photo FROM treasurers WHERE id = ?");
    $stmt->execute([$treasurer_db_id]);
    $treasurer_profile_photo = $stmt->fetchColumn() ?: 'uploads/profile_photos/default.png';
} catch(PDOException $e) {
    $treasurer_profile_photo = 'uploads/profile_photos/default.png';
}

// Get the club/organization this treasurer is associated with
$treasurer_club_org = null;
$treasurer_club_org_type = null; // 'club' or 'organization'
try {
    // First check if treasurer is associated with a club
    $stmt = $pdo->prepare("SELECT c.id as club_id, c.club_name FROM treasurers t JOIN clubs c ON t.club_id = c.id WHERE t.id = ?");
    $stmt->execute([$treasurer_db_id]);
    $club_result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($club_result) {
        $treasurer_club_org = $club_result['club_name'];
        $treasurer_club_org_type = 'club';
    } else {
        // If not a club treasurer, check if associated with an organization
        $stmt = $pdo->prepare("SELECT o.id as org_id, o.org_name FROM treasurers t JOIN organizations o ON t.organization_id = o.id WHERE t.id = ?");
        $stmt->execute([$treasurer_db_id]);
        $org_result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($org_result) {
            $treasurer_club_org = $org_result['org_name'];
            $treasurer_club_org_type = 'organization';
        }
    }
} catch(PDOException $e) {
    $error_message = "Error identifying treasurer's club/organization: " . $e->getMessage();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = $_POST['title'] ?? '';
    $message = $_POST['message'] ?? '';
    
    if (!empty($title) && !empty($message)) {
        try {
            // Get all students who are members of this specific club/organization
            if ($treasurer_club_org) {
                $stmt = $pdo->prepare("
                    SELECT DISTINCT s.id, s.email, s.full_name 
                    FROM students s
                    INNER JOIN imported_data id ON s.email = id.email
                    WHERE s.email IS NOT NULL 
                    AND s.email != '' 
                    AND s.email_notifications_enabled = 1
                    AND id.club_org = ?
                ");
                $stmt->execute([$treasurer_club_org]);
                $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
            } else {
                // Fallback to all club members if club/org not identified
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
            }
            
            $sent_count = 0;
            $email_sent_count = 0;
            $errors = [];
            
            foreach ($students as $student) {
                // Insert notification into database with club_org field
                $stmt = $pdo->prepare("INSERT INTO notifications (user_id, user_type, club_org, title, message) VALUES (?, 'student', ?, ?, ?)");
                $stmt->execute([$student['id'], $treasurer_club_org, $title, $message]);
                
                // Send email notification if enabled
                if (defined('EMAIL_NOTIFICATIONS_ENABLED') && EMAIL_NOTIFICATIONS_ENABLED) {
                    // Include the Gmail notification function
                    require_once '../processing/gmail_notifications.php';
                    if (sendGmailUserNotification('student', $student['id'], $title, $message, $pdo)) {
                        $email_sent_count++;
                    }
                }
                $sent_count++;
            }
            
            $success_message = "Announcement sent successfully to $sent_count students! " . 
                              ($email_sent_count > 0 ? "Emails sent: $email_sent_count" : "Some students have email notifications disabled.");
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
    <title>Announcement - TROVE</title>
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
            box-shadow: 0 0 15px rgba(0,0,0,0.1); 
        }
        .nav-link { 
            color: rgba(255,255,255,0.8); 
            margin: 5px 0; 
            border-radius: 5px; 
            transition: all 0.3s ease; 
        }
        .nav-link:hover, .nav-link.active { 
            color: white; 
            background-color: rgba(255,255,255,0.1); 
            transform: translateX(5px); 
        }
        .btn-new-announcement { 
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white; 
            border: none; 
            border-radius: 50px; 
            padding: 15px 30px; 
            font-size: 18px; 
            font-weight: 600; 
            display: inline-flex; 
            align-items: center; 
            justify-content: center; 
            box-shadow: 0 4px 12px rgba(0,0,0,0.15); 
            transition: all 0.3s ease; 
            cursor: pointer; 
            width: 100%;
            max-width: 500px;
        }
        .btn-new-announcement:hover { 
            background: linear-gradient(135deg, #3730a3, #5b21b6);
            box-shadow: 0 6px 15px rgba(0,0,0,0.2); 
            transform: translateY(-2px); 
        }
        .modal-content { 
            border-radius: 15px; 
            border: none; 
            box-shadow: 0 10px 30px rgba(0,0,0,0.2); 
        }
        .form-control, .form-select { 
            border-radius: 10px; 
            padding: 12px 15px; 
            border: 2px solid #e2e8f0; 
        }
        .form-control:focus, .form-select:focus { 
            border-color: var(--primary-color); 
            box-shadow: 0 0 0 0.25rem rgba(79,70,229,0.25); 
        }
        .btn-primary { 
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); 
            border: none; 
            padding: 10px 20px;
            font-weight: 600;
        }
        .btn-primary:hover { 
            background: linear-gradient(135deg, #3730a3, #5b21b6);
            transform: translateY(-2px); 
            box-shadow: 0 5px 15px rgba(0,0,0,0.2); 
        }
        .alert { 
            border-radius: 10px; 
        }
        .feature-card {
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border: none;
            transition: all 0.3s ease;
            height: 100%;
        }
        .feature-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.15);
        }
        .feature-icon {
            width: 60px;
            height: 60px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 15px;
            font-size: 24px;
            margin-bottom: 20px;
        }
        .stat-card {
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border: none;
        }
        .stat-card .card-body {
            padding: 20px;
        }
        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 5px;
        }
        .stat-label {
            font-size: 0.9rem;
            color: #6c757d;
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
                    <div class="mt-3">
                        <img src="<?php echo htmlspecialchars($treasurer_profile_photo); ?>" alt="Profile" class="rounded-circle" width="80" height="80" style="border: 3px solid rgba(255, 255, 255, 0.3); object-fit: cover;">
                    </div>
                    <div class="mt-3 text-white">
                        <h5><?php echo htmlspecialchars($treasurer_name); ?></h5>
                    </div>
                </div>
                <nav class="nav flex-column">
                    <a class="nav-link" href="dashboard.php">
                        <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                    </a>
                    <a class="nav-link" href="list_of_members.php">
                        <i class="fas fa-users me-2"></i>List of Members
                    </a>
                    <a class="nav-link" href="approve_payments.php">
                        <i class="fas fa-check-circle me-2"></i>Approve Payments
                    </a>
                    <a class="nav-link active" href="announcement.php">
                        <i class="fas fa-bell me-2"></i>Announcement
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
            <div class="col-lg-10 p-0">
                <!-- Top Bar -->
                <div class="bg-white shadow-sm">
                    <div class="container-fluid">
                        <div class="d-flex justify-content-between align-items-center py-3">
                            <h4 class="mb-0">Announcement</h4>
                            <div class="d-flex align-items-center">
                                <div class="dropdown">
                                    <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <img src="<?php echo htmlspecialchars($treasurer_profile_photo); ?>" alt="Profile" class="rounded-circle me-2" width="30" height="30" style="object-fit:cover;">
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="settings.php"><i class="fas fa-user me-2"></i>Profile</a></li>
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
                <div class="container-fluid p-4">
                    <?php if (isset($_GET['success'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($_GET['success']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (isset($_GET['error'])): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i><?php echo htmlspecialchars($_GET['error']); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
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
                    
                    <div class="mb-4 text-center">
                        <button class="btn-new-announcement" data-bs-toggle="modal" data-bs-target="#announcementModal">
                            <i class="fas fa-plus-circle me-2"></i>Create New Announcement
                        </button>
                    </div>
                    
                    <!-- Announcement History -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="card feature-card">
                                <div class="card-body">
                                    <h5 class="card-title mb-4"><i class="fas fa-history me-2"></i>Announcement History</h5>
                                    
                                    <?php
                                    try {
                                        // Get recent announcements sent by this treasurer's club/organization
                                        if ($treasurer_club_org) {
                                            $stmt = $pdo->prepare("
                                                SELECT n.*, t.full_name as sender_name 
                                                FROM notifications n 
                                                LEFT JOIN treasurers t ON n.user_id = t.id AND n.user_type = 'treasurer'
                                                WHERE n.user_type = 'student' 
                                                AND n.club_org = ?
                                                AND n.title IS NOT NULL 
                                                AND n.message IS NOT NULL
                                                ORDER BY n.created_at DESC 
                                                LIMIT 10
                                            ");
                                            $stmt->execute([$treasurer_club_org]);
                                        } else {
                                            // Fallback to all announcements if club/org not identified
                                            $stmt = $pdo->prepare("
                                                SELECT n.*, t.full_name as sender_name 
                                                FROM notifications n 
                                                LEFT JOIN treasurers t ON n.user_id = t.id AND n.user_type = 'treasurer'
                                                WHERE n.user_type = 'student' 
                                                AND n.title IS NOT NULL 
                                                AND n.message IS NOT NULL
                                                ORDER BY n.created_at DESC 
                                                LIMIT 10
                                            ");
                                            $stmt->execute();
                                        }
                                        $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                        
                                        if (count($announcements) > 0):
                                    ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Title</th>
                                                    <th>Message</th>
                                                    <th>Date Sent</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($announcements as $announcement): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($announcement['title']); ?></td>
                                                    <td><?php echo htmlspecialchars(substr($announcement['message'], 0, 50)) . (strlen($announcement['message']) > 50 ? '...' : ''); ?></td>
                                                    <td><?php echo date('M j, Y g:i A', strtotime($announcement['created_at'])); ?></td>
                                                    <td>
                                                        <button class="btn btn-sm btn-outline-secondary me-1" 
                                                                data-bs-toggle="modal" 
                                                                data-bs-target="#editAnnouncementModal"
                                                                data-id="<?php echo $announcement['id']; ?>"
                                                                data-title="<?php echo htmlspecialchars($announcement['title']); ?>"
                                                                data-message="<?php echo htmlspecialchars($announcement['message']); ?>">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-primary" 
                                                                data-bs-toggle="modal" 
                                                                data-bs-target="#viewAnnouncementModal"
                                                                data-title="<?php echo htmlspecialchars($announcement['title']); ?>"
                                                                data-message="<?php echo htmlspecialchars($announcement['message']); ?>"
                                                                data-date="<?php echo date('M j, Y g:i A', strtotime($announcement['created_at'])); ?>">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    <?php else: ?>
                                    <div class="text-center py-5">
                                        <i class="fas fa-bell-slash fa-3x mb-3 text-muted"></i>
                                        <h6 class="text-muted">No announcements sent yet</h6>
                                        <p class="text-muted">Create your first announcement using the button above</p>
                                    </div>
                                    <?php endif;
                                    } catch (Exception $e) {
                                        echo '<div class="alert alert-warning">Unable to load announcement history.</div>';
                                    }
                                    ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                </div>
            </div>
        </div>
    </div>
    
    <!-- View Announcement Modal -->
    <div class="modal fade" id="viewAnnouncementModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-bullhorn me-2"></i>Announcement Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <h5 id="viewAnnouncementTitle"></h5>
                    <p class="text-muted" id="viewAnnouncementDate"></p>
                    <div class="mt-3" id="viewAnnouncementMessage"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Edit Announcement Modal -->
    <div class="modal fade" id="editAnnouncementModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit Announcement</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="edit_announcement.php">
                    <div class="modal-body">
                        <input type="hidden" id="editAnnouncementId" name="id">
                        <div class="mb-3">
                            <label for="editAnnouncementTitle" class="form-label">Announcement Title</label>
                            <input type="text" class="form-control" id="editAnnouncementTitle" name="title" required>
                        </div>
                        <div class="mb-3">
                            <label for="editAnnouncementMessage" class="form-label">Message Content</label>
                            <textarea class="form-control" id="editAnnouncementMessage" name="message" rows="6" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Create Announcement Modal -->
    <div class="modal fade" id="announcementModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-bullhorn me-2"></i>Create New Announcement</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="title" class="form-label">Announcement Title</label>
                            <input type="text" class="form-control" id="title" name="title" placeholder="Enter a clear and descriptive title" required>
                            <div class="form-text">This will be the subject line for emails and the header in notifications</div>
                        </div>
                        <div class="mb-3">
                            <label for="message" class="form-label">Message Content</label>
                            <textarea class="form-control" id="message" name="message" rows="6" placeholder="Enter your announcement message here..." required></textarea>
                            <div class="form-text">Include all important details and any action items for students</div>
                        </div>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Preview:</strong> 
                            <?php if ($treasurer_club_org): ?>
                                This announcement will be sent only to members of <?php echo htmlspecialchars($treasurer_club_org); ?>.
                            <?php else: ?>
                                This announcement will be sent to club members.
                            <?php endif; ?>
                            <?php if (defined('EMAIL_NOTIFICATIONS_ENABLED') && EMAIL_NOTIFICATIONS_ENABLED): ?>
                                Emails will be sent to students with valid email addresses.
                            <?php else: ?>
                                Enable email notifications to send emails to students.
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-paper-plane me-2"></i>Send Announcement
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Handle view announcement modal
        document.addEventListener('DOMContentLoaded', function() {
            var viewAnnouncementModal = document.getElementById('viewAnnouncementModal');
            viewAnnouncementModal.addEventListener('show.bs.modal', function(event) {
                var button = event.relatedTarget;
                var title = button.getAttribute('data-title');
                var message = button.getAttribute('data-message');
                var date = button.getAttribute('data-date');
                
                var modalTitle = viewAnnouncementModal.querySelector('#viewAnnouncementTitle');
                var modalDate = viewAnnouncementModal.querySelector('#viewAnnouncementDate');
                var modalMessage = viewAnnouncementModal.querySelector('#viewAnnouncementMessage');
                
                modalTitle.textContent = title;
                modalDate.textContent = date;
                modalMessage.innerHTML = message.replace(/\n/g, '<br>');
            });
            
            // Handle edit announcement modal
            var editAnnouncementModal = document.getElementById('editAnnouncementModal');
            editAnnouncementModal.addEventListener('show.bs.modal', function(event) {
                var button = event.relatedTarget;
                var id = button.getAttribute('data-id');
                var title = button.getAttribute('data-title');
                var message = button.getAttribute('data-message');
                
                var modalId = editAnnouncementModal.querySelector('#editAnnouncementId');
                var modalTitle = editAnnouncementModal.querySelector('#editAnnouncementTitle');
                var modalMessage = editAnnouncementModal.querySelector('#editAnnouncementMessage');
                
                modalId.value = id;
                modalTitle.value = title;
                modalMessage.value = message;
            });
        });
    </script>
</body>
</html>