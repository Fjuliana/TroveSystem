<?php
session_start();
require_once '../config/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

$admin_name = $_SESSION['name'] ?? 'Admin User';

try {
    $stmt = $pdo->prepare("SELECT profile_photo FROM admins WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $admin_profile_photo = $stmt->fetchColumn() ?: 'uploads/profile_photos/default_admin.png';
} catch (PDOException $e) {
    $admin_profile_photo = 'uploads/profile_photos/default_admin.png';
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Process club capacities and fees
        if (isset($_POST['club_data'])) {
            foreach ($_POST['club_data'] as $club_id => $data) {
                $members_limit = !empty($data['members_limit']) ? (int)$data['members_limit'] : null;
                $fee_amount = !empty($data['fee_amount']) ? (float)$data['fee_amount'] : 0;
                
                $stmt = $pdo->prepare("UPDATE clubs SET members_limit = ?, fee_amount = ? WHERE id = ?");
                $stmt->execute([$members_limit, $fee_amount, $club_id]);
            }
        }
        
        // Process organization capacities and fees
        if (isset($_POST['org_data'])) {
            foreach ($_POST['org_data'] as $org_id => $data) {
                $fee_amount = !empty($data['fee_amount']) ? (float)$data['fee_amount'] : 0;
                
                $stmt = $pdo->prepare("UPDATE organizations SET fee_amount = ? WHERE id = ?");
                $stmt->execute([$fee_amount, $org_id]);
            }
        }
        
        $success_message = "Settings saved successfully!";
    } catch (PDOException $e) {
        $error_message = "Error saving settings: " . $e->getMessage();
    }
}

// Fetch clubs with their current capacities and fees
try {
    $stmt = $pdo->prepare("SELECT id, club_name, members_limit, fee_amount FROM clubs WHERE is_archived = 0 ORDER BY club_name");
    $stmt->execute();
    $clubs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $clubs = [];
}

// Fetch organizations with their current fees
try {
    $stmt = $pdo->prepare("SELECT id, org_name, fee_amount FROM organizations WHERE is_archived = 0 ORDER BY org_name");
    $stmt->execute();
    $organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $organizations = [];
}

// Define accent colors for consistent styling
$accentColors = [
    'English Club' => '#f472b6',
    'SamFilko Club' => '#60a5fa',
    'Sci-Math Club' => '#34d399',
    'Sports Club' => '#f87171',
    'PADC' => '#8b5cf6',
    'LSC' => '#06b6d4',
    'SSG' => '#ef4444',
    'YES' => '#10b981',
    'YMO' => '#f59e0b',
    'JOES' => '#ec4899',
    'JFMS' => '#6366f1'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Capacity & Fee Settings - TROVE</title>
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
            background: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .sidebar {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            min-height: 100vh;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.1);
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
            background-color: rgba(255, 255, 255, 0.15);
            color: white;
            transform: translateX(4px);
        }

        .capacity-card {
            border: none;
            border-radius: 18px;
            box-shadow: 0 15px 45px rgba(15, 23, 42, 0.12);
            padding: 24px;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        main {
            height: 100vh;
            overflow-y: auto;
        }
        
        .main-content {
            flex: 1;
            overflow-y: auto;
            padding: 20px;
        }

        .capacity-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 20px 55px rgba(15, 23, 42, 0.15);
        }

        .capacity-input {
            max-width: 120px;
            text-align: center;
            font-weight: 600;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            border: none;
            padding: 12px 28px;
            font-weight: 600;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 25px rgba(79, 70, 229, 0.3);
        }
    </style>
</head>
<body>
<div class="container-fluid">
    <div class="row">
        <aside class="col-lg-2 col-md-3 sidebar p-4">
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
                    <a class="nav-link active" href="capacity-fee.php">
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

        <main class="col-lg-10 col-md-9 p-0">
            <div class="bg-white shadow-sm">
                <div class="container-fluid">
                    <div class="d-flex justify-content-between align-items-center py-3">
                        <div>
                            <h4 class="mb-0">Capacity & Fee Settings</h4>
                            <small class="text-muted">Adjust maximum membership counts for each organization</small>
                        </div>
                        <div class="d-flex align-items-center gap-3">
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

            <form method="POST">
                <div class="container-fluid py-4">
                    <?php if (isset($success_message)): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <?php echo htmlspecialchars($success_message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (isset($error_message)): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <?php echo htmlspecialchars($error_message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Clubs Section -->
                    <div class="row">
                        <div class="col-12">
                            <h4 class="mb-4">Clubs</h4>
                        </div>
                    </div>
                    <div class="row g-4">
                        <?php foreach ($clubs as $club): ?>
                            <div class="col-xl-6">
                                <div class="capacity-card h-100">
                                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
                                        <div>
                                            <span class="badge rounded-pill" style="background-color: <?php echo ($accentColors[$club['club_name']] ?? '#6c757d') ?>20; color: <?php echo ($accentColors[$club['club_name']] ?? '#6c757d'); ?>;">
                                                <?php echo strtoupper(substr($club['club_name'], 0, 3)); ?>
                                            </span>
                                            <h5 class="mt-2 mb-1"><?php echo htmlspecialchars($club['club_name']); ?></h5>
                                        </div>
                                        <div class="d-flex gap-3">
                                            <div>
                                                <label class="text-muted form-label mb-1 d-block text-start">Fee Amount</label>
                                                <input type="number" class="form-control fee-input" name="club_data[<?php echo $club['id']; ?>][fee_amount]" min="0" step="0.01" value="<?php echo number_format($club['fee_amount'], 2, '.', ''); ?>">
                                            </div>
                                            <div>
                                                <label class="text-muted form-label mb-1 d-block text-start">Members Limit</label>
                                                <input type="number" class="form-control capacity-input" name="club_data[<?php echo $club['id']; ?>][members_limit]" min="0" value="<?php echo $club['members_limit'] ?? ''; ?>">
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                <!-- Organizations Section -->
                <div class="row mt-5">
                    <div class="col-12">
                        <h4 class="mb-4">Organizations</h4>
                    </div>
                </div>

                <div class="row g-4">
                    <?php foreach ($organizations as $org): ?>
                        <div class="col-xl-6">
                            <div class="capacity-card h-100">
                                <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
                                    <div>
                                        <span class="badge rounded-pill" style="background-color: <?php echo ($accentColors[$org['org_name']] ?? '#6c757d') ?>20; color: <?php echo ($accentColors[$org['org_name']] ?? '#6c757d'); ?>;">
                                            <?php echo strtoupper(substr($org['org_name'], 0, 3)); ?>
                                        </span>
                                        <h5 class="mt-2 mb-1"><?php echo htmlspecialchars($org['org_name']); ?></h5>
                                    </div>
                                    <div>
                                        <label class="text-muted form-label mb-1 d-block text-start">Fee Amount</label>
                                        <input type="number" class="form-control fee-input" name="org_data[<?php echo $org['id']; ?>][fee_amount]" min="0" step="0.01" value="<?php echo number_format($org['fee_amount'], 2, '.', ''); ?>">
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="text-center mt-4">
                    <button class="btn btn-primary" type="submit">
                        <i class="fas fa-save me-2"></i>Save Changes
                    </button>
                </div>
            </div>
        </form>
            </div>
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

