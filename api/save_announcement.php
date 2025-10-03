<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include database connection
require_once '../config/database.php';

// Set content type to JSON
header('Content-Type: application/json');

// Check if user is logged in and is a teacher
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'teacher') {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access. Teacher access only.']);
    exit;
}

// Get JSON input
$json = file_get_contents('php://input');
$data = json_decode($json, true);

// Validate input
if (json_last_error() !== JSON_ERROR_NONE) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid JSON data']);
    exit;
}

// Validate required fields
$required_fields = ['title', 'content', 'type', 'target', 'pinned', 'teacher_id', 'teacher_name'];
foreach ($required_fields as $field) {
    if (!isset($data[$field]) || (is_string($data[$field]) && trim($data[$field]) === '')) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => "Missing required field: $field"]);
        exit;
    }
}

try {
    $database = new Database();
    $teacher_conn = $database->getConnection('teacher');
    
    // Start transaction
    $teacher_conn->beginTransaction();
    
    // Prepare SQL statement
    $query = "INSERT INTO announcements 
              (title, content, type, target, priority, is_pinned, teacher_id, teacher_name, start_date, end_date, is_active, created_at)
              VALUES 
              (:title, :content, :type, :target, :priority, :is_pinned, :teacher_id, :teacher_name, 
               :start_date, :end_date, 1, NOW())";
    
    $stmt = $teacher_conn->prepare($query);
    
    // Bind parameters
    $stmt->bindParam(':title', $data['title']);
    $stmt->bindParam(':content', $data['content']);
    $stmt->bindParam(':type', $data['type']);
    $stmt->bindParam(':target', $data['target']);
    $stmt->bindParam(':priority', $data['priority'] ?? 'medium');
    $stmt->bindParam(':is_pinned', $data['pinned'], PDO::PARAM_BOOL);
    $stmt->bindParam(':teacher_id', $data['teacher_id']);
    $stmt->bindParam(':teacher_name', $data['teacher_name']);
    $stmt->bindParam(':start_date', $data['start_date'] ?? date('Y-m-d H:i:s'));
    $end_date = !empty($data['end_date']) ? $data['end_date'] : null;
    $stmt->bindParam(':end_date', $end_date);
    
    // Execute the query
    $stmt->execute();
    
    // Get the ID of the newly created announcement
    $announcement_id = $teacher_conn->lastInsertId();
    
    // Commit the transaction
    $teacher_conn->commit();
    
    // Get the full announcement data to return
    $stmt = $teacher_conn->prepare("SELECT * FROM announcements WHERE id = ?");
    $stmt->execute([$announcement_id]);
    $announcement = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Format dates for display
    if ($announcement) {
        $date = new DateTime($announcement['start_date']);
        $announcement['formatted_date'] = $date->format('M j, Y');
        $announcement['is_read'] = false; // New announcement is unread by default
    }
    
    // Broadcast the new announcement
    broadcastNewAnnouncement($announcement);
    
    echo json_encode([
        'success' => true,
        'message' => 'Announcement published successfully',
        'announcement' => $announcement
    ]);
    
} catch (PDOException $e) {
    // Rollback the transaction on error
    if (isset($teacher_conn) && $teacher_conn->inTransaction()) {
        $teacher_conn->rollBack();
    }
    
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

/**
 * Broadcast a new announcement to all connected clients
 */
function broadcastNewAnnouncement($announcement) {
    // In a real application, you would use WebSockets or Server-Sent Events (SSE) here
    // For this example, we'll just log the broadcast
    error_log("Broadcasting new announcement: " . $announcement['title']);
    
    // You would typically have a WebSocket server or similar to handle real-time updates
    // For example:
    // $context = new ZMQContext();
    // $socket = $context->getSocket(ZMQ::SOCKET_PUSH, 'my pusher');
    // $socket->connect("tcp://localhost:5555");
    // $socket->send(json_encode([
    //     'event' => 'new_announcement',
    //     'data' => $announcement
    // ]));
}
