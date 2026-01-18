<?php
require_once '../config/config.php';

// Check if user is logged in and is a treasurer
requireLogin();
checkRole('treasurer');

// Get treasurer info
$treasurer_id = $_SESSION['user_id'];

// Set headers for file download
header('Content-Type: application/sql');
header('Content-Disposition: attachment; filename="complete_pending_payments_export_' . date('Y-m-d_H-i-s') . '.sql"');

// Output SQL header
echo "-- Complete SQL export of pending payments for TROVE system\n";
echo "-- Exported on " . date('Y-m-d H:i:s') . "\n";
echo "-- Exported by Treasurer ID: " . $treasurer_id . "\n\n";

try {
    // Export students data related to pending payments
    $stmt = $pdo->prepare("SELECT DISTINCT s.id, s.full_name, s.email, s.course, s.year_level_section, s.profile_photo
                          FROM students s
                          JOIN transactions t ON s.id = t.student_id
                          JOIN treasurers tr ON (t.club_id = tr.club_id OR t.club_id = tr.organization_id)
                          WHERE t.status = 'pending' AND tr.id = ?");
    $stmt->execute([$treasurer_id]);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (count($students) > 0) {
        echo "-- Students data\n";
        echo "INSERT INTO students (id, full_name, email, course, year_level_section, profile_photo) VALUES\n";
        
        $values = [];
        foreach ($students as $student) {
            $value = "(" . 
                (int)$student['id'] . ", " .
                "'" . addslashes($student['full_name']) . "', " .
                "'" . addslashes($student['email']) . "', " .
                "'" . addslashes($student['course']) . "', " .
                "'" . addslashes($student['year_level_section']) . "', " .
                "'" . addslashes($student['profile_photo']) . "')";
            
            $values[] = $value;
        }
        
        echo implode(",\n", $values) . ";\n\n";
    }
    
    // Export clubs/organizations data related to pending payments
    $stmt = $pdo->prepare("SELECT DISTINCT c.id, c.club_name, c.description, c.logo
                          FROM clubs c
                          JOIN transactions t ON c.id = t.club_id
                          JOIN treasurers tr ON t.club_id = tr.club_id
                          WHERE t.status = 'pending' AND tr.id = ?
                          AND c.id IS NOT NULL");
    $stmt->execute([$treasurer_id]);
    $clubs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (count($clubs) > 0) {
        echo "-- Clubs data\n";
        echo "INSERT INTO clubs (id, club_name, description, logo) VALUES\n";
        
        $values = [];
        foreach ($clubs as $club) {
            $value = "(" . 
                (int)$club['id'] . ", " .
                "'" . addslashes($club['club_name']) . "', " .
                "'" . addslashes($club['description']) . "', " .
                "'" . addslashes($club['logo']) . "')";
            
            $values[] = $value;
        }
        
        echo implode(",\n", $values) . ";\n\n";
    }
    
    // Export organizations data related to pending payments
    $stmt = $pdo->prepare("SELECT DISTINCT o.id, o.org_name, o.description, o.logo
                          FROM organizations o
                          JOIN transactions t ON o.id = t.club_id
                          JOIN treasurers tr ON t.club_id = tr.organization_id
                          WHERE t.status = 'pending' AND tr.id = ?
                          AND o.id IS NOT NULL");
    $stmt->execute([$treasurer_id]);
    $organizations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (count($organizations) > 0) {
        echo "-- Organizations data\n";
        echo "INSERT INTO organizations (id, org_name, description, logo) VALUES\n";
        
        $values = [];
        foreach ($organizations as $org) {
            $value = "(" . 
                (int)$org['id'] . ", " .
                "'" . addslashes($org['org_name']) . "', " .
                "'" . addslashes($org['description']) . "', " .
                "'" . addslashes($org['logo']) . "')";
            
            $values[] = $value;
        }
        
        echo implode(",\n", $values) . ";\n\n";
    }
    
    // Export pending payments data
    $stmt = $pdo->prepare("SELECT t.id, t.student_id, t.reference_no, t.proof_of_payment, t.submitted_at, t.transaction_type, t.status, t.club_id,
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
    
    if (count($pending_payments) > 0) {
        echo "-- Pending payments data\n";
        echo "INSERT INTO transactions (id, student_id, reference_no, proof_of_payment, submitted_at, transaction_type, status, club_id) VALUES\n";
        
        $values = [];
        foreach ($pending_payments as $index => $payment) {
            $value = "(" . 
                (int)$payment['id'] . ", " .
                (int)$payment['student_id'] . ", " .
                "'" . addslashes($payment['reference_no']) . "', " .
                "'" . addslashes($payment['proof_of_payment']) . "', " .
                "'" . addslashes($payment['submitted_at']) . "', " .
                "'" . addslashes($payment['transaction_type']) . "', " .
                "'pending', " .
                (int)$payment['club_id'] . ")";
            
            $values[] = $value;
        }
        
        echo implode(",\n", $values) . ";\n\n";
    } else {
        echo "-- No pending payments found\n\n";
    }
    
    // Add instructions for approval/decline
    echo "-- To approve a payment, use:\n";
    echo "-- UPDATE transactions SET status = 'approved', updated_at = NOW() WHERE id = [transaction_id];\n\n";
    
    echo "-- To decline a payment, use:\n";
    echo "-- UPDATE transactions SET status = 'declined', updated_at = NOW() WHERE id = [transaction_id];\n";
    
} catch(PDOException $e) {
    echo "-- Error exporting data: " . $e->getMessage() . "\n";
}

exit;
?>