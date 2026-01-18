<?php
require_once '../config/config.php';

// Check if user is logged in and is an admin
requireLogin();
checkRole('admin');

// Get admin info
$admin_name = $_SESSION['name'];

// Handle messages
$message = '';
$message_type = '';

// Handle form submission for adding new organization
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_organization'])) {
    $org_name = trim($_POST['org_name'] ?? '');
    $org_code = trim($_POST['org_code'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $fee_amount = floatval($_POST['fee_amount'] ?? 0);
    
    // Validate input
    if (empty($org_name) || empty($org_code)) {
        $message = 'Organization name and code are required!';
        $message_type = 'danger';
    } else {
        try {
            // Check if organization code already exists
            $stmt = $pdo->prepare("SELECT id FROM organizations WHERE org_code = ?");
            $stmt->execute([$org_code]);
            
            if ($stmt->rowCount() > 0) {
                $message = 'Organization with this code already exists!';
                $message_type = 'danger';
            } else {
                // Insert new organization
                $stmt = $pdo->prepare("INSERT INTO organizations (org_name, org_code, description, fee_amount) VALUES (?, ?, ?, ?)");
                $stmt->execute([$org_name, $org_code, $description, $fee_amount]);
                
                $message = 'Organization added successfully!';
                $message_type = 'success';
            }
        } catch (PDOException $e) {
            $message = 'Error adding organization: ' . $e->getMessage();
            $message_type = 'danger';
        }
    }
}

// Handle form submission for editing organization
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_organization'])) {
    $id = intval($_POST['id'] ?? 0);
    $org_name = trim($_POST['org_name'] ?? '');
    $org_code = trim($_POST['org_code'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $fee_amount = floatval($_POST['fee_amount'] ?? 0);
    
    // Validate input
    if (empty($org_name) || empty($org_code) || empty($id)) {
        $message = 'Organization name, code, and ID are required!';
        $message_type = 'danger';
    } else {
        try {
            // Update organization
            $stmt = $pdo->prepare("UPDATE organizations SET org_name = ?, org_code = ?, description = ?, fee_amount = ? WHERE id = ?");
            $stmt->execute([$org_name, $org_code, $description, $fee_amount, $id]);
            
            $message = 'Organization updated successfully!';
            $message_type = 'success';
        } catch (PDOException $e) {
            $message = 'Error updating organization: ' . $e->getMessage();
            $message_type = 'danger';
        }
    }
}

// Handle archiving
if (isset($_GET['archive']) && !empty($_GET['archive'])) {
    $id = intval($_GET['archive']);
    
    try {
        // Archive organization
        $stmt = $pdo->prepare("UPDATE organizations SET is_archived = 1 WHERE id = ?");
        $stmt->execute([$id]);
        
        $message = 'Organization archived successfully!';
        $message_type = 'success';
    } catch (PDOException $e) {
        $message = 'Error archiving organization: ' . $e->getMessage();
        $message_type = 'danger';
    }
}

// Handle unarchiving
if (isset($_GET['unarchive']) && !empty($_GET['unarchive'])) {
    $id = intval($_GET['unarchive']);
    
    try {
        // Unarchive organization
        $stmt = $pdo->prepare("UPDATE organizations SET is_archived = 0 WHERE id = ?");
        $stmt->execute([$id]);
        
        $message = 'Organization unarchived successfully!';
        $message_type = 'success';
    } catch (PDOException $e) {
        $message = 'Error unarchiving organization: ' . $e->getMessage();
        $message_type = 'danger';
    }
}

// Check if we should show archived items
$show_archived = isset($_GET['show']) && $_GET['show'] === 'archived';

// Fetch organizations with their current fee amounts from database
try {
    if ($show_archived) {
        $stmt = $pdo->query("SELECT id, org_name as club_name, org_code, fee_amount, is_archived FROM organizations WHERE is_archived = 1 ORDER BY org_name");
    } else {
        $stmt = $pdo->query("SELECT id, org_name as club_name, org_code, fee_amount, is_archived FROM organizations WHERE is_archived = 0 ORDER BY org_name");
    }
    $organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Fallback to hardcoded data if database query fails
    $organizations = [
        ['id' => 4, 'club_name' => 'PADC', 'club_code' => 'PADC', 'fee_amount' => 20.00, 'is_archived' => 0],
        ['id' => 5, 'club_name' => 'SSG', 'club_code' => 'SSG', 'fee_amount' => 20.00, 'is_archived' => 0],
        ['id' => 6, 'club_name' => 'LSC', 'club_code' => 'LSC', 'fee_amount' => 20.00, 'is_archived' => 0],
        ['id' => 8, 'club_name' => 'YES', 'club_code' => 'YES', 'fee_amount' => 20.00, 'is_archived' => 0],
        ['id' => 9, 'club_name' => 'YMO', 'club_code' => 'YMO', 'fee_amount' => 20.00, 'is_archived' => 0],
        ['id' => 10, 'club_name' => 'JOES', 'club_code' => 'JOES', 'fee_amount' => 20.00, 'is_archived' => 0],
        ['id' => 11, 'club_name' => 'JFMS', 'club_code' => 'JFMS', 'fee_amount' => 20.00, 'is_archived' => 0]
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Organizations Management - TROVE</title>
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
        
        .card-stats {
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border: none;
            transition: all 0.3s ease;
        }
        
        .card-stats:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.15);
        }
        
        .table-responsive {
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        
        .table th {
            background-color: var(--primary-color);
            color: white;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            border: none;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }
        
        .search-container {
            position: relative;
        }
        
        .search-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
        }
        
        .form-control-search {
            padding-left: 40px;
            border-radius: 30px;
        }
        
        .org-logo {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: #e9ecef;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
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
                        <h5><?php echo $admin_name; ?></h5>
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
                    <a class="nav-link active" href="organizations.php">
                        <img src="../icon-image/organizations.png" alt="Organizations" class="me-2" style="width: 20px; height: 20px;">Organizations
                    </a>
                    <a class="nav-link" href="settings.php">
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
                            <h4 class="mb-0">Organizations Management</h4>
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
                <div class="container-fluid p-4 content-area">
                    
                    <!-- Display messages -->
                    <?php if (!empty($message)): ?>
                        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                            <?php echo htmlspecialchars($message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Controls -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="search-container">
                                <i class="fas fa-search search-icon"></i>
                                <input type="text" class="form-control form-control-search" placeholder="Search organizations...">
                            </div>
                        </div>
                        <div class="col-md-6 text-end">
                            <?php if ($show_archived): ?>
                                <a href="organizations.php" class="btn btn-secondary me-2"><i class="fas fa-list me-2"></i>View Active</a>
                            <?php else: ?>
                                <a href="organizations.php?show=archived" class="btn btn-secondary me-2"><i class="fas fa-archive me-2"></i>View Archived</a>
                            <?php endif; ?>
                            <button class="btn btn-primary me-2" data-bs-toggle="modal" data-bs-target="#addOrganizationModal"><i class="fas fa-plus me-2"></i>Add Organization</button>
                        </div>
                    </div>
                    
                    <!-- View Toggle -->
                    <div class="row mb-3">
                        <div class="col-12">
                            <h5>
                                <?php if ($show_archived): ?>
                                    <i class="fas fa-archive me-2"></i>Archived Organizations
                                <?php else: ?>
                                    <i class="fas fa-list me-2"></i>Active Organizations
                                <?php endif; ?>
                            </h5>
                        </div>
                    </div>
                    
                    <!-- Organizations Table -->
                    <div class="card">
                        <div class="card-header bg-white">
                            <h5 class="mb-0">Organization Records</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Logo</th>
                                            <th>Organization Name</th>
                                            <th>Code</th>
                                            <th>Fee Amount</th>
                                            <th>Members</th>
                                            <th>Treasurer</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($organizations as $org): ?>
                                        <tr>
                                            <?php 
                                            $logoPath = '../icon-image/';
                                            switch($org['org_code']) {
                                                case 'PADC':
                                                    $logoPath .= 'PADC-LOGO.png';
                                                    break;
                                                case 'SSG':
                                                    $logoPath .= 'SSG-LOGO.png';
                                                    break;
                                                case 'LSC':
                                                    $logoPath .= 'LSC-LOGO.png';
                                                    break;
                                                case 'YES':
                                                    $logoPath .= 'YES.jpg';
                                                    break;
                                                case 'YMO':
                                                    $logoPath .= 'YMO.jpg';
                                                    break;
                                                case 'JOES':
                                                    $logoPath .= 'JOES.jpg';
                                                    break;
                                                case 'JFMS':
                                                    $logoPath .= 'JFMS.jpg';
                                                    break;
                                                default:
                                                    $logoPath .= 'default-org.png';
                                            }
                                            ?>
                                            <td><img src="<?php echo $logoPath; ?>" alt="<?php echo htmlspecialchars($org['club_name']); ?>" class="img-fluid" style="width: 40px; height: 40px; object-fit: contain;"></td>
                                            <td><?php echo htmlspecialchars($org['club_name']); ?></td>
                                            <td><?php echo htmlspecialchars($org['org_code']); ?></td>
                                            <td>₱<?php echo number_format($org['fee_amount'], 2); ?></td>
                                            <td>500</td>
                                            <td>John Smith</td>
                                            <td>
                                                <?php if (!empty($org['is_archived']) && $org['is_archived'] == 1): ?>
                                                    <span class="badge bg-secondary">Archived</span>
                                                <?php else: ?>
                                                    <span class="badge bg-success">Active</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($show_archived): ?>
                                                    <a href="?unarchive=<?php echo $org['id']; ?>" class="btn btn-sm btn-outline-success" onclick="return confirm('Are you sure you want to unarchive this organization?');">
                                                        <i class="fas fa-undo"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="modal" data-bs-target="#editOrganizationModal" 
                                                        data-id="<?php echo $org['id']; ?>" 
                                                        data-name="<?php echo htmlspecialchars($org['club_name']); ?>" 
                                                        data-code="<?php echo htmlspecialchars($org['org_code']); ?>" 
                                                        data-description="<?php echo htmlspecialchars($org['description'] ?? ''); ?>" 
                                                        data-fee="<?php echo $org['fee_amount']; ?>">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <a href="?archive=<?php echo $org['id']; ?>" class="btn btn-sm btn-outline-warning" onclick="return confirm('Are you sure you want to archive this organization?');">
                                                        <i class="fas fa-archive"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            
                            <!-- Pagination -->
                            <nav aria-label="Page navigation">
                                <ul class="pagination justify-content-center">
                                    <li class="page-item disabled">
                                        <a class="page-link" href="#" tabindex="-1">Previous</a>
                                    </li>
                                    <li class="page-item active"><a class="page-link" href="#">1</a></li>
                                    <li class="page-item">
                                        <a class="page-link" href="#">Next</a>
                                    </li>
                                </ul>
                            </nav>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Add Organization Modal -->
    <div class="modal fade" id="addOrganizationModal" tabindex="-1" aria-labelledby="addOrganizationModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="addOrganizationModalLabel">Add New Organization</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="add_organization" value="1">
                        <div class="mb-3">
                            <label for="org_name" class="form-label">Organization Name *</label>
                            <input type="text" class="form-control" id="org_name" name="org_name" required>
                        </div>
                        <div class="mb-3">
                            <label for="org_code" class="form-label">Organization Code *</label>
                            <input type="text" class="form-control" id="org_code" name="org_code" required>
                        </div>
                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="fee_amount" class="form-label">Fee Amount (₱)</label>
                            <input type="number" class="form-control" id="fee_amount" name="fee_amount" step="0.01" min="0" value="0.00">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Add Organization</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Edit Organization Modal -->
    <div class="modal fade" id="editOrganizationModal" tabindex="-1" aria-labelledby="editOrganizationModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="editOrganizationModalLabel">Edit Organization</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="edit_organization" value="1">
                        <input type="hidden" id="edit_id" name="id">
                        <div class="mb-3">
                            <label for="edit_org_name" class="form-label">Organization Name *</label>
                            <input type="text" class="form-control" id="edit_org_name" name="org_name" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_org_code" class="form-label">Organization Code *</label>
                            <input type="text" class="form-control" id="edit_org_code" name="org_code" required>
                        </div>
                        <div class="mb-3">
                            <label for="edit_description" class="form-label">Description</label>
                            <textarea class="form-control" id="edit_description" name="description" rows="3"></textarea>
                        </div>
                        <div class="mb-3">
                            <label for="edit_fee_amount" class="form-label">Fee Amount (₱)</label>
                            <input type="number" class="form-control" id="edit_fee_amount" name="fee_amount" step="0.01" min="0">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Organization</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Populate edit modal with organization data
        var editOrganizationModal = document.getElementById('editOrganizationModal');
        editOrganizationModal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget; // Button that triggered the modal
            
            // Extract info from data-* attributes
            var id = button.getAttribute('data-id');
            var name = button.getAttribute('data-name');
            var code = button.getAttribute('data-code');
            var description = button.getAttribute('data-description');
            var fee = button.getAttribute('data-fee');
            
            // Update the modal's content
            var modal = this;
            modal.querySelector('#edit_id').value = id;
            modal.querySelector('#edit_org_name').value = name;
            modal.querySelector('#edit_org_code').value = code;
            modal.querySelector('#edit_description').value = description;
            modal.querySelector('#edit_fee_amount').value = fee;
        });
    </script>
</body>
</html>