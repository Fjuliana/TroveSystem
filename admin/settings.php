<?php
require_once '../config/config.php';

// Check if user is logged in and is an admin
requireLogin();
checkRole('admin');

// Initialize variables
$admin_name = $_SESSION['name'];
$admin_email = $_SESSION['email'] ?? '';
$admin_phone = '';
$admin_profile_photo = 'uploads/profile_photos/default_admin.png';
$success_message = '';
$error_message = '';

// Get admin info from database
try {
    $stmt = $pdo->prepare("SELECT full_name, email, phone, profile_photo FROM admins WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $admin_data = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($admin_data) {
        $admin_name = $admin_data['full_name'];
        $admin_email = $admin_data['email'];
        $admin_phone = $admin_data['phone'];
        $admin_profile_photo = $admin_data['profile_photo'] ?? 'uploads/profile_photos/default_admin.png';
    }
} catch(PDOException $e) {
    $error_message = "Error fetching admin data: " . $e->getMessage();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        // Update profile information
        $full_name = $_POST['full_name'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        
        try {
            $stmt = $pdo->prepare("UPDATE admins SET full_name = ?, email = ?, phone = ? WHERE id = ?");
            $stmt->execute([$full_name, $email, $phone, $_SESSION['user_id']]);
            
            // Update session variables
            $_SESSION['name'] = $full_name;
            $_SESSION['email'] = $email;
            
            $success_message = "Profile updated successfully!";
            $admin_name = $full_name;
            $admin_email = $email;
            $admin_phone = $phone;
        } catch(PDOException $e) {
            $error_message = "Error updating profile: " . $e->getMessage();
        }
    } elseif (isset($_POST['update_profile_photo'])) {
        // Handle profile photo upload
        if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = 'uploads/profile_photos/';
            $file_name = $_FILES['profile_photo']['name'];
            $file_tmp = $_FILES['profile_photo']['tmp_name'];
            $file_size = $_FILES['profile_photo']['size'];
            $file_type = $_FILES['profile_photo']['type'];
            
            // Validate file type
            $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
            if (!in_array($file_type, $allowed_types)) {
                $error_message = "Invalid file type. Only JPG, PNG, and GIF files are allowed.";
            } elseif ($file_size > 5000000) { // 5MB limit
                $error_message = "File size exceeds 5MB limit.";
            } else {
                // Create upload directory if it doesn't exist
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                // Generate unique file name
                $file_extension = pathinfo($file_name, PATHINFO_EXTENSION);
                $new_file_name = 'admin_' . $_SESSION['user_id'] . '_' . time() . '.' . $file_extension;
                $upload_path = $upload_dir . $new_file_name;
                
                // Move uploaded file
                if (move_uploaded_file($file_tmp, $upload_path)) {
                    try {
                        // Update database with new profile photo path
                        $stmt = $pdo->prepare("UPDATE admins SET profile_photo = ? WHERE id = ?");
                        $stmt->execute([$upload_path, $_SESSION['user_id']]);
                        
                        // Update session variable
                        $admin_profile_photo = $upload_path;
                        
                        $success_message = "Profile photo updated successfully!";
                    } catch(PDOException $e) {
                        $error_message = "Error updating profile photo in database: " . $e->getMessage();
                    }
                } else {
                    $error_message = "Error uploading file.";
                }
            }
        } else {
            $error_message = "Please select a file to upload.";
        }
    } elseif (isset($_POST['change_password'])) {
        // Handle password change
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Validate passwords
        if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
            $error_message = "All password fields are required.";
        } elseif ($new_password !== $confirm_password) {
            $error_message = "New passwords do not match.";
        } elseif (strlen($new_password) < 6) {
            $error_message = "Password must be at least 6 characters long.";
        } else {
            try {
                // Verify current password
                $stmt = $pdo->prepare("SELECT password FROM admins WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $admin = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($admin && $current_password === $admin['password']) { // Simple comparison for demo purposes
                    // Update password
                    $stmt = $pdo->prepare("UPDATE admins SET password = ? WHERE id = ?");
                    $stmt->execute([$new_password, $_SESSION['user_id']]);
                    
                    $success_message = "Password changed successfully!";
                } else {
                    $error_message = "Current password is incorrect.";
                }
            } catch(PDOException $e) {
                $error_message = "Error changing password: " . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Settings - TROVE</title>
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
        
        .profile-preview {
            max-width: 150px;
            height: auto;
            border-radius: 50%;
            border: 3px solid #ddd;
        }

        .icon-white {
            filter: brightness(0) invert(1);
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
                    <div class="mt-3 text-white">
                        <h5><?php echo htmlspecialchars($admin_name); ?></h5>
                    </div>
                </div>
                
                <nav class="nav flex-column">
                    <a class="nav-link" href="dashboard.php">
                        <img src="../images/dashboard.png" alt="Dashboard" class="me-2" style="width: 20px; height: 20px;">Dashboard
                    </a>
                    <a class="nav-link" href="LEDGER.php">
                        <img src="../images/ledger.png" alt="Ledger" class="me-2" style="width: 20px; height: 20px;">Ledger
                    </a>
                    <a class="nav-link" href="capacity-fee.php">
                        <img src="../images/cap-settings.png" alt="Capacity & Fee Settings" class="me-2" style="width: 20px; height: 20px;">Capacity & Fee Settings
                    </a>
                    <a class="nav-link" href="clubs.php">
                        <img src="../icon-image/clubs.png" alt="Clubs" class="me-2" style="width: 20px; height: 20px;">Clubs
                    </a>
                    <a class="nav-link" href="organizations.php">
                        <img src="../icon-image/organizations.png" alt="Organizations" class="me-2" style="width: 20px; height: 20px;">Organizations
                    </a>
                    <a class="nav-link active" href="settings.php">
                        <img src="../images/settings.png" alt="Settings" class="me-2" style="width: 20px; height: 20px;">Settings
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
                                        <img src="<?php echo isset($admin_profile_photo) ? htmlspecialchars($admin_profile_photo) : 'uploads/profile_photos/default_admin.png'; ?>" alt="Profile" class="rounded-circle me-2" width="30" height="30">
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="settings.php"><img src="../images/user.png" alt="Profile" class="me-2" style="width: 16px; height: 16px;">Profile</a></li>
                                        <li><a class="dropdown-item" href="settings.php"><img src="../images/settings.png" alt="Settings" class="me-2" style="width: 16px; height: 16px;">Settings</a></li>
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
                    <!-- Success/Error Messages -->
                    <?php if (!empty($success_message)): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i><?php echo $success_message; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($error_message)): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-circle me-2"></i><?php echo $error_message; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>
                    
                    <div class="row">
                        <div class="col-12">
                            <!-- Profile Settings -->
                            <div class="card settings-card">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0">Profile Settings</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST">
                                        <div class="mb-3">
                                            <label class="form-label">Full Name</label>
                                            <input type="text" class="form-control" name="full_name" value="<?php echo htmlspecialchars($admin_name); ?>">
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Email Address</label>
                                            <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($admin_email); ?>">
                                        </div>

                                        <button type="submit" name="update_profile" class="btn btn-primary">Update Profile</button>
                                    </form>
                                </div>
                            </div>
                            
                            <!-- Profile Photo -->
                            <div class="card settings-card">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0">Profile Photo</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST" enctype="multipart/form-data">
                                        <div class="mb-3 text-center">
                                            <div class="mb-3">
                                                <img src="<?php echo htmlspecialchars($admin_profile_photo); ?>" alt="Profile Photo" class="profile-preview" id="profilePhotoPreview">
                                            </div>
                                            <div>
                                                <label class="form-label">Profile Photo</label>
                                                <input type="file" class="form-control" name="profile_photo" accept="image/*" onchange="previewPhoto(event)">
                                                <div class="form-text">Upload a profile photo (JPG, PNG, GIF). Max 5MB.</div>
                                            </div>
                                        </div>
                                        <button type="submit" name="update_profile_photo" class="btn btn-primary">Update Profile Photo</button>
                                    </form>
                                </div>
                            </div>
                            
                            <!-- Security Settings -->
                            <div class="card settings-card">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0">Security Settings</h5>
                                </div>
                                <div class="card-body">
                                    <form method="POST">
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
                                        <button type="submit" name="change_password" class="btn btn-primary">Change Password</button>
                                    </form>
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
        // Preview profile photo before upload
        function previewPhoto(event) {
            const reader = new FileReader();
            reader.onload = function(){
                const output = document.getElementById('profilePhotoPreview');
                output.src = reader.result;
            };
            reader.readAsDataURL(event.target.files[0]);
        }
    </script>
</body>
</html>