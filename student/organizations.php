<?php
session_start();
require_once '../config/config.php';

// Check if user is logged in and is a student
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php');
    exit();
}

// Get student info
$student_name = $_SESSION['name'];
$student_id = $_SESSION['username'];
$student_db_id = $_SESSION['user_id'];

// Get student profile photo and course
try {
    $stmt = $pdo->prepare("SELECT profile_photo, course FROM students WHERE id = ?");
    $stmt->execute([$student_db_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $student_profile_photo = $result['profile_photo'] ?? '';
    $student_course = $result['course'] ?? '';
    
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
    $stmt = $pdo->prepare("SELECT id, org_name, org_code, description, fee_amount, due_date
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
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Organizations - TROVE</title>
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
        
        /* Payment modal styles to match my_clubs.php */
        .payment-modal .modal-content {
            border-radius: 15px;
            overflow: hidden;
        }
        
        .gcash-header {
            background: linear-gradient(135deg, #007BFF, #0056b3);
            color: white;
            padding: 20px;
            text-align: center;
        }
        
        .gcash-logo {
            width: 80px;
            height: 80px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
        }
        
        .gcash-logo i {
            font-size: 40px;
            color: #007BFF;
        }
        
        /* Responsive improvements */
        @media (max-width: 991.98px) {
            .sidebar {
                min-height: auto;
            }
            
            .main-content {
                height: calc(100vh - 60px);
            }
        }
        
        @media (max-width: 767.98px) {
            .content-area {
                padding: 15px;
            }
            
            .club-card {
                margin-bottom: 20px;
            }
            
            .modal-dialog {
                margin: 10px;
            }
            
            .gcash-header {
                padding: 15px;
            }
            
            .gcash-logo {
                width: 60px;
                height: 60px;
            }
            
            .gcash-logo i {
                font-size: 30px;
            }
        }
        
        @media (max-width: 575.98px) {
            .content-area {
                padding: 10px;
            }
            
            .card-body {
                padding: 15px;
            }
            
            .modal-content {
                font-size: 0.9rem;
            }
            
            .btn {
                padding: 8px 12px;
                font-size: 0.9rem;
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
                    <div class="mt-2 mt-lg-3">
                        <img src="<?php echo !empty($student_profile_photo) ? htmlspecialchars($student_profile_photo) : '../uploads/profile_photos/default_student.png'; ?>" alt="Profile" class="rounded-circle" width="80" height="80" style="border: 3px solid rgba(255, 255, 255, 0.3); object-fit: cover;">
                    </div>
                    <div class="mt-3 text-white">
                        <h5>Hi, <?php echo $student_name; ?>!</h5>
                    </div>
                </div>
                
                <nav class="nav flex-column">
                    <a class="nav-link" href="dashboard.php">
                        <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                    </a>
                    <a class="nav-link" href="my_clubs.php">
                        <i class="fas fa-graduation-cap me-2"></i>My Clubs
                    </a>
                    <a class="nav-link active" href="organizations.php">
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
            <div class="col-lg-10 p-0 main-content">
                <!-- Top Bar -->
                <div class="bg-white shadow-sm">
                    <div class="container-fluid">
                        <div class="d-flex justify-content-between align-items-center py-3">
                            <h4 class="mb-0"></h4>
                            <div class="d-flex align-items-center">
                                <div class="dropdown">
                                    <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <img src="<?php echo isset($student_profile_photo) ? htmlspecialchars($student_profile_photo) : 'uploads/profile_photos/default.png'; ?>" alt="Profile" class="rounded-circle me-2" width="30" height="30" style="object-fit: cover;">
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
                    <div class="row g-4">
                        <div class="col-12">
                            <div class="d-flex justify-content-between align-items-center animate-on-scroll">
                                <h5>Your Organizations</h5>
                            </div>
                            <?php if (!empty($student_course)): ?>
                                <p class="text-muted">Based on your course: <?php echo htmlspecialchars($student_course); ?></p>
                            <?php endif; ?>
                        </div>
                        
                        <?php if (empty($organizations)): ?>
                        <div class="col-12">
                            <div class="card club-card animate-on-scroll text-center">
                                <div class="card-body">
                                    <i class="fas fa-building fa-3x mb-3 text-muted"></i>
                                    <h5>No Organizations Assigned</h5>
                                    <p class="text-muted">You don't have any organizations assigned to your account based on your course.</p>
                                    <?php if (!empty($student_course)): ?>
                                        <p class="text-muted">Your course (<?php echo htmlspecialchars($student_course); ?>) determines which organizations you're assigned to.</p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php else: ?>
                        <?php foreach ($organizations as $org): ?>
                        <div class="col-md-4">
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
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <?php if (!empty($org['due_date'])): ?>
                                            <?php if (!empty($org['is_paid'])): ?>
                                                <span class="text-success fw-bold">Paid</span>
                                            <?php else: ?>
                                                <span class="text-muted">Due: <?php echo date('M j, Y', strtotime($org['due_date'])); ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span></span>
                                        <?php endif; ?>
                                        <span>₱<?php echo number_format($org['fee_amount'], 2); ?></span>
                                    </div>
                                    <div class="mt-3">
                                        <?php if (!empty($org['is_paid'])): ?>
                                            <button class="btn btn-sm btn-success" disabled>
                                                <i class="fas fa-check-circle me-1"></i>Paid
                                            </button>
                                            <button class="btn btn-sm btn-outline-primary ms-2" onclick="showReceipt('<?php echo htmlspecialchars($org['org_name']); ?>', '<?php echo number_format($org['fee_amount'], 2); ?>', 'GCash', '<?php echo date('M j, Y'); ?>', 'N/A')">
                                                <i class="fas fa-download"></i>
                                            </button>
                                        <?php elseif (!empty($org['due_date'])): ?>
                                            <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#paymentModal" data-club="<?php echo htmlspecialchars($org['org_name']); ?>" data-amount="<?php echo number_format($org['fee_amount'], 2, '.', ''); ?>">
                                                <i class="fas fa-receipt me-1"></i>Pay Fee
                                            </button>
                                        <?php else: ?>
                                            <button class="btn btn-sm btn-secondary" disabled>
                                                <i class="fas fa-clock me-1"></i>Due Date Not Set
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Payment Modal -->
    <div class="modal fade payment-modal" id="paymentModal" tabindex="-1" aria-labelledby="paymentModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="gcash-header">
                    <div class="gcash-logo">
                        <i class="fas fa-mobile-alt"></i>
                    </div>
                    <h4 class="mb-0">YourPayment</h4>
                    <p class="mb-0">Scan QR Code to Pay</p>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-4">
                        <h5 id="modalOrgName">Organization Name</h5>
                        <h3 class="text-primary">₱<span id="modalOrgAmount">0.00</span></h3>
                    </div>
                    
                    <!-- Student Information -->
                    <div class="card mb-4">
                        <div class="card-header bg-light">
                            <h6 class="mb-0">Student Information</h6>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <p class="mb-1"><strong>First Name:</strong> <span id="orgStudentFirstName"><?php echo htmlspecialchars(explode(' ', $student_name)[0]); ?></span></p>
                                    <p class="mb-1"><strong>Last Name:</strong> <span id="orgStudentLastName"><?php echo htmlspecialchars(isset(explode(' ', $student_name)[1]) ? explode(' ', $student_name)[1] : ''); ?></span></p>
                                </div>
                                <div class="col-md-6">
                                    <p class="mb-1"><strong>Student ID:</strong> <span id="orgStudentId"><?php echo htmlspecialchars($student_id); ?></span></p>
                                    <p class="mb-1"><strong>Course & Section:</strong> <span id="orgStudentCourse">BSIT - 2A</span></p>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="text-center mb-4">
                        <img src="../image/qrcode1.jpg" alt="QR Code" class="img-fluid" style="max-width: 250px; border: 2px solid #dee2e6; border-radius: 8px; padding: 10px;" id="orgQrCodeImage">
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Reference Number</label>
                        <input type="text" class="form-control" placeholder="Enter GCash reference number" id="orgReferenceNumber">
                    </div>
                    
                    <!-- Upload Proof of Payment section -->
                    <div class="mb-3">
                        <label class="form-label">Upload Proof of Payment</label>
                        <input type="file" class="form-control" id="orgProofOfPayment" accept="image/*,.pdf">
                        <div class="form-text">Upload screenshot of your payment (Max 5MB)</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-success" id="orgConfirmPayment">
                        <i class="fas fa-check-circle me-1"></i>Confirm Payment
                    </button>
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
            
            // Payment modal
            const paymentModal = document.getElementById('paymentModal');
            paymentModal.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                const orgName = button.getAttribute('data-club') || button.getAttribute('data-organization');
                const amount = button.getAttribute('data-amount');
                
                const modalOrgName = paymentModal.querySelector('#modalOrgName');
                const modalOrgAmount = paymentModal.querySelector('#modalOrgAmount');
                
                modalOrgName.textContent = orgName;
                modalOrgAmount.textContent = amount;
                
                // Set QR code based on organization - using the uploaded InstaPay QR codes
                let qrCodePath = '../image/qrcode1.jpg'; // default
                switch(orgName) {
                    case 'PADC':
                        qrCodePath = '../image/qrcode1.jpg'; // First QR code
                        break;
                    case 'SSG':
                        qrCodePath = '../image/qrcode2.jpg'; // Second QR code
                        break;
                    case 'LSC':
                        qrCodePath = '../image/qrcode3.jpg'; // Third QR code
                        break;
                }
                
                document.getElementById('orgQrCodeImage').src = qrCodePath;
            });
            
            // Confirm payment button
            document.getElementById('orgConfirmPayment').addEventListener('click', function() {
                const orgName = document.getElementById('modalOrgName').textContent;
                const amount = document.getElementById('modalOrgAmount').textContent;
                const referenceNumber = document.getElementById('orgReferenceNumber').value.trim();
                const proofOfPayment = document.getElementById('orgProofOfPayment').files[0];
                
                // Validate input
                if (!referenceNumber) {
                    alert('Please enter the GCash reference number');
                    return;
                }
                
                // Create FormData to handle file upload
                const formData = new FormData();
                formData.append('organization_name', orgName);
                formData.append('amount', amount);
                formData.append('reference_number', referenceNumber);
                if (proofOfPayment) {
                    formData.append('proof_of_payment', proofOfPayment);
                }
                
                // Send payment data to server
                fetch('../processing/confirm_payment_with_control_no.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('Payment confirmed successfully! Control Number: ' + data.control_number);
                        bootstrap.Modal.getInstance(paymentModal).hide();
                        // Refresh the page to show updated payment status
                        location.reload();
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('An error occurred while processing your payment');
                });
            });
        });
        
        // Function to show receipt
        function showReceipt(paymentFor, amount, method, date, controlNo) {
            // Create receipt HTML
            const receiptHTML = `<style>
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
            </div>`;
            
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
</body>
</html>