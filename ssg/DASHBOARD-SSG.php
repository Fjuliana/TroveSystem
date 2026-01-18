<?php
require_once '../config/config.php';
require_once '../includes/session_security.php';

// Validate session and ensure user is an SSG admin
validateSession('adminssg');

// Get SSG admin info from session
$admin_name = $_SESSION['name'] ?? 'SSG Admin User';

// Get admin profile photo
try {
    $stmt = $pdo->prepare("SELECT profile_photo FROM admins WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $admin_profile_photo = $stmt->fetchColumn();
    $admin_profile_photo = $admin_profile_photo ?? 'uploads/profile_photos/default_admin.png';
} catch(PDOException $e) {
    $admin_profile_photo = 'uploads/profile_photos/default_admin.png';
}

// Get statistic
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SSG Dashboard - Trove</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
                    <a class="nav-link active" href="DASHBOARD-SSG.php">
                        <img src="../images/dashboard.png" alt="Dashboard" class="me-2" style="width: 20px; height: 20px;">Dashboard
                    </a>
                    <a class="nav-link" href="LEDGER-SSG.php">
                        <img src="../images/ledger.png" alt="Ledger" class="me-2" style="width: 20px; height: 20px;">Ledger
                    </a>
                    <a class="nav-link" href="ANNOUNCEMENT-SSG.php">
                        <img src="../images/announcement.png" alt="Announcement" class="me-2" style="width: 20px; height: 20px;">Announcement
                    </a>
                    <a class="nav-link" href="SETTINGS-SSG.php">
                        <img src="../images/settings.png" alt="Settings" class="me-2 icon-white" style="width: 20px; height: 20px; filter: brightness(0) invert(1);">Settings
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
                            <h4 class="mb-0">Dashboard Overview</h4>
                            <div class="d-flex align-items-center">
                                <div class="dropdown">
                                    <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <img src="<?php echo htmlspecialchars($admin_profile_photo); ?>" alt="Profile" class="rounded-circle me-2" width="30" height="30" style="object-fit: cover;">
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="SETTINGS-SSG.php"><img src="../images/user.png" alt="Profile" class="me-2" style="width: 16px; height: 16px;">Profile</a></li>
                                        <li><a class="dropdown-item" href="SETTINGS-SSG.php"><img src="../images/settings.png" alt="Settings" class="me-2 icon-white" style="width: 16px; height: 16px; filter: brightness(0) invert(1);">Settings</a></li>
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
                    <!-- Stats Cards -->
                    <div class="row g-4 mb-4">
                        <!-- Card 1: Total of Members -->
                        <div class="col-md-6">
                            <div class="card card-stats animate-on-scroll">
                                <div class="card-body">
                                    <div class="d-flex">
                                        <div class="feature-icon bg-primary bg-opacity-10 text-primary">
                                            <i class="fas fa-users"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h5 class="text-muted">Total of Members</h5>
                                            <h3 class="fw-bold">500</h3>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Card 2: Total of Paid Student -->
                        <div class="col-md-6">
                            <div class="card card-stats animate-on-scroll">
                                <div class="card-body">
                                    <div class="d-flex">
                                        <div class="feature-icon bg-success bg-opacity-10 text-success">
                                            <i class="fas fa-chart-pie"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h5 class="text-muted">Total of Paid Student</h5>
                                            <h3 class="fw-bold">232</h3>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Card 3: Pending Approval (Full Width) -->
                        <div class="col-md-12">
                            <div class="card card-stats animate-on-scroll">
                                <div class="card-body">
                                    <div class="d-flex">
                                        <div class="feature-icon bg-warning bg-opacity-10 text-warning">
                                            <i class="fas fa-clock"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h5 class="text-muted">Pending Approval</h5>
                                            <h3 class="fw-bold">268</h3>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Department Compliance Section -->
                    <div class="row g-4 mb-4">
                        <div class="col-lg-12">
                            <div class="card animate-on-scroll">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0">Payment Compliance by Department</h5>
                                </div>
                                <div class="card-body">
                                    <div class="mb-4">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="fw-semibold">BSIT</span>
                                            <span class="text-muted">120 / 700 Paid</span>
                                        </div>
                                        <div class="progress-container">
                                            <div class="progress-bar-custom" style="width: 17.14%;"></div>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-4">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="fw-semibold">BEED</span>
                                            <span class="text-muted">80 / 700 Paid</span>
                                        </div>
                                        <div class="progress-container">
                                            <div class="progress-bar-custom" style="width: 11.43%;"></div>
                                        </div>
                                    </div>
                                    
                                    <div class="mb-4">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="fw-semibold">CBAM</span>
                                            <span class="text-muted">60 / 700 Paid</span>
                                        </div>
                                        <div class="progress-container">
                                            <div class="progress-bar-custom" style="width: 8.57%;"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Recent Payments -->
                    <div class="row g-4">
                        <div class="col-lg-12">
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
                                                    <th>STATUS</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td>Nov 10, 2025</td>
                                                    <td>Mark Reyes</td>
                                                    <td>₱15.00</td>
                                                    <td><span style="color: #28a745; font-weight: 500;">Approved</span></td>
                                                </tr>
                                                <tr>
                                                    <td>Nov 10, 2025</td>
                                                    <td>Riza Lopez</td>
                                                    <td>₱15.00</td>
                                                    <td><span style="color: #dc3545; font-weight: 500;">Pending</span></td>
                                                </tr>
                                                <tr>
                                                    <td>Nov 11, 2025</td>
                                                    <td>Ana Dela Cruz</td>
                                                    <td>₱15.00</td>
                                                    <td><span style="color: #28a745; font-weight: 500;">Approved</span></td>
                                                </tr>
                                                <tr>
                                                    <td>Nov 10, 2025</td>
                                                    <td>Mark Reyes</td>
                                                    <td>₱15.00</td>
                                                    <td><span style="color: #dc3545; font-weight: 500;">Pending</span></td>
                                                </tr>
                                                <tr>
                                                    <td>Nov 10, 2025</td>
                                                    <td>Riza Lopez</td>
                                                    <td>₱15.00</td>
                                                    <td><span style="color: #28a745; font-weight: 500;">Approved</span></td>
                                                </tr>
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
            
            // Observe elements with animate-on-scroll class
            document.querySelectorAll('.animate-on-scroll').forEach((el, index) => {
                el.style.transitionDelay = (index * 0.1) + 's';
                observer.observe(el);
            });
        });
    </script>
    <?php outputSessionSecurityScript(); ?>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
