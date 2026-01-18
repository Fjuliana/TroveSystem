<?php
require_once '../config/config.php';

// Check if user is logged in and is a student
requireLogin();
checkRole('student');

// Check if esignature_path column exists, if not, add it
try {
    $stmt = $pdo->prepare("SHOW COLUMNS FROM students LIKE 'esignature_path'");
    $stmt->execute();
    $result = $stmt->fetch();
    
    if (!$result) {
        // Add the column if it doesn't exist
        $pdo->exec("ALTER TABLE `students` ADD COLUMN `esignature_path` VARCHAR(255) NULL DEFAULT NULL AFTER `profile_photo`");
    }
} catch(PDOException $e) {
    // Ignore errors, might be permission issues
}

// Get student info
$student_name = $_SESSION['name'];
$student_id = $_SESSION['username'];
$student_db_id = $_SESSION['user_id'];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $full_name = $_POST['full_name'] ?? $student_name;
    $email = $_POST['email'] ?? '';
    $phone = $_POST['phone'] ?? '';
    $course = $_POST['course'] ?? '';
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $email_notifications = isset($_POST['email_notifications']) ? 1 : 0;
    $success_message = '';
    $error_message = '';
    
    // Handle e-signature upload
    if (isset($_POST['update_esignature']) && isset($_FILES['esignature']) && $_FILES['esignature']['error'] == 0) {
        $upload_dir = '../uploads/esignatures/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file_extension = pathinfo($_FILES['esignature']['name'], PATHINFO_EXTENSION);
        // Allow only image files
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        if (in_array(strtolower($file_extension), $allowed_extensions)) {
            $file_name = 'esignature_' . $student_db_id . '_' . time() . '.' . $file_extension;
            $upload_path = $upload_dir . $file_name;
            
            if (move_uploaded_file($_FILES['esignature']['tmp_name'], $upload_path)) {
                // Update e-signature path in database
                $db_path = 'uploads/esignatures/' . $file_name;
                try {
                    $stmt = $pdo->prepare("UPDATE students SET esignature_path = ? WHERE id = ?");
                    $stmt->execute([$db_path, $student_db_id]);
                    // Refresh the page to show success message
                    header('Location: settings.php?success=1&esignature=1');
                    exit;
                } catch(PDOException $e) {
                    $error_message = 'Error updating e-signature: ' . $e->getMessage();
                }
            } else {
                $error_message = 'Error uploading e-signature file.';
            }
        } else {
            $error_message = 'Invalid file type. Only JPG, JPEG, PNG, and GIF are allowed for e-signature.';
        }
    }
    
    // Handle profile photo upload
    if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] == 0) {
        $upload_dir = '../uploads/profile_photos/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file_extension = pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION);
        // Allow only image files
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        if (in_array(strtolower($file_extension), $allowed_extensions)) {
            $file_name = 'student_' . $student_db_id . '_' . time() . '.' . $file_extension;
            $upload_path = $upload_dir . $file_name;
            
            if (move_uploaded_file($_FILES['profile_photo']['tmp_name'], $upload_path)) {
                // Update profile photo in database
                $db_path = 'uploads/profile_photos/' . $file_name;
                try {
                    $stmt = $pdo->prepare("UPDATE students SET profile_photo = ? WHERE id = ?");
                    $stmt->execute([$db_path, $student_db_id]);
                    // Refresh the page to show new photo
                    header('Location: settings.php?success=1');
                    exit;
                } catch(PDOException $e) {
                    $error_message = 'Error updating profile photo: ' . $e->getMessage();
                }
            } else {
                $error_message = 'Error uploading file.';
            }
        } else {
            $error_message = 'Invalid file type. Only JPG, JPEG, PNG, and GIF are allowed.';
        }
    }
    
    // Update full name if changed
    if ($full_name !== $student_name) {
        try {
            $stmt = $pdo->prepare("UPDATE students SET full_name = ? WHERE id = ?");
            $stmt->execute([$full_name, $student_db_id]);
            $_SESSION['name'] = $full_name;
            // Refresh the page to show updated name
            header('Location: settings.php?success=1');
            exit;
        } catch(PDOException $e) {
            $error_message = 'Error updating profile: ' . $e->getMessage();
        }
    }
    
    // Update student credentials (email, phone, course)
    try {
        $stmt = $pdo->prepare("UPDATE students SET email = ?, phone = ?, course = ? WHERE id = ?");
        $stmt->execute([$email, $phone, $course, $student_db_id]);
    } catch(PDOException $e) {
        $error_message = 'Error updating credentials: ' . $e->getMessage();
    }
    
    // Update password if provided
    if (!empty($current_password) && !empty($new_password) && !empty($confirm_password)) {
        try {
            // First verify current password
            $stmt = $pdo->prepare("SELECT password FROM students WHERE id = ?");
            $stmt->execute([$student_db_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user && password_verify($current_password, $user['password'])) {
                // Check if new passwords match
                if ($new_password === $confirm_password) {
                    // Hash new password
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    
                    // Update password in database
                    $stmt = $pdo->prepare("UPDATE students SET password = ? WHERE id = ?");
                    $stmt->execute([$hashed_password, $student_db_id]);
                    
                    $success_message = 'Password updated successfully!';
                } else {
                    $error_message = 'New passwords do not match.';
                }
            } else {
                $error_message = 'Current password is incorrect.';
            }
        } catch(PDOException $e) {
            $error_message = 'Error updating password: ' . $e->getMessage();
        }
    }
    
    // Update email notification setting
    try {
        $stmt = $pdo->prepare("UPDATE students SET email_notifications_enabled = ? WHERE id = ?");
        $stmt->execute([$email_notifications, $student_db_id]);
        
        // Debug: Check if the update actually happened
        $checkStmt = $pdo->prepare("SELECT email_notifications_enabled FROM students WHERE id = ?");
        $checkStmt->execute([$student_db_id]);
        $updatedValue = $checkStmt->fetchColumn();
        
        // Redirect to avoid resubmission
        header('Location: settings.php?success=1&notification=1&debug_value=' . $updatedValue);
        exit;
    } catch(PDOException $e) {
        $error_message = 'Error updating settings: ' . $e->getMessage();
    }
}

// Get student profile photo, email notification setting, and other credentials (this runs after redirect or on initial page load)
try {
    $stmt = $pdo->prepare("SELECT profile_photo, esignature_path, email_notifications_enabled, email, phone, course, year_level, section, created_at, last_login FROM students WHERE id = ?");
    $stmt->execute([$student_db_id]);
    $student_data = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Profile photo
    $student_profile_photo = $student_data['profile_photo'] ?? '';
    
    // If no photo or empty, use default
    if (empty($student_profile_photo)) {
        $student_profile_photo = 'uploads/profile_photos/default.png';
    }
    
    // E-Signature
    $student_esignature_path = $student_data['esignature_path'] ?? '';
    
    // Add '../' prefix for proper path resolution from student folder
    if (substr($student_profile_photo, 0, 3) !== '../' && substr($student_profile_photo, 0, 4) !== 'http') {
        $student_profile_photo = '../' . $student_profile_photo;
    }
    
    // Email notification setting
    $email_notifications_enabled = $student_data['email_notifications_enabled'] ?? 1;
    
    // Other student credentials
    $student_email = $student_data['email'] ?? '';
    $student_phone = $student_data['phone'] ?? '';
    $student_course = $student_data['course'] ?? '';
    $student_year_level = $student_data['year_level'] ?? '';
    $student_section = $student_data['section'] ?? '';
    
    // Account dates
    $member_since = $student_data['created_at'] ?? date('Y-m-d H:i:s');
    $last_login = $student_data['last_login'] ?? $member_since;
} catch(PDOException $e) {
    $student_profile_photo = '../uploads/profile_photos/default.png';
    $student_esignature_path = '';
    $email_notifications_enabled = 1;
    $student_email = '';
    $student_phone = '';
    $student_course = '';
    $student_year_level = '';
    $student_section = '';
    $member_since = date('Y-m-d H:i:s');
    $last_login = $member_since;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - TROVE</title>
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
        
        .settings-card {
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border: none;
            margin-bottom: 20px;
            transition: all 0.3s ease;
        }
        
        .settings-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.15);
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
            border-radius: 10px;
            padding: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }
        
        .btn-outline-danger {
            border-radius: 10px;
            padding: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-outline-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }
        
        .section-header {
            border-bottom: 2px solid var(--primary-color);
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
        
        .form-switch .form-check-input:checked {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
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
                    <a class="nav-link" href="notifications.php">
                        <i class="fas fa-bell me-2"></i>Notifications
                        <?php
                        // Get unread notifications count
                        try {
                            $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND user_type = 'student' AND is_read = 0");
                            $stmt->execute([$_SESSION['user_id']]);
                            $unread_count = $stmt->fetchColumn();
                            if ($unread_count > 0) {
                                echo '<span class="badge bg-danger ms-1">' . $unread_count . '</span>';
                            }
                        } catch(PDOException $e) {
                            // Ignore errors
                        }
                        ?>
                    </a>
                    <a class="nav-link active" href="settings.php">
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
                            <h4 class="mb-0">Settings</h4>
                            <div class="d-flex align-items-center">
                                <div class="dropdown">
                                    <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <img src="<?php echo isset($student_profile_photo) ? htmlspecialchars($student_profile_photo) : 'uploads/profile_photos/default.png'; ?>" alt="Profile" class="rounded-circle me-2" width="30" height="30">
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="#"><i class="fas fa-user me-2"></i>Profile</a></li>
                                        <li><a class="dropdown-item" href="#"><i class="fas fa-cog me-2"></i>Settings</a></li>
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
                    <?php if (isset($_GET['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i>
                        <?php if (isset($_GET['notification'])): ?>
                            Email notification settings updated successfully!
                        <?php elseif (isset($_GET['esignature'])): ?>
                            E-Signature updated successfully!
                        <?php else: ?>
                            Profile updated successfully!
                        <?php endif; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php endif; ?>
                    <?php if (isset($success_message) && $success_message): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success_message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php endif; ?>
                    <?php if (isset($success_message) && $success_message): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success_message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php endif; ?>
                    <?php if (isset($error_message) && $error_message): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error_message); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php endif; ?>
                    <div class="row">
                        <div class="col-12">
                            <!-- Account Information -->
                            <div class="card settings-card">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>Account Information</h5>
                                </div>
                                <div class="card-body">
                                    <div class="mb-3">
                                        <label class="form-label">Account Status</label>
                                        <div class="alert alert-success mb-0">
                                            <i class="fas fa-check-circle me-2"></i>Active
                                        </div>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Member Since</label>
                                        <p class="mb-0"><?php echo date('F j, Y', strtotime($member_since)); ?></p>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Last Login</label>
                                        <p class="mb-0"><?php echo date('F j, Y \a\t g:i A', strtotime($last_login)); ?></p>
                                    </div>
                                </div>
                            </div>
                            <!-- Profile Settings -->
                            <div class="card settings-card">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0"><i class="fas fa-user me-2"></i>Profile Settings</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST" enctype="multipart/form-data">
                                        <div class="mb-3 text-center">
                                            <div class="mb-3">
                                                <img src="<?php echo isset($student_profile_photo) ? htmlspecialchars($student_profile_photo) : 'uploads/profile_photos/default.png'; ?>" alt="Profile Photo" class="rounded-circle" width="150" height="150" id="profilePhotoPreview">
                                            </div>
                                            <div>
                                                <label class="form-label">Profile Photo</label>
                                                <input type="file" class="form-control" name="profile_photo" accept="image/*" onchange="previewPhoto(event)">
                                                <div class="form-text">Upload a profile photo (JPG, PNG, GIF)</div>
                                            </div>
                                        </div>
                                        
                                        <div class="mb-3">
                                            <label class="form-label">Full Name</label>
                                            <input type="text" class="form-control" name="full_name" value="<?php echo htmlspecialchars($student_name); ?>">
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Student ID</label>
                                                    <input type="text" class="form-control" value="<?php echo $student_id; ?>" readonly>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Email Address</label>
                                                    <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($student_email); ?>">
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Phone Number</label>
                                                    <input type="text" class="form-control" name="phone" value="<?php echo htmlspecialchars($student_phone); ?>">
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Course</label>
                                                    <input type="text" class="form-control" name="course" value="<?php echo htmlspecialchars($student_course); ?>">
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Year Level</label>
                                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($student_year_level); ?>" readonly>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Section</label>
                                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($student_section); ?>" readonly>
                                                </div>
                                            </div>
                                        </div>
                                        

                                    </form>
                                </div>
                            </div>
                            
                            <!-- E-Signature Settings -->
                            <div class="card settings-card">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0"><i class="fas fa-file-signature me-2"></i>E-Signature Settings</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST" enctype="multipart/form-data">
                                        <div class="mb-3 text-center">
                                            <div class="mb-3">
                                                <div id="esignaturePreviewContainer" style="width: 300px; height: 150px; border: 2px dashed #ccc; margin: 0 auto; display: flex; align-items: center; justify-content: center;">
                                                    <span id="esignaturePreviewText">No signature uploaded</span>
                                                    <img id="esignaturePreview" src="" alt="E-Signature" style="max-width: 100%; max-height: 100%; display: none;">
                                                </div>
                                            </div>
                                            <div>
                                                <label class="form-label">Upload E-Signature</label>
                                                <input type="file" class="form-control" name="esignature" accept="image/*" onchange="previewEsignature(event)">
                                                <div class="form-text">Upload your digital signature (JPG, PNG, GIF)</div>
                                            </div>
                                        </div>
                                        
                                        <div class="d-grid mt-3">
                                            <button type="submit" name="update_esignature" class="btn btn-primary">
                                                <i class="fas fa-save me-2"></i>Save E-Signature
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            
                            <!-- Security Settings -->
                            <div class="card settings-card">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0"><i class="fas fa-shield-alt me-2"></i>Security Settings</h5>
                                </div>
                                <div class="card-body">
                                    <div class="mb-3">
                                        <label class="form-label">Current Password</label>
                                        <input type="password" class="form-control" name="current_password" placeholder="Enter current password">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">New Password</label>
                                        <input type="password" class="form-control" name="new_password" placeholder="Enter new password">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label">Confirm New Password</label>
                                        <input type="password" class="form-control" name="confirm_password" placeholder="Confirm new password">
                                    </div>
                                    
                                    <div class="d-grid mt-4">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save me-2"></i>Save All Changes
                                        </button>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Notification Settings -->
                            <div class="card settings-card">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0"><i class="fas fa-bell me-2"></i>Notification Settings</h5>
                                </div>
                                <div class="card-body">
                                    <div class="mb-3">
                                        <label class="form-label">Email Notifications</label>
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" id="emailNotifications" name="email_notifications" <?php echo $email_notifications_enabled ? 'checked' : ''; ?>>
                                            <label class="form-check-label" for="emailNotifications">
                                                <?php echo $email_notifications_enabled ? 'Enabled' : 'Disabled'; ?>
                                            </label>
                                        </div>
                                        <div class="form-text">
                                            When enabled, you will receive email notifications for announcements and important updates.
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Preview profile photo
        function previewPhoto(event) {
            const reader = new FileReader();
            reader.onload = function(){
                const output = document.getElementById('profilePhotoPreview');
                output.src = reader.result;
            };
            reader.readAsDataURL(event.target.files[0]);
        }
        
        // Update email notification label when toggled
        document.addEventListener('DOMContentLoaded', function() {
            const emailNotificationSwitch = document.getElementById('emailNotifications');
            if (emailNotificationSwitch) {
                emailNotificationSwitch.addEventListener('change', function() {
                    const label = this.nextElementSibling;
                    label.textContent = this.checked ? 'Enabled' : 'Disabled';
                });
            }
        });
        
        // Preview e-signature
        function previewEsignature(event) {
            const reader = new FileReader();
            reader.onload = function(){
                const previewContainer = document.getElementById('esignaturePreviewContainer');
                const previewText = document.getElementById('esignaturePreviewText');
                const previewImg = document.getElementById('esignaturePreview');
                
                previewImg.src = reader.result;
                previewImg.style.display = 'block';
                previewText.style.display = 'none';
            };
            reader.readAsDataURL(event.target.files[0]);
        }
    </script>
</body>
</html>