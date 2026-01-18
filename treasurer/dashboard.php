<?php
require_once '../config/config.php';
require_once '../includes/session_security.php';

// Validate session and ensure user is a treasurer
validateSession('treasurer');

// Get treasurer info
$treasurer_name = $_SESSION['name'];
$treasurer_id = $_SESSION['user_id'];

// Get treasurer profile photo
try {
    $stmt = $pdo->prepare("SELECT profile_photo FROM treasurers WHERE id = ?");
    $stmt->execute([$treasurer_id]);
    $treasurer_profile_photo = $stmt->fetchColumn();
} catch(PDOException $e) {
    $treasurer_profile_photo = 'uploads/profile_photos/default_treasurer.png';
}

// Get dynamic statistics
try {
    // Get treasurer's club_id
    $stmt = $pdo->prepare("SELECT club_id FROM treasurers WHERE id = ?");
    $stmt->execute([$treasurer_id]);
    $club_id = $stmt->fetchColumn();
    
    // Total of Paid Students - members with control numbers in imported_data
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM imported_data idata
        JOIN import_history ih ON idata.import_id = ih.id
        WHERE ih.folder_id = ? AND ih.folder_type = 'club' AND idata.control_no IS NOT NULL AND idata.control_no != ''");
    $stmt->execute([$club_id]);
    $total_paid_students = $stmt->fetchColumn();
    
    // Total of Unpaid Students - members without control numbers in imported_data
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM imported_data idata
        JOIN import_history ih ON idata.import_id = ih.id
        WHERE ih.folder_id = ? AND ih.folder_type = 'club' AND (idata.control_no IS NULL OR idata.control_no = '')");
    $stmt->execute([$club_id]);
    $total_unpaid_students = $stmt->fetchColumn();
    
    // Total of Members - all members in the club (same as list_of_members.php)
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM imported_data idata
        JOIN import_history ih ON idata.import_id = ih.id
        WHERE ih.folder_id = ? AND ih.folder_type = 'club'");
    $stmt->execute([$club_id]);
    $total_members = $stmt->fetchColumn();
    
    // Pending Approval - transactions pending approval
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM transactions t 
        WHERE t.club_id = ? AND t.status = 'pending' AND t.transaction_type = 'club'");
    $stmt->execute([$club_id]);
    $pending_approvals = $stmt->fetchColumn();
    
    // Total Funds Collected - paid students multiplied by club fee amount
    // First get the club fee amount
    $stmt = $pdo->prepare("SELECT fee_amount FROM clubs WHERE id = ?");
    $stmt->execute([$club_id]);
    $club_fee = $stmt->fetchColumn();
    
    // Calculate total funds as paid students * club fee
    $total_funds = $total_paid_students * $club_fee;
    
    // Payment Compliance by Department - dynamic data
    $department_stats = [];
    try {
        // Get department statistics for this club
        $stmt = $pdo->prepare("
            SELECT 
                idata.course,
                COUNT(*) as total_students,
                SUM(CASE WHEN idata.control_no IS NOT NULL AND idata.control_no != '' THEN 1 ELSE 0 END) as paid_students
            FROM imported_data idata
            JOIN import_history ih ON idata.import_id = ih.id
            WHERE ih.folder_id = ? AND ih.folder_type = 'club'
            GROUP BY idata.course
            ORDER BY idata.course
        ");
        $stmt->execute([$club_id]);
        $department_stats = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        $department_stats = [];
    }
    
    // Get recent paid members - members with control numbers (paid students)
    $recent_paid_members = [];
    try {
        $stmt = $pdo->prepare("
            SELECT DISTINCT
                idata.student_name,
                idata.control_no,
                COALESCE(t.submitted_at, idata.created_at) as payment_date,
                COALESCE(t.amount, c.fee_amount) as amount
            FROM imported_data idata
            JOIN import_history ih ON idata.import_id = ih.id
            JOIN clubs c ON ih.folder_id = c.id
            LEFT JOIN students s ON idata.email = s.email
            LEFT JOIN transactions t ON s.id = t.student_id AND ih.folder_id = t.club_id AND t.status = 'approved'
            WHERE ih.folder_id = ? AND ih.folder_type = 'club' 
            AND idata.control_no IS NOT NULL AND idata.control_no != ''
            ORDER BY COALESCE(t.submitted_at, idata.created_at) DESC
            LIMIT 10
        ");
        $stmt->execute([$club_id]);
        $recent_paid_members = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        $recent_paid_members = [];
    }
    
} catch(PDOException $e) {
    // Fallback values if database queries fail
    $total_paid_students = 0;
    $total_unpaid_students = 0;
    $total_members = 0;
    $pending_approvals = 0;
    $total_funds = 0;
    $department_stats = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Treasurer Dashboard - Trove</title>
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
        
        .card-stats {
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border: none;
            transition: all 0.3s ease;
            animation: fadeInUp 0.5s ease-out;
        }
        
        .card-stats:hover {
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
            transition: transform 0.3s ease;
        }
        
        .card-stats:hover .feature-icon {
            transform: scale(1.1);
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
        
        .table-responsive {
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        
        .table th {
            background-color: var(--primary-color);
            color: white;
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .animate-on-scroll {
            opacity: 0;
            transform: translateY(30px);
            transition: opacity 0.6s ease, transform 0.6s ease;
        }
        
        .animate-on-scroll.visible {
            opacity: 1;
            transform: translateY(0);
        }
        
        @media (max-width: 992px) {
            .sidebar {
                min-height: auto;
            }
        }
        
        .stats-number {
            font-size: 2.5rem;
            font-weight: 700;
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 10px;
        }
        
        .progress-container {
            height: 10px;
            background-color: #e0e0e0;
            border-radius: 5px;
            overflow: hidden;
        }
        
        .progress-bar-custom {
            height: 100%;
            border-radius: 5px;
            background: linear-gradient(90deg, var(--primary-color), var(--secondary-color));
            transition: width 0.3s ease;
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
                    <a class="nav-link active" href="dashboard.php">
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
                    <a class="nav-link" href="settings.php">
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
                            <h4 class="mb-0">Dashboard</h4>
                            <div class="d-flex align-items-center">
                                <div class="dropdown">
                                    <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <img src="<?php echo isset($treasurer_profile_photo) ? htmlspecialchars($treasurer_profile_photo) : 'uploads/profile_photos/default_treasurer.png'; ?>" alt="Profile" class="rounded-circle me-2" width="30" height="30">
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="#"><i class="fas fa-user me-2"></i>Profile</a></li>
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
                <div class="container-fluid content-area">
                    <!-- Stats Cards - 2x2 Grid -->
                    <div class="row g-4 mb-4">
                        <!-- Card 1: Total of Paid Student (Top Left) -->
                        <div class="col-md-6">
                            <div class="card card-stats animate-on-scroll">
                                <div class="card-body">
                                    <div class="d-flex">
                                        <div class="feature-icon bg-success bg-opacity-10 text-success">
                                            <i class="fas fa-chart-pie"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h5 class="text-muted">Total of Paid Student</h5>
                                            <h3 class="fw-bold"><?php echo number_format($total_paid_students); ?></h3>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Card 2: Total of Unpaid Student (Top Right) -->
                        <div class="col-md-6">
                            <div class="card card-stats animate-on-scroll">
                                <div class="card-body">
                                    <div class="d-flex">
                                        <div class="feature-icon bg-warning bg-opacity-10 text-warning">
                                            <i class="fas fa-exclamation-circle"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h5 class="text-muted">Total of Unpaid Student</h5>
                                            <h3 class="fw-bold"><?php echo number_format($total_unpaid_students); ?></h3>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Card 3: Total of Members (Bottom Left) -->
                        <div class="col-md-4">
                            <div class="card card-stats animate-on-scroll">
                                <div class="card-body">
                                    <div class="d-flex">
                                        <div class="feature-icon bg-primary bg-opacity-10 text-primary">
                                            <i class="fas fa-users"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h5 class="text-muted">Total of Members</h5>
                                            <h3 class="fw-bold"><?php echo number_format($total_members); ?></h3>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Card 4: Pending Approval (Middle) -->
                        <div class="col-md-4">
                            <div class="card card-stats animate-on-scroll">
                                <div class="card-body">
                                    <div class="d-flex">
                                        <div class="feature-icon bg-warning bg-opacity-10 text-warning">
                                            <i class="fas fa-clock"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h5 class="text-muted">Pending Approval</h5>
                                            <h3 class="fw-bold"><?php echo number_format($pending_approvals); ?></h3>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Card 5: Total Funds Collected (Bottom Right) -->
                        <div class="col-md-4">
                            <div class="card card-stats animate-on-scroll">
                                <div class="card-body">
                                    <div class="d-flex">
                                        <div class="feature-icon bg-info bg-opacity-10 text-info">
                                            <i class="fas fa-money-bill-wave"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h5 class="text-muted">Total Funds Collected</h5>
                                            <h3 class="fw-bold">₱<?php echo number_format($total_funds, 2); ?></h3>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Payment Compliance by Department -->
                    <div class="row g-4 mb-4">
                        <div class="col-12">
                            <div class="card animate-on-scroll">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0">Payment Compliance by Department</h5>
                                </div>
                                <div class="card-body">
                                    <?php if (!empty($department_stats)): ?>
                                        <?php foreach ($department_stats as $dept): ?>
                                            <?php 
                                                $paid = (int)$dept['paid_students'];
                                                $total = (int)$dept['total_students'];
                                                $percentage = $total > 0 ? ($paid / $total) * 100 : 0;
                                            ?>
                                            <div class="mb-4">
                                                <div class="d-flex justify-content-between align-items-center mb-2">
                                                    <span class="fw-semibold"><?php echo htmlspecialchars($dept['course']); ?></span>
                                                    <span class="text-muted"><?php echo $paid; ?> / <?php echo $total; ?> Paid</span>
                                                </div>
                                                <div class="progress-container">
                                                    <div class="progress-bar-custom" style="width: <?php echo $percentage; ?>%;"></div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <p class="text-muted">No department data available.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Recent Payments -->
                    <div class="row g-4">
                        <div class="col-12">
                            <div class="card animate-on-scroll">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0">Recent Payments</h5>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>DATE</th>
                                                    <th>NAME</th>
                                                    <th>AMOUNT</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (!empty($recent_paid_members)): ?>
                                                    <?php foreach ($recent_paid_members as $member): ?>
                                                        <tr>
                                                            <td><?php echo isset($member['payment_date']) ? date('M j', strtotime($member['payment_date'])) : 'N/A'; ?></td>
                                                            <td><strong><?php echo htmlspecialchars($member['student_name']); ?></strong></td>
                                                            <td>₱<?php echo isset($member['amount']) ? number_format($member['amount'], 2) : '0.00'; ?></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <tr>
                                                        <td colspan="3" class="text-center text-muted">No recent payments found</td>
                                                    </tr>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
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
        // Animation on scroll
        document.addEventListener('DOMContentLoaded', function() {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('visible');
                    }
                });
            }, {
                threshold: 0.1
            });
            
            document.querySelectorAll('.animate-on-scroll').forEach(el => {
                observer.observe(el);
            });
        });
    </script>
    <?php outputSessionSecurityScript(); ?>
</body>
</html>