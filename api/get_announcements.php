<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include database connection
require_once '../config/database.php';

// Set content type to JSON
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access. Please log in.']);
    exit;
}

try {
    $database = new Database();
    $conn = $database->getConnection('student');
    
    // Get student ID from session
    $student_id = $_SESSION['user_id'];
    
    // Get active announcements
    $query = "SELECT a.*, 
                     (SELECT COUNT(*) FROM announcement_views av 
                      WHERE av.announcement_id = a.id AND av.student_id = :student_id) as is_read
              FROM announcements a 
              WHERE a.is_active = 1 
              AND (a.end_date IS NULL OR a.end_date >= NOW())
              ORDER BY 
                CASE a.priority 
                    WHEN 'high' THEN 1 
                    WHEN 'medium' THEN 2 
                    ELSE 3 
                END, 
                a.start_date DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':student_id', $student_id, PDO::PARAM_INT);
    $stmt->execute();
    $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format dates for display
    foreach ($announcements as &$announcement) {
        $date = new DateTime($announcement['start_date']);
        $announcement['formatted_date'] = $date->format('M j, Y');
        $announcement['is_read'] = (bool)$announcement['is_read'];
    }
    
    echo json_encode([
        'success' => true,
        'announcements' => $announcements
    ]);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
