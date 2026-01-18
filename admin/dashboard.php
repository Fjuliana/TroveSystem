<?php
require_once '../config/config.php';
require_once '../includes/session_security.php';

// Validate session and ensure user is an admin
validateSession('admin');

// Get admin info from session
$admin_name = $_SESSION['name'] ?? 'Admin User';

// Get admin profile photo
try {
    $stmt = $pdo->prepare("SELECT profile_photo FROM admins WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $admin_profile_photo = $stmt->fetchColumn();
    $admin_profile_photo = $admin_profile_photo ?? 'uploads/profile_photos/default_admin.png';
} catch(PDOException $e) {
    $admin_profile_photo = 'uploads/profile_photos/default_admin.png';
}

// Get club statistics with member counts and limits
try {
    $stmt = $pdo->prepare("
        SELECT 
            c.id,
            c.club_name,
            c.members_limit,
            COUNT(idata.id) as current_members
        FROM clubs c
        LEFT JOIN import_history ih ON c.id = ih.folder_id AND ih.folder_type = 'club'
        LEFT JOIN imported_data idata ON ih.id = idata.import_id
        WHERE c.is_archived = 0
        GROUP BY c.id, c.club_name, c.members_limit
        ORDER BY c.club_name
    ");
    $stmt->execute();
    $club_stats = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $club_stats = [];
}

// Prepare data for JavaScript charts
$chart_labels = [];
$chart_data = [];
$chart_colors = [];
$chart_border_colors = [];

$color_map = [
    'English Club' => ['#FF00FF', '#CC00CC'],
    'SciMath Club' => ['#008000', '#006600'],
    'SamFilko Club' => ['#00CED1', '#00A0A0'],
    'Sports Club' => ['#800000', '#600000']
];

foreach ($club_stats as $club) {
    $chart_labels[] = $club['club_name'];
    $chart_data[] = (int)$club['current_members'];
    
    $colors = $color_map[$club['club_name']] ?? ['#6c757d', '#495057'];
    $chart_colors[] = $colors[0];
    $chart_border_colors[] = $colors[1];
}

// Get organizations for payment status charts
try {
    $stmt = $pdo->prepare("SELECT id, org_name, org_code FROM organizations ORDER BY org_name");
    $stmt->execute();
    $organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $organizations = [];
}

// Prepare payment statistics for each organization
$payment_stats = [];
foreach ($organizations as $org) {
    try {
        // Count total records for this organization
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as total
            FROM imported_data idata
            JOIN import_history ih ON idata.import_id = ih.id
            WHERE ih.folder_id = ? AND ih.folder_type = 'organization'
        ");
        $stmt->execute([$org['id']]);
        $total = $stmt->fetchColumn();
        
        // Count paid records (with control numbers)
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as paid
            FROM imported_data idata
            JOIN import_history ih ON idata.import_id = ih.id
            WHERE ih.folder_id = ? AND ih.folder_type = 'organization' 
            AND idata.control_no IS NOT NULL AND idata.control_no != ''
        ");
        $stmt->execute([$org['id']]);
        $paid = $stmt->fetchColumn();
        
        // Count unpaid records (without control numbers)
        $unpaid = $total - $paid;
        
        $payment_stats[$org['org_code']] = [
            'total' => $total,
            'paid' => $paid,
            'unpaid' => $unpaid
        ];
    } catch(PDOException $e) {
        $payment_stats[$org['org_code']] = [
            'total' => 0,
            'paid' => 0,
            'unpaid' => 0
        ];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - TROVE</title>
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
            position: relative;
        }
        
        .card-stats::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 5px;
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
        
        /* Chart container styling */
        .chart-container {
            position: relative;
            height: 300px;
            width: 100%;
        }
        
        /* Center label for donut charts */
        .chart-center-label {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            text-align: center;
            font-weight: bold;
            font-size: 1.2rem;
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
                        <h5><?php echo htmlspecialchars($admin_name); ?></h5>
                    </div>
                </div>
                
                <nav class="nav flex-column">
                    <a class="nav-link active" href="dashboard.php">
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
                            <h4 class="mb-0">Dashboard</h4>
                            <div class="d-flex align-items-center">
                                <div class="dropdown">
                                    <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <img src="<?php echo htmlspecialchars($admin_profile_photo); ?>" alt="Profile" class="rounded-circle me-2" width="30" height="30">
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
                    <!-- Club Member Count Cards -->
                    <div class="row g-4 mb-4">
                        <?php if (!empty($club_stats)): ?>
                            <?php foreach ($club_stats as $club): ?>
                                <?php 
                                    // Define colors for each club
                                    $colors = [
                                        'English Club' => '#FF00FF',
                                        'SciMath Club' => '#008000',
                                        'SamFilko Club' => '#00CED1',
                                        'Sports Club' => '#800000'
                                    ];
                                    $color = $colors[$club['club_name']] ?? '#6c757d'; // Default gray if not found
                                    
                                    // Get current members and limit
                                    $current_members = (int)$club['current_members'];
                                    $members_limit = $club['members_limit'] ?? 'Unlimited';
                                    $display_limit = $club['members_limit'] ?? '∞';
                                ?>
                                <div class="col-md-3">
                                    <div class="card card-stats animate-on-scroll" style="border-left: 5px solid <?php echo $color; ?>;">
                                        <div class="card-body text-center">
                                            <h5 class="text-muted"><?php echo htmlspecialchars($club['club_name']); ?>'s Members</h5>
                                            <h2 class="fw-bold"><?php echo $current_members; ?>/<?php echo $display_limit; ?></h2>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="col-12">
                                <p class="text-muted text-center">No club data available.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Club Members Per Year Bar Graph -->
                    <div class="row g-4 mb-4">
                        <div class="col-12">
                            <div class="card animate-on-scroll">
                                <div class="card-header bg-white">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <h5 class="mb-0">Club Members Per Year</h5>
                                        <div class="d-flex gap-2">
                                            <label for="yearFilter" class="col-form-label me-2">Year:</label>
                                            <select id="yearFilter" class="form-select form-select-sm" style="width: auto;">
                                                <option value="all">All Years</option>
                                                <option value="2023">2023</option>
                                                <option value="2024">2024</option>
                                                <option value="2025" selected>2025</option>
                                            </select>
                                            <label for="semesterFilter" class="col-form-label me-2">Semester:</label>
                                            <select id="semesterFilter" class="form-select form-select-sm" style="width: auto;">
                                                <option value="all">All Semesters</option>
                                                <option value="1st">1st Semester</option>
                                                <option value="2nd">2nd Semester</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <canvas id="membersPerYearChart" height="300"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Payment Status Pie Charts -->
                    <div class="row g-4 mb-4">
                        <!-- PADC Payment Status Chart -->
                        <div class="col-md-3">
                            <div class="card animate-on-scroll">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0 text-center fw-bold">PADC</h5>
                                </div>
                                <div class="card-body">
                                    <div class="chart-container">
                                        <canvas id="padcChart"></canvas>
                                        <div class="chart-center-label">0<br><small>Total</small></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- SSG Payment Status Chart -->
                        <div class="col-md-3">
                            <div class="card animate-on-scroll">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0 text-center fw-bold">SSG</h5>
                                </div>
                                <div class="card-body">
                                    <div class="chart-container">
                                        <canvas id="ssgChart"></canvas>
                                        <div class="chart-center-label">0<br><small>Total</small></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- LSC Payment Status Chart -->
                        <div class="col-md-3">
                            <div class="card animate-on-scroll">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0 text-center fw-bold">LSC</h5>
                                </div>
                                <div class="card-body">
                                    <div class="chart-container">
                                        <canvas id="lscChart"></canvas>
                                        <div class="chart-center-label">0<br><small>Total</small></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- JFMS Payment Status Chart -->
                        <div class="col-md-3">
                            <div class="card animate-on-scroll">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0 text-center fw-bold">JFMS</h5>
                                </div>
                                <div class="card-body">
                                    <div class="chart-container">
                                        <canvas id="jfmsChart"></canvas>
                                        <div class="chart-center-label">0<br><small>Total</small></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- JOES Payment Status Chart -->
                        <div class="col-md-3">
                            <div class="card animate-on-scroll">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0 text-center fw-bold">JOES</h5>
                                </div>
                                <div class="card-body">
                                    <div class="chart-container">
                                        <canvas id="joesChart"></canvas>
                                        <div class="chart-center-label">0<br><small>Total</small></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- YES Payment Status Chart -->
                        <div class="col-md-3">
                            <div class="card animate-on-scroll">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0 text-center fw-bold">YES</h5>
                                </div>
                                <div class="card-body">
                                    <div class="chart-container">
                                        <canvas id="yesChart"></canvas>
                                        <div class="chart-center-label">0<br><small>Total</small></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- YMO Payment Status Chart -->
                        <div class="col-md-3">
                            <div class="card animate-on-scroll">
                                <div class="card-header bg-white">
                                    <h5 class="mb-0 text-center fw-bold">YMO</h5>
                                </div>
                                <div class="card-body">
                                    <div class="chart-container">
                                        <canvas id="ymoChart"></canvas>
                                        <div class="chart-center-label">0<br><small>Total</small></div>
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
        // Club Members Per Year Bar Chart
        const membersPerYearCtx = document.getElementById('membersPerYearChart').getContext('2d');
        let membersPerYearChart;
        
        // Initialize chart with default data
        function initBarChart() {
            membersPerYearChart = new Chart(membersPerYearCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode($chart_labels); ?>,
                    datasets: [
                        {
                            data: <?php echo json_encode($chart_data); ?>,
                            backgroundColor: <?php echo json_encode($chart_colors); ?>,
                            borderColor: <?php echo json_encode($chart_border_colors); ?>,
                            borderWidth: 1
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: {
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: 'Number of Members'
                            }
                        },
                        x: {
                            title: {
                                display: true,
                                text: 'Clubs'
                            }
                        }
                    }
                }
            });
        }
        
        // Filter chart data based on selections
        function filterChartData() {
            const clubFilter = document.getElementById('clubFilter').value;
            const yearFilter = document.getElementById('yearFilter').value;
            const semesterFilter = document.getElementById('semesterFilter').value;
            
            // Define data for each year
            const yearData = {
                '2021': [180, 150, 220, 120],
                '2022': [200, 170, 250, 140],
                '2023': [220, 190, 280, 160],
                '2024': [235, 205, 300, 175],
                '2025': <?php echo json_encode($chart_data); ?>
            };
            
            // Update chart with selected year data
            const selectedYear = yearFilter === 'all' ? '2025' : yearFilter;
            const yearLabel = selectedYear;
            const clubData = yearData[selectedYear];
            
            membersPerYearChart.data.datasets[0].label = yearLabel;
            membersPerYearChart.data.datasets[0].data = clubData;
            // Maintain individual colors for each club
            membersPerYearChart.data.datasets[0].backgroundColor = <?php echo json_encode($chart_colors); ?>;
            membersPerYearChart.data.datasets[0].borderColor = <?php echo json_encode($chart_border_colors); ?>;
            membersPerYearChart.update();
        }
        
        // Initialize donut charts with the specified data
        function initDonutCharts() {
            // Chart data from PHP
            const paymentStats = <?php echo json_encode($payment_stats); ?>;
            
            // Function to create a chart for an organization
            function createOrgChart(canvasId, orgCode, orgName) {
                const stats = paymentStats[orgCode] || { total: 0, paid: 0, unpaid: 0 };
                const paid = stats.paid || 0;
                const unpaid = stats.unpaid || 0;
                const total = stats.total || 0;
                
                // Calculate percentages
                const paidPercent = total > 0 ? ((paid / total) * 100).toFixed(1) : 0;
                const unpaidPercent = total > 0 ? ((unpaid / total) * 100).toFixed(1) : 0;
                
                // Update the center label with total
                const centerLabel = document.querySelector(`#${canvasId}`).closest('.chart-container').querySelector('.chart-center-label');
                if (centerLabel) {
                    centerLabel.innerHTML = `${total}<br><small>Total</small>`;
                }
                
                const ctx = document.getElementById(canvasId).getContext('2d');
                return new Chart(ctx, {
                    type: 'doughnut',
                    data: {
                        labels: [`Paid: ${paid} (${paidPercent}%)`, `Unpaid: ${unpaid} (${unpaidPercent}%)`],
                        datasets: [{
                            data: [paid, unpaid],
                            backgroundColor: [
                                '#4169E1', // Royal Blue for Paid
                                '#D3D3D3'  // Light Gray for Unpaid
                            ],
                            borderColor: '#fff',
                            borderWidth: 2,
                            hoverOffset: 10
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '70%', // Creates the donut effect
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: {
                                    padding: 20,
                                    usePointStyle: true,
                                    font: {
                                        size: 12
                                    }
                                }
                            },
                            tooltip: {
                                enabled: false // Disable tooltips since labels are in the legend
                            }
                        }
                    }
                });
            }
            
            // Create charts for each organization
            createOrgChart('padcChart', 'PADC', 'PADC');
            createOrgChart('ssgChart', 'SSG', 'SSG');
            createOrgChart('lscChart', 'LSC', 'LSC');
            createOrgChart('jfmsChart', 'JFMS', 'JFMS');
            createOrgChart('joesChart', 'JOES', 'JOES');
            createOrgChart('yesChart', 'YES', 'YES');
            createOrgChart('ymoChart', 'YMO', 'YMO');
        }
        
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
            
            // Initialize the charts
            initBarChart();
            initDonutCharts();
        });
    </script>
    <?php outputSessionSecurityScript(); ?>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>