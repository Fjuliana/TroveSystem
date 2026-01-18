<?php
require_once '../config/config.php';

// Check if user is logged in and is a treasurer
requireLogin();
checkRole('treasurer');

// Get treasurer info
$treasurer_name = $_SESSION['name'];
$treasurer_id = $_SESSION['username'];
$treasurer_db_id = $_SESSION['user_id'];

// Handle control number update for imported data
$update_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_id']) && isset($_POST['row_index']) && isset($_POST['control_no'])) {
    $import_id = $_POST['import_id'];
    $row_index = $_POST['row_index'];
    $control_no = $_POST['control_no'];
    
    try {
        // Get all records for this import_id ordered by id
        $stmt = $pdo->prepare("SELECT id FROM imported_data WHERE import_id = ? ORDER BY id");
        $stmt->execute([$import_id]);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Check if row_index is valid
        if (isset($records[$row_index])) {
            $record_id = $records[$row_index]['id'];
            
            // Update the control_no for this specific record
            $stmt = $pdo->prepare("UPDATE imported_data SET control_no = ? WHERE id = ?");
            $stmt->execute([$control_no, $record_id]);
            $update_message = 'Control number updated successfully!';
        } else {
            $update_message = 'Error: Invalid row index';
        }
    } catch(PDOException $e) {
        $update_message = 'Error updating control number: ' . $e->getMessage();
    }
}

// Handle bulk control number update for imported data
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_all']) && isset($_POST['import_id']) && isset($_POST['control_numbers'])) {
    $import_id = $_POST['import_id'];
    $control_numbers = $_POST['control_numbers'];
    
    try {
        // Get all records for this import_id ordered by id
        $stmt = $pdo->prepare("SELECT id FROM imported_data WHERE import_id = ? ORDER BY id");
        $stmt->execute([$import_id]);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Update each control number
        foreach ($control_numbers as $index => $control_no) {
            if (isset($records[$index])) {
                $record_id = $records[$index]['id'];
                $stmt = $pdo->prepare("UPDATE imported_data SET control_no = ? WHERE id = ?");
                $stmt->execute([$control_no, $record_id]);
            }
        }
        
        $update_message = 'All control numbers updated successfully!';
    } catch(PDOException $e) {
        $update_message = 'Error updating control numbers: ' . $e->getMessage();
    }
}

// Get treasurer profile photo
try {
    $stmt = $pdo->prepare("SELECT profile_photo FROM treasurers WHERE id = ?");
    $stmt->execute([$treasurer_db_id]);
    $treasurer_profile_photo = $stmt->fetchColumn();
    
    if (empty($treasurer_profile_photo)) {
        $treasurer_profile_photo = 'uploads/profile_photos/default.png';
    }
} catch(PDOException $e) {
    $treasurer_profile_photo = 'uploads/profile_photos/default.png';
}

// Get club ID and name for this treasurer
$club_id = null;
$club_name = null;
try {
    $stmt = $pdo->prepare("SELECT club_id FROM treasurers WHERE id = ?");
    $stmt->execute([$treasurer_db_id]);
    $club_id = $stmt->fetchColumn();
    
    if ($club_id) {
        $stmt = $pdo->prepare("SELECT club_name FROM clubs WHERE id = ?");
        $stmt->execute([$club_id]);
        $club_name = $stmt->fetchColumn();
    }
} catch(PDOException $e) {
    $club_id = null;
    $club_name = null;
}

// Fetch import history for this club
$imported_files = [];
if ($club_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT ih.id, ih.file_name, ih.records_imported, ih.semester, ih.import_date, c.club_name as club_org
            FROM import_history ih
            JOIN clubs c ON ih.folder_id = c.id AND ih.folder_type = 'club'
            WHERE ih.folder_id = ? AND ih.folder_type = 'club'
            ORDER BY ih.import_date DESC
        ");
        $stmt->execute([$club_id]);
        $imported_files = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        $imported_files = [];
    }
}

// Fetch imported data for selected import file
$imported_data = [];
$selected_import_id = isset($_GET['import_id']) ? (int)$_GET['import_id'] : (isset($imported_files[0]['id']) ? $imported_files[0]['id'] : null);

if ($selected_import_id) {
    try {
        $stmt = $pdo->prepare("
            SELECT id, student_name, course, year_level_section, email, semester, control_no
            FROM imported_data 
            WHERE import_id = ? 
            ORDER BY id
        ");
        $stmt->execute([$selected_import_id]);
        $imported_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        $imported_data = [];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>List of Members - TROVE</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #4F46E5;
            --secondary-color: #7C3AED;
        }
        
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .sidebar {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            min-height: 100vh;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.1);
        }
        
        .nav-link {
            color: rgba(255, 255, 255, 0.8);
            margin: 5px 0;
            border-radius: 5px;
            transition: all 0.3s ease;
        }
        
        .nav-link:hover, .nav-link.active {
            color: white;
            background-color: rgba(255, 255, 255, 0.1);
            transform: translateX(5px);
        }
        
        .controls-section {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        
        .btn-download {
            background: #6c757d;
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 5px;
            font-size: 14px;
            margin-bottom: 15px;
        }
        
        .btn-download:hover {
            background: #5a6268;
            color: white;
        }
        
        .btn-add-member {
            background: var(--primary-color);
            color: white;
            border: none;
            padding: 10px 24px;
            border-radius: 5px;
            font-weight: 600;
        }
        
        .btn-add-member:hover {
            background: var(--secondary-color);
            color: white;
        }
        
        .search-box {
            border: 1px solid #dee2e6;
            border-radius: 5px;
            padding: 8px 15px;
            width: 300px;
        }
        
        .filter-dropdown {
            border: 1px solid #dee2e6;
            border-radius: 5px;
            padding: 8px 15px;
            min-width: 150px;
        }
        
        .members-table {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        
        .members-table table {
            margin: 0;
        }
        
        .members-table thead th {
            background: #f8f9fa;
            color: #495057;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 12px;
            padding: 15px;
            border-bottom: 2px solid #dee2e6;
        }
        
        .members-table tbody td {
            padding: 12px 15px;
            vertical-align: middle;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .members-table tbody tr:hover {
            background: #f8f9fa;
        }
        
        .control-no-input {
            border: 1px solid #ced4da;
            border-radius: 4px;
            padding: 6px 10px;
            width: 120px;
            font-size: 14px;
        }
        
        .control-no-input:focus {
            border-color: var(--primary-color);
            outline: none;
            box-shadow: 0 0 0 0.2rem rgba(79, 70, 229, 0.25);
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
                    <a class="nav-link active" href="list_of_members.php">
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
            <div class="col-lg-10 p-0">
                <!-- Top Bar -->
                <div class="bg-white shadow-sm">
                    <div class="container-fluid">
                        <div class="d-flex justify-content-between align-items-center py-3">
                            <h4 class="mb-0">List of Members</h4>
                            <div class="d-flex align-items-center">
                                <div class="dropdown">
                                    <button class="btn btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                        <img src="<?php echo htmlspecialchars($treasurer_profile_photo); ?>" alt="Profile" class="rounded-circle me-2" width="30" height="30" style="object-fit: cover;">
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li><a class="dropdown-item" href="settings.php"><i class="fas fa-user me-2"></i>Profile</a></li>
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
                <div class="container-fluid p-4">
                    <?php if ($update_message): ?>
                        <div class="alert alert-info alert-dismissible fade show" role="alert">
                            <?php echo htmlspecialchars($update_message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- File Selection -->
                    <div class="controls-section">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                            <h5 class="mb-0">Imported Files</h5>
                            <div class="d-flex gap-3">
                                <select class="form-select filter-dropdown" id="fileFilter" onchange="location = 'list_of_members.php?import_id=' + this.value;">
                                    <option value="">Select Imported File:</option>
                                    <?php foreach ($imported_files as $file): ?>
                                        <option value="<?php echo $file['id']; ?>" <?php echo ($selected_import_id == $file['id']) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($file['file_name'] . ' (' . $file['semester'] . ')'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Members Table -->
                    <div class="members-table">
                        <table class="table table-borderless mb-0">
                            <thead>
                                <tr>
                                    <th>Student Name</th>
                                    <th>Course</th>
                                    <th>Year Level and Section</th>
                                    <th>Email</th>
                                    <th>Semester</th>
                                    <th>
                                        Control No.
                                        <?php if (!empty($imported_data)): ?>
                                            <button class="btn btn-sm btn-primary ms-2" id="saveAllBtn" onclick="saveAllControlNumbers()">
                                                Save All
                                            </button>
                                        <?php endif; ?>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($imported_data)): ?>
                                    <?php foreach ($imported_data as $index => $data): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($data['student_name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($data['course']); ?></td>
                                            <td><?php echo htmlspecialchars($data['year_level_section']); ?></td>
                                            <td><?php echo htmlspecialchars($data['email']); ?></td>
                                            <td><?php echo htmlspecialchars($data['semester']); ?></td>
                                            <td>
                                                <input type="text" 
                                                       class="control-no-input form-control form-control-sm" 
                                                       value="<?php echo htmlspecialchars($data['control_no']); ?>" 
                                                       data-row-index="<?php echo $index; ?>"
                                                       placeholder="Enter control no"
                                                       style="width: 120px; display: inline-block;"
                                                       <?php if (!empty($data['control_no']) && strpos($data['control_no'], 'PAY-') === 0) echo 'readonly'; ?>
                                                       onkeypress="return event.charCode >= 48 && event.charCode <= 57">
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-4 text-muted">
                                            <?php if (empty($imported_files)): ?>
                                                No imported files found for this club.
                                            <?php else: ?>
                                                No data found in selected file. Please select a file from the dropdown.
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Hidden form for saving all control numbers -->
                    <?php if (!empty($imported_data) && $selected_import_id): ?>
                        <form id="saveAllForm" method="POST" style="display: none;">
                            <input type="hidden" name="save_all" value="1">
                            <input type="hidden" name="import_id" value="<?php echo $selected_import_id; ?>">
                            <?php foreach ($imported_data as $index => $data): ?>
                                <input type="hidden" name="control_numbers[<?php echo $index; ?>]" value="" id="control_number_<?php echo $index; ?>">
                            <?php endforeach; ?>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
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
                <div class="modal-body">
                    <form id="addMemberForm">
                        <div class="mb-3">
                            <label class="form-label">Student Name</label>
                            <input type="text" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Course</label>
                            <select class="form-select" required>
                                <option value="">Select Course</option>
                                <option value="BSIT">BSIT</option>
                                <option value="BSBA">BSBA</option>
                                <option value="BEED">BEED</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Semester</label>
                            <select class="form-select" required>
                                <option value="1st">1st Semester</option>
                                <option value="2nd">2nd Semester</option>
                            </select>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary">Add Member</button>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Handle control number updates
        document.addEventListener('DOMContentLoaded', function() {
            // Focus on the first control no input when page loads
            const firstInput = document.querySelector('.control-no-input');
            if (firstInput) {
                firstInput.focus();
            }
        });
        
        // Handle real-time control number updates
        document.addEventListener('change', function(e) {
            // Check if the changed element is a control number input
            if (e.target.classList.contains('control-no-input')) {
                updateControlNumber(e.target);
            }
        });

        // Function to update individual control number
        function updateControlNumber(inputElement) {
            // Check if the input is readonly (auto-generated control number)
            if (inputElement.hasAttribute('readonly')) {
                return; // Don't update readonly fields
            }
            
            const importId = document.querySelector('select[name="fileFilter"]').value;
            const rowIndex = inputElement.getAttribute('data-row-index');
            const controlNo = inputElement.value;

            // Validate we have the required data
            if (!importId || rowIndex === null) {
                console.error('Missing required data for control number update');
                return;
            }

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

        // Add event listener for the Add Member form submission
        document.addEventListener('DOMContentLoaded', function() {
            const addMemberButton = document.querySelector('#addMemberModal .btn-primary');
            if (addMemberButton) {
                addMemberButton.addEventListener('click', function(e) {
                    e.preventDefault();
                    
                    // Get form values
                    const studentName = document.querySelector('#addMemberModal input[type="text"]').value.trim();
                    const course = document.querySelector('#addMemberModal select').value;
                    const semester = document.querySelector('#addMemberModal select:nth-of-type(2)').value;
                    const section = 'N/A'; // Default value since there's no section field in the modal
                    
                    // Get the selected import ID from the dropdown
                    const importId = document.querySelector('select[name="fileFilter"]').value;
                    
                    // Validate required fields
                    if (!studentName || !course || !semester || !importId) {
                        alert('Please fill in all required fields.');
                        return;
                    }
                    
                    // For treasurer's page, we'll generate a control number or use a placeholder
                    const controlNo = 'T' + Date.now().toString().substr(-6); // Generate a temporary control number
                    
                    // Create FormData object to send data
                    const formData = new FormData();
                    formData.append('import_id', importId);
                    formData.append('student_name', studentName);
                    formData.append('course', course);
                    formData.append('year_level_section', section);
                    formData.append('semester', semester);
                    formData.append('control_no', controlNo);
                    formData.append('email', ''); // Empty email since there's no email field in the modal
                    
                    // Send AJAX request to add member
                    fetch('../processing/add_member.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            // Reload the page to show the new member
                            location.reload();
                        } else {
                            alert('Error adding member: ' + data.message);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('An error occurred while adding the member.');
                    });
                });
            }
        });

        // Save all control numbers function
        function saveAllControlNumbers() {
            // Get all control number inputs
            const inputs = document.querySelectorAll('.control-no-input');
            const form = document.getElementById('saveAllForm');
            
            // Update hidden form fields with current values, but skip readonly fields
            inputs.forEach(function(input, index) {
                const hiddenInput = document.getElementById('control_number_' + index);
                if (hiddenInput) {
                    // Only update if the field is not readonly (i.e., not auto-generated)
                    if (input.hasAttribute('readonly')) {
                        hiddenInput.value = input.value; // Keep the original value
                    } else {
                        hiddenInput.value = input.value; // Update with new value
                    }
                }
            });
            
            // Submit the form
            if (form) {
                form.submit();
            }
        }
    </script>
</body>
</html>