<?php
session_start();
require_once '../config/config.php';

// Check if user is admin or SSG admin
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'adminssg')) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit();
}

// Check if it's a POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

// Debug: Log all POST data
error_log('POST data received: ' . print_r($_POST, true));

// Get the POST data
$folderId = isset($_POST['folderId']) ? (int)$_POST['folderId'] : 0;
$folderType = isset($_POST['folderType']) ? trim($_POST['folderType']) : '';
$semester = isset($_POST['semester']) ? trim($_POST['semester']) : '';

// Debug: Log parsed values
error_log("Parsed values: folderId=$folderId, folderType=$folderType, semester=$semester");

// Validate input
if (empty($folderId) || empty($folderType) || empty($semester)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Folder, folder type, and semester are required']);
    exit();
}

if (!in_array($folderType, ['club', 'organization'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid folder type']);
    exit();
}

// Validate that semester is not empty
if (empty($semester)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'File title is required']);
    exit();
}

// Debug: Log file upload data
error_log('FILES data: ' . print_r($_FILES, true));

// Check if file was uploaded
if (!isset($_FILES['excelFile']) || $_FILES['excelFile']['error'] !== UPLOAD_ERR_OK) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'File upload error']);
    exit();
}

// Check file type (allow CSV and Excel files)
$allowedTypes = [
    'text/csv',
    'application/csv',
    'text/plain',
    'application/vnd.ms-excel',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
];

// Also check file extension for additional validation
$allowedExtensions = ['csv', 'xls', 'xlsx'];
$fileExtension = strtolower(pathinfo($_FILES['excelFile']['name'], PATHINFO_EXTENSION));
if (!in_array($fileExtension, $allowedExtensions)) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid file extension. Please upload a CSV, XLS, or XLSX file.']);
    exit();
}

try {
    // Process file based on extension
    if ($fileExtension === 'csv') {
        // Process CSV file
        $file = fopen($_FILES['excelFile']['tmp_name'], 'r');
        if (!$file) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Failed to open uploaded CSV file']);
            exit();
        }
        
        // Read and skip header row
        $header = fgetcsv($file);
        
        // Process CSV data
        $importedCount = 0;
        $errors = [];
        $rowNumber = 1; // Start from 1 since we skipped the header
        $processedData = [];
        
        while (($rowData = fgetcsv($file)) !== FALSE) {
            // Store the row data for processing after we have the importId
            $processedData[] = [
                'rowData' => $rowData,
                'rowNumber' => $rowNumber
            ];
            $rowNumber++;
        }

        fclose($file);

        // Store file information in database with semester-based name
        $importId = null;
        try {
            $fileName = $semester . ' Data.csv';
            $stmt = $pdo->prepare("INSERT INTO import_history (admin_id, folder_id, folder_type, file_name, file_type, records_imported, semester, status) VALUES (?, ?, ?, ?, 'csv', ?, ?, 'success')");
            $stmt->execute([1, $folderId, $folderType, $fileName, count($processedData), $semester]);
            $importId = $pdo->lastInsertId();
        } catch (Exception $e) {
            // Log error but don't stop the process
            error_log('Failed to store file info: ' . $e->getMessage());
        }

        // Process and store the actual data if we have an importId
        if ($importId) {
            try {
                // Update the records_imported count with actual imported count
                $stmt = $pdo->prepare("UPDATE import_history SET records_imported = ? WHERE id = ?");
                $stmt->execute([count($processedData), $importId]);
                
                // Get the folder name for club_org field
                $folderName = '';
                if ($folderType === 'club') {
                    $stmt = $pdo->prepare("SELECT club_name FROM clubs WHERE id = ?");
                    $stmt->execute([$folderId]);
                    $folderName = $stmt->fetchColumn();
                } else if ($folderType === 'organization') {
                    $stmt = $pdo->prepare("SELECT org_name FROM organizations WHERE id = ?");
                    $stmt->execute([$folderId]);
                    $folderName = $stmt->fetchColumn();
                }
                
                // Store the actual data
                $dataStmt = $pdo->prepare("INSERT INTO imported_data (import_id, club_org, student_name, course, year_level_section, email, semester, control_no) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                
                foreach ($processedData as $data) {
                    $rowData = $data['rowData'];
                    // Parse the row data according to the expected format:
                    // Student Name, Course, Year Level & Section, Email, Semester, Control No.
                    $studentName = isset($rowData[0]) ? trim($rowData[0]) : '';
                    $course = isset($rowData[1]) ? trim($rowData[1]) : '';
                    $yearLevelSection = isset($rowData[2]) ? trim($rowData[2]) : '';
                    $email = isset($rowData[3]) ? trim($rowData[3]) : '';
                    $rowSemester = isset($rowData[4]) ? trim($rowData[4]) : '';
                    $controlNo = isset($rowData[5]) ? trim($rowData[5]) : '';
                    
                    // Use the file semester if row semester is empty
                    $actualSemester = !empty($rowSemester) ? $rowSemester : $semester;
                    
                    $dataStmt->execute([$importId, $folderName, $studentName, $course, $yearLevelSection, $email, $actualSemester, $controlNo]);
                }
            } catch (Exception $e) {
                error_log('Failed to store detailed data: ' . $e->getMessage());
            }
        }
        
        // Get the file info for display
        $fileInfo = [
            'id' => $importId, // Add importId to fileInfo
            'name' => $semester . ' Data.csv',
            'type' => 'csv',
            'recordCount' => count($processedData),
            'semester' => $semester
        ];
        
        if (empty($errors)) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true, 
                'message' => "Successfully imported " . count($processedData) . " records from CSV",
                'importedCount' => count($processedData),
                'fileInfo' => $fileInfo
            ]);
        } else {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => true,
                'message' => "Imported " . count($processedData) . " records from CSV with some errors",
                'importedCount' => count($processedData),
                'errors' => $errors,
                'fileInfo' => $fileInfo
            ]);
        }
    } else {
        // Process Excel file (XLS or XLSX)
        // Check if PhpSpreadsheet is available
        if (!class_exists('PhpOffice\PhpSpreadsheet\IOFactory')) {
            // Try to include it
            $spreadsheetPath = __DIR__ . '/../vendor/autoload.php';
            if (file_exists($spreadsheetPath)) {
                require_once $spreadsheetPath;
            }
        }
        
        // Check again if class is available
        if (!class_exists('PhpOffice\PhpSpreadsheet\IOFactory')) {
            // Fallback: Try to process as CSV if it's a simple Excel file
            // This is a limited fallback and may not work for complex Excel files
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Excel processing library not available. Please install PhpSpreadsheet using Composer. Run: composer install. For now, please use CSV files instead.']);
            exit();
        }
        
        try {
            $inputFileType = \PhpOffice\PhpSpreadsheet\IOFactory::identify($_FILES['excelFile']['tmp_name']);
            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReader($inputFileType);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($_FILES['excelFile']['tmp_name']);
            
            $worksheet = $spreadsheet->getActiveSheet();
            $highestRow = $worksheet->getHighestRow();
            
            // Process data starting from row 2 (assuming row 1 has headers)
            $importedCount = 0;
            $errors = [];
            $processedData = [];
            
            for ($row = 2; $row <= $highestRow; $row++) {
                $rowData = [];
                for ($col = 'A'; $col <= 'F'; $col++) { // Assuming 6 columns max
                    $rowData[] = $worksheet->getCell($col . $row)->getValue();
                }
                
                // Skip empty rows
                if (empty(array_filter($rowData))) {
                    continue;
                }

                // Store the row data for processing after we have the importId
                $processedData[] = [
                    'rowData' => $rowData,
                    'rowNumber' => $row - 2
                ];
            }
            
            // Store file information in database with semester-based name
            $importId = null;
            try {
                $fileName = $semester . ' Data.xlsx';
                $stmt = $pdo->prepare("INSERT INTO import_history (admin_id, folder_id, folder_type, file_name, file_type, records_imported, semester, status) VALUES (?, ?, ?, ?, 'xlsx', ?, ?, 'success')");
                $stmt->execute([1, $folderId, $folderType, $fileName, count($processedData), $semester]);
                $importId = $pdo->lastInsertId();
            } catch (Exception $e) {
                // Log error but don't stop the process
                error_log('Failed to store file info: ' . $e->getMessage());
            }
            
            // Process and store the actual data if we have an importId
            if ($importId) {
                try {
                    // Update the records_imported count with actual imported count
                    $stmt = $pdo->prepare("UPDATE import_history SET records_imported = ? WHERE id = ?");
                    $stmt->execute([count($processedData), $importId]);
                    
                    // Get the folder name for club_org field
                    $folderName = '';
                    if ($folderType === 'club') {
                        $stmt = $pdo->prepare("SELECT club_name FROM clubs WHERE id = ?");
                        $stmt->execute([$folderId]);
                        $folderName = $stmt->fetchColumn();
                    } else if ($folderType === 'organization') {
                        $stmt = $pdo->prepare("SELECT org_name FROM organizations WHERE id = ?");
                        $stmt->execute([$folderId]);
                        $folderName = $stmt->fetchColumn();
                    }
                    
                    // Store the actual data
                    $dataStmt = $pdo->prepare("INSERT INTO imported_data (import_id, club_org, student_name, course, year_level_section, email, semester, control_no) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    
                    foreach ($processedData as $data) {
                        $rowData = $data['rowData'];
                        // Parse the row data according to the expected format:
                        // Student Name, Course, Year Level & Section, Email, Semester, Control No.
                        $studentName = isset($rowData[0]) ? trim($rowData[0]) : '';
                        $course = isset($rowData[1]) ? trim($rowData[1]) : '';
                        $yearLevelSection = isset($rowData[2]) ? trim($rowData[2]) : '';
                        $email = isset($rowData[3]) ? trim($rowData[3]) : '';
                        $rowSemester = isset($rowData[4]) ? trim($rowData[4]) : '';
                        $controlNo = isset($rowData[5]) ? trim($rowData[5]) : '';
                        
                        // Use the file semester if row semester is empty
                        $actualSemester = !empty($rowSemester) ? $rowSemester : $semester;
                        
                        $dataStmt->execute([$importId, $folderName, $studentName, $course, $yearLevelSection, $email, $actualSemester, $controlNo]);
                    }
                } catch (Exception $e) {
                    error_log('Failed to store detailed data: ' . $e->getMessage());
                }
            }
            
            // Get the file info for display
            $fileInfo = [
                'id' => $importId, // Add importId to fileInfo
                'name' => $semester . ' Data.xlsx',
                'type' => 'excel',
                'recordCount' => count($processedData),
                'semester' => $semester
            ];
            
            if (empty($errors)) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true, 
                    'message' => "Successfully imported " . count($processedData) . " records from Excel",
                    'importedCount' => count($processedData),
                    'fileInfo' => $fileInfo
                ]);
            } else {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true,
                    'message' => "Imported " . count($processedData) . " records from Excel with some errors",
                    'importedCount' => count($processedData),
                    'errors' => $errors,
                    'fileInfo' => $fileInfo
                ]);
            }
        } catch (Exception $e) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Error processing Excel file: ' . $e->getMessage()]);
            exit();
        }
    }
} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Error processing file: ' . $e->getMessage()]);
}

// No membership processing needed anymore
?>