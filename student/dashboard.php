<?php
require_once '../config/config.php';
require_once '../includes/session_security.php';

// Validate session and ensure user is a student
validateSession('student');

// Get student info
$student_name = $_SESSION['name'];
$student_id = $_SESSION['username'];
$student_db_id = $_SESSION['user_id'];
$student_course = '';

// Get student profile photo and course
try {
    $stmt = $pdo->prepare("SELECT profile_photo, course, email FROM students WHERE id = ?");
    $stmt->execute([$student_db_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $student_profile_photo = $result['profile_photo'] ?? '';
    $student_course = $result['course'] ?? '';
    $student_email = $result['email'] ?? '';
    
    // If no photo or empty, use default
    if (empty($student_profile_photo)) {
        $student_profile_photo = 'uploads/profile_photos/default_student.png';
    }
    
    // Add '../' prefix for proper path resolution from student folder
    if (substr($student_profile_photo, 0, 3) !== '../' && substr($student_profile_photo, 0, 4) !== 'http') {
        $student_profile_photo = '../' . $student_profile_photo;
    }
} catch(PDOException $e) {
    $student_profile_photo = '../uploads/profile_photos/default_student.png';
}

// Fetch organizations that are available to this student based on their course
$org_mapping = [
    'BSIT' => ['PADC', 'LSC', 'SSG'],
    'BEED' => ['YMO', 'LSC', 'SSG'],
    'BSBA OM' => ['JOES', 'YES', 'LSC', 'SSG'],
    'BSBA FM' => ['JFMS', 'YES', 'LSC', 'SSG']
];

$allowed_orgs = $org_mapping[$student_course] ?? [];

try {
    $placeholders = str_repeat('?,', count($allowed_orgs) - 1) . '?';
    $stmt = $pdo->prepare("SELECT id, org_name, org_code, fee_amount, description, due_date
                          FROM organizations 
                          WHERE org_code IN ($placeholders)
                          ORDER BY org_name");
    $stmt->execute($allowed_orgs);
    $organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // For each organization, check if payment has been made
    foreach ($organizations as $key => $org) {
        try {
            // Check if there's an approved transaction for this organization and student
            $stmt = $pdo->prepare("SELECT id FROM transactions 
                                  WHERE student_id = ? AND club_id = ? AND status = 'approved' AND transaction_type = 'organization'
                                  LIMIT 1");
            $stmt->execute([$student_db_id, $org['id']]);
            $payment_status = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Add payment status to organization data
            $organizations[$key]['is_paid'] = !empty($payment_status);
        } catch (PDOException $e) {
            $organizations[$key]['is_paid'] = false;
        }
    }
} catch (PDOException $e) {
    // Fallback to empty array if database query fails
    $organizations = [];
}

// Fetch clubs that this student is enrolled in based on imported_data
try {
    // Get clubs where the student's email matches imported data
    $stmt = $pdo->prepare("SELECT DISTINCT c.id, c.club_name, c.description, c.fee_amount, c.due_date
                          FROM clubs c 
                          JOIN import_history ih ON c.id = ih.folder_id AND ih.folder_type = 'club'
                          JOIN imported_data idata ON ih.id = idata.import_id 
                          WHERE idata.email = ?
                          ORDER BY c.club_name");
    $stmt->execute([$student_email]);
    $clubs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // For each club, check if payment has been made
    foreach ($clubs as $key => $club) {
        try {
            // Check if there's an approved transaction for this club and student
            $stmt = $pdo->prepare("SELECT id FROM transactions 
                                  WHERE student_id = ? AND club_id = ? AND status = 'approved' 
                                  LIMIT 1");
            $stmt->execute([$student_db_id, $club['id']]);
            $payment_status = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Add payment status to club data
            $clubs[$key]['is_paid'] = !empty($payment_status);
        } catch (PDOException $e) {
            $clubs[$key]['is_paid'] = false;
        }
    }
} catch (PDOException $e) {
    // Fallback to empty array if database query fails
    $clubs = [];
}

// Calculate total payments made
$total_payments_made = 0;

// Add paid club fees
foreach ($clubs as $club) {
    if (!empty($club['is_paid'])) {
        $total_payments_made += $club['fee_amount'];
    }
}

// Add paid organization fees
foreach ($organizations as $org) {
    if (!empty($org['is_paid'])) {
        $total_payments_made += $org['fee_amount'];
    }
}

// Fetch payment history for this student (approved transactions)
try {
    // Get club payments (only one record per club, the most recent)
    $stmt = $pdo->prepare("
        SELECT 
            t.id as transaction_id,
            t.amount,
            t.reference_no,
            t.submitted_at,
            c.club_name,
            id.control_no
        FROM transactions t
        JOIN clubs c ON t.club_id = c.id
        LEFT JOIN imported_data id ON (t.student_id = (SELECT id FROM students WHERE email = id.email) AND c.club_name = id.club_org)
        WHERE t.student_id = ? AND t.status = 'approved' AND t.transaction_type = 'club'
        AND t.id = (
            SELECT MAX(t2.id)
            FROM transactions t2
            WHERE t2.student_id = t.student_id 
            AND t2.club_id = t.club_id 
            AND t2.status = 'approved' 
            AND t2.transaction_type = 'club'
        )
        GROUP BY c.club_name
        ORDER BY t.submitted_at DESC
    ");
    $stmt->execute([$student_db_id]);
    $club_payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get organization payments (only one record per organization, the most recent)
    $stmt = $pdo->prepare("
        SELECT 
            t.id as transaction_id,
            t.amount,
            t.reference_no,
            t.submitted_at,
            o.org_name,
            id.control_no
        FROM transactions t
        JOIN organizations o ON t.club_id = o.id
        LEFT JOIN imported_data id ON (t.student_id = (SELECT id FROM students WHERE email = id.email) AND o.org_name = id.club_org)
        WHERE t.student_id = ? AND t.status = 'approved' AND t.transaction_type = 'organization'
        AND t.id = (
            SELECT MAX(t2.id)
            FROM transactions t2
            WHERE t2.student_id = t.student_id 
            AND t2.club_id = t.club_id 
            AND t2.status = 'approved' 
            AND t2.transaction_type = 'organization'
        )
        GROUP BY o.org_name
        ORDER BY t.submitted_at DESC
    ");
    $stmt->execute([$student_db_id]);
    $org_payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $club_payments = [];
    $org_payments = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Student Dashboard - Trove</title>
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
            height: 100vh;
            width: 100vw;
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
            overflow-x: hidden;
            padding: 0;
            -webkit-overflow-scrolling: touch; /* Smooth scrolling on mobile */
        }
        
        .content-area {
            flex: 1;
            padding: 20px;
            min-height: calc(100vh - 100px); /* Ensure minimum height for all content */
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
        
        .club-card {
            transition: all 0.3s ease;
            border: none;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            border-radius: 15px;
            overflow: hidden;
            animation: fadeInUp 0.5s ease-out;
        }
        
        .club-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.15);
        }
        
        .badge {
            transition: all 0.3s ease;
        }
        
        .badge:hover {
            transform: scale(1.1);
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
        
        @media (max-width: 991.98px) {
            .sidebar {
                min-height: auto;
            }
            
            .main-content {
                height: calc(100vh - 60px);
            }
        }
        
        @media (max-width: 767.98px) {
            body {
                height: 100vh;
                width: 100vw;
                overflow: hidden;
            }
            
            .content-area {
                padding: 15px;
                min-height: auto; /* Allow content area to expand on mobile */
                padding-bottom: 120px; /* Extra padding for mobile visibility */
            }
            
            .card-body {
                padding: 15px;
            }
            
            .stats-number {
                font-size: 2rem;
            }
            
            .feature-icon {
                width: 50px;
                height: 50px;
                font-size: 20px;
            }
            
            h5 {
                font-size: 1.1rem;
            }
            
            h6 {
                font-size: 1rem; /* Headers on tablet */
            }
            
            .table-responsive {
                font-size: 0.9rem;
                overflow-x: auto; /* Ensure horizontal scrolling if needed */
                -webkit-overflow-scrolling: touch; /* Smooth scrolling on mobile */
                margin-bottom: 20px; /* Space below tables */
            }
            
            .table th, .table td {
                white-space: nowrap; /* Prevent text wrapping in table cells */
                padding: 0.6rem; /* Adjust padding for tablet */
                font-size: 0.9rem; /* Font size in table cells */
            }
            
            .table-striped tbody tr:nth-of-type(odd) {
                background-color: rgba(0, 0, 0, 0.05); /* Subtle striping */
            }
            
            .main-content {
                height: calc(100vh - 50px);
                -webkit-overflow-scrolling: touch;
                overflow-y: scroll; /* Ensure scrollbars on mobile */
            }
        }
        
        @media (max-width: 575.98px) {
            body {
                padding: 5px;
                height: 100vh;
                width: 100vw;
                overflow: hidden;
            }
            
            .content-area {
                padding: 10px;
                min-height: auto; /* Allow content area to expand on mobile */
                padding-bottom: 150px; /* Extra padding to ensure content is visible */
            }
            
            .card-body {
                padding: 12px;
            }
            
            .stats-number {
                font-size: 1.5rem;
            }
            
            .feature-icon {
                width: 40px;
                height: 40px;
                font-size: 16px;
            }
            
            h5 {
                font-size: 1rem;
            }
            
            h6 {
                font-size: 0.9rem; /* Smaller headers on mobile */
            }
            
            .table-responsive {
                font-size: 0.8rem;
                overflow-x: auto; /* Ensure horizontal scrolling if needed */
                -webkit-overflow-scrolling: touch; /* Smooth scrolling on mobile */
                margin-bottom: 15px; /* Space below tables */
            }
            
            .table th, .table td {
                white-space: nowrap; /* Prevent text wrapping in table cells */
                padding: 0.4rem; /* Adjust padding for mobile */
                font-size: 0.8rem; /* Smaller font in table cells */
            }
            
            .table-striped tbody tr:nth-of-type(odd) {
                background-color: rgba(0, 0, 0, 0.05); /* Subtle striping */
            }
            
            .btn {
                padding: 6px 10px;
                font-size: 0.8rem;
            }
            
            .main-content {
                height: calc(100vh - 40px);
                -webkit-overflow-scrolling: touch;
                overflow-y: scroll; /* Ensure scrollbars on mobile */
            }
            
            /* Ensure payment history is visible on mobile */
            #payment-history-section {
                margin-bottom: 50px; /* Extra space for mobile */
            }
            
            /* Fix for mobile scrolling to bottom */
            .content-area {
                padding-bottom: 150px; /* Extra padding to ensure content is visible */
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
        
        .due-date-badge {
            font-size: 0.75rem;
            padding: 0.25em 0.5em;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <div class="col-12 col-lg-2 sidebar p-3 p-lg-4">
                <div class="text-center mb-4">
                    <h3>TROVE</h3>
                    <div class="mt-2 mt-lg-3">
                        <img src="<?php echo !empty($student_profile_photo) ? htmlspecialchars($student_profile_photo) : '../uploads/profile_photos/default_student.png'; ?>" alt="Profile" class="rounded-circle" width="80" height="80" style="border: 3px solid rgba(255, 255, 255, 0.3); object-fit: cover;">
                    </div>
                    <div class="mt-3 text-white">
                        <h5>Hi, <?php echo $student_name; ?>!</h5>
                    </div>
                </div>
                
                <nav class="nav flex-column">
                    <a class="nav-link active" href="student_dashboard.php">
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
                    <a class="nav-link" href="settings.php">
                        <i class="fas fa-cog me-2"></i>Settings
                    </a>
                    <a class="nav-link" href="logout.php">
                        <i class="fas fa-sign-out-alt me-2"></i>Logout
                    </a>
                </nav>
            </div>
            
            <!-- Main Content -->
            <div class="col-12 col-lg-10 p-0 main-content">
                <!-- Top Bar -->
                <div class="bg-white shadow-sm">
                    <div class="container-fluid">
                        <div class="d-flex justify-content-between align-items-center py-2 py-lg-3">
                            <h4 class="mb-0 fs-5 fs-lg-4">Dashboard</h4>
                            <div class="d-flex align-items-center">
                                <div class="dropdown">
                                    <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <img src="<?php echo isset($student_profile_photo) ? htmlspecialchars($student_profile_photo) : 'uploads/profile_photos/default.png'; ?>" alt="Profile" class="rounded-circle me-1 me-lg-2" width="30" height="30" style="object-fit: cover;">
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
                    <!-- Stats Cards -->
                    <div class="row g-3 g-md-4 mb-4">
                        <div class="col-12 col-md-6">
                            <div class="card card-stats animate-on-scroll">
                                <div class="card-body">
                                    <div class="d-flex">
                                        <div class="feature-icon bg-primary bg-opacity-10 text-primary">
                                            <i class="fas fa-users"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h5 class="text-muted">Clubs Joined</h5>
                                            <h3 class="stats-number"><?php echo count($clubs); ?></h3>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-12 col-md-6">
                            <div class="card card-stats animate-on-scroll">
                                <div class="card-body">
                                    <div class="d-flex">
                                        <div class="feature-icon bg-success bg-opacity-10 text-success">
                                            <i class="fas fa-receipt"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h5 class="text-muted">Payments Made</h5>
                                            <h3 class="stats-number">₱<?php echo number_format($total_payments_made, 2); ?></h3>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Clubs Section -->
                    <div class="row g-3 g-md-4 mb-4">
                        <div class="col-12">
                            <div class="d-flex justify-content-between align-items-center animate-on-scroll">
                                <h5>My Clubs</h5>
                            </div>
                        </div>
                        
                        <?php if (empty($clubs)): ?>
                        <div class="col-12">
                            <div class="card club-card animate-on-scroll text-center">
                                <div class="card-body">
                                    <i class="fas fa-graduation-cap fa-3x mb-3 text-muted"></i>
                                    <h5>No Clubs Enrolled</h5>
                                    <p class="text-muted">You haven't been enrolled in any clubs yet. Clubs will appear here once you're added by an administrator.</p>
                                </div>
                            </div>
                        </div>
                        <?php else: ?>
                        <?php foreach ($clubs as $club): ?>
                        <div class="col-12 col-sm-6 col-md-4">
                            <div class="card club-card animate-on-scroll">
                                <div class="card-body text-center">
                                    <?php 
                                    $logoPath = '../icon-image/';
                                    // Use club name to determine logo since club_code doesn't exist in clubs table
                                    switch($club['club_name']) {
                                        case 'English Club':
                                            $logoPath .= 'ENGLISH-LOGO.png';
                                            break;
                                        case 'SciMath Club':
                                            $logoPath .= 'SCIMATH-LOGO.png';
                                            break;
                                        case 'SamFilko Club':
                                            $logoPath .= 'samfilkologo.png';
                                            break;
                                        case 'Sports Club':
                                            $logoPath .= 'sportsclublogo.png';
                                            break;
                                        case 'UMSO':
                                            $logoPath .= 'UMSO.png';
                                            break;
                                        default:
                                            $logoPath .= 'default-club.png';
                                    }
                                    ?>
                                    <img src="<?php echo $logoPath; ?>" alt="<?php echo htmlspecialchars($club['club_name']); ?>" class="img-fluid mb-3" style="max-height: 100px;">
                                    <h5><?php echo htmlspecialchars($club['club_name']); ?></h5>
                                    <p class="text-muted"><?php echo !empty($club['description']) ? htmlspecialchars($club['description']) : 'Promoting ' . strtolower(str_replace(' Club', '', $club['club_name'])) . ' activities'; ?></p>
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <?php if (!empty($club['due_date'])): ?>
                                            <span class="text-muted">Due: <?php echo date('M j, Y', strtotime($club['due_date'])); ?></span>
                                        <?php else: ?>
                                            <span></span>
                                        <?php endif; ?>
                                        <span>₱<?php echo number_format($club['fee_amount'], 2); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Organizations Section -->
                    <div class="row g-3 g-md-4 mb-4">
                        <div class="col-12">
                            <div class="d-flex justify-content-between align-items-center animate-on-scroll">
                                <h5>Your Organizations</h5>
                            </div>
                        </div>
                        
                        <?php if (empty($organizations)): ?>
                        <div class="col-12">
                            <div class="card club-card animate-on-scroll text-center">
                                <div class="card-body">
                                    <i class="fas fa-building fa-3x mb-3 text-muted"></i>
                                    <h5>No Organizations Assigned</h5>
                                    <p class="text-muted">You don't have any organizations assigned to your account.</p>
                                    <p class="text-muted">Organizations are automatically assigned based on your course during registration.</p>
                                </div>
                            </div>
                        </div>
                        <?php else: ?>
                        <?php foreach ($organizations as $org): ?>
                        <div class="col-12 col-sm-6 col-md-4">
                            <div class="card club-card animate-on-scroll">
                                <div class="card-body text-center">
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
                                    <img src="<?php echo $logoPath; ?>" alt="<?php echo htmlspecialchars($org['org_name']); ?>" class="img-fluid mb-3" style="max-height: 100px;">
                                    <h5><?php echo htmlspecialchars($org['org_name']); ?></h5>
                                    <p class="text-muted"><?php echo !empty($org['description']) ? htmlspecialchars($org['description']) : htmlspecialchars($org['org_name']) . ' Organization'; ?></p>
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <?php if (!empty($org['due_date'])): ?>
                                            <span class="text-muted">Due: <?php echo date('M j, Y', strtotime($org['due_date'])); ?></span>
                                        <?php else: ?>
                                            <span></span>
                                        <?php endif; ?>
                                        <span>₱<?php echo number_format($org['fee_amount'], 2); ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Payment History -->
                    <div class="row g-3 g-md-4 mb-5">
                        <div class="col-12">
                            <div class="card animate-on-scroll">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0">Payment History</h5>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <h6 class="mt-3 mb-2">Club Payments</h6>
                                        <?php if (empty($club_payments)): ?>
                                        <p class="text-muted">No club payments recorded yet.</p>
                                        <?php else: ?>
                                        <table class="table">
                                            <thead>
                                                <tr>
                                                    <th>Club</th>
                                                    <th>Amount</th>
                                                    <th>Payment Method</th>
                                                    <th>Date</th>
                                                    <th>Receipt</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($club_payments as $payment): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($payment['club_name']); ?></td>
                                                    <td>₱<?php echo number_format($payment['amount'], 2); ?></td>
                                                    <td>GCash</td>
                                                    <td><?php echo date('M j, Y', strtotime($payment['submitted_at'])); ?></td>
                                                    <td>
                                                        <button class="btn btn-sm btn-outline-primary" onclick="showReceipt('<?php echo htmlspecialchars($payment['club_name']); ?>', '<?php echo number_format($payment['amount'], 2); ?>', 'GCash', '<?php echo date('M j, Y', strtotime($payment['submitted_at'])); ?>', '<?php echo htmlspecialchars($payment['control_no'] ?? 'N/A'); ?>')">
                                                            <i class="fas fa-download"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                        <?php endif; ?>
                                        
                                        <h6 class="mt-4 mb-2">Organization Payments</h6>
                                        <?php if (empty($org_payments)): ?>
                                        <p class="text-muted">No organization payments recorded yet.</p>
                                        <?php else: ?>
                                        <table class="table table-striped">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Organization</th>
                                                    <th>Amount</th>
                                                    <th>Payment Method</th>
                                                    <th>Date</th>
                                                    <th>Receipt</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($org_payments as $payment): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($payment['org_name']); ?></td>
                                                    <td>₱<?php echo number_format($payment['amount'], 2); ?></td>
                                                    <td>GCash</td>
                                                    <td><?php echo date('M j, Y', strtotime($payment['submitted_at'])); ?></td>
                                                    <td>
                                                        <button class="btn btn-sm btn-outline-primary" onclick="showReceipt('<?php echo htmlspecialchars($payment['org_name']); ?>', '<?php echo number_format($payment['amount'], 2); ?>', 'GCash', '<?php echo date('M j, Y', strtotime($payment['submitted_at'])); ?>', '<?php echo htmlspecialchars($payment['control_no'] ?? 'N/A'); ?>')">
                                                            <i class="fas fa-download"></i>
                                                        </button>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                        <?php endif; ?>
                                        <div class="mt-4 mb-4"></div> <!-- Extra space at bottom of payment history -->
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="mb-5"></div> <!-- Extra space at bottom for scrolling -->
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
            
            // Ensure payment history is visible when scrolling
            const paymentHistory = document.querySelector('.card-body table');
            if (paymentHistory) {
                // Add a small delay to ensure DOM is fully loaded
                setTimeout(() => {
                    // Make sure the content area can scroll to the bottom
                    const contentArea = document.querySelector('.content-area');
                    if (contentArea) {
                        contentArea.style.scrollBehavior = 'smooth';
                    }
                }, 100);
            }
        });
        
        // Function to show receipt
        function showReceipt(paymentFor, amount, method, date, controlNo) {
            // Create receipt HTML
            const receiptHTML = `
            <style>
              body {
                font-family: 'Georgia', serif;
                background: #f7f7f7;
                padding: 20px;
                color: #333;
              }
              .receipt-container {
                max-width: 450px;
                margin: 0 auto;
                background: white;
                border: 2px solid #444;
                padding: 30px 40px;
                box-shadow: 0 4px 10px rgba(0,0,0,0.1);
              }
              .receipt-header {
                text-align: center;
                margin-bottom: 20px;
              }
              .receipt-header h1 {
                margin: 0;
                font-size: 2.5rem;
                font-weight: bold;
                letter-spacing: 3px;
                color: #222;
              }
              .receipt-info {
                display: flex;
                justify-content: space-between;
                margin-bottom: 20px;
              }
              .receipt-info div {
                font-weight: 600;
                font-size: 0.9rem;
              }
              .receipt-info .number {
                color: crimson;
                font-weight: bold;
                font-size: 1.2rem;
                letter-spacing: 0.1em;
              }
              .line-label {
                display: flex;
                justify-content: space-between;
                font-size: 1rem;
                font-weight: 600;
                margin-bottom: 8px;
              }
              .line-data {
                font-size: 1.1rem;
                font-family: 'Courier New', Courier, monospace;
                margin-bottom: 20px;
                padding-left: 5px;
                border-left: 4px solid #007bff;
              }
              .amount-section {
                font-size: 1.2rem;
                font-weight: bold;
                margin-bottom: 25px;
                border-top: 1px solid #ccc;
                padding-top: 10px;
              }
              .amount-label {
                margin-bottom: 3px;
                font-weight: 600;
              }
              .signature-section {
                text-align: right;
                font-family: 'Georgia', serif;
                font-size: 1.43rem;
                font-weight: 600;
                color: #444;
              }
              .footer {
                text-align: center;
                margin-top: 40px;
                font-size: 0.75rem;
                color: #aaa;
              }
            </style>
            <div class="receipt-container">
              <div class="receipt-header">
                <h1>RECEIPT</h1>
              </div>
              <div class="receipt-info">
                <div><span>Date:</span> ${date}</div>
                <div><span>No.</span> <span class="number">${controlNo}</span></div>
              </div>
              <div class="line-label">Received From:</div>
              <div class="line-data"><?php echo htmlspecialchars($student_name); ?></div>

              <div class="line-label">The sum of Pesos:</div>
              <div class="line-data">${convertNumberToWords(parseFloat(amount))} Pesos only</div>

              <div class="line-label">As payment for:</div>
              <div class="line-data">${paymentFor} Membership Fee</div>

              <div class="amount-section">
                <div class="amount-label">Amount (₱):</div>
                <div>${amount}</div>
              </div>

              <div class="signature-section">
                <div></div>
                <div><small>Signature</small></div>
              </div>
            </div>
            `;
            
            // Open receipt in new window
            const receiptWindow = window.open('', '_blank');
            receiptWindow.document.write(receiptHTML);
            receiptWindow.document.close();
            receiptWindow.focus();
            receiptWindow.print();
        }
        
        // Function to convert number to words
        function convertNumberToWords(num) {
            const ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
                'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen',
                'Seventeen', 'Eighteen', 'Nineteen'];
            const tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
            
            if (num === 0) return 'Zero';
            
            // Convert to two decimal places
            const amountStr = num.toFixed(2);
            const [pesos, cents] = amountStr.split('.');
            
            let result = '';
            
            // Convert pesos
            const pesosNum = parseInt(pesos);
            if (pesosNum < 20) {
                result = ones[pesosNum];
            } else if (pesosNum < 100) {
                result = tens[Math.floor(pesosNum / 10)] + (pesosNum % 10 ? ' ' + ones[pesosNum % 10] : '');
            } else {
                result = 'Number too large to convert';
            }
            
            // Add cents if needed
            if (parseInt(cents) > 0) {
                result += ' and ' + cents + '/100';
            }
            
            return result;
        }
    </script>
    <?php outputSessionSecurityScript(); ?>
</body>
</html>