<?php
session_start();
require_once '../config/config.php';

// Check if user is logged in and is SSG admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'adminssg') {
    header('Location: ../login.php');
    exit();
}

// Get SSG admin info from session
$admin_name = $_SESSION['name'] ?? 'SSG Admin User';
$admin_id = $_SESSION['user_id'];

// Get admin profile photo
try {
    $stmt = $pdo->prepare("SELECT profile_photo FROM admins WHERE id = ?");
    $stmt->execute([$admin_id]);
    $admin_profile_photo = $stmt->fetchColumn();
    $admin_profile_photo = $admin_profile_photo ?? 'uploads/profile_photos/default_admin.png';
} catch(PDOException $e) {
    $admin_profile_photo = 'uploads/profile_photos/default_admin.png';
}

// Handle form submission for updating profile photo
if (isset($_POST['update_profile_photo']) && isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] == 0) {
    $upload_dir = '../uploads/profile_photos/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $file_extension = pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION);
    $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
    if (in_array(strtolower($file_extension), $allowed_extensions)) {
        $file_name = 'adminssg_' . $admin_id . '_' . time() . '.' . $file_extension;
        $upload_path = $upload_dir . $file_name;
        
        if (move_uploaded_file($_FILES['profile_photo']['tmp_name'], $upload_path)) {
            try {
                $stmt = $pdo->prepare("UPDATE admins SET profile_photo = ? WHERE id = ?");
                $stmt->execute([$upload_path, $admin_id]);
                $admin_profile_photo = $upload_path;
                $profile_success = "Profile photo updated successfully!";
            } catch(PDOException $e) {
                $profile_error = "Error updating profile photo: " . $e->getMessage();
            }
        } else {
            $profile_error = "Error uploading profile photo.";
        }
    } else {
        $profile_error = "Invalid file type. Please upload a JPG, PNG, or GIF image.";
    }
}

// Get SSG organization info (assuming SSG is organization with org_code 'SSG')
$org_info = null;
try {
    $stmt = $pdo->prepare("SELECT id as org_id, org_name, org_code, due_date FROM organizations WHERE org_code = 'SSG'");
    $stmt->execute();
    $org_info = $stmt->fetch(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = "Error fetching organization information: " . $e->getMessage();
}

// Handle due date update for SSG organization
if (isset($_POST['update_due_date']) && $org_info && isset($org_info['org_id'])) {
    $due_date = $_POST['due_date'] ?? null;
    
    try {
        $stmt = $pdo->prepare("UPDATE organizations SET due_date = ? WHERE id = ?");
        $stmt->execute([$due_date, $org_info['org_id']]);
        
        // Refresh organization info to show updated due date
        $stmt = $pdo->prepare("SELECT id as org_id, org_name, org_code, due_date FROM organizations WHERE org_code = 'SSG'");
        $stmt->execute();
        $org_info = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $success = "Due date updated successfully!";
    } catch(PDOException $e) {
        $error = "Error updating due date: " . $e->getMessage();
    }
}

// Handle due date reset for SSG organization
if (isset($_POST['reset_due_date']) && $org_info && isset($org_info['org_id'])) {
    try {
        $stmt = $pdo->prepare("UPDATE organizations SET due_date = NULL WHERE id = ?");
        $stmt->execute([$org_info['org_id']]);
        
        // Refresh organization info to show updated due date
        $stmt = $pdo->prepare("SELECT id as org_id, org_name, org_code, due_date FROM organizations WHERE org_code = 'SSG'");
        $stmt->execute();
        $org_info = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $success = "Due date cleared successfully!";
    } catch(PDOException $e) {
        $error = "Error clearing due date: " . $e->getMessage();
    }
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
        :root { --primary-color: #4d45e1; --secondary-color: #210fab; }
        body { 
            background-color: #f8f9fa; 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            overflow: hidden; /* Prevent body scroll */
        }
        .sidebar { 
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); 
            color: white; 
            min-height: 100vh; 
            box-shadow: 0 0 15px rgba(0,0,0,0.1); 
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
        
        .nav-link { color: rgba(255,255,255,0.8); margin: 5px 0; border-radius: 5px; transition: all 0.3s ease; }
        .nav-link:hover, .nav-link.active { color: white; background-color: rgba(255,255,255,0.1); transform: translateX(5px); }
        .card { border: none; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.06); }
        .profile-preview { max-width: 150px; height: auto; border-radius: 50%; border: 3px solid #ddd; }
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
                        <img src="<?php echo htmlspecialchars($admin_profile_photo); ?>" alt="Profile" class="rounded-circle" width="80" height="80" style="border: 3px solid rgba(255, 255, 255, 0.3); object-fit: cover;">
                    </div>
                    <div class="mt-2">
                        <h6 class="mb-0 text-white"><?php echo htmlspecialchars($admin_name); ?></h6>
                    </div>
                </div>
                
                <nav class="nav flex-column">
                    <a class="nav-link" href="DASHBOARD-SSG.php">
                        <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                    </a>
                    <a class="nav-link" href="LEDGER-SSG.php">
                        <i class="fas fa-book me-2"></i>Ledger
                    </a>
                    <a class="nav-link" href="ANNOUNCEMENT-SSG.php">
                        <i class="fas fa-bell me-2"></i>Announcement
                    </a>
                    <a class="nav-link active" href="SETTINGS-SSG.php">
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
                                        <img src="<?php echo htmlspecialchars($admin_profile_photo); ?>" alt="Profile" class="rounded-circle me-2" width="30" height="30" style="object-fit: cover;">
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
                <div class="container-fluid p-4 content-area">
                    <!-- Success/Error Messages -->
                    <?php if (isset($success)): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>
                    <?php if (isset($error)): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Profile Photo Section -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="card border-0 shadow-sm">
                                <div class="card-header bg-transparent">
                                    <h4 class="mb-0">Profile Photo</h4>
                                </div>
                                <div class="card-body">
                                    <?php if (isset($profile_success)): ?>
                                        <div class="alert alert-success"><?php echo $profile_success; ?></div>
                                    <?php endif; ?>
                                    <?php if (isset($profile_error)): ?>
                                        <div class="alert alert-danger"><?php echo $profile_error; ?></div>
                                    <?php endif; ?>
                                    
                                    <div class="row">
                                        <div class="col-md-3 text-center">
                                            <img id="profilePhotoPreview" src="<?php echo htmlspecialchars($admin_profile_photo); ?>" alt="Profile Photo" class="img-fluid rounded-circle mb-3" style="width: 150px; height: 150px; object-fit: cover;">
                                            <p class="text-muted">Current Profile Photo</p>
                                        </div>
                                        <div class="col-md-9">
                                            <form method="POST" enctype="multipart/form-data">
                                                <div class="mb-3">
                                                    <label for="profile_photo" class="form-label">Upload New Profile Photo</label>
                                                    <input type="file" class="form-control" id="profile_photo" name="profile_photo" accept="image/*" onchange="previewPhoto(event)">
                                                    <div class="form-text">Allowed file types: JPG, PNG, GIF. Maximum file size: 2MB.</div>
                                                </div>
                                                <button type="submit" name="update_profile_photo" class="btn btn-primary">
                                                    <i class="fas fa-upload me-2"></i>Upload Photo
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Payment Settings Module -->
                    <div class="row g-4 mb-4">
                        <!-- Due Date Setting (Left) -->
                        <div class="col-lg-6">
                            <div class="card border-0 shadow-sm h-100" style="background-color:rgb(255, 255, 255); border-radius:16px;">
                                <div class="card-header bg-transparent d-flex justify-content-between align-items-center" style="padding: 20px; border-bottom:1px;">
                                    <h4 class="mb-0">Due Date for Payment:</h4>
                                </div>
                                <div class="card-body" style="border-top:1px solid rgb(122, 123, 149);">
                                    <div class="mb-3" style="padding-top:10px;">
                                        <div class="position-relative">
                                            <input type="date" class="form-control" id="dueDate" placeholder="mm/dd/yyyy" style="border:2px solid rgb(122, 123, 149); padding:10px; font-size: 18px; border-radius:8px;">
                                        </div>
                                    </div>
                                    <div class="text-end pt-2" style="border-top:1px">
                                        <button type="button" class="btn" style="background-color:rgb(64, 43, 201); color:#fff; border-radius:8px; padding:10px 20px; margin-right:8px;" id="dueReset">Reset</button>
                                        <button type="button" class="btn" style="background-color:rgb(64, 43, 201); color:#fff; border-radius:8px; padding:10px 20px;" id="dueOk">OK</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                         <!-- QR Code (Right) -->
                        <div class="col-lg-6">
                            <div class="card border-0 shadow-sm h-100" style="background-color:rgb(255, 255, 255);">
                                <div class="card-header bg-transparent" style="display:none;"><h5 class="mb-0">QR Code</h5></div>
                                <div class="card-body d-flex flex-column align-items-center">
                                    <div class="p-2 bg-transparent border rounded-3 shadow-sm" style="box-shadow:0 2px 12px rgba(0,0,0,0.08)!important;">
                                        <div style="width:260px; height:260px; display:flex; align-items:center; justify-content:center; overflow:hidden; border-radius:12px;">
                                            <?php if (!empty($org_info['qr_code_path'])): ?>
                                                <img src="<?php echo htmlspecialchars($org_info['qr_code_path']); ?>" alt="QR Code" style="width:100%; height:100%; object-fit: contain;">
                                            <?php else: ?>
                                                <span class="text-muted">QR CODE<br>IMAGE</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <form method="POST" enctype="multipart/form-data" class="mt-3">
                                        <input type="file" name="qr_code" accept="image/*" class="form-control mb-2" style="max-width:280px;">
                                        <button type="submit" class="btn d-block mx-auto" style="background-color:rgb(64, 43, 201); color:#fff; border-radius:8px; padding:10px 20px;">
                                            <i class="fas fa-edit me-2"></i>Change QR Code
                                        </button>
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
        function previewPhoto(event) {
            const reader = new FileReader();
            reader.onload = function(){
                const output = document.getElementById('profilePhotoPreview');
                output.src = reader.result;
            };
            reader.readAsDataURL(event.target.files[0]);
        }
        
        // Set the initial value of the due date input when the page loads
        document.addEventListener('DOMContentLoaded', function() {
            const dueDateInput = document.getElementById('dueDate');
            // Get the due date from PHP if it exists
            const orgDueDate = <?php echo json_encode($org_info['due_date'] ?? null); ?>;
            if (orgDueDate) {
                dueDateInput.value = orgDueDate;
            }
        });
        
        // Handle due date form submission
        document.getElementById('dueOk').addEventListener('click', function() {
            const dueDate = document.getElementById('dueDate').value;
            
            // Create a hidden form to submit the due date
            const form = document.createElement('form');
            form.method = 'POST';
            form.style.display = 'none';
            
            const dueDateInput = document.createElement('input');
            dueDateInput.type = 'hidden';
            dueDateInput.name = 'due_date';
            dueDateInput.value = dueDate;
            form.appendChild(dueDateInput);
            
            const updateDueDateInput = document.createElement('input');
            updateDueDateInput.type = 'hidden';
            updateDueDateInput.name = 'update_due_date';
            updateDueDateInput.value = '1';
            form.appendChild(updateDueDateInput);
            
            document.body.appendChild(form);
            form.submit();
        });
        
        // Handle due date reset
        document.getElementById('dueReset').addEventListener('click', function() {
            // Create a hidden form to reset the due date
            const form = document.createElement('form');
            form.method = 'POST';
            form.style.display = 'none';
            
            const resetDueDateInput = document.createElement('input');
            resetDueDateInput.type = 'hidden';
            resetDueDateInput.name = 'reset_due_date';
            resetDueDateInput.value = '1';
            form.appendChild(resetDueDateInput);
            
            document.body.appendChild(form);
            form.submit();
        });
    </script>
</body>
</html>