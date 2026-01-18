<?php
session_start();
require_once '../config/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

function getStudentSectionColumn(PDO $pdo): string
{
    static $resolvedColumn = null;

    if ($resolvedColumn !== null) {
        return $resolvedColumn;
    }

    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'students'
               AND COLUMN_NAME = 'section'"
        );
        $stmt->execute();
        $resolvedColumn = ((int) $stmt->fetchColumn() > 0) ? 'section' : 'year_level';
    } catch (PDOException $e) {
        $resolvedColumn = 'year_level';
    }

    return $resolvedColumn;
}

// Function to get all folders (clubs and organizations) from database
function getAllFolders(PDO $pdo): array
{
    $folders = [];
    
    // Get clubs
    try {
        $stmt = $pdo->prepare("SELECT id, club_name as name FROM clubs ORDER BY club_name");
        $stmt->execute();
        $clubs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($clubs as $club) {
            $folders[] = [
                'id' => $club['id'],
                'name' => $club['name'],
                'type' => 'club'
            ];
        }
    } catch (PDOException $e) {
        // Handle error silently
    }
    
    // Get organizations
    try {
        $stmt = $pdo->prepare("SELECT id, org_name as name FROM organizations ORDER BY org_name");
        $stmt->execute();
        $organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($organizations as $org) {
            $folders[] = [
                'id' => $org['id'],
                'name' => $org['name'],
                'type' => 'organization'
            ];
        }
    } catch (PDOException $e) {
        // Handle error silently
    }
    
    return $folders;
}

// Function to get imported files for a folder
function getImportedFiles(PDO $pdo, int $folderId, string $folderType): array
{
    $files = [];
    
    try {
        $stmt = $pdo->prepare("SELECT id, file_name, file_type, records_imported, semester, import_date FROM import_history WHERE folder_id = ? AND folder_type = ? ORDER BY import_date DESC");
        $stmt->execute([$folderId, $folderType]);
        $files = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Handle error silently
    }
    
    return $files;
}

$admin_name = $_SESSION['name'] ?? 'Admin User';

try {
    $stmt = $pdo->prepare("SELECT profile_photo FROM admins WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $admin_profile_photo = $stmt->fetchColumn() ?: 'uploads/profile_photos/default_admin.png';
} catch (PDOException $e) {
    $admin_profile_photo = 'uploads/profile_photos/default_admin.png';
}

$success_message = null;
$error_message = null;
$selected_club_id = null;
$selected_folder_type = null;
$imported_files = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selected_club_id = isset($_POST['club_id']) ? (int) $_POST['club_id'] : null;
}

if ($selected_club_id === null && isset($_GET['club_id'])) {
    $selected_club_id = (int) $_GET['club_id'];
    
    // Determine folder type based on club_id
    try {
        // Check if it's a club
        $stmt = $pdo->prepare("SELECT id FROM clubs WHERE id = ?");
        $stmt->execute([$selected_club_id]);
        if ($stmt->fetch()) {
            $selected_folder_type = 'club';
        } else {
            // Check if it's an organization
            $stmt = $pdo->prepare("SELECT id FROM organizations WHERE id = ?");
            $stmt->execute([$selected_club_id]);
            if ($stmt->fetch()) {
                $selected_folder_type = 'organization';
            }
        }
        
        // Get imported files if folder type is determined
        if ($selected_folder_type) {
            $imported_files = getImportedFiles($pdo, $selected_club_id, $selected_folder_type);
        }
    } catch (PDOException $e) {
        // Handle error silently
    }
}

try {
    $stmt = $pdo->prepare("SELECT id, club_name FROM clubs ORDER BY club_name");
    $stmt->execute();
    $clubs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $clubs = [];
}

$allowedClubs = [
    [
        'label' => 'English Club',
        'aliases' => ['english club'],
    ],
    [
        'label' => 'Sci-Math Club',
        'aliases' => ['sci-math club', 'scimath club', 'science club'],
    ],
    [
        'label' => 'SamFilko Club',
        'aliases' => ['samfilko club', 'samfilco club'],
    ],
    [
        'label' => 'Sports Club',
        'aliases' => ['sports club'],
    ],
    [
        'label' => 'PADC',
        'aliases' => ['padc'],
    ],
    [
        'label' => 'SSG',
        'aliases' => ['ssg'],
    ],
    [
        'label' => 'LSC',
        'aliases' => ['lsc', 'law students circle'],
    ],
    [
        'label' => 'YMO',
        'aliases' => ['ymo', 'ymo organization'],
    ],
    [
        'label' => 'YES Organization',
        'aliases' => ['yes organization', 'yes'],
    ],
];

$clubsByName = [];
foreach ($clubs as $club) {
    $normalizedName = strtolower(trim($club['club_name']));
    $clubsByName[$normalizedName] = $club;
}

$renderableClubs = [];
foreach ($allowedClubs as $allowedClub) {
    foreach ($allowedClub['aliases'] as $alias) {
        if (isset($clubsByName[$alias])) {
            $club = $clubsByName[$alias];
            $renderableClubs[] = [
                'id' => (int) $club['id'],
                'label' => $allowedClub['label'],
            ];
            break;
        }
    }
}

// Get all folders from database
$allFolders = getAllFolders($pdo);

// Get import_id from URL parameter if available
$import_id = isset($_GET['import_id']) ? (int)$_GET['import_id'] : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ledger - TROVE</title>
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

        .nav-link {
            color: rgba(255, 255, 255, 0.85);
            margin: 6px 0;
            border-radius: 8px;
            transition: all 0.2s ease;
        }

        .nav-link img {
            width: 18px;
            height: 18px;
        }

        .nav-link:hover,
        .nav-link.active {
            color: white;
            background-color: rgba(255, 255, 255, 0.15);
            transform: translateX(4px);
        }

        .card {
            border: none;
            border-radius: 18px;
            box-shadow: 0 15px 45px rgba(15, 23, 42, 0.08);
            margin-bottom: 24px;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 22px 55px rgba(15, 23, 42, 0.12);
        }

        .stats-pill {
            background: rgba(79, 70, 229, 0.14);
            color: var(--primary-color);
            padding: 10px 22px;
            border-radius: 999px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .badge.status-active {
            background: #dcfce7;
            color: #15803d;
        }

        .badge.status-inactive,
        .badge.status-pending {
            background: #fef3c7;
            color: #b45309;
        }

        .badge.status-removed {
            background: #fee2e2;
            color: #b91c1c;
        }

        .table thead th {
            background: var(--primary-color);
            color: #fff;
            border: none;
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

        .folder-item, .subfolder-item {
            cursor: pointer;
            transition: transform 0.3s ease;
            text-align: center;
        }
        
        .folder-item:hover, .subfolder-item:hover {
            transform: translateY(-5px);
        }
        
        .folder-item.selected, .subfolder-item.selected {
            opacity: 0.7;
        }
        
        .folder-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 5px;
            font-size: 36px;
            color: white;
        }
        
        .folder-icon.selected {
            background: linear-gradient(135deg, #3a3a9e, #6a3a9e);
        }
        
        .subfolder-icon {
            width: 60px;
            height: 60px;
            background-color: #6c757d;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 10px;
            font-size: 24px;
            color: white;
        }
        
        .subfolder-icon.selected {
            background-color: #5a6268;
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
        
        .status-paid {
            color: #10B981;
            font-weight: 500;
        }
        
        .status-unpaid {
            color: #EF4444;
            font-weight: 500;
        }
        
        .subfolders-container {
            display: none;
        }
        
        .subfolders-container.show {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
        }
        
        #dataSection {
            display: none;
        }
    </style>
</head>
<body>
<div class="container-fluid">
    <div class="row">
        <aside class="col-lg-2 sidebar p-4">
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
                    <a class="nav-link active" href="LEDGER.php">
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
                    <a class="nav-link" href="settings.php">
                        <img src="../images/settings.png" alt="Settings" class="me-2" style="width: 20px; height: 20px;">Settings
                    </a>
                    <a class="nav-link" href="logout.php">
                        <i class="fas fa-sign-out-alt me-2"></i>Logout
                    </a>
            </nav>
        </aside>

        <main class="col-lg-10 p-0 main-content">
            <div class="bg-white shadow-sm">
                <div class="container-fluid">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 py-3">
                        <div>
                            <h4 class="mb-0">Ledger</h4>
                            <small class="text-muted">Monitor club membership in real-time</small>
                        </div>
                        <div class="d-flex flex-wrap gap-2 align-items-center">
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

            <div class="container-fluid content-area">
                <!-- Folder Navigation -->
                <div class="card mb-4">
                    <div class="card-header bg-white">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">Folders</h5>
                            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#createFolderModal">
                                <i class="fas fa-plus me-1"></i> Create Folder
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 mb-4">
                            <?php foreach ($allFolders as $folder): ?>
                            <div class="col-md-3 col-sm-4 col-6">
                                <div class="folder-item" onclick="toggleSubfolders(<?php echo htmlspecialchars(json_encode(strtoupper($folder['name']))); ?>, this, <?php echo (int)$folder['id']; ?>, <?php echo htmlspecialchars(json_encode($folder['type'])); ?>)">
                                    <div class="folder-icon">
                                        <i class="fas fa-folder"></i>
                                    </div>
                                    <div class="fw-semibold"><?php echo htmlspecialchars(strtoupper($folder['name'])); ?></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        
                    </div>
                </div>
                
                <!-- Import Button -->
                <div class="text-center mb-4">
                    <button class="btn btn-secondary btn-lg" onclick="openImportModal()" id="importButton">
                        <i class="fas fa-upload me-2"></i>Import Files
                    </button>
                </div>
            </div>
            
            <!-- Imported Files Section -->
            <div class="card mb-4" id="importedFilesSection" style="display: none;">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Imported Files</h5>
                    <button class="btn btn-sm btn-primary" onclick="openImportModal()">
                        <i class="fas fa-upload me-1"></i>Import Files
                    </button>
                </div>
                <div class="card-body">
                    <div class="row g-3" id="importedFilesContainer">
                        <!-- Imported files will be displayed here -->
                    </div>
                </div>
            </div>
                <div class="card" id="dataSection" style="display: none;">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0" id="clubTitle"><?php 
                        // Get the club/organization name for the selected folder
                        $folderName = 'SELECT A FOLDER'; // Default
                        if ($selected_club_id && $selected_folder_type) {
                            try {
                                if ($selected_folder_type === 'club') {
                                    $stmt = $pdo->prepare("SELECT club_name FROM clubs WHERE id = ?");
                                    $stmt->execute([$selected_club_id]);
                                    $result = $stmt->fetch();
                                    if ($result) {
                                        $folderName = strtoupper($result['club_name']);
                                    }
                                } else if ($selected_folder_type === 'organization') {
                                    $stmt = $pdo->prepare("SELECT org_name FROM organizations WHERE id = ?");
                                    $stmt->execute([$selected_club_id]);
                                    $result = $stmt->fetch();
                                    if ($result) {
                                        $folderName = strtoupper($result['org_name']);
                                    }
                                }
                            } catch (PDOException $e) {
                                // Handle error silently
                            }
                        }
                        echo htmlspecialchars($folderName);
                        ?></h5>
                        <button class="btn btn-primary btn-sm" onclick="downloadCurrentFile()">
                            <i class="fas fa-download me-2"></i>Download File
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <button class="btn btn-primary" onclick="openAddMemberModal()">
                                <i class="fas fa-plus me-2"></i>ADD MEMBER
                            </button>
                            <div class="position-relative" style="width: 300px;">
                                <i class="fas fa-search position-absolute" style="left: 15px; top: 50%; transform: translateY(-50%); color: #6c757d;"></i>
                                <input type="text" class="form-control ps-5" placeholder="Search..." id="searchInput" onkeyup="filterTable()">
                            </div>
                        </div>
                        
                        <!-- Data Table -->
                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th>Student Name</th>
                                        <th>Course</th>
                                        <th>Year Level & Section</th>
                                        <th>Email</th>
                                        <th>Semester</th>
                                        <th>
                                            Control No.
                                            <button class="btn btn-sm btn-primary ms-2" id="saveAllControlNos" style="display: none;">
                                                Save All
                                            </button>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody id="tableBody">
                                    <!-- Data will be loaded here dynamically -->
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Loading indicator -->
                        <div id="loadingIndicator" class="text-center py-5" style="display: none;">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Loading data...</p>
                        </div>
                        
                        <!-- No data message -->
                        <div id="noDataMessage" class="text-center py-5" style="display: none;">
                            <i class="fas fa-file-alt fa-3x text-muted mb-3"></i>
                            <h5>No data available</h5>
                            <p class="text-muted">No data found for the selected file</p>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- Add Member Modal -->
<div class="modal fade" id="addMemberModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Member</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="addMemberForm">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="firstName" class="form-label">First Name</label>
                            <input type="text" class="form-control" id="firstName" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="middleName" class="form-label">Middle Name</label>
                            <input type="text" class="form-control" id="middleName">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="lastName" class="form-label">Last Name</label>
                            <input type="text" class="form-control" id="lastName" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="course" class="form-label">Course</label>
                        <select class="form-select" id="course" required>
                            <option value="">Select Course</option>
                            <option value="BSIT">BSIT</option>
                            <option value="BEED">BEED</option>
                            <option value="BSBA OM">BSBA OM</option>
                            <option value="BSBA FM">BSBA FM</option>
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="section" class="form-label">Year Level & Section</label>
                            <input type="text" class="form-control" id="section" placeholder="e.g., 1A, 2B" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="addMemberSemester" class="form-label">Semester</label>
                            <select class="form-select" id="addMemberSemester" required>
                                <option value="">Select Semester</option>
                                <option value="1st Semester 2025-2026">1st Semester 2025-2026</option>
                                <option value="2nd Semester 2025-2026">2nd Semester 2025-2026</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" class="form-control" id="email" placeholder="student@example.com" required>
                    </div>
                    <div class="mb-3">
                        <label for="controlNo" class="form-label">Control No.</label>
                        <input type="text" class="form-control" id="controlNo" required onkeypress="return event.charCode >= 48 && event.charCode <= 57">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Member</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Create Folder Modal -->
<div class="modal fade" id="createFolderModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create New Folder</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="createFolderForm">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="folderName" class="form-label">Folder Name</label>
                        <input type="text" class="form-control" id="folderName" required>
                    </div>
                    <div class="mb-3">
                        <label for="folderType" class="form-label">Folder Type</label>
                        <select class="form-select" id="folderType" required>
                            <option value="">Select Folder Type</option>
                            <option value="club">Club</option>
                            <option value="organization">Organization</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Folder</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Import Data</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="importForm">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="importFolder" class="form-label">Select Folder</label>
                        <select class="form-select" id="importFolder" name="folder" required>
                            <option value="">Select Folder</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="importSemester" class="form-label">File Title</label>
                        <input type="text" class="form-control" id="importSemester" name="semester" placeholder="Enter file title (e.g., 1st Semester 2025-2026)" required>
                    </div>
                    <div class="mb-3">
                        <label for="excelFile" class="form-label">Upload CSV/Excel File</label>
                        <input type="file" class="form-control" id="excelFile" name="excelFile" accept=".csv,.xls,.xlsx,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                        <div class="form-text">CSV format: Student Name, Course, Year Level & Section, Email, Semester, Control No. Excel format: Same as CSV (requires PhpSpreadsheet library)</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Import Data</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    console.log('Admin LEDGER JavaScript loading...');
    let selectedFolder = null;
    let selectedFolderId = null;
    let selectedFolderType = null;
    isFolderOpen = false;  // Track folder open state
    isFileOpen = false;    // Track file open state
    isDataDisplayed = false; // Track if data is currently displayed

    function toggleSubfolders(folderName, element, folderId, folderType) {
        console.log('toggleSubfolders function defined and called:', folderName, folderId, folderType);
        // Check if clicking the same folder
        if (selectedFolderId === folderId && isFolderOpen) {
            // Close the folder and hide imported files
            document.getElementById('importedFilesSection').style.display = 'none';
            isFolderOpen = false;
            
            // Also close the data section if it's open
            document.getElementById('dataSection').style.display = 'none';
            isFileOpen = false;
            isDataDisplayed = false; // Reset data display state
            
            // Clear the imported files container
            const importedFilesContainer = document.getElementById('importedFilesContainer');
            if (importedFilesContainer) {
                importedFilesContainer.innerHTML = '';
            }
            
            // Reset the selected folder variables
            selectedFolder = null;
            selectedFolderId = null;
            selectedFolderType = null;
            
            // Reset the club title
            const clubTitle = document.getElementById('clubTitle');
            if (clubTitle) {
                clubTitle.textContent = 'SELECT A FOLDER';
            }
            
            // Remove selection styling
            element.classList.remove('selected');
            element.querySelector('.folder-icon').classList.remove('selected');
            return;
        }
        
        // If clicking a different folder, close any open data display first
        if (isDataDisplayed) {
            document.getElementById('dataSection').style.display = 'none';
            isFileOpen = false;
            isDataDisplayed = false;
        }
        
        // Store the selected folder info for import functionality
        selectedFolder = folderName;
        selectedFolderId = folderId;
        selectedFolderType = folderType;
        isFolderOpen = true;
        
        // Highlight selected folder
        document.querySelectorAll('.folder-item').forEach(item => {
            item.classList.remove('selected');
            item.querySelector('.folder-icon').classList.remove('selected');
        });
        
        element.classList.add('selected');
        element.querySelector('.folder-icon').classList.add('selected');
        
        // Update the club title to show the correct folder name immediately
        const clubTitle = document.getElementById('clubTitle');
        if (clubTitle) {
            clubTitle.textContent = folderName;
        }
        
        // Display any existing imported files for this folder
        displayExistingImportedFiles(folderId, folderType);
    }
    
    function toggleData(semester, element) {
        // Function removed as subfolders are no longer used
    }
    
    // Simulate file selection to display data
    function selectFile(fileId) {
        if (!selectedFolderId) {
            alert('Please select a folder first.');
            return;
        }
        
        // Show the data section
        document.getElementById('dataSection').style.display = 'block';
        // Load the data for this import
        loadImportData(fileId);
        // Update URL to reflect the selected import
        const url = new URL(window.location);
        url.searchParams.set('club_id', selectedFolderId);
        url.searchParams.set('import_id', fileId);
        window.history.replaceState({}, '', url);
        isFileOpen = true;
        isDataDisplayed = true; // Mark that data is now displayed
    }
    
    function openAddMemberModal() {
        if (!selectedFolder) {
            alert('Please select a folder first.');
            return;
        }
        const modal = new bootstrap.Modal(document.getElementById('addMemberModal'));
        modal.show();
    }
    
    function toggleSelectAll() {
        // Function removed as checkboxes are no longer used
    }
    
    // Add event listener for individual control number updates
    document.addEventListener('change', function(e) {
        if (e.target.classList.contains('control-no-input')) {
            // Check if the input is readonly (auto-generated control number)
            if (e.target.hasAttribute('readonly')) {
                return; // Don't update readonly fields
            }
            
            const importId = document.getElementById('fileFilter').value;
            const rowIndex = e.target.getAttribute('data-row-index');
            const controlNo = e.target.value;
            
            if (importId && rowIndex !== null) {
                // Send AJAX request to update control number
                fetch('update_control_no.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        'import_id': importId,
                        'row_index': rowIndex,
                        'control_no': controlNo
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (!data.success) {
                        console.error('Error updating control number:', data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                });
            }
        }
    });

    document.getElementById('addMemberForm').addEventListener('submit', function(e) {
        e.preventDefault();
        
        // Get form values
        const firstName = document.getElementById('firstName').value.trim();
        const middleName = document.getElementById('middleName').value.trim();
        const lastName = document.getElementById('lastName').value.trim();
        const course = document.getElementById('course').value;
        const section = document.getElementById('section').value.trim();
        const semester = document.getElementById('addMemberSemester').value;
        const email = document.getElementById('email').value.trim();
        const controlNo = document.getElementById('controlNo').value.trim();
        
        // Validate required fields
        if (!firstName || !lastName || !course || !section || !semester || !email || !controlNo) {
            alert('Please fill in all required fields.');
            return;
        }
        
        // Validate email format
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailRegex.test(email)) {
            alert('Please enter a valid email address.');
            return;
        }
        
        // Combine name parts
        let studentName = firstName;
        if (middleName) {
            studentName += ' ' + middleName;
        }
        studentName += ' ' + lastName;
        
        // Get the current import ID from URL if available
        const urlParams = new URLSearchParams(window.location.search);
        const importId = urlParams.get('import_id');
        
        if (!importId) {
            alert('No import file selected. Please select an import file first.');
            return;
        }
        
        // Create FormData object to send data
        const formData = new FormData();
        formData.append('import_id', importId);
        formData.append('student_name', studentName);
        formData.append('course', course);
        formData.append('year_level_section', section);
        formData.append('semester', semester);
        formData.append('control_no', controlNo);
        formData.append('email', email);
        
        // Show loading state
        const submitButton = this.querySelector('button[type="submit"]');
        const originalText = submitButton.innerHTML;
        submitButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Adding...';
        submitButton.disabled = true;
        
        // Send AJAX request to add member
        fetch('../processing/add_member.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Add the new member to the table immediately
                const tableBody = document.getElementById('tableBody');
                const newRow = document.createElement('tr');
                
                // Get the current import ID from URL
                const urlParams = new URLSearchParams(window.location.search);
                const importId = urlParams.get('import_id');
                
                // Create the row with proper input field for control number
                newRow.innerHTML = `
                    <td>${studentName}</td>
                    <td>${course}</td>
                    <td>${section}</td>
                    <td>${email}</td>
                    <td>${semester}</td>
                    <td>
                        <input type="text" 
                               class="form-control form-control-sm control-no-input" 
                               value="${controlNo}" 
                               data-import-id="${importId}"
                               data-row-index="" 
                               placeholder="Enter control no"
                               style="width: 120px;"
                               ${controlNo && controlNo.startsWith('PAY-') ? 'readonly' : ''}
                               onkeypress="return event.charCode >= 48 && event.charCode <= 57">
                    </td>
                `;
                tableBody.appendChild(newRow);
                
                // Close the modal
                const modal = bootstrap.Modal.getInstance(document.getElementById('addMemberModal'));
                modal.hide();
                
                // Reset the form
                document.getElementById('addMemberForm').reset();
                
                // Show success message
                alert('Member added successfully!');
            } else {
                alert('Error adding member: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('An error occurred while adding the member.');
        })
        .finally(() => {
            // Restore button
            submitButton.innerHTML = originalText;
            submitButton.disabled = false;
        });
    });
    
    // Handle Create Folder Form Submission
    document.getElementById('createFolderForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const folderName = document.getElementById('folderName').value;
        const folderType = document.getElementById('folderType').value;
        
        if (folderName && folderType) {
            // Create FormData object to send data
            const formData = new FormData();
            formData.append('folderName', folderName);
            formData.append('folderType', folderType);
            
            // Make AJAX request to create folder in database
            fetch('../processing/create_folder.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Show success message
                    alert(data.message);
                    
                    // Dynamically add the new folder to the UI with the correct ID
                    addNewFolderToUI(folderName, folderType, data.id);
                    
                    // Close the modal
                    const modal = bootstrap.Modal.getInstance(document.getElementById('createFolderModal'));
                    modal.hide();
                    
                    // Reset the form
                    document.getElementById('createFolderForm').reset();
                } else {
                    // Show error message
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while creating the folder.');
            });
        }
    });
    
    // Function to add new folder to the UI
    function addNewFolderToUI(folderName, folderType, folderId) {
        // Create folder element
        const folderContainer = document.createElement('div');
        folderContainer.className = 'col-md-3 col-sm-4 col-6';
        
        // Format the folder name for display (uppercase)
        const displayName = folderName.toUpperCase();
        
        // Create the folder HTML
        folderContainer.innerHTML = `
            <div class="folder-item" onclick="toggleSubfolders(${JSON.stringify(displayName)}, this, ${folderId}, ${JSON.stringify(folderType)})">
                <div class="folder-icon">
                    <i class="fas fa-folder"></i>
                </div>
                <div class="fw-semibold">${displayName}</div>
            </div>
        `;
        
        // Add to the folder list (before the semester section)
        const folderList = document.querySelector('.card-body > .row');
        if (folderList) {
            folderList.appendChild(folderContainer);
        }
    }
    
    // Function to display existing imported files for a folder
    function displayExistingImportedFiles(folderId, folderType) {
        // Clear existing files
        const importedFilesContainer = document.getElementById('importedFilesContainer');
        if (importedFilesContainer) {
            importedFilesContainer.innerHTML = '';
        }
        
        // Show the imported files section
        const importedFilesSection = document.getElementById('importedFilesSection');
        if (importedFilesSection) {
            importedFilesSection.style.display = 'block';
        }
        
        // Hide the data section when switching folders
        document.getElementById('dataSection').style.display = 'none';
        isFileOpen = false;
        isDataDisplayed = false;
        
        // Store the currently selected folder ID and type for reference
        window.currentSelectedFolderId = folderId;
        window.currentSelectedFolderType = folderType;
        
        // Fetch files from server for the specific folder
        fetch(`get_imported_files.php?folder_id=${folderId}&folder_type=${folderType}`)
            .then(response => response.json())
            .then(data => {
                if (data.success && data.files && data.files.length > 0) {
                    // Clear container
                    if (importedFilesContainer) {
                        importedFilesContainer.innerHTML = '';
                    }
                    
                    // Display each file
                    data.files.forEach(file => {
                        displayImportedFileFromServer(file);
                    });
                } else {
                    // Show no files message
                    if (importedFilesContainer) {
                        importedFilesContainer.innerHTML = `
                            <div class="col-12">
                                <div class="text-center py-5">
                                    <i class="fas fa-file-alt fa-3x text-muted mb-3"></i>
                                    <h5>No imported files yet</h5>
                                    <p class="text-muted">Import files using the "Import Files" button to see them here</p>
                                    <button class="btn btn-primary mt-3" onclick="openImportModal()">
                                        <i class="fas fa-upload me-1"></i>Import Files
                                    </button>
                                </div>
                            </div>
                        `;
                    }
                }
            })
            .catch(error => {
                console.error('Error fetching imported files:', error);
                // Show error message
                if (importedFilesContainer) {
                    importedFilesContainer.innerHTML = `
                        <div class="col-12">
                            <div class="text-center py-5">
                                <i class="fas fa-exclamation-circle fa-3x text-muted mb-3"></i>
                                <h5>Error loading files</h5>
                                <p class="text-muted">Unable to load imported files. Please try again.</p>
                            </div>
                        </div>
                    `;
                }
            });
    }
    
    // Function to display an imported file from server data
    function displayImportedFileFromServer(fileInfo) {
        const importedFilesSection = document.getElementById('importedFilesSection');
        const importedFilesContainer = document.getElementById('importedFilesContainer');
        
        if (importedFilesSection && importedFilesContainer) {
            // Show the section
            importedFilesSection.style.display = 'block';
            
            // Create file icon element
            const colDiv = document.createElement('div');
            colDiv.className = 'col-md-3 col-sm-4 col-6';
            
            const fileDiv = document.createElement('div');
            fileDiv.className = 'folder-item position-relative';
            fileDiv.style.cursor = 'pointer';
            
            // Add delete button
            const deleteBtn = document.createElement('button');
            deleteBtn.className = 'btn btn-danger btn-sm position-absolute top-0 end-0 m-1';
            deleteBtn.innerHTML = '<i class="fas fa-times"></i>';
            deleteBtn.title = 'Delete File';
            deleteBtn.onclick = function(e) {
                e.stopPropagation();
                confirmDeleteFile(fileInfo.id, fileInfo.semester || fileInfo.file_name);
            };
            
            fileDiv.onclick = function() {
                // Load data when file icon is clicked
                if (selectedFolderId) {
                    // Show the data section
                    document.getElementById('dataSection').style.display = 'block';
                    // Load the data for this import
                    loadImportData(fileInfo.id);
                    // Update URL to reflect the selected import
                    const url = new URL(window.location);
                    url.searchParams.set('club_id', selectedFolderId);
                    url.searchParams.set('import_id', fileInfo.id);
                    window.history.replaceState({}, '', url);
                    isFileOpen = true;
                    isDataDisplayed = true; // Mark that data is now displayed
                }
            };
            
            const iconDiv = document.createElement('div');
            iconDiv.className = 'folder-icon';
            iconDiv.innerHTML = fileInfo.file_type === 'csv' ? 
                '<i class="fas fa-file-csv text-primary"></i>' : 
                '<i class="fas fa-file-excel text-success"></i>';
            
            const nameDiv = document.createElement('div');
            nameDiv.className = 'fw-semibold';
            nameDiv.textContent = fileInfo.semester || fileInfo.file_name;
            
            const recordDiv = document.createElement('div');
            recordDiv.className = 'text-muted small';
            // Use recordCount if available, otherwise use records_imported
            const recordCount = fileInfo.recordCount !== undefined ? fileInfo.recordCount : fileInfo.records_imported;
            recordDiv.textContent = recordCount + ' records';
            
            fileDiv.appendChild(deleteBtn);
            fileDiv.appendChild(iconDiv);
            fileDiv.appendChild(nameDiv);
            fileDiv.appendChild(recordDiv);
            colDiv.appendChild(fileDiv);
            
            // Add to the container
            importedFilesContainer.appendChild(colDiv);
        }
    }

    // Function to display an imported file as an icon
    function displayImportedFile(fileInfo) {
        // Only display files for the currently selected folder
        if (!window.currentSelectedFolderId || window.currentSelectedFolderId != selectedFolderId) {
            return;
        }
        
        const importedFilesSection = document.getElementById('importedFilesSection');
        const importedFilesContainer = document.getElementById('importedFilesContainer');
        
        if (importedFilesSection && importedFilesContainer) {
            // Show the section
            importedFilesSection.style.display = 'block';
            
            // Clear the "no files" message if it exists
            if (importedFilesContainer.querySelector('.col-12')) {
                importedFilesContainer.innerHTML = '';
            }
            
            // Create file icon element
            const colDiv = document.createElement('div');
            colDiv.className = 'col-md-3 col-sm-4 col-6';
            
            const fileDiv = document.createElement('div');
            fileDiv.className = 'folder-item position-relative';
            fileDiv.style.cursor = 'pointer';
            
            // Add delete button
            const deleteBtn = document.createElement('button');
            deleteBtn.className = 'btn btn-danger btn-sm position-absolute top-0 end-0 m-1';
            deleteBtn.innerHTML = '<i class="fas fa-times"></i>';
            deleteBtn.title = 'Delete File';
            deleteBtn.onclick = function(e) {
                e.stopPropagation();
                confirmDeleteFile(fileInfo.id, fileInfo.semester);
            };
            
            fileDiv.onclick = function() {
                // Load data when file icon is clicked
                if (selectedFolderId) {
                    // Show the data section
                    document.getElementById('dataSection').style.display = 'block';
                    // Load the data for this import
                    loadImportData(fileInfo.id);
                    // Update URL to reflect the selected import
                    const url = new URL(window.location);
                    url.searchParams.set('club_id', selectedFolderId);
                    url.searchParams.set('import_id', fileInfo.id);
                    window.history.replaceState({}, '', url);
                    isFileOpen = true;
                    isDataDisplayed = true; // Mark that data is now displayed
                }
            };
            
            const iconDiv = document.createElement('div');
            iconDiv.className = 'folder-icon';
            iconDiv.innerHTML = fileInfo.type === 'csv' ? 
                '<i class="fas fa-file-csv text-primary"></i>' : 
                '<i class="fas fa-file-excel text-success"></i>';
            
            const nameDiv = document.createElement('div');
            nameDiv.className = 'fw-semibold';
            nameDiv.textContent = fileInfo.semester;
            
            const recordDiv = document.createElement('div');
            recordDiv.className = 'text-muted small';
            // Use recordCount if available, otherwise use records_imported
            const recordCount = fileInfo.recordCount !== undefined ? fileInfo.recordCount : fileInfo.records_imported;
            recordDiv.textContent = recordCount + ' records';
            
            fileDiv.appendChild(deleteBtn);
            fileDiv.appendChild(iconDiv);
            fileDiv.appendChild(nameDiv);
            fileDiv.appendChild(recordDiv);
            colDiv.appendChild(fileDiv);
            
            // Add to the container
            importedFilesContainer.appendChild(colDiv);
        }
    }
    
    // Function to open import modal
    function openImportModal() {
        console.log('openImportModal function defined and called');
        try {
            // Clear previous selections
            const importFolder = document.getElementById('importFolder');
            const importSemester = document.getElementById('importSemester');
            const excelFile = document.getElementById('excelFile');
            
            if (importFolder) importFolder.value = '';
            if (importSemester) importSemester.value = '';
            if (excelFile) excelFile.value = '';
            
            // Populate folder dropdown
            const folderSelect = document.getElementById('importFolder');
            if (!folderSelect) {
                alert('Error: Import folder element not found');
                return;
            }
            
            folderSelect.innerHTML = '<option value="">Select Folder</option>';
            
            // Add all folders to dropdown
            const folders = [
                <?php foreach ($allFolders as $folder): ?>
                { id: <?php echo (int)$folder['id']; ?>, name: <?php echo json_encode(strtoupper($folder['name'])); ?>, type: <?php echo json_encode($folder['type']); ?> },
                <?php endforeach; ?>
            ];
            
            folders.forEach(function(folder) {
                const option = document.createElement('option');
                option.value = folder.id + ':' + folder.type;
                option.textContent = folder.name;
                folderSelect.appendChild(option);
            });
            
            // Show the modal
            const modalElement = document.getElementById('importModal');
            if (!modalElement) {
                alert('Error: Import modal not found');
                return;
            }
            
            const modal = new bootstrap.Modal(modalElement);
            modal.show();
        } catch (error) {
            console.error('Error opening import modal:', error);
            alert('Error opening import modal. Please try again.');
        }
    }
    
    // Handle Import Form Submission
    document.getElementById('importForm').addEventListener('submit', function(e) {
        e.preventDefault();
        
        const folderElement = document.getElementById('importFolder');
        const semesterElement = document.getElementById('importSemester');
        
        // Semester element check
        if (!semesterElement) {
            console.log('Semester element NOT FOUND!');
            alert('System error: Semester element not found');
            return;
        }
        
        // Parse folder selection (format: "id:type")
        const folderValue = folderElement ? folderElement.value : '';
        let folderId = '';
        let folderType = '';
        if (folderValue) {
            const parts = folderValue.split(':');
            if (parts.length === 2) {
                folderId = parts[0];
                folderType = parts[1];
            }
        }
        
        // Update the selected folder info
        selectedFolderId = folderId;
        selectedFolderType = folderType;
        const semester = semesterElement ? semesterElement.value : '';
        const fileInput = document.getElementById('excelFile');
        
        // Debug: Log values being checked
        console.log('Checking values:', {folderId, folderType, semester});
        
        if (!folderId || !folderType) {
            alert('Please select a folder.');
            return;
        }
        
        if (!semester) {
            alert('Please select a semester.');
            return;
        }
        
        if (!fileInput.files[0]) {
            alert('Please select a file to import.');
            return;
        }
        
        // Create FormData object to send data
        const formData = new FormData();
        formData.append('folderId', folderId);
        formData.append('folderType', folderType);
        formData.append('semester', semester);
        formData.append('excelFile', fileInput.files[0]);
        
        // Debug: Log FormData contents
        console.log('FormData contents:');
        for (let pair of formData.entries()) {
            console.log(pair[0] + ': ' + pair[1]);
        }
        
        // Show loading message
        const submitButton = document.querySelector('#importForm button[type="submit"]');
        const originalText = submitButton.innerHTML;
        submitButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Importing...';
        submitButton.disabled = true;
        
        // Make AJAX request to import data
        console.log('Sending AJAX request to import_ledger.php');
        fetch('../processing/import_ledger.php', {
            method: 'POST',
            body: formData
        })
        .then(response => {
            console.log('Received response from server:', response);
            return response.json();
        })
        .then(data => {
            console.log('Parsed JSON data:', data);
            if (data.success) {
                alert(data.message);
                
                // Close the modal
                const modal = bootstrap.Modal.getInstance(document.getElementById('importModal'));
                modal.hide();
                
                // Display imported files as icons only if the selected folder matches
                if (data.fileInfo && selectedFolderId) {
                    displayImportedFile(data.fileInfo);
                }
                
                // Also refresh the imported files display for the current folder
                if (window.currentSelectedFolderId && window.currentSelectedFolderType) {
                    displayExistingImportedFiles(window.currentSelectedFolderId, window.currentSelectedFolderType);
                }
            } else {
                alert('Error: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('An error occurred while importing the data.');
        })
        .finally(() => {
            // Restore button
            submitButton.innerHTML = originalText;
            submitButton.disabled = false;
        });
    });
    
    // Add this new function for delete confirmation
    function confirmDeleteFile(fileId, fileName) {
        if (confirm(`Are you sure you want to delete the file "${fileName}"? This action cannot be undone.`)) {
            // Proceed with deletion
            deleteFile(fileId);
        }
    }

    // Add this new function to handle file deletion
    function deleteFile(fileId) {
        fetch(`delete_imported_file.php?id=${fileId}`, {
            method: 'DELETE'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Refresh the imported files display
                if (window.currentSelectedFolderId && window.currentSelectedFolderType) {
                    displayExistingImportedFiles(window.currentSelectedFolderId, window.currentSelectedFolderType);
                }
                alert('File deleted successfully.');
            } else {
                alert('Error deleting file: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('An error occurred while deleting the file.');
        });
    }

    // Function to load and display data for the selected import
    function loadImportData(importId) {
        // Show loading indicator
        document.getElementById('loadingIndicator').style.display = 'block';
        document.getElementById('noDataMessage').style.display = 'none';
        document.getElementById('tableBody').innerHTML = '';
        
        // Fetch data from server
        fetch(`get_import_data.php?import_id=${importId}`)
        .then(response => response.json())
        .then(data => {
            // Hide loading indicator
            document.getElementById('loadingIndicator').style.display = 'none';
            
            if (data.success && data.data && data.data.length > 0) {
                // Display data in table
                const tableBody = document.getElementById('tableBody');
                tableBody.innerHTML = '';
                
                data.data.forEach((row, index) => {
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td>${row.student_name || ''}</td>
                        <td>${row.course || ''}</td>
                        <td>${row.year_level_section || ''}</td>
                        <td>${row.email || ''}</td>
                        <td>${row.semester || ''}</td>
                        <td>
                            <input type="text" 
                                   class="form-control form-control-sm control-no-input" 
                                   value="${row.control_no || ''}" 
                                   data-import-id="${importId}"
                                   data-row-index="${index}"
                                   placeholder="Enter control no"
                                   style="width: 120px;"
                                   ${row.control_no && row.control_no.startsWith('PAY-') ? 'readonly' : ''}
                                   onkeypress="return event.charCode >= 48 && event.charCode <= 57">
                        </td>
                    `;
                    tableBody.appendChild(tr);
                });
                
                // Show the save all button
                document.getElementById('saveAllControlNos').style.display = 'inline-block';
                document.getElementById('saveAllControlNos').setAttribute('data-import-id', importId);
                
                // Add event listener to save all button
                document.getElementById('saveAllControlNos').onclick = function() {
                    saveAllControlNumbers(importId);
                };
            } else {
                // Show no data message
                document.getElementById('noDataMessage').style.display = 'block';
                // Hide the save all button
                document.getElementById('saveAllControlNos').style.display = 'none';
            }
        })
        .catch(error => {
            console.error('Error loading data:', error);
            // Hide loading indicator and show error
            document.getElementById('loadingIndicator').style.display = 'none';
            document.getElementById('noDataMessage').style.display = 'block';
            // Hide the save all button
            document.getElementById('saveAllControlNos').style.display = 'none';
        });
    }
    
    // Function to save all control numbers
    function saveAllControlNumbers(importId) {
        // Get all control number inputs
        const controlNoInputs = document.querySelectorAll('.control-no-input');
        const controlNumbers = [];
        
        controlNoInputs.forEach((input, index) => {
            // Skip readonly fields (auto-generated control numbers)
            if (!input.hasAttribute('readonly')) {
                controlNumbers.push({
                    row_index: index,
                    control_no: input.value
                });
            }
        });
        
        // Send AJAX request to update all control numbers
        fetch('update_all_control_nos.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                import_id: importId,
                control_numbers: controlNumbers
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('All control numbers saved successfully!');
            } else {
                alert('Error saving control numbers: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('An error occurred while saving the control numbers.');
        });
    }

    // Function to filter table based on search input
    function filterTable() {
        const input = document.getElementById('searchInput');
        const filter = input.value.toUpperCase();
        const table = document.querySelector('.table'); // Use querySelector to get the table
        const tr = table.getElementsByTagName('tr');
        
        for (let i = 0; i < tr.length; i++) {
            const td = tr[i].getElementsByTagName('td');
            let found = false;
            
            for (let j = 0; j < td.length; j++) {
                if (td[j]) {
                    const txtValue = td[j].textContent || td[j].innerText;
                    if (txtValue.toUpperCase().indexOf(filter) > -1) {
                        found = true;
                        break;
                    }
                }
            }
            
            tr[i].style.display = found ? '' : 'none';
        }
    }

    // Function to download current file (placeholder)
    function downloadCurrentFile() {
        alert('Download functionality would be implemented here.');
    }

    // Load data when the page loads if import_id is present
    document.addEventListener('DOMContentLoaded', function() {
        // Check if we have an import_id in the URL
        const urlParams = new URLSearchParams(window.location.search);
        const importId = urlParams.get('import_id');
        
        if (importId) {
            loadImportData(importId);
            // Mark that data is displayed
            isDataDisplayed = true;
        } else {
            // Hide the data section by default if no import_id
            document.getElementById('dataSection').style.display = 'none';
            isDataDisplayed = false;
        }
    });
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>