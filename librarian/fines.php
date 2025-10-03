<?php
// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

// Check if user is logged in and is a librarian
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'librarian') {
    header('Location: /San%20Agustin/login.php');
    exit();
}

try {
    // Include necessary files
    require_once __DIR__ . '/../config/database.php';
    
    // Create database instance
    $database = new Database();
    
    // Get user info from login_db
    $loginConn = $database->getConnection('');
    $user_id = $_SESSION['user_id'];
    
    $query = "SELECT id, username, email, role FROM users WHERE id = :user_id AND role = 'librarian' LIMIT 1";
    $stmt = $loginConn->prepare($query);
    $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $stmt->execute();
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        throw new Exception("User not found or unauthorized access");
    }
    
    // Get librarian details from librarian_db
    $conn = $database->getConnection('librarian');
    
    // Get or create librarian profile
    $query = "SELECT * FROM librarians WHERE user_id = :user_id LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $stmt->execute();
    $librarianData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$librarianData) {
        $librarian_id = 'LIB' . strtoupper(substr($user['username'], 0, 3)) . str_pad($user_id, 4, '0', STR_PAD_LEFT);
        $first_name = ucfirst($user['username']);
        $last_name = 'Librarian';
        
        $query = "INSERT INTO librarians (user_id, librarian_id, first_name, last_name) 
                 VALUES (:user_id, :librarian_id, :first_name, :last_name)";
        $stmt = $conn->prepare($query);
        
        $stmt->execute([
            ':user_id' => $user_id,
            ':librarian_id' => $librarian_id,
            ':first_name' => $first_name,
            ':last_name' => $last_name
        ]);
        
        $librarianData = [
            'id' => $conn->lastInsertId(),
            'user_id' => $user_id,
            'librarian_id' => $librarian_id,
            'first_name' => $first_name,
            'last_name' => $last_name
        ];
    }
    
    // Combine user and librarian data
    $userData = array_merge($user, $librarianData);
    $pageTitle = 'Fines & Payments - ' . htmlspecialchars($userData['first_name'] . ' ' . $userData['last_name']);
    
    // Check if fines table exists, if not create it
    $checkTable = $conn->query("SHOW TABLES LIKE 'fines'");
    if ($checkTable->rowCount() === 0) {
        $createTable = "CREATE TABLE IF NOT EXISTS `fines` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `transaction_id` int(11) NOT NULL,
            `patron_id` int(11) NOT NULL,
            `amount` decimal(10,2) NOT NULL,
            `reason` enum('overdue','damaged','lost') NOT NULL,
            `status` enum('pending','paid','waived') NOT NULL DEFAULT 'pending',
            `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
            `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
            PRIMARY KEY (`id`),
            KEY `transaction_id` (`transaction_id`),
            KEY `patron_id` (`patron_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
        $conn->query($createTable);
    }

    // Check if payments table exists, if not create it
    $checkTable = $conn->query("SHOW TABLES LIKE 'payments'");
    if ($checkTable->rowCount() === 0) {
        $createTable = "CREATE TABLE IF NOT EXISTS `payments` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `fine_id` int(11) NOT NULL,
            `amount` decimal(10,2) NOT NULL,
            `payment_method` enum('cash','credit_card','debit_card','online','check') NOT NULL,
            `transaction_id` varchar(100) DEFAULT NULL,
            `notes` text DEFAULT NULL,
            `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
            `created_by` int(11) NOT NULL,
            PRIMARY KEY (`id`),
            KEY `fine_id` (`fine_id`),
            KEY `created_by` (`created_by`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
        $conn->query($createTable);
    }

    // Initialize variables
    $search = $_GET['search'] ?? '';
    $status = $_GET['status'] ?? 'all';
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $perPage = 15;
    $offset = ($page - 1) * $perPage;

    // Build the query
    $query = "SELECT f.*, 
              CONCAT(p.first_name, ' ', p.last_name) as patron_name,
              p.email as patron_card,
              b.title as book_title,
              bl.checkout_date, bl.due_date, bl.return_date,
              (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE fine_id = f.id) as amount_paid,
              (f.amount - (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE fine_id = f.id)) as amount_due
              FROM fines f
              JOIN book_loans bl ON f.transaction_id = bl.id
              JOIN books b ON bl.book_id = b.id
              JOIN patrons p ON f.patron_id = p.id
              WHERE 1=1";
              
    $countQuery = "SELECT COUNT(*) as total 
                   FROM fines f
                   JOIN book_loans bl ON f.transaction_id = bl.id
                   JOIN books b ON bl.book_id = b.id
                   JOIN patrons p ON f.patron_id = p.id
                   WHERE 1=1";

    $params = [];
    if (!empty($search)) {
        $query .= " AND (p.email = :search OR CONCAT(p.first_name, ' ', p.last_name) LIKE :search_term OR b.title LIKE :search_term)";
        $countQuery .= " AND (p.email = :search OR CONCAT(p.first_name, ' ', p.last_name) LIKE :search_term OR b.title LIKE :search_term)";
        $params[':search'] = $search;
        $params[':search_term'] = "%$search%";
    }

    if ($status !== 'all') {
        if ($status === 'unpaid') {
            $query .= " AND (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE fine_id = f.id) < f.amount";
            $countQuery .= " AND (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE fine_id = f.id) < f.amount";
        } else {
            $query .= " AND f.status = :status";
            $countQuery .= " AND f.status = :status";
            $params[':status'] = $status;
        }
    }

    // Get total count for pagination
    $countStmt = $conn->prepare($countQuery);
    $countStmt->execute($params);
    $totalFines = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
    $totalPages = ceil($totalFines / $perPage);

    // Add sorting and pagination to the query
    $query .= " ORDER BY f.created_at DESC LIMIT :limit OFFSET :offset";
    $params[':limit'] = $perPage;
    $params[':offset'] = $offset;

    // Execute the main query
    $stmt = $conn->prepare($query);
    foreach ($params as $key => &$value) {
        $stmt->bindParam($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    $fines = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get statistics
    $stats = [
        'total_fines' => 0,
        'total_collected' => 0,
        'total_outstanding' => 0,
        'total_waived' => 0
    ];

    $statsQuery = "SELECT 
        COUNT(*) as total_fines,
        SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END) as total_collected,
        SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END) - 
        COALESCE((SELECT SUM(amount) FROM payments p WHERE p.fine_id IN (
            SELECT id FROM fines WHERE status = 'pending'
        )), 0) as total_outstanding,
        SUM(CASE WHEN status = 'waived' THEN amount ELSE 0 END) as total_waived
        FROM fines";

    $result = $conn->query($statsQuery);
    if ($result) {
        $stats = array_merge($stats, $result->fetch(PDO::FETCH_ASSOC));
    }

    // Handle form submissions
    $message = '';
    $messageType = '';

    // Record a payment
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_payment'])) {
        $fineId = $_POST['fine_id'] ?? 0;
        $amount = (float)($_POST['amount'] ?? 0);
        $paymentMethod = $_POST['payment_method'] ?? '';
        $transactionId = $_POST['transaction_id'] ?? '';
        $notes = $_POST['notes'] ?? '';
        
        if ($fineId <= 0 || $amount <= 0) {
            $message = 'Invalid payment amount or fine ID.';
            $messageType = 'error';
        } else {
            // Start transaction
            $conn->beginTransaction();
            
            try {
                // Record the payment
                $stmt = $conn->prepare("INSERT INTO payments 
                                       (fine_id, amount, payment_method, transaction_id, notes, created_by) 
                                       VALUES (:fine_id, :amount, :payment_method, :transaction_id, :notes, :created_by)");
                $stmt->execute([
                    ':fine_id' => $fineId,
                    ':amount' => $amount,
                    ':payment_method' => $paymentMethod,
                    ':transaction_id' => $transactionId ?: null,
                    ':notes' => $notes ?: null,
                    ':created_by' => $_SESSION['user_id']
                ]);
                
                // Check if the fine is now fully paid
                $stmt = $conn->prepare("SELECT f.amount, COALESCE(SUM(p.amount), 0) as paid 
                                       FROM fines f 
                                       LEFT JOIN payments p ON f.id = p.fine_id 
                                       WHERE f.id = :fine_id 
                                       GROUP BY f.id");
                $stmt->execute([':fine_id' => $fineId]);
                $fine = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($fine && $fine['paid'] >= $fine['amount']) {
                    // Update fine status to paid
                    $stmt = $conn->prepare("UPDATE fines SET status = 'paid' WHERE id = :fine_id");
                    $stmt->execute([':fine_id' => $fineId]);
                    
                    // Also update the associated book loan if it was marked as lost
                    $stmt = $conn->prepare("UPDATE book_loans bl 
                                           JOIN fines f ON bl.id = f.transaction_id 
                                           SET bl.status = 'returned' 
                                           WHERE f.id = :fine_id AND bl.status = 'lost'");
                    $stmt->execute([':fine_id' => $fineId]);
                }
                
                $conn->commit();
                $message = 'Payment recorded successfully.';
                $messageType = 'success';
                
                // Redirect to avoid form resubmission
                header("Location: fines.php?message=" . urlencode($message) . "&type=" . $messageType);
                exit();
                
            } catch (Exception $e) {
                $conn->rollback();
                $message = 'Error recording payment: ' . $e->getMessage();
                $messageType = 'error';
            }
        }
    }

    // Waive a fine
    if (isset($_POST['waive_fine'])) {
        $fineId = $_POST['fine_id'] ?? 0;
        $reason = $_POST['waive_reason'] ?? '';
        
        if ($fineId <= 0) {
            $message = 'Invalid fine ID.';
            $messageType = 'error';
        } else {
            $stmt = $conn->prepare("UPDATE fines SET status = 'waived', notes = CONCAT(IFNULL(notes, ''), :notes) WHERE id = :fine_id");
            $notes = "\n[Waived on " . date('Y-m-d H:i:s') . " by Librarian ID: {$_SESSION['user_id']}] Reason: " . $reason;
            $stmt->execute([':notes' => $notes, ':fine_id' => $fineId]);
            
            if ($stmt->rowCount() > 0) {
                $message = 'Fine waived successfully.';
                $messageType = 'success';
                
                // Redirect to avoid form resubmission
                header("Location: fines.php?message=" . urlencode($message) . "&type=" . $messageType);
                exit();
            } else {
                $message = 'Error waiving fine: ' . $conn->error;
                $messageType = 'error';
            }
        }
    }

    // Check for message in URL (from redirect)
    if (isset($_GET['message']) && isset($_GET['type'])) {
        $message = $_GET['message'];
        $messageType = $_GET['type'];
    }

} catch (Exception $e) {
    $error = "Database Error: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>📚 Librarian Portal – Fines & Payments</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: {
                            50: '#eefafc',
                            100: '#d5f2f6',
                            200: '#afe4ed',
                            300: '#78d0e0',
                            400: '#39b4cc',
                            500: '#1d98b0',
                            600: '#1b7a96',
                            700: '#1d637a',
                            800: '#215265',
                            900: '#204456',
                        },
                        secondary: {
                            50: '#f5f8f7',
                            100: '#dfe8e6',
                            200: '#bed1cd',
                            300: '#95b2ac',
                            400: '#6f8f89',
                            500: '#55736e',
                            600: '#425c58',
                            700: '#384b48',
                            800: '#303d3b',
                            900: '#2b3534',
                        },
                        dark: {
                            50: '#f8fafc',
                            100: '#f1f5f9',
                            200: '#e2e8f0',
                            300: '#cbd5e1',
                            400: '#94a3b8',
                            500: '#64748b',
                            600: '#475569',
                            700: '#334155',
                            800: '#1e293b',
                            900: '#0f172a',
                        }
                    }
                }
            }
        }
    </script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
        }
        body {
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
            color: #334155;
            min-height: 100vh;
            display: flex;
        }
        .sidebar {
            transition: all 0.3s ease;
            background: linear-gradient(to bottom, #2b3534 0%, #384b48 100%);
        }
        .sidebar.collapsed {
            width: 70px;
        }
        .sidebar.collapsed .sidebar-text,
        .sidebar.collapsed .logo-text,
        .sidebar.collapsed .user-text,
        .sidebar.collapsed .events-title,
        .sidebar.collapsed .event-details {
            display: none;
        }
        .sidebar.collapsed .logo-container {
            margin: 0 auto;
        }
        .sidebar.collapsed .user-initials {
            margin: 0 auto;
        }
        .sidebar.collapsed .nav-item {
            justify-content: center;
            padding: 0.75rem;
        }
        .sidebar.collapsed .nav-item i {
            margin-right: 0;
        }
        .sidebar.collapsed .submenu {
            display: none !important;
        }
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                position: fixed;
                z-index: 40;
                height: 100vh;
                width: 250px;
            }
            .sidebar-open {
                transform: translateX(0);
            }
            .overlay {
                display: none;
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background-color: rgba(0, 0, 0, 0.5);
                z-index: 30;
            }
            .overlay-open {
                display: block;
            }
        }
        .dashboard-card {
            transition: all 0.3s ease;
            background: white;
        }
        .dashboard-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
        }
        .notification-dot {
            position: absolute;
            top: -5px;
            right: -5px;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: #1d98b0;
            color: white;
            font-size: 0.7rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .header-bg {
            background: linear-gradient(to right, #2b3534 0%, #384b48 100%);
        }
        .logo-container {
            background: linear-gradient(135deg, #1d98b0 0%, #39b4cc 100%);
        }
        .custom-scrollbar::-webkit-scrollbar {
            width: 6px;
        }
        .custom-scrollbar::-webkit-scrollbar-track {
            background: #f1f5f9;
            border-radius: 3px;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 3px;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
        .submenu {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease;
        }
        .submenu.open {
            max-height: 500px;
        }
        .rotate-180 {
            transform: rotate(180deg);
        }
        .notification-panel {
            position: absolute;
            top: 100%;
            right: 0;
            width: 350px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
            z-index: 50;
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease;
        }
        .notification-panel.open {
            max-height: 400px;
        }
        .user-menu {
            position: absolute;
            top: calc(100% + 0.5rem);
            right: 0;
            width: 180px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(0, 0, 0, 0.1);
            z-index: 50;
            padding: 0.75rem 0;
            opacity: 0;
            visibility: hidden;
            transform: translateY(-10px);
            transition: opacity 0.3s, visibility 0.3s, transform 0.3s;
        }
        .user-menu.user-menu-open {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }
        .toast {
            background: white;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            padding: 12px 16px;
            display: flex;
            align-items: center;
            gap: 8px;
            border-left: 4px solid;
            opacity: 0;
            transform: translateX(20px);
            transition: all 0.3s ease;
            max-width: 350px;
            min-width: 250px;
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
        }
        .toast.show {
            opacity: 1;
            transform: translateX(0);
        }
        .toast.success {
            border-left-color: #1d98b0;
        }
        .toast.info {
            border-left-color: #39b4cc;
        }
        .toast.warning {
            border-left-color: #facc15;
        }
        .toast.error {
            border-left-color: #ef4444;
        }
        .toast .toast-icon {
            font-size: 1.2rem;
        }
        .toast .toast-message {
            flex: 1;
            font-size: 0.875rem;
            color: #1f2937;
        }
        .toast .toast-close {
            cursor: pointer;
            color: #6b7280;
            font-size: 1rem;
            transition: color 0.2s ease;
        }
        .toast .toast-close:hover {
            color: #1f2937;
        }
        .main-container {
            display: flex;
            flex-direction: column;
            flex: 1;
            min-width: 0;
        }
        header {
            position: sticky;
            top: 0;
            z-index: 50;
            width: 100%;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        main {
            flex: 1;
            overflow-y: auto;
            width: 100%;
            padding: 1rem;
        }
        @media (min-width: 768px) {
            main {
                padding: 1.5rem 2rem;
            }
            .main-content {
                max-width: 1280px;
                margin: 0 auto;
                width: 100%;
            }
        }
        .status-pending { background-color: #FEF3C7; color: #92400E; }
        .status-paid { background-color: #D1FAE5; color: #065F46; }
        .status-waived { background-color: #E5E7EB; color: #1F2937; }
        .modal {
            transition: opacity 0.3s ease, transform 0.3s ease;
        }
        .modal-open {
            opacity: 1;
            transform: translateY(0);
        }
        .modal-hidden {
            opacity: 0;
            transform: translateY(20px);
        }
    </style>
</head>
<body>
    <!-- Overlay for mobile sidebar -->
    <div id="overlay" class="overlay" onclick="closeSidebar()"></div>

    <!-- Sidebar -->
    <div id="sidebar" class="sidebar w-64 min-h-screen flex flex-col text-white">
        <!-- School Logo -->
        <div class="p-5 border-b border-secondary-700 flex flex-col items-center">
            <div class="logo-container w-16 h-16 rounded-full flex items-center justify-center text-white font-bold text-2xl mb-3 shadow-md">
                <i class="fas fa-book"></i>
            </div>
            <h1 class="text-xl font-bold text-center logo-text">San Agustin Elementary School</h1>
            <p class="text-xs text-secondary-200 mt-1 logo-text">Library Management System</p>
        </div>
        
        <!-- User Profile -->
        <div class="p-5 border-b border-secondary-700">
            <div class="flex items-center space-x-3">
                <div class="w-12 h-12 rounded-full bg-primary-500 flex items-center justify-center text-white font-bold shadow-md user-initials">
                    <?php echo htmlspecialchars($userData ? strtoupper(substr($userData['first_name'], 0, 1) . substr($userData['last_name'], 0, 1)) : 'LB'); ?>
                </div>
                <div class="user-text">
                    <h2 class="font-bold text-white"><?php echo htmlspecialchars($userData ? trim($userData['first_name'] . ' ' . $userData['last_name']) : 'Librarian'); ?></h2>
                    <p class="text-xs text-secondary-200"><?php echo htmlspecialchars($userData ? ($userData['role'] ?? 'Head Librarian') : 'Head Librarian'); ?></p>
                </div>
            </div>
        </div>
        
        <!-- Navigation -->
        <div class="flex-1 p-4 overflow-y-auto custom-scrollbar">
            <ul class="space-y-2">
                <li>
                    <a href="dashboard.php" class="flex items-center p-3 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors nav-item">
                        <i class="fas fa-home w-5"></i>
                        <span class="ml-3 sidebar-text">Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="#" class="flex items-center p-3 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors nav-item" onclick="toggleSubmenu('catalog-submenu', this)">
                        <i class="fas fa-book w-5"></i>
                        <span class="ml-3 sidebar-text">Catalog Management</span>
                        <i class="fas fa-chevron-down ml-auto text-xs sidebar-text"></i>
                    </a>
                    <div id="catalog-submenu" class="submenu pl-4 mt-1">
                        <a href="add_book.php" class="flex items-center p-2 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors">
                            <i class="fas fa-plus w-5"></i>
                            <span class="ml-3 sidebar-text">Add New Books</span>
                        </a>
                        <a href="books.php" class="flex items-center p-2 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors">
                            <i class="fas fa-eye w-5"></i>
                            <span class="ml-3 sidebar-text">View Catalog</span>
                        </a>
                        <a href="catalog_reports.php" class="flex items-center p-2 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors">
                            <i class="fas fa-print w-5"></i>
                            <span class="ml-3 sidebar-text">Catalog Reports</span>
                        </a>
                    </div>
                </li>
                <li>
                    <a href="checkouts.php" class="flex items-center p-3 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors nav-item">
                        <i class="fas fa-exchange-alt w-5"></i>
                        <span class="ml-3 sidebar-text">Circulation</span>
                    </a>
                </li>
                <li>
                    <a href="#" class="flex items-center p-3 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors nav-item" onclick="toggleSubmenu('patrons-submenu', this)">
                        <i class="fas fa-users w-5"></i>
                        <span class="ml-3 sidebar-text">Patron Management</span>
                        <i class="fas fa-chevron-down ml-auto text-xs sidebar-text"></i>
                    </a>
                    <div id="patrons-submenu" class="submenu pl-4 mt-1 open">
                        <a href="patrons.php" class="flex items-center p-2 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors">
                            <i class="fas fa-list w-5"></i>
                            <span class="ml-3 sidebar-text">View Patrons</span>
                        </a>
                        <a href="borrowing_history.php" class="flex items-center p-2 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors">
                            <i class="fas fa-history w-5"></i>
                            <span class="ml-3 sidebar-text">Borrowing History</span>
                        </a>
                        <a href="fines.php" class="flex items-center p-2 rounded-lg bg-primary-600 text-white shadow-md">
                            <i class="fas fa-money-bill-wave w-5"></i>
                            <span class="ml-3 sidebar-text">Fines & Payments</span>
                        </a>
                    </div>
                </li>
                <li>
                    <a href="reading_program.php" class="flex items-center p-3 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors nav-item">
                        <i class="fas fa-book-reader w-5"></i>
                        <span class="ml-3 sidebar-text">Reading Programs</span>
                    </a>
                </li>
                <li>
                    <a href="#" class="flex items-center p-3 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors nav-item" onclick="toggleSubmenu('reports-submenu', this)">
                        <i class="fas fa-chart-bar w-5"></i>
                        <span class="ml-3 sidebar-text">Reports & Analytics</span>
                        <i class="fas fa-chevron-down ml-auto text-xs sidebar-text"></i>
                    </a>
                    <div id="reports-submenu" class="submenu pl-4 mt-1">
                        <a href="circulation_reports.php" class="flex items-center p-2 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors">
                            <i class="fas fa-exchange-alt w-5"></i>
                            <span class="ml-3 sidebar-text">Circulation Reports</span>
                        </a>
                        <a href="popular_books.php" class="flex items-center p-2 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors">
                            <i class="fas fa-star w-5"></i>
                            <span class="ml-3 sidebar-text">Popular Books</span>
                        </a>
                        <a href="inventory.php" class="flex items-center p-2 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors">
                            <i class="fas fa-clipboard-check w-5"></i>
                            <span class="ml-3 sidebar-text">Inventory Reports</span>
                        </a>
                    </div>
                </li>
                <li>
                    <a href="library_events.php" class="flex items-center p-3 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors nav-item">
                        <i class="fas fa-calendar-alt w-5"></i>
                        <span class="ml-3 sidebar-text">Library Events</span>
                    </a>
                </li>
            </ul>
            
            <!-- Upcoming Events -->
            <div class="mt-10 p-4 bg-secondary-800 rounded-lg events-container">
                <h3 class="text-sm font-bold text-white mb-3 flex items-center events-title">
                    <i class="fas fa-calendar-day mr-2"></i>Upcoming Library Events
                </h3>
                <div class="space-y-3 event-details">
                    <div class="flex items-start">
                        <div class="bg-primary-500 text-white p-1 rounded text-xs w-6 h-6 flex items-center justify-center mt-1 flex-shrink-0">28</div>
                        <div class="ml-2">
                            <p class="text-xs font-medium text-white">Book Fair</p>
                            <p class="text-xs text-secondary-300">10:00 AM - Library Hall</p>
                        </div>
                    </div>
                    <div class="flex items-start">
                        <div class="bg-primary-500 text-white p-1 rounded text-xs w-6 h-6 flex items-center justify-center mt-1 flex-shrink-0">30</div>
                        <div class="ml-2">
                            <p class="text-xs font-medium text-white">Storytelling Session</p>
                            <p class="text-xs text-secondary-300">2:00 PM - Reading Room</p>
                        </div>
                    </div>
                    <div class="flex items-start">
                        <div class="bg-primary-500 text-white p-1 rounded text-xs w-6 h-6 flex items-center justify-center mt-1 flex-shrink-0">2</div>
                        <div class="ml-2">
                            <p class="text-xs font-medium text-white">Library Orientation</p>
                            <p class="text-xs text-secondary-300">All Day - Main Library</p>
                        </div>
                    </div>
                    <div class="flex items-start">
                        <div class="bg-primary-500 text-white p-1 rounded text-xs w-6 h-6 flex items-center justify-center mt-1 flex-shrink-0">5</div>
                        <div class="ml-2">
                            <p class="text-xs font-medium text-white">Reading Challenge Kickoff</p>
                            <p class="text-xs text-secondary-300">9:00 AM - Library Hall</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="p-4 border-t border-secondary-700">
            <button onclick="toggleSidebarCollapse()" class="flex items-center p-3 rounded-lg text-secondary-200 hover:bg-secondary-700 hover:text-white transition-colors w-full justify-center">
                <i class="fas fa-chevron-left" id="collapse-icon"></i>
                <span class="ml-3 sidebar-text">Collapse Sidebar</span>
            </button>
        </div>
    </div>

    <!-- Main Container -->
    <div class="main-container">
        <!-- Header -->
        <header class="header-bg text-white p-4 flex items-center justify-between shadow-md">
            <div class="flex items-center">
                <button id="sidebar-toggle" class="md:hidden text-white mr-4 focus:outline-none" onclick="toggleSidebar()">
                    <i class="fas fa-bars text-xl"></i>
                </button>
                <h1 class="text-xl font-bold">Fines & Payments</h1>
            </div>
            
            <div class="flex items-center space-x-4">
                <div class="relative">
                    <button id="notification-btn" class="text-white hover:text-primary-200 transition-colors relative" onclick="toggleNotifications()">
                        <i class="fas fa-bell text-xl"></i>
                        <span class="notification-dot">5</span>
                    </button>
                    
                    <!-- Notification Panel -->
                    <div id="notification-panel" class="notification-panel">
                        <div class="p-4 border-b border-gray-200">
                            <h3 class="font-bold text-gray-800">Notifications</h3>
                        </div>
                        <div class="overflow-y-auto max-h-72">
                            <div class="p-4 border-b border-gray-100 hover:bg-gray-50 cursor-pointer">
                                <div class="flex items-start">
                                    <div class="bg-blue-100 p-2 rounded-full mr-3">
                                        <i class="fas fa-exclamation-circle text-blue-500"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-gray-800">Overdue Book</p>
                                        <p class="text-xs text-gray-500">Book overdue by John Doe</p>
                                        <p class="text-xs text-gray-400">Sep 25, 2025, 10:30 AM</p>
                                    </div>
                                </div>
                            </div>
                            <div class="p-4 border-b border-gray-100 hover:bg-gray-50 cursor-pointer">
                                <div class="flex items-start">
                                    <div class="bg-blue-100 p-2 rounded-full mr-3">
                                        <i class="fas fa-book text-blue-500"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-gray-800">New Book Added</p>
                                        <p class="text-xs text-gray-500">"The Hobbit" added to catalog</p>
                                        <p class="text-xs text-gray-400">Sep 24, 2025, 2:15 PM</p>
                                    </div>
                                </div>
                            </div>
                            <div class="p-4 border-b border-gray-100 hover:bg-gray-50 cursor-pointer">
                                <div class="flex items-start">
                                    <div class="bg-blue-100 p-2 rounded-full mr-3">
                                        <i class="fas fa-exchange-alt text-blue-500"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-gray-800">Book Checked Out</p>
                                        <p class="text-xs text-gray-500">"Charlotte's Web" checked out</p>
                                        <p class="text-xs text-gray-400">Sep 24, 2025, 11:00 AM</p>
                                    </div>
                                </div>
                            </div>
                            <div class="p-4 border-b border-gray-100 hover:bg-gray-50 cursor-pointer">
                                <div class="flex items-start">
                                    <div class="bg-blue-100 p-2 rounded-full mr-3">
                                        <i class="fas fa-undo text-blue-500"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-gray-800">Book Returned</p>
                                        <p class="text-xs text-gray-500">"Matilda" returned on time</p>
                                        <p class="text-xs text-gray-400">Sep 23, 2025, 3:45 PM</p>
                                    </div>
                                </div>
                            </div>
                            <div class="p-4 border-b border-gray-100 hover:bg-gray-50 cursor-pointer">
                                <div class="flex items-start">
                                    <div class="bg-blue-100 p-2 rounded-full mr-3">
                                        <i class="fas fa-calendar-alt text-blue-500"></i>
                                    </div>
                                    <div>
                                        <p class="text-sm font-medium text-gray-800">Event Reminder</p>
                                        <p class="text-xs text-gray-500">Book Fair scheduled</p>
                                        <p class="text-xs text-gray-400">Sep 23, 2025, 9:00 AM</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="p-3 border-t border-gray-200 text-center">
                            <a href="notifications.php" class="text-primary-600 hover:text-primary-700 text-sm font-medium">View All Notifications</a>
                        </div>
                    </div>
                </div>
                
                <div class="relative">
                    <button onclick="toggleUserMenu()" class="w-10 h-10 rounded-full bg-primary-500 flex items-center justify-center text-white font-bold shadow-md">
                        <?php echo htmlspecialchars($userData ? strtoupper(substr($userData['first_name'], 0, 1) . substr($userData['last_name'], 0, 1)) : 'LB'); ?>
                    </button>
                    
                    <div id="user-menu" class="user-menu">
                        <div class="px-4 py-2 border-b border-gray-100">
                            <p class="text-gray-800 font-medium"><?php echo htmlspecialchars($userData ? trim($userData['first_name'] . ' ' . $userData['last_name']) : 'Librarian'); ?></p>
                            <p class="text-xs text-gray-500"><?php echo htmlspecialchars($userData ? ($userData['email'] ?? 'librarian@sanaugustin.edu') : 'librarian@sanaugustin.edu'); ?></p>
                        </div>
                        <a href="profile.php" class="block px-4 py-2 text-gray-700 hover:bg-gray-100 transition-colors">Profile</a>
                        <a href="settings.php" class="block px-4 py-2 text-gray-700 hover:bg-gray-100 transition-colors">Settings</a>
                        <a href="/San%20Agustin/logout.php" class="block px-4 py-2 text-gray-700 hover:bg-gray-100 transition-colors">Sign Out</a>
                    </div>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main>
            <div class="main-content">
                <!-- Page Header and Actions -->
                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-6">
                    <div>
                        <h1 class="text-2xl font-bold text-gray-800">Fines & Payments</h1>
                        <p class="text-gray-600 mt-1">Manage library fines and payment records</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button onclick="window.print()" class="bg-white border border-gray-300 text-gray-700 px-4 py-2 rounded-lg hover:bg-gray-50 transition-colors flex items-center">
                            <i class="fas fa-print mr-2"></i> Print
                        </button>
                        <button id="exportPdf" class="bg-primary-600 text-white px-4 py-2 rounded-lg hover:bg-primary-700 transition-colors flex items-center">
                            <i class="fas fa-file-pdf mr-2"></i> PDF
                        </button>
                        <button id="exportExcel" class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700 transition-colors flex items-center">
                            <i class="fas fa-file-excel mr-2"></i> Excel
                        </button>
                        <button id="exportCsv" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition-colors flex items-center">
                            <i class="fas fa-file-csv mr-2"></i> CSV
                        </button>
                    </div>
                </div>

                <?php if (isset($error)): ?>
                    <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded-lg" role="alert">
                        <p><?php echo htmlspecialchars($error); ?></p>
                    </div>
                <?php elseif ($message): ?>
                    <div class="bg-<?php echo $messageType === 'success' ? 'green' : 'red'; ?>-100 border-l-4 border-<?php echo $messageType === 'success' ? 'green' : 'red'; ?>-500 text-<?php echo $messageType === 'success' ? 'green' : 'red'; ?>-700 p-4 mb-6 rounded-lg" role="alert">
                        <p><?php echo htmlspecialchars($message); ?></p>
                    </div>
                <?php endif; ?>
                
                <!-- Stats Cards -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <div class="bg-white p-6 rounded-xl shadow-sm border-l-4 border-blue-500 dashboard-card">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                                <i class="fas fa-money-bill-wave text-xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-500">Total Fines</p>
                                <p class="text-2xl font-semibold text-gray-800">₱<?php echo number_format($stats['total_fines'] ?? 0, 2); ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white p-6 rounded-xl shadow-sm border-l-4 border-green-500 dashboard-card">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-green-100 text-green-600">
                                <i class="fas fa-check-circle text-xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-500">Collected</p>
                                <p class="text-2xl font-semibold text-gray-800">₱<?php echo number_format($stats['total_collected'] ?? 0, 2); ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white p-6 rounded-xl shadow-sm border-l-4 border-yellow-500 dashboard-card">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-yellow-100 text-yellow-600">
                                <i class="fas fa-clock text-xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-500">Outstanding</p>
                                <p class="text-2xl font-semibold text-gray-800">₱<?php echo number_format($stats['total_outstanding'] ?? 0, 2); ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white p-6 rounded-xl shadow-sm border-l-4 border-gray-500 dashboard-card">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-gray-100 text-gray-600">
                                <i class="fas fa-hand-holding-heart text-xl"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm font-medium text-gray-500">Waived</p>
                                <p class="text-2xl font-semibold text-gray-800">₱<?php echo number_format($stats['total_waived'] ?? 0, 2); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Search and Filter -->
                <div class="bg-white rounded-xl p-6 shadow-sm mb-6 dashboard-card">
                    <form method="GET" class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div class="md:col-span-2">
                                <div class="relative">
                                    <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                                           class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-transparent"
                                           placeholder="Search by patron name, card number, or book title">
                                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                        <i class="fas fa-search text-gray-400"></i>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <select name="status" onchange="this.form.submit()"
                                            class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-transparent">
                                        <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>All Statuses</option>
                                        <option value="unpaid" <?php echo $status === 'unpaid' ? 'selected' : ''; ?>>Unpaid</option>
                                        <option value="paid" <?php echo $status === 'paid' ? 'selected' : ''; ?>>Paid</option>
                                        <option value="waived" <?php echo $status === 'waived' ? 'selected' : ''; ?>>Waived</option>
                                    </select>
                                </div>
                                <button type="submit" class="bg-primary-600 text-white px-4 py-2 rounded-lg hover:bg-primary-700 transition-colors">
                                    Apply Filters
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
                
                <!-- Fines Table -->
                <div class="bg-white rounded-xl shadow-sm overflow-hidden mb-8 dashboard-card">
                    <div class="overflow-x-auto custom-scrollbar">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Patron</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Book</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Fine Details</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                    <th class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($fines as $fine): 
                                    $isFullyPaid = $fine['amount_paid'] >= $fine['amount'];
                                    $status = $isFullyPaid ? 'paid' : $fine['status'];
                                    $statusText = ucfirst($status);
                                    if ($status === 'pending' && $fine['amount_due'] < $fine['amount']) {
                                        $statusText = 'Partially Paid';
                                    }
                                ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-4">
                                            <div class="text-sm font-medium text-gray-900">
                                                <?php echo htmlspecialchars($fine['patron_name']); ?>
                                            </div>
                                            <div class="text-xs text-gray-500">
                                                <?php echo htmlspecialchars($fine['patron_card']); ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="text-sm font-medium text-gray-900">
                                                <?php echo htmlspecialchars($fine['book_title']); ?>
                                            </div>
                                            <div class="text-xs text-gray-500">
                                                Due: <?php echo date('M d, Y', strtotime($fine['due_date'])); ?>
                                                <?php if ($fine['return_date']): ?>
                                                    <br>Returned: <?php echo date('M d, Y', strtotime($fine['return_date'])); ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="text-sm">
                                                <span class="font-medium">₱<?php echo number_format($fine['amount'], 2); ?></span>
                                                <span class="text-gray-500"> total fine</span>
                                            </div>
                                            <div class="text-sm">
                                                <span class="font-medium">₱<?php echo number_format($fine['amount_paid'], 2); ?></span>
                                                <span class="text-gray-500"> paid</span>
                                            </div>
                                            <div class="text-sm">
                                                <span class="font-medium">₱<?php echo number_format($fine['amount_due'], 2); ?></span>
                                                <span class="text-gray-500"> due</span>
                                            </div>
                                            <div class="text-xs text-gray-500 mt-1">
                                                Reason: <?php echo ucfirst($fine['reason']); ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full 
                                                status-<?php echo $status; ?>">
                                                <?php echo $statusText; ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                            <div class="flex justify-end space-x-2">
                                                <button onclick="viewPayments(<?php echo $fine['id']; ?>)" 
                                                        class="text-blue-600 hover:text-blue-900" 
                                                        title="View Payments">
                                                    <i class="fas fa-list"></i>
                                                </button>
                                                
                                                <?php if (!$isFullyPaid && $status !== 'waived'): ?>
                                                    <button onclick="showRecordPayment(<?php echo htmlspecialchars(json_encode($fine)); ?>)" 
                                                            class="text-green-600 hover:text-green-900" 
                                                            title="Record Payment">
                                                        <i class="fas fa-money-bill-wave"></i>
                                                    </button>
                                                    
                                                    <button onclick="showWaiveForm(<?php echo $fine['id']; ?>)" 
                                                            class="text-purple-600 hover:text-purple-900" 
                                                            title="Waive Fine">
                                                        <i class="fas fa-hand-holding-heart"></i>
                                                    </button>
                                                <?php endif; ?>
                                                
                                                <button onclick="printReceipt(<?php echo $fine['id']; ?>)" 
                                                        class="text-gray-600 hover:text-gray-900" 
                                                        title="Print Receipt">
                                                    <i class="fas fa-receipt"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                
                                <?php if (empty($fines)): ?>
                                    <tr>
                                        <td colspan="5" class="px-6 py-8 text-center text-gray-500">
                                            <i class="fas fa-money-bill-wave text-4xl mb-2 opacity-30"></i>
                                            <p>No fines found.</p>
                                            <?php if ($search || $status !== 'all'): ?>
                                                <a href="?" class="mt-2 inline-block text-primary-600 hover:text-primary-800 font-medium">
                                                    Clear filters
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                        <div class="px-6 py-4 bg-gray-50 border-t border-gray-200 flex items-center justify-between">
                            <div class="text-sm text-gray-700">
                                Showing <span class="font-medium"><?php echo $offset + 1; ?></span> to 
                                <span class="font-medium"><?php echo min($offset + $perPage, $totalFines); ?></span> of 
                                <span class="font-medium"><?php echo $totalFines; ?></span> fines
                            </div>
                            <div class="flex space-x-2">
                                <?php if ($page > 1): ?>
                                    <a href="?page=<?php echo ($page - 1); ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>" 
                                       class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                                        Previous
                                    </a>
                                <?php endif; ?>
                                
                                <?php if ($page < $totalPages): ?>
                                    <a href="?page=<?php echo ($page + 1); ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status); ?>" 
                                       class="px-4 py-2 border border-gray-300 rounded-md text-sm font-medium text-gray-700 hover:bg-gray-50">
                                        Next
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Export Options -->
                <div class="bg-white p-6 rounded-xl shadow-sm dashboard-card">
                    <h3 class="text-lg font-semibold text-gray-800 mb-4">Export Report</h3>
                    <div class="flex flex-wrap gap-4">
                        <button id="exportPdf" class="flex items-center px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                            <i class="fas fa-file-pdf text-red-500 mr-2"></i> PDF
                        </button>
                        <button id="exportExcel" class="flex items-center px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                            <i class="fas fa-file-excel text-green-600 mr-2"></i> Excel
                        </button>
                        <button id="exportCsv" class="flex items-center px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                            <i class="fas fa-file-csv text-blue-600 mr-2"></i> CSV
                        </button>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Record Payment Modal -->
    <div id="recordPaymentModal" class="fixed inset-0 z-50 overflow-y-auto hidden modal modal-hidden">
        <div class="flex items-center justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-gray-500 opacity-75 transition-opacity" aria-hidden="true"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
            
            <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                <form method="POST">
                    <input type="hidden" name="fine_id" id="fine_id">
                    <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                        <div class="sm:flex sm:items-start">
                            <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left w-full">
                                <div class="flex justify-between items-center mb-4">
                                    <h3 class="text-lg leading-6 font-medium text-gray-900">Record Payment</h3>
                                    <button type="button" onclick="closeModal('recordPaymentModal')" 
                                            class="text-gray-400 hover:text-gray-500">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                                
                                <div class="mt-4 space-y-4">
                                    <div>
                                        <p class="text-sm text-gray-500">Patron: <span id="patron_name" class="font-medium text-gray-900"></span></p>
                                        <p class="text-sm text-gray-500">Book: <span id="book_title" class="font-medium text-gray-900"></span></p>
                                        <p class="text-sm text-gray-500">Fine Amount: <span id="fine_amount" class="font-medium text-gray-900"></span></p>
                                        <p class="text-sm text-gray-500">Amount Due: <span id="amount_due" class="font-medium text-gray-900"></span></p>
                                    </div>
                                    
                                    <div>
                                        <label for="amount" class="block text-sm font-medium text-gray-700">Amount to Pay <span class="text-red-500">*</span></label>
                                        <div class="mt-1 relative rounded-md shadow-sm">
                                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                                <span class="text-gray-500 sm:text-sm">₱</span>
                                            </div>
                                            <input type="number" name="amount" id="amount" step="0.01" min="0.01" required
                                                   class="focus:ring-primary-500 focus:border-primary-500 block w-full pl-7 pr-12 sm:text-sm border-gray-300 rounded-md"
                                                   placeholder="0.00">
                                        </div>
                                    </div>
                                    
                                    <div>
                                        <label for="payment_method" class="block text-sm font-medium text-gray-700">Payment Method <span class="text-red-500">*</span></label>
                                        <select name="payment_method" id="payment_method" required
                                                class="mt-1 block w-full pl-3 pr-10 py-2 text-base border-gray-300 focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm rounded-md">
                                            <option value="cash">Cash</option>
                                            <option value="credit_card">Credit Card</option>
                                            <option value="debit_card">Debit Card</option>
                                            <option value="online">Online Payment</option>
                                            <option value="check">Check</option>
                                        </select>
                                    </div>
                                    
                                    <div id="transaction_id_container" class="hidden">
                                        <label for="transaction_id" class="block text-sm font-medium text-gray-700">Transaction ID</label>
                                        <input type="text" name="transaction_id" id="transaction_id"
                                               class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm py-2 px-3 focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm">
                                    </div>
                                    
                                    <div>
                                        <label for="notes" class="block text-sm font-medium text-gray-700">Notes</label>
                                        <textarea name="notes" id="notes" rows="2"
                                                  class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm py-2 px-3 focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm"></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                        <button type="submit" name="record_payment"
                                class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-primary-600 text-base font-medium text-white hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 sm:ml-3 sm:w-auto sm:text-sm">
                            Record Payment
                        </button>
                        <button type="button" onclick="closeModal('recordPaymentModal')"
                                class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Waive Fine Modal -->
    <div id="waiveFineModal" class="fixed inset-0 z-50 overflow-y-auto hidden modal modal-hidden">
        <div class="flex items-center justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-gray-500 opacity-75 transition-opacity" aria-hidden="true"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
            
            <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                <form method="POST">
                    <input type="hidden" name="fine_id" id="waive_fine_id">
                    <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                        <div class="sm:flex sm:items-start">
                            <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left w-full">
                                <div class="flex justify-between items-center mb-4">
                                    <h3 class="text-lg leading-6 font-medium text-gray-900">Waive Fine</h3>
                                    <button type="button" onclick="closeModal('waiveFineModal')" 
                                            class="text-gray-400 hover:text-gray-500">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                                
                                <div class="mt-4">
                                    <p class="text-sm text-gray-500 mb-4">
                                        Are you sure you want to waive this fine? This action cannot be undone.
                                    </p>
                                    
                                    <div class="mb-4">
                                        <label for="waive_reason" class="block text-sm font-medium text-gray-700">Reason for Waiving <span class="text-red-500">*</span></label>
                                        <textarea name="waive_reason" id="waive_reason" rows="3" required
                                                  class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm py-2 px-3 focus:outline-none focus:ring-primary-500 focus:border-primary-500 sm:text-sm"></textarea>
                                    </div>
                                    
                                    <div class="bg-yellow-50 border-l-4 border-yellow-400 p-4">
                                        <div class="flex">
                                            <div class="flex-shrink-0">
                                                <i class="fas fa-exclamation-triangle text-yellow-400"></i>
                                            </div>
                                            <div class="ml-3">
                                                <p class="text-sm text-yellow-700">
                                                    Please provide a valid reason for waiving this fine. This action will be recorded in the system.
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                        <button type="submit" name="waive_fine"
                                class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-yellow-600 text-base font-medium text-white hover:bg-yellow-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-yellow-500 sm:ml-3 sm:w-auto sm:text-sm">
                            Waive Fine
                        </button>
                        <button type="button" onclick="closeModal('waiveFineModal')"
                                class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- View Payments Modal -->
    <div id="viewPaymentsModal" class="fixed inset-0 z-50 overflow-y-auto hidden modal modal-hidden">
        <div class="flex items-center justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 bg-gray-500 opacity-75 transition-opacity" aria-hidden="true"></div>
            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
            
            <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-2xl sm:w-full">
                <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                    <div class="sm:flex sm:items-start">
                        <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left w-full">
                            <div class="flex justify-between items-center mb-4">
                                <h3 class="text-lg leading-6 font-medium text-gray-900">Payment History</h3>
                                <button type="button" onclick="closeModal('viewPaymentsModal')" 
                                        class="text-gray-400 hover:text-gray-500">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                            
                            <div class="mt-4">
                                <div id="paymentHistory" class="space-y-4">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                    <button type="button" onclick="closeModal('viewPaymentsModal')"
                            class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-primary-600 text-base font-medium text-white hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary-500 sm:ml-3 sm:w-auto sm:text-sm">
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div id="toastContainer" class="fixed top-4 right-4 z-[10000] space-y-2"></div>
    <script>
        // Toggle sidebar on mobile
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('overlay');
            sidebar.classList.toggle('-translate-x-full');
            sidebar.classList.toggle('sidebar-open');
            overlay.classList.toggle('overlay-open');
        }
        
        // Close sidebar when clicking outside on mobile
        function closeSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('overlay');
            sidebar.classList.add('-translate-x-full');
            sidebar.classList.remove('sidebar-open');
            overlay.classList.remove('overlay-open');
        }
        
        // Toggle sidebar collapse for desktop
        function toggleSidebarCollapse() {
            const sidebar = document.getElementById('sidebar');
            const collapseIcon = document.getElementById('collapse-icon');
            sidebar.classList.toggle('collapsed');
            collapseIcon.classList.toggle('fa-chevron-left');
            collapseIcon.classList.toggle('fa-chevron-right');
        }
        
        // Toggle submenus
        function toggleSubmenu(menuId, element) {
            event.preventDefault();
            const menu = document.getElementById(menuId);
            const icon = element.querySelector('.fa-chevron-down');
            
            menu.classList.toggle('open');
            if (icon) {
                icon.classList.toggle('rotate-180');
            }
        }
        
        // Toggle notifications panel
        function toggleNotifications() {
            const panel = document.getElementById('notification-panel');
            panel.classList.toggle('open');
        }
        
        // Toggle user menu
        function toggleUserMenu() {
            const menu = document.getElementById('user-menu');
            menu.classList.toggle('user-menu-open');
        }
        
        // Show record payment modal
        function showRecordPayment(fine) {
            document.getElementById('fine_id').value = fine.id;
            document.getElementById('patron_name').textContent = fine.patron_name;
            document.getElementById('book_title').textContent = fine.book_title;
            document.getElementById('fine_amount').textContent = '₱' + parseFloat(fine.amount).toFixed(2);
            document.getElementById('amount_due').textContent = '₱' + parseFloat(fine.amount_due).toFixed(2);
            document.getElementById('amount').max = fine.amount_due;
            document.getElementById('amount').value = fine.amount_due;
            
            // Reset form
            document.getElementById('payment_method').value = 'cash';
            document.getElementById('transaction_id').value = '';
            document.getElementById('notes').value = '';
            
            // Show modal
            document.getElementById('recordPaymentModal').classList.remove('hidden');
            document.getElementById('recordPaymentModal').classList.remove('modal-hidden');
            document.getElementById('recordPaymentModal').classList.add('modal-open');
            document.body.classList.add('overflow-hidden');
        }
        
        // Show waive fine modal
        function showWaiveForm(fineId) {
            document.getElementById('waive_fine_id').value = fineId;
            document.getElementById('waive_reason').value = '';
            
            // Show modal
            document.getElementById('waiveFineModal').classList.remove('hidden');
            document.getElementById('waiveFineModal').classList.remove('modal-hidden');
            document.getElementById('waiveFineModal').classList.add('modal-open');
            document.body.classList.add('overflow-hidden');
        }
        
        // View payment history
        async function viewPayments(fineId) {
            try {
                document.getElementById('paymentHistory').innerHTML = `
                    <div class="flex justify-center">
                        <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-primary-600"></div>
                `;
                
                // Simulate API call
                setTimeout(() => {
                    // This would be replaced with actual data from the server
                    const payments = [
                        { id: 1, amount: 50.00, payment_method: 'cash', transaction_id: null, created_at: '2023-06-15 14:30:00', created_by: 'John Doe' },
                        { id: 2, amount: 25.50, payment_method: 'credit_card', transaction_id: 'TXN123456', created_at: '2023-06-10 10:15:00', created_by: 'Jane Smith' }
                    ];
                    
                    let html = `
                        <div class="bg-gray-50 p-4 rounded-lg">
                            <h4 class="text-sm font-medium text-gray-900 mb-2">Payment History</h4>
                            <div class="space-y-3">
                    `;
                    
                    if (payments.length > 0) {
                        payments.forEach(payment => {
                            html += `
                                <div class="bg-white p-3 rounded-md border border-gray-200">
                                    <div class="flex justify-between">
                                        <span class="text-sm font-medium">₱${payment.amount.toFixed(2)}</span>
                                        <span class="text-xs text-gray-500">${new Date(payment.created_at).toLocaleDateString()}</span>
                                    </div>
                                    <div class="text-xs text-gray-500 mt-1">
                                        ${payment.payment_method.charAt(0).toUpperCase() + payment.payment_method.slice(1).replace('_', ' ')}
                                        ${payment.transaction_id ? `• ${payment.transaction_id}` : ''}
                                    </div>
                                    <div class="text-xs text-gray-400 mt-1">
                                        Recorded by ${payment.created_by}
                                    </div>
                                </div>
                            `;
                        });
                    } else {
                        html += `
                            <div class="text-center py-4 text-gray-500">
                                <i class="fas fa-money-bill-wave text-2xl opacity-30 mb-2"></i>
                                <p>No payment history found.</p>
                            </div>
                        `;
                    }
                    
                    html += `
                            </div>
                        </div>
                    `;
                    
                    document.getElementById('paymentHistory').innerHTML = html;
                }, 500);
                
                // Show modal
                document.getElementById('viewPaymentsModal').classList.remove('hidden');
                document.body.classList.add('overflow-hidden');
                
            } catch (error) {
                console.error('Error loading payment history:', error);
                alert('An error occurred while loading payment history.');
            }
        }
        
        // Print receipt
        function printReceipt(fineId) {
            // In a real application, this would open a print dialog with a formatted receipt
            alert('Printing receipt for fine #' + fineId);
            // window.open('print_receipt.php?fine_id=' + fineId, '_blank');
        }
        
        // Close modal
        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }
        
        // Toggle transaction ID field based on payment method
        document.getElementById('payment_method').addEventListener('change', function() {
            const transactionIdContainer = document.getElementById('transaction_id_container');
            if (this.value !== 'cash' && this.value !== 'check') {
                transactionIdContainer.classList.remove('hidden');
                document.getElementById('transaction_id').required = true;
            } else {
                transactionIdContainer.classList.add('hidden');
                document.getElementById('transaction_id').required = false;
            }
        });
        
        // Close modals when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('fixed') && event.target.classList.contains('inset-0')) {
                document.querySelectorAll('.fixed.inset-0').forEach(modal => {
                    if (!modal.classList.contains('hidden')) {
                        modal.classList.add('hidden');
                        document.body.classList.remove('overflow-hidden');
                    }
                });
            }
        };
    </script>
</body>
</html>
