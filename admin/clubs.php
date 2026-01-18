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

// Handle form submission for adding new club
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_club'])) {
    $club_name = trim($_POST['club_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $fee_amount = floatval($_POST['fee_amount'] ?? 0);
    
    // Validate input
    if (empty($club_name)) {
        $message = 'Club name is required!';
        $message_type = 'danger';
    } else {
        try {
            // Check if club name already exists
            $stmt = $pdo->prepare("SELECT id FROM clubs WHERE club_name = ?");
            $stmt->execute([$club_name]);
            
            if ($stmt->rowCount() > 0) {
                $message = 'Club with this name already exists!';
                $message_type = 'danger';
            } else {
                // Insert new club
                $stmt = $pdo->prepare("INSERT INTO clubs (club_name, description, fee_amount) VALUES (?, ?, ?)");
                $stmt->execute([$club_name, $description, $fee_amount]);
                
                $message = 'Club added successfully!';
                $message_type = 'success';
            }
        } catch (PDOException $e) {
            $message = 'Error adding club: ' . $e->getMessage();
            $message_type = 'danger';
        }
    }
}

// Handle form submission for editing club
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_club'])) {
    $id = intval($_POST['id'] ?? 0);
    $club_name = trim($_POST['club_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $fee_amount = floatval($_POST['fee_amount'] ?? 0);
    
    // Validate input
    if (empty($club_name) || empty($id)) {
        $message = 'Club name and ID are required!';
        $message_type = 'danger';
    } else {
        try {
            // Update club
            $stmt = $pdo->prepare("UPDATE clubs SET club_name = ?, description = ?, fee_amount = ? WHERE id = ?");
            $stmt->execute([$club_name, $description, $fee_amount, $id]);
            
            $message = 'Club updated successfully!';
            $message_type = 'success';
        } catch (PDOException $e) {
            $message = 'Error updating club: ' . $e->getMessage();
            $message_type = 'danger';
        }
    }
}

// Handle archiving
if (isset($_GET['archive']) && !empty($_GET['archive'])) {
    $id = intval($_GET['archive']);
    
    try {
        // Archive club
        $stmt = $pdo->prepare("UPDATE clubs SET is_archived = 1 WHERE id = ?");
        $stmt->execute([$id]);
        
        $message = 'Club archived successfully!';
        $message_type = 'success';
    } catch (PDOException $e) {
        $message = 'Error archiving club: ' . $e->getMessage();
        $message_type = 'danger';
    }
}

// Handle unarchiving
if (isset($_GET['unarchive']) && !empty($_GET['unarchive'])) {
    $id = intval($_GET['unarchive']);
    
    try {
        // Unarchive club
        $stmt = $pdo->prepare("UPDATE clubs SET is_archived = 0 WHERE id = ?");
        $stmt->execute([$id]);
        
        $message = 'Club unarchived successfully!';
        $message_type = 'success';
    } catch (PDOException $e) {
        $message = 'Error unarchiving club: ' . $e->getMessage();
        $message_type = 'danger';
    }
}

// Check for redirect messages
if (isset($_GET['message'])) {
    $message = $_GET['message'];
    $message_type = $_GET['type'] ?? 'info';
}

// Check if we should show archived items
$show_archived = isset($_GET['show']) && $_GET['show'] === 'archived';

// Fetch clubs with their current fee amounts from database
try {
    // Fixed query - removed non-existent club_code filter
    if ($show_archived) {
        $stmt = $pdo->query("SELECT id, club_name, description, fee_amount, is_archived FROM clubs WHERE is_archived = 1 ORDER BY club_name");
    } else {
        $stmt = $pdo->query("SELECT id, club_name, description, fee_amount, is_archived FROM clubs WHERE is_archived = 0 ORDER BY club_name");
    }
    $clubs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Fallback to hardcoded data if database query fails
    $clubs = [
        ['id' => 1, 'club_name' => 'English Club', 'fee_amount' => 20.00, 'is_archived' => 0],
        ['id' => 3, 'club_name' => 'SamFilko Club', 'fee_amount' => 20.00, 'is_archived' => 0],
        ['id' => 7, 'club_name' => 'Sports Club', 'fee_amount' => 20.00, 'is_archived' => 0],
        ['id' => 2, 'club_name' => 'Sci-Math Club', 'fee_amount' => 20.00, 'is_archived' => 0],
        ['id' => 12, 'club_name' => 'UMSO', 'fee_amount' => 20.00, 'is_archived' => 0]
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clubs Management - TROVE</title>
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
            overflow-x: auto;
            overflow-y: visible;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        
        .table th {
            background-color: var(--primary-color);
            color: white;
            white-space: nowrap;
        }
        
        .table td {
            white-space: nowrap;
        }
        
        .table {
            width: 100%;
            table-layout: auto;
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
        
        .club-logo {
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
                    <a class="nav-link active" href="clubs.php">
                        <img src="../icon-image/clubs.png" alt="Clubs" class="me-2" style="width: 20px; height: 20px;">Clubs
                    </a>
                    <a class="nav-link" href="organizations.php">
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
                            <h4 class="mb-0">Clubs Management</h4>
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
                                <input type="text" class="form-control form-control-search" placeholder="Search clubs...">
                            </div>
                        </div>
                        <div class="col-md-6 text-end">
                            <?php if ($show_archived): ?>
                                <a href="clubs.php" class="btn btn-secondary me-2"><i class="fas fa-list me-2"></i>View Active</a>
                            <?php else: ?>
                                <a href="clubs.php?show=archived" class="btn btn-secondary me-2"><i class="fas fa-archive me-2"></i>View Archived</a>
                            <?php endif; ?>
                            <button class="btn btn-primary me-2" data-bs-toggle="modal" data-bs-target="#addClubModal"><i class="fas fa-plus me-2"></i>Add Club</button>
                        </div>
                    </div>
                    
                    <!-- View Toggle -->
                    <div class="row mb-3">
                        <div class="col-12">
                            <h5>
                                <?php if ($show_archived): ?>
                                    <i class="fas fa-archive me-2"></i>Archived Clubs
                                <?php else: ?>
                                    <i class="fas fa-list me-2"></i>Active Clubs
                                <?php endif; ?>
                            </h5>
                        </div>
                    </div>
                    
                    <!-- Clubs Table -->
                    <div class="card">
                        <div class="card-header bg-white">
                            <h5 class="mb-0">Club Records</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover" style="min-width: 1200px;">
                                    <thead>
                                        <tr>
                                            <th>Logo</th>
                                            <th>Club Name</th>
                                            <th>Description</th>
                                            <th>Fee Amount</th>
                                            <th>Members</th>
                                            <th>Treasurer</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($clubs as $club): ?>
                                        <tr>
                                            <?php 
                                            $logoPath = '../icon-image/';
                                            // Use club name to determine logo since club_code doesn't exist in clubs table
                                            $clubName = trim($club['club_name']);
                                            switch($clubName) {
                                                case 'English Club':
                                                    $logoPath .= 'ENGLISH-LOGO.png';
                                                    break;
                                                case 'SamFilko Club':
                                                    $logoPath .= 'samfilkologo.png';
                                                    break;
                                                case 'Sports Club':
                                                    $logoPath .= 'sportsclublogo.png';
                                                    break;
                                                case 'SciMath Club':
                                                    $logoPath .= 'SCIMATH-LOGO.png';
                                                    break;
                                                case 'UMSO':
                                                    $logoPath .= 'UMSO.png';
                                                    break;
                                                default:
                                                    $logoPath .= 'default-club.png';
                                            }
                                            ?>
                                            <td><img src="<?php echo $logoPath; ?>" alt="<?php echo htmlspecialchars($club['club_name']); ?>" class="img-fluid" style="width: 40px; height: 40px; object-fit: contain;" onerror="this.onerror=null;this.src='../icon-image/default-club.png';"></td>
                                            <td><?php echo htmlspecialchars($club['club_name']); ?></td>
                                            <td><?php echo htmlspecialchars($club['description'] ?? ''); ?></td>
                                            <td>₱<?php echo number_format($club['fee_amount'], 2); ?></td>
                                            <td>500</td>
                                            <td>John Smith</td>
                                            <td>
                                                <?php if (!empty($club['is_archived']) && $club['is_archived'] == 1): ?>
                                                    <span class="badge bg-secondary">Archived</span>
                                                <?php else: ?>
                                                    <span class="badge bg-success">Active</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($show_archived): ?>
                                                    <a href="?unarchive=<?php echo $club['id']; ?>" class="btn btn-sm btn-outline-success" onclick="return confirm('Are you sure you want to unarchive this club?');">
                                                        <i class="fas fa-undo"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <button class="btn btn-sm btn-outline-primary me-1" data-bs-toggle="modal" data-bs-target="#editClubModal" 
                                                        data-id="<?php echo $club['id']; ?>" 
                                                        data-name="<?php echo htmlspecialchars($club['club_name']); ?>" 
                                                        data-description="<?php echo htmlspecialchars($club['description'] ?? ''); ?>" 
                                                        data-fee="<?php echo $club['fee_amount']; ?>">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <a href="?archive=<?php echo $club['id']; ?>" class="btn btn-sm btn-outline-warning" onclick="return confirm('Are you sure you want to archive this club?');">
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
                                    <li class="page-item"><a class="page-link" href="#">2</a></li>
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
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Populate edit modal with club data
        var editClubModal = document.getElementById('editClubModal');
        editClubModal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget; // Button that triggered the modal
            
            // Extract info from data-* attributes
            var id = button.getAttribute('data-id');
            var name = button.getAttribute('data-name');
            var description = button.getAttribute('data-description');
            var fee = button.getAttribute('data-fee');
            
            // Update the modal's content
            var modal = this;
            modal.querySelector('#edit_id').value = id;
            modal.querySelector('#edit_club_name').value = name;
            modal.querySelector('#edit_description').value = description;
            modal.querySelector('#edit_fee_amount').value = fee;
        });
    </script>
</body>
</html>

<!-- Add Club Modal -->
<div class="modal fade" id="addClubModal" tabindex="-1" aria-labelledby="addClubModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="addClubModalLabel">Add New Club</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="add_club" value="1">
                    <div class="mb-3">
                        <label for="club_name" class="form-label">Club Name *</label>
                        <input type="text" class="form-control" id="club_name" name="club_name" required>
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
                    <button type="submit" class="btn btn-primary">Add Club</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Club Modal -->
<div class="modal fade" id="editClubModal" tabindex="-1" aria-labelledby="editClubModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="editClubModalLabel">Edit Club</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="edit_club" value="1">
                    <input type="hidden" id="edit_id" name="id">
                    <div class="mb-3">
                        <label for="edit_club_name" class="form-label">Club Name *</label>
                        <input type="text" class="form-control" id="edit_club_name" name="club_name" required>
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
                    <button type="submit" class="btn btn-primary">Update Club</button>
                </div>
            </form>
        </div>
    </div>
</div>
