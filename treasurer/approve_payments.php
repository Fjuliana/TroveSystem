<?php
require_once '../config/config.php';

// Check if user is logged in and is a treasurer
requireLogin();
checkRole('treasurer');

// Get treasurer info
$treasurer_id = $_SESSION['user_id'];
$treasurer_name = $_SESSION['name'] ?? 'Treasurer';

// Get treasurer profile photo
try {
    $stmt = $pdo->prepare("SELECT profile_photo FROM treasurers WHERE id = ?");
    $stmt->execute([$treasurer_id]);
    $treasurer_profile_photo = $stmt->fetchColumn();
} catch(PDOException $e) {
    $treasurer_profile_photo = 'uploads/profile_photos/default_treasurer.png';
}

// Fetch pending payments for this treasurer's club
$pending_payments = [];
try {
    $stmt = $pdo->prepare("SELECT t.id, t.student_id, t.reference_no, t.proof_of_payment, t.submitted_at, t.transaction_type,
                          s.full_name as student_name, s.email as student_email, s.course as student_course,
                          c.club_name, o.org_name
                          FROM transactions t
                          JOIN students s ON t.student_id = s.id
                          LEFT JOIN clubs c ON t.club_id = c.id
                          LEFT JOIN organizations o ON t.club_id = o.id
                          JOIN treasurers tr ON (t.club_id = tr.club_id OR t.club_id = tr.organization_id)
                          WHERE t.status = 'pending' AND tr.id = ?
                          ORDER BY t.submitted_at DESC");
    $stmt->execute([$treasurer_id]);
    $pending_payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = "Error fetching pending payments: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Approve Payments - TROVE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { 
            --primary-color: #4F46E5; 
            --secondary-color: #7C3AED; 
            --success-color: #10B981;
            --danger-color: #EF4444;
        }
        
        body { 
            background-color: #f8f9fa; 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            overflow: hidden;
        }
        
        .sidebar { 
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color)); 
            color: white; 
            min-height: 100vh; 
            box-shadow: 0 0 15px rgba(0,0,0,0.1); 
            z-index: 1000;
        }
        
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
            color: rgba(255,255,255,0.8); 
            margin: 5px 0; 
            border-radius: 5px; 
            transition: all 0.3s ease; 
        }
        
        .nav-link:hover, .nav-link.active { 
            color: white; 
            background-color: rgba(255,255,255,0.1); 
            transform: translateX(5px); 
        }
        
        .card { 
            border: none; 
            border-radius: 12px; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.06); 
        }
        
        .table-header {
            background-color: #f1f5f9;
            font-weight: 600;
        }
        
        .action-btn {
            padding: 6px 12px;
            font-size: 0.875rem;
            border-radius: 6px;
            font-weight: 500;
            transition: all 0.2s ease;
        }
        
        .approve-btn {
            background-color: var(--success-color);
            border-color: var(--success-color);
            color: white;
        }
        
        .approve-btn:hover {
            background-color: #059669;
            border-color: #059669;
            transform: translateY(-2px);
            box-shadow: 0 4px 6px rgba(16, 185, 129, 0.3);
        }
        
        .decline-btn {
            background-color: var(--danger-color);
            border-color: var(--danger-color);
            color: white;
        }
        
        .decline-btn:hover {
            background-color: #dc2626;
            border-color: #dc2626;
            transform: translateY(-2px);
            box-shadow: 0 4px 6px rgba(239, 68, 68, 0.3);
        }
        
        .view-btn {
            background-color: #6366f1;
            border-color: #6366f1;
            color: white;
        }
        
        .view-btn:hover {
            background-color: #4f46e5;
            border-color: #4f46e5;
            transform: translateY(-2px);
            box-shadow: 0 4px 6px rgba(99, 102, 241, 0.3);
        }
        
        .table-responsive {
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
        }
        
        .table th {
            border-top: none;
            border-bottom: 2px solid #e2e8f0;
        }
        
        .table-hover tbody tr:hover {
            background-color: #f8fafc;
        }
        
        @media (max-width: 768px) {
            .table-responsive {
                font-size: 0.875rem;
            }
            
            .action-btn {
                padding: 4px 8px;
                font-size: 0.75rem;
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
                    <a class="nav-link active" href="approve_payments.php">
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
                            <h4 class="mb-0"></h4>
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
                    <div class="row">
                        <div class="col-12">
                            <div class="card border-0 shadow-sm">
                                <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                                    <h5 class="mb-0">Pending Payment Approvals</h5>
                                    <span class="badge bg-primary"><?php echo count($pending_payments); ?> Pending</span>
                                </div>
                                <div class="card-body">
                                    <?php if (isset($error)): ?>
                                        <div class="alert alert-danger"><?php echo $error; ?></div>
                                    <?php endif; ?>
                                    
                                    <?php if (empty($pending_payments)): ?>
                                        <div class="text-center py-5">
                                            <i class="fas fa-file-invoice fa-3x text-muted mb-3"></i>
                                            <h5>No pending payments</h5>
                                            <p class="text-muted">All payments have been processed.</p>
                                        </div>
                                    <?php else: ?>
                                        <div class="table-responsive">
                                            <table class="table table-hover align-middle">
                                                <thead class="table-header">
                                                    <tr>
                                                        <th>Date & Time</th>
                                                        <th>Name</th>
                                                        <th>Course</th>
                                                        <th>Year & Section</th>
                                                        <th>Reference Number</th>
                                                        <th>Proof/Documents</th>
                                                        <th class="text-center">Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($pending_payments as $payment): ?>
                                                    <tr>
                                                        <td><?php echo date('M j, Y g:i A', strtotime($payment['submitted_at'])); ?></td>
                                                        <td>
                                                            <div><?php echo htmlspecialchars($payment['student_name']); ?></div>
                                                        </td>
                                                        <td><?php echo htmlspecialchars($payment['student_course']); ?></td>
                                                        <td>
                                                            <?php 
                                                            // Extract year and section from course field
                                                            $parts = explode(' - ', $payment['student_course']);
                                                            if (count($parts) > 1) {
                                                                // Assuming format is "Course - Year/Section"
                                                                echo htmlspecialchars($parts[1]);
                                                            } else {
                                                                // If no year/section found, show N/A
                                                                echo 'N/A';
                                                            }
                                                            ?>
                                                        </td>
                                                        <td><?php echo htmlspecialchars($payment['reference_no']); ?></td>
                                                        <td>
                                                            <?php if (!empty($payment['proof_of_payment'])): ?>
                                                                <a href="<?php echo htmlspecialchars($payment['proof_of_payment']); ?>" target="_blank" class="btn btn-sm view-btn">
                                                                    <i class="fas fa-file-alt me-1"></i>See Files
                                                                </a>
                                                            <?php else: ?>
                                                                <span class="text-muted">No proof uploaded</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-center">
                                                            <div class="btn-group" role="group">
                                                                <button class="btn btn-sm action-btn approve-btn" 
                                                                        data-id="<?php echo $payment['id']; ?>" 
                                                                        data-action="approve">
                                                                    <i class="fas fa-check me-1"></i>Approve
                                                                </button>
                                                                <button class="btn btn-sm action-btn decline-btn ms-2" 
                                                                        data-id="<?php echo $payment['id']; ?>" 
                                                                        data-action="decline">
                                                                    <i class="fas fa-times me-1"></i>Decline
                                                                </button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php endif; ?>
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
        document.addEventListener('DOMContentLoaded', function() {
            // Handle approve/decline actions
            document.querySelectorAll('.action-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const paymentId = this.getAttribute('data-id');
                    const action = this.getAttribute('data-action');
                    
                    if (confirm(`Are you sure you want to ${action} this payment?`)) {
                        // Send AJAX request to process the action
                        fetch('../processing/handle_payment_approval.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            },
                            body: new URLSearchParams({
                                'payment_id': paymentId,
                                'action': action
                            })
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                let message = `${action.charAt(0).toUpperCase() + action.slice(1)}d successfully!`;
                                if (data.control_number) {
                                    message += `\n\nControl Number: ${data.control_number}`;
                                }
                                alert(message);
                                // Reload the page to reflect changes
                                window.location.reload();
                            } else {
                                alert('Error: ' + data.message);
                            }
                        })
                        .catch(error => {
                            console.error('Error:', error);
                            alert('An error occurred while processing your request');
                        });
                    }
                });
            });
        });
    </script>
</body>
</html>
