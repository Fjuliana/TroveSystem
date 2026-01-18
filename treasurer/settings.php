<?php
require_once '../config/config.php';

// Check if user is logged in and is a treasurer
requireLogin();
checkRole('treasurer');

// Check if esignature_path column exists, if not, add it
try {
    $stmt = $pdo->prepare("SHOW COLUMNS FROM qr_codes LIKE 'esignature_path'");
    $stmt->execute();
    $result = $stmt->fetch();
    
    if (!$result) {
        // Add the column if it doesn't exist
        $pdo->exec("ALTER TABLE `qr_codes` ADD COLUMN `esignature_path` VARCHAR(255) NULL DEFAULT NULL AFTER `qr_code_path`");
    }
} catch(PDOException $e) {
    // Ignore errors, might be permission issues
}

// Get treasurer info
$treasurer_id = $_SESSION['user_id'];
$treasurer_name = $_SESSION['name'] ?? 'Treasurer';
$club_info = null;

// Get the club this treasurer is associated with
try {
    $stmt = $pdo->prepare("SELECT c.id as club_id, c.club_name, c.due_date, q.id as qr_id, q.qr_code_path, q.esignature_path, q.gcash_account_name, q.gcash_account_number FROM treasurers t JOIN clubs c ON t.club_id = c.id LEFT JOIN qr_codes q ON c.id = q.club_id AND q.is_active = 1 WHERE t.id = ?");
    $stmt->execute([$treasurer_id]);
    $club_info = $stmt->fetch(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = "Error fetching club information: " . $e->getMessage();
}

// Get treasurer profile photo
try {
    $stmt = $pdo->prepare("SELECT profile_photo FROM treasurers WHERE id = ?");
    $stmt->execute([$treasurer_id]);
    $treasurer_profile_photo = $stmt->fetchColumn();
} catch(PDOException $e) {
    $treasurer_profile_photo = 'uploads/profile_photos/default_treasurer.png';
}

// Handle form submission for updating profile photo
if (isset($_POST['update_profile_photo']) && isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] == 0) {
    $upload_dir = 'uploads/profile_photos/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    $file_extension = pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION);
    $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
    if (in_array(strtolower($file_extension), $allowed_extensions)) {
        $file_name = 'treasurer_' . $treasurer_id . '_' . time() . '.' . $file_extension;
        $upload_path = $upload_dir . $file_name;
        
        if (move_uploaded_file($_FILES['profile_photo']['tmp_name'], $upload_path)) {
            try {
                $stmt = $pdo->prepare("UPDATE treasurers SET profile_photo = ? WHERE id = ?");
                $stmt->execute([$upload_path, $treasurer_id]);
                $treasurer_profile_photo = $upload_path;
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

// Handle form submission for updating QR code and GCash details
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['update_profile_photo']) && !isset($_POST['update_due_date'])) {
    $gcash_account_name = $_POST['gcash_account_name'] ?? '';
    $gcash_account_number = $_POST['gcash_account_number'] ?? '';
    
    $qr_code_path = $club_info['qr_code_path'] ?? '';
    if (isset($_FILES['qr_code']) && $_FILES['qr_code']['error'] == 0) {
        $upload_dir = 'qr-codes/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file_extension = pathinfo($_FILES['qr_code']['name'], PATHINFO_EXTENSION);
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'svg'];
        if (in_array(strtolower($file_extension), $allowed_extensions)) {
            $file_name = 'qr_' . strtolower(str_replace(' ', '_', $club_info['club_name'] ?? 'club')) . '_treasurer.' . $file_extension;
            $upload_path = $upload_dir . $file_name;
            
            if (move_uploaded_file($_FILES['qr_code']['tmp_name'], $upload_path)) {
                $qr_code_path = $upload_path;
            }
        }
    }
    
    // Handle e-signature upload
    $esignature_path = $club_info['esignature_path'] ?? '';
    if (isset($_FILES['esignature']) && $_FILES['esignature']['error'] == 0) {
        $upload_dir = 'esignatures/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file_extension = pathinfo($_FILES['esignature']['name'], PATHINFO_EXTENSION);
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        if (in_array(strtolower($file_extension), $allowed_extensions)) {
            $file_name = 'esignature_' . strtolower(str_replace(' ', '_', $club_info['club_name'] ?? 'club')) . '_treasurer.' . $file_extension;
            $upload_path = $upload_dir . $file_name;
            
            if (move_uploaded_file($_FILES['esignature']['tmp_name'], $upload_path)) {
                $esignature_path = $upload_path;
            }
        }
    }
    
    try {
        if ($club_info && $club_info['qr_id']) {
            $stmt = $pdo->prepare("UPDATE qr_codes SET qr_code_path = ?, esignature_path = ?, gcash_account_name = ?, gcash_account_number = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$qr_code_path, $esignature_path, $gcash_account_name, $gcash_account_number, $club_info['qr_id']]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO qr_codes (club_id, treasurer_id, qr_code_path, esignature_path, gcash_account_name, gcash_account_number) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$club_info['club_id'] ?? null, $treasurer_id, $qr_code_path, $esignature_path, $gcash_account_name, $gcash_account_number]);
        }
        
        // Refresh club info
        $stmt = $pdo->prepare("SELECT c.id as club_id, c.club_name, c.due_date, q.id as qr_id, q.qr_code_path, q.esignature_path, q.gcash_account_name, q.gcash_account_number FROM treasurers t JOIN clubs c ON t.club_id = c.id LEFT JOIN qr_codes q ON c.id = q.club_id AND q.is_active = 1 WHERE t.id = ?");
        $stmt->execute([$treasurer_id]);
        $club_info = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $success = "QR code, e-signature and GCash details updated successfully!";
    } catch(PDOException $e) {
        $error = "Error updating information: " . $e->getMessage();
    }
}

// Handle due date update
if (isset($_POST['update_due_date']) && $club_info && isset($club_info['club_id'])) {
    $due_date = $_POST['due_date'] ?? null;
    
    try {
        $stmt = $pdo->prepare("UPDATE clubs SET due_date = ? WHERE id = ?");
        $stmt->execute([$due_date, $club_info['club_id']]);
        
        // Refresh club info to show updated due date
        $stmt = $pdo->prepare("SELECT c.id as club_id, c.club_name, c.due_date, q.id as qr_id, q.qr_code_path, q.esignature_path, q.gcash_account_name, q.gcash_account_number FROM treasurers t JOIN clubs c ON t.club_id = c.id LEFT JOIN qr_codes q ON c.id = q.club_id AND q.is_active = 1 WHERE t.id = ?");
        $stmt->execute([$treasurer_id]);
        $club_info = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $success = "Due date updated successfully!";
    } catch(PDOException $e) {
        $error = "Error updating due date: " . $e->getMessage();
    }
}

// Handle due date reset
if (isset($_POST['reset_due_date']) && $club_info && isset($club_info['club_id'])) {
    try {
        $stmt = $pdo->prepare("UPDATE clubs SET due_date = NULL WHERE id = ?");
        $stmt->execute([$club_info['club_id']]);
        
        // Refresh club info to show updated due date
        $stmt = $pdo->prepare("SELECT c.id as club_id, c.club_name, c.due_date, q.id as qr_id, q.qr_code_path, q.esignature_path, q.gcash_account_name, q.gcash_account_number FROM treasurers t JOIN clubs c ON t.club_id = c.id LEFT JOIN qr_codes q ON c.id = q.club_id AND q.is_active = 1 WHERE t.id = ?");
        $stmt->execute([$treasurer_id]);
        $club_info = $stmt->fetch(PDO::FETCH_ASSOC);
        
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
        :root { --primary-color: #4F46E5; --secondary-color: #7C3AED; }
        body { background-color: #f8f9fa; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .sidebar { background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); color: white; min-height: 100vh; box-shadow: 0 0 15px rgba(0,0,0,0.1); }
        .nav-link { color: rgba(255,255,255,0.8); margin: 5px 0; border-radius: 5px; transition: all 0.3s ease; }
        .nav-link:hover, .nav-link.active { color: white; background-color: rgba(255,255,255,0.1); transform: translateX(5px); }
        .card { border: none; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.06); }
        .profile-preview { max-width: 150px; height: auto; border-radius: 50%; border: 3px solid #ddd; }
        /* Scrollable content area */
        .main-content { height: 100vh; overflow-y: auto; }
        .content-area { flex: 1; overflow-y: auto; padding: 20px; }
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
                    <a class="nav-link" href="announcement.php">
                        <i class="fas fa-bell me-2"></i>Announcement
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
                                        <img src="<?php echo htmlspecialchars($treasurer_profile_photo); ?>" alt="Profile" class="rounded-circle me-2" width="30" height="30" style="object-fit: cover;">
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
                <div class="content-area">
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
                                            <img id="profilePhotoPreview" src="<?php echo htmlspecialchars($treasurer_profile_photo); ?>" alt="Profile Photo" class="img-fluid rounded-circle mb-3" style="width: 150px; height: 150px; object-fit: cover;">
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
                    
                    <form method="POST" enctype="multipart/form-data">
                    <!-- Payment Settings Module -->
                    <div class="row g-4 mb-4">
                        <!-- Due Date Setting (Left) -->
                        <div class="col-lg-4">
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
                        
                        <!-- QR Code (Center) -->
                        <div class="col-lg-4">
                            <div class="card border-0 shadow-sm h-100" style="background-color:rgb(255, 255, 255);">
                                <div class="card-header bg-transparent" style="display:none;"><h5 class="mb-0">QR Code</h5></div>
                                <div class="card-body d-flex flex-column align-items-center">
                                    <div class="p-2 bg-transparent border rounded-3 shadow-sm" style="box-shadow:0 2px 12px rgba(0,0,0,0.08)!important;">
                                        <div style="width:260px; height:260px; display:flex; align-items:center; justify-content:center; overflow:hidden; border-radius:12px;">
                                            <?php if (!empty($club_info['qr_code_path'])): ?>
                                                <img src="<?php echo htmlspecialchars($club_info['qr_code_path']); ?>" alt="QR Code" style="width:100%; height:100%; object-fit: contain;">
                                            <?php else: ?>
                                                <span class="text-muted">QR CODE<br>IMAGE</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="mt-3">
                                        <input type="file" name="qr_code" accept="image/*" class="form-control mb-2" style="max-width:280px;">
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- E-Signature (Right) -->
                        <div class="col-lg-4">
                            <div class="card border-0 shadow-sm h-100" style="background-color:rgb(255, 255, 255);">
                                <div class="card-header bg-transparent" style="display:none;"><h5 class="mb-0">E-Signature</h5></div>
                                <div class="card-body d-flex flex-column align-items-center">
                                    <div class="p-2 bg-transparent border rounded-3 shadow-sm" style="box-shadow:0 2px 12px rgba(0,0,0,0.08)!important;">
                                        <div style="width:260px; height:260px; display:flex; align-items:center; justify-content:center; overflow:hidden; border-radius:12px;">
                                            <?php if (!empty($club_info['esignature_path'])): ?>
                                                <img src="<?php echo htmlspecialchars($club_info['esignature_path']); ?>" alt="E-Signature" style="width:100%; height:100%; object-fit: contain;">
                                            <?php else: ?>
                                                <span class="text-muted">E-SIGNATURE<br>IMAGE</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="mt-3">
                                        <input type="file" name="esignature" accept="image/*" class="form-control mb-2" style="max-width:280px;">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Combined Submit Button -->
                    <div class="row mb-4">
                        <div class="col-12 text-center">
                            <button type="submit" class="btn" style="background-color:rgb(64, 43, 201); color:#fff; border-radius:8px; padding:10px 20px;">
                                <i class="fas fa-save me-2"></i>Save Changes
                            </button>
                        </div>
                    </div>
                    </form>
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
            const clubDueDate = <?php echo json_encode($club_info['due_date'] ?? null); ?>;
            if (clubDueDate) {
                dueDateInput.value = clubDueDate;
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