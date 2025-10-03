<?php
session_start();
require_once '../includes/auth.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

// Database connection
require_once '../config/database.php';
$db = new Database();
// Get connection with student database
$conn = $db->getConnection('student');

// Get student information
$student_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT s.*, u.email FROM students s 
                      JOIN login_db.users u ON s.user_id = u.id 
                      WHERE s.user_id = :user_id");
$stmt->bindParam(':user_id', $student_id, PDO::PARAM_INT);
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);

// Generate initials for avatar
$initials = '';
if (!empty($student['first_name']) && !empty($student['last_name'])) {
    $initials = strtoupper(substr($student['first_name'], 0, 1) . substr($student['last_name'], 0, 1));
}

// Get modules for the student's grade level
$grade_level = $student['grade_level'];
$stmt = $conn->prepare("SELECT m.*, 
                       (SELECT COUNT(*) FROM student_module_progress 
                        WHERE module_id = m.id AND student_id = :student_id AND status = 'completed') as is_completed
                       FROM modules m 
                       WHERE m.grade_level = :grade_level AND m.is_active = 1 
                       ORDER BY m.order_number, m.title");
$stmt->bindParam(':student_id', $student_id, PDO::PARAM_INT);
$stmt->bindParam(':grade_level', $grade_level, PDO::PARAM_INT);
$stmt->execute();
$modules = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle module completion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_complete'])) {
    $module_id = $_POST['module_id'];
    $status = 'completed';
    
    // Check if progress already exists
    $check = $conn->prepare("SELECT id FROM student_module_progress 
                            WHERE student_id = :student_id AND module_id = :module_id");
    $check->bindParam(':student_id', $student_id, PDO::PARAM_INT);
    $check->bindParam(':module_id', $module_id, PDO::PARAM_INT);
    $check->execute();
    $exists = $check->rowCount() > 0;
    
    if ($exists) {
        // Update existing progress
        $stmt = $conn->prepare("UPDATE student_module_progress 
                               SET status = :status, updated_at = NOW() 
                               WHERE student_id = :student_id AND module_id = :module_id");
        $stmt->bindParam(':status', $status, PDO::PARAM_STR);
        $stmt->bindParam(':student_id', $student_id, PDO::PARAM_INT);
        $stmt->bindParam(':module_id', $module_id, PDO::PARAM_INT);
    } else {
        // Insert new progress
        $stmt = $conn->prepare("INSERT INTO student_module_progress 
                               (student_id, module_id, status, created_at, updated_at) 
                               VALUES (:student_id, :module_id, :status, NOW(), NOW())");
        $stmt->bindParam(':student_id', $student_id, PDO::PARAM_INT);
        $stmt->bindParam(':module_id', $module_id, PDO::PARAM_INT);
        $stmt->bindParam(':status', $status, PDO::PARAM_STR);
    }
    
    if ($stmt->execute()) {
        $_SESSION['success'] = "Module marked as completed successfully!";
    } else {
        $_SESSION['error'] = "Error updating module progress: " . implode(" ", $stmt->errorInfo());
    }
    
    header("Location: modules.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modules - San Agustin Elementary School</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
    :root {
      --primary: #0b6b4f;
      --secondary: #facc15;
      --accent: #60a5fa;
    }
    
    body { 
      font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial; 
      background-color: #f8fafc;
    }
    
    .card { 
      background: white; 
      border-radius: 14px; 
      box-shadow: 0 4px 12px rgba(15,23,42,0.08); 
      border: 1px solid #e2e8f0;
    }
    
    .big-btn { 
      border-radius: 12px; 
      padding: 10px 16px; 
      font-weight: 600; 
      transition: all 0.2s ease; 
    }
    
    .big-btn:hover { 
      transform: translateY(-2px); 
      box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }
    
    .confetti {
      position: fixed;
      width: 10px;
      height: 14px;
      opacity: 0.95;
      z-index: 9999;
      pointer-events: none;
      animation: fall linear forwards;
    }
    
    @keyframes fall {
      to { transform: translateY(100vh) rotate(360deg); opacity: 0; }
    }
    
    ::-webkit-scrollbar { width: 8px; }
    ::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 10px; }
    ::-webkit-scrollbar-thumb { background: #c1c1c1; border-radius: 10px; }
    ::-webkit-scrollbar-thumb:hover { background: #a8a8a8; }
    
    .bg-school-primary { background-color: #0b6b4f; }
    .bg-school-secondary { background-color: #facc15; }
    .bg-school-accent { background-color: #60a5fa; }
    .text-school-primary { color: #0b6b4f; }
    .text-school-secondary { color: #facc15; }
    .text-school-accent { color: #60a5fa; }
    
    .dropdown-content {
      display: none;
      position: absolute;
      background-color: white;
      min-width: 200px;
      box-shadow: 0px 8px 16px 0px rgba(0,0,0,0.2);
      z-index: 1;
      border-radius: 8px;
      overflow: hidden;
    }
    
    .dropdown:hover .dropdown-content {
      display: block;
    }
    
    .collapsible-content {
      max-height: 0;
      overflow: hidden;
      transition: max-height 0.3s ease-out;
    }
    
    .footer-link {
      transition: all 0.2s ease;
    }
    
    .footer-link:hover {
      color: var(--secondary);
      transform: translateY(-2px);
    }
    
    .search-input:focus {
      box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.3);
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
    }
    
    .toast.show {
      opacity: 1;
      transform: translateX(0);
    }
    
    .toast.success { border-left-color: var(--primary); }
    .toast.info { border-left-color: var(--accent); }
    .toast.warning { border-left-color: var(--secondary); }
    .toast.error { border-left-color: #ef4444; }
    
    .toast .toast-icon { font-size: 1.2rem; }
    .toast .toast-message { flex: 1; font-size: 0.875rem; color: #1f2937; }
    .toast .toast-close { cursor: pointer; color: #6b7280; font-size: 1rem; transition: color 0.2s ease; }
    .toast .toast-close:hover { color: #1f2937; }
    </style>
    <script>
      tailwind.config = {
        theme: {
          extend: {
            colors: {
              school: {
                primary: '#0b6b4f',
                secondary: '#facc15',
                accent: '#60a5fa'
              }
            }
          }
        }
      }
    </script>
</head>
<body class="min-h-screen bg-gray-50">
  <div class="min-h-screen flex">
    <aside class="hidden md:flex md:flex-col w-72 p-5 bg-school-primary text-white">
      <div class="flex items-center gap-3 mb-6">
        <div class="w-14 h-14 rounded-full bg-white flex items-center justify-center">
          <img src="logo.jpg" alt="San Agustin ES Logo" class="w-full h-full object-contain rounded-full">
        </div>
        <div>
          <div class="text-lg font-extrabold">San Agustin Elementary School</div>
          <div class="text-xs text-white/80">Student Portal</div>
        </div>
      </div>
      <div class="bg-white/10 p-3 rounded-xl mb-4 flex items-center gap-3">
        <div class="w-12 h-12 rounded-full bg-school-secondary text-school-primary font-bold flex items-center justify-center">
          <?php echo !empty($initials) ? $initials : 'U'; ?>
        </div>
        <div>
          <div class="font-semibold"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></div>
          <div class="text-xs text-white/80">
            Grade <?php echo htmlspecialchars($student['grade_level']); ?> • 
            Section <?php echo htmlspecialchars($student['section'] ?? 'N/A'); ?>
          </div>
        </div>
      </div>
      <nav class="mt-3 flex-1 space-y-2">
        <a id="navDashboard" href="dashboard.php" class="w-full big-btn bg-green-800 hover:bg-green-700 text-white flex items-center gap-2 px-3 py-3">
          <i class="fas fa-home"></i> Dashboard
        </a>
        <a id="navSchedule" href="class_schedule.php" class="w-full big-btn bg-green-800 hover:bg-green-700 text-white flex items-center gap-2 px-3 py-3">
          <i class="fas fa-calendar"></i> Schedule
        </a>
        <div class="collapsible-section">
          <button id="booksBtn" class="w-full big-btn bg-green-800 hover:bg-green-700 text-white flex items-center justify-between px-3 py-3">
            <span class="flex items-center gap-2"><i class="fas fa-book"></i> Borrowing Books</span>
            <span class="collapsible-arrow transition-transform">▼</span>
          </button>
          <div class="collapsible-content bg-green-900 rounded-lg mt-1 overflow-hidden">
            <a href="available-books.php" class="block px-4 py-2 text-white hover:bg-green-700 transition-colors">
              <i class="fas fa-book-open mr-2"></i> Available Books
            </a>
            <a href="borrow-history.php" class="block px-4 py-2 text-white hover:bg-green-700 transition-colors">
              <i class="fas fa-history mr-2"></i> Borrow History
            </a>
            <a href="return-books.php" class="block px-4 py-2 text-white hover:bg-green-700 transition-colors">
              <i class="fas fa-undo mr-2"></i> Return Books
            </a>
            <a href="recommendations.php" class="block px-4 py-2 text-white hover:bg-green-700 transition-colors">
              <i class="fas fa-star mr-2"></i> Recommendations
            </a>
          </div>
        </div>
        <a id="navModules" href="modules.php" class="w-full big-btn bg-green-600 hover:bg-green-500 text-white flex items-center gap-3 px-3 py-3 rounded active-nav">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6l4 2M4 6h16M4 6v12a2 2 0 002 2h12" />
          </svg>
          <span>Modules</span>
        </a>
        <a id="navGrades" href="grades.php" class="w-full big-btn bg-green-800 hover:bg-green-700 text-white flex items-center gap-3 px-3 py-3 rounded">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3v18h18M9 17V9m4 8v-5m4 5V5" />
          </svg>
          <span>Grades</span>
        </a>
        <a id="navAnnouncements" href="announcements.php" class="w-full big-btn bg-green-800 hover:bg-green-700 text-white flex items-center gap-3 px-3 py-3 rounded">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11V5l7-2v14l-7-2v-6m0 6a4 4 0 01-8 0V7a4 4 0 018 0" />
          </svg>
          <span>Announcements</span>
        </a>
      </nav>
      <div class="mt-4">
        <form action="../logout.php" method="post" class="w-full">
          <button type="submit" id="logout" class="w-full bg-red-600 hover:bg-red-500 big-btn flex items-center justify-center gap-2">
            <i class="fas fa-sign-out-alt"></i> Sign Out
          </button>
        </form>
      </div>
    </aside>
    <main class="flex-1 p-5">
      <header class="flex items-center justify-between mb-6 bg-white p-4 rounded-xl shadow-sm border border-gray-200">
        <div class="flex items-center gap-4">
          <button id="mobileMenuBtn" class="md:hidden p-2 rounded-lg bg-school-primary text-white">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
          </button>
          <h1 class="text-2xl md:text-3xl font-extrabold text-school-primary flex items-center gap-2">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6l4 2M4 6h16M4 6v12a2 2 0 002 2h12" />
            </svg>
            Modules
          </h1>
          <span class="hidden md:inline text-sm text-gray-600">
            Welcome back, <?php echo htmlspecialchars($student['first_name']); ?>! 🎉
          </span>
        </div>
        <div class="flex items-center gap-3">
          <div class="hidden sm:flex items-center bg-white rounded-full border px-3 py-1 shadow-sm">
            <span class="text-sm text-green-600 font-medium mr-2"><i class="fas fa-circle animate-pulse"></i> Online</span>
            <span id="onlineCount" class="text-xs text-gray-500">24 students online</span>
          </div>
          <div class="relative">
            <input id="search" aria-label="Search modules" class="hidden sm:inline px-4 py-2 rounded-full border w-64 search-input pl-10" placeholder="Search modules..." />
            <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
          </div>
          <button id="notifBtn" class="p-2 rounded-full bg-school-secondary relative" title="Notifications">
            <i class="fas fa-bell"></i>
            <span id="notifCount" class="absolute -top-1 -right-1 bg-red-500 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center">3</span>
          </button>
          <div class="flex items-center gap-2 p-2 rounded-full bg-white shadow-sm border">
            <img src="https://i.pravatar.cc/40?img=5" alt="profile" class="w-9 h-9 rounded-full">
            <div class="hidden sm:block text-sm">
              <div class="font-semibold text-school-primary"><?php echo htmlspecialchars($student['first_name'] . ' ' . $student['last_name']); ?></div>
              <div class="text-xs text-gray-500">
                Grade <?php echo htmlspecialchars($student['grade_level']); ?> - 
                Section <?php echo htmlspecialchars($student['section'] ?? 'N/A'); ?>
              </div>
            </div>
          </div>
        </div>
      </header>
      <div id="notificationDropdown" class="hidden absolute right-4 top-28 z-50 w-80 bg-white rounded-lg shadow-lg p-4 border">
        <h3 class="font-bold text-lg mb-2 text-school-primary flex items-center gap-2"><i class="fas fa-bell"></i> Notifications</h3>
        <ul class="space-y-2">
          <li class="p-2 bg-green-50 rounded border flex items-center gap-2"><i class="fas fa-trophy text-green-500"></i> You earned a badge!</li>
          <li class="p-2 bg-yellow-50 rounded border flex items-center gap-2"><i class="fas fa-calendar-day text-yellow-500"></i> School event tomorrow</li>
        </ul>
        <button class="mt-3 text-sm text-school-accent font-medium flex items-center gap-1"><i class="fas fa-check-circle"></i> Mark all as read</button>
      </div>

      <!-- Display success/error messages -->
      <?php if (isset($_SESSION['success'])): ?>
        <div class="toast success show mb-4">
          <i class="fas fa-check-circle toast-icon"></i>
          <div class="toast-message"><?php echo htmlspecialchars($_SESSION['success']); ?></div>
          <i class="fas fa-times toast-close" role="button" aria-label="Close notification"></i>
        </div>
        <?php unset($_SESSION['success']); ?>
      <?php endif; ?>

      <?php if (isset($_SESSION['error'])): ?>
        <div class="toast error show mb-4">
          <i class="fas fa-times-circle toast-icon"></i>
          <div class="toast-message"><?php echo htmlspecialchars($_SESSION['error']); ?></div>
          <i class="fas fa-times toast-close" role="button" aria-label="Close notification"></i>
        </div>
        <?php unset($_SESSION['error']); ?>
      <?php endif; ?>

      <section class="card p-5">
        <header class="mb-6">
          <div class="flex justify-between items-center">
            <h2 class="text-xl font-bold text-school-primary flex items-center gap-2">
              <i class="fas fa-book-open"></i> My Learning Modules
            </h2>
            <div class="flex items-center space-x-4">
              <span class="text-sm text-gray-600">
                <i class="fas fa-book mr-1"></i> 
                <?= count($modules) ?> modules assigned
              </span>
            </div>
          </div>
          
          <!-- Search -->
          <div class="mt-6">
            <form method="GET" class="relative">
              <input 
                type="text" 
                id="moduleSearch"
                placeholder="Search by title or subject..." 
                class="w-full px-4 py-2 border rounded-full search-input pl-10"
              >
              <i class="fas fa-search absolute left-3 top-3 text-gray-400"></i>
            </form>
          </div>
        </header>

        <div class="overflow-x-auto">
          <table class="w-full text-sm text-left text-gray-700">
            <thead class="text-xs text-gray-700 uppercase bg-gray-50">
              <tr>
                <th scope="col" class="px-6 py-3">Title</th>
                <th scope="col" class="px-6 py-3">Subject</th>
                <th scope="col" class="px-6 py-3">Duration</th>
                <th scope="col" class="px-6 py-3">Status</th>
                <th scope="col" class="px-6 py-3">Action</th>
              </tr>
            </thead>
            <tbody id="moduleTable">
              <?php if (count($modules) > 0): ?>
                <?php foreach ($modules as $module): ?>
                  <tr class="bg-white border-b hover:bg-gray-50">
                    <td class="px-6 py-4 font-medium text-gray-900">
                      <?php echo htmlspecialchars($module['title']); ?>
                    </td>
                    <td class="px-6 py-4"><?php echo htmlspecialchars($module['subject']); ?></td>
                    <td class="px-6 py-4"><?php echo $module['duration_minutes']; ?> mins</td>
                    <td class="px-6 py-4">
                      <span class="px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $module['is_completed'] ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800'; ?>">
                        <?php echo $module['is_completed'] ? 'Completed' : 'Pending'; ?>
                      </span>
                    </td>
                    <td class="px-6 py-4">
                      <button class="view-btn big-btn bg-school-primary hover:bg-green-700 text-white flex items-center gap-2" 
                              data-module-id="<?php echo $module['id']; ?>"
                              data-module-title="<?php echo htmlspecialchars($module['title']); ?>"
                              data-module-subject="<?php echo htmlspecialchars($module['subject']); ?>"
                              data-module-description="<?php echo htmlspecialchars($module['description']); ?>"
                              data-module-file="<?php echo htmlspecialchars($module['file_path']); ?>"
                              data-module-duration="<?php echo $module['duration_minutes']; ?>"
                              data-module-completed="<?php echo $module['is_completed'] ? '1' : '0'; ?>">
                        <i class="fas fa-eye"></i> View
                      </button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr>
                  <td colspan="5" class="px-6 py-4 text-center text-gray-500">
                    No modules assigned to your grade level yet.
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Module View Modal -->
      <div id="moduleModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center hidden z-50">
        <div class="bg-white rounded-lg p-6 w-full max-w-2xl max-h-[90vh] overflow-y-auto">
          <div class="flex justify-between items-center mb-4">
            <h3 id="moduleTitle" class="text-xl font-bold text-school-primary"></h3>
            <button id="modalClose" class="text-gray-500 hover:text-gray-700">
              <i class="fas fa-times text-xl"></i>
            </button>
          </div>
          
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <div>
              <h4 class="text-sm font-medium text-gray-700 mb-1">Subject</h4>
              <p id="moduleSubject" class="text-gray-600"></p>
            </div>
            <div>
              <h4 class="text-sm font-medium text-gray-700 mb-1">Duration</h4>
              <p id="moduleDuration" class="text-gray-600"></p>
            </div>
          </div>
          
          <div class="mb-4">
            <h4 class="text-sm font-medium text-gray-700 mb-1">Description</h4>
            <p id="moduleDescription" class="text-gray-600"></p>
          </div>
          
          <div class="mb-4">
            <h4 class="text-sm font-medium text-gray-700 mb-1">Resources</h4>
            <ul id="moduleResources" class="list-disc pl-5 text-gray-600">
              <li><a href="#" id="moduleFileLink" class="text-blue-600 hover:underline" target="_blank">Download Module</a></li>
            </ul>
          </div>
          
          <div class="flex justify-end gap-3 mt-6">
            <form id="markCompleteForm" method="POST" class="inline">
              <input type="hidden" name="module_id" id="moduleIdInput">
              <input type="hidden" name="mark_complete" value="1">
              <button type="submit" id="markCompleteBtn" class="big-btn bg-school-primary hover:bg-green-700 text-white flex items-center gap-2">
                <i class="fas fa-check"></i> Mark as Completed
              </button>
            </form>
            <button id="cancelModule" class="big-btn bg-gray-500 hover:bg-gray-600 text-white flex items-center gap-2">
              <i class="fas fa-times"></i> Close
            </button>
          </div>
        </div>
      </div>

      <footer class="mt-8 text-center border-t pt-6 pb-4 bg-white rounded-xl shadow-sm">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-4">
          <div class="text-center md:text-left">
            <h4 class="font-bold text-school-primary mb-2">San Agustin Elementary School <br>Student Portal</h4>
            <p class="text-sm text-gray-600">Where learning is fun and exciting!</p>
          </div>
          <div>
            <h4 class="font-bold text-school-primary mb-2">Quick Links</h4>
            <div class="flex flex-col md:flex-row justify-center gap-4 text-sm">
              <a href="#" class="footer-link text-gray-600"><i class="fas fa-home mr-1"></i> Home</a>
              <a href="#" class="footer-link text-gray-600"><i class="fas fa-info-circle mr-1"></i> About</a>
              <a href="#" class="footer-link text-gray-600"><i class="fas fa-envelope mr-1"></i> Contact</a>
            </div>
          </div>
          <div>
            <h4 class="font-bold text-school-primary mb-2">Connect With Us</h4>
            <div class="flex justify-center md:justify-center gap-4">
              <a href="#" class="footer-link text-gray-600 text-xl"><i class="fab fa-facebook"></i></a>
              <a href="#" class="footer-link text-gray-600 text-xl"><i class="fab fa-twitter"></i></a>
              <a href="#" class="footer-link text-gray-600 text-xl"><i class="fab fa-instagram"></i></a>
              <a href="#" class="footer-link text-gray-600 text-xl"><i class="fas fa-envelope"></i></a>
            </div>
          </div>
        </div>
        <div class="text-sm text-gray-500 border-t pt-3">
          © 2025 San Agustin Elementary School Student Portal • Learning is Fun!
        </div>
      </footer>
    </main>
  </div>
  <div id="confettiRoot">
    <div id="toastContainer" class="fixed top-4 right-4 z-[10000] space-y-2"></div>
  </div>

  <script>
    // Toast notification function
    function showToast(message, type = 'info') {
      const toastContainer = document.getElementById('toastContainer');
      const toast = document.createElement('div');
      toast.className = `toast ${type}`;
      toast.setAttribute('role', 'alert');
      toast.setAttribute('aria-live', 'assertive');
      toast.setAttribute('aria-atomic', 'true');
      const icons = {
        success: '<i class="fas fa-check-circle toast-icon"></i>',
        info: '<i class="fas fa-info-circle toast-icon"></i>',
        warning: '<i class="fas fa-exclamation-circle toast-icon"></i>',
        error: '<i class="fas fa-times-circle toast-icon"></i>'
      };
      toast.innerHTML = `
        ${icons[type] || icons.info}
        <div class="toast-message">${message}</div>
        <i class="fas fa-times toast-close" role="button" aria-label="Close notification"></i>
      `;
      toastContainer.appendChild(toast);
      setTimeout(() => toast.classList.add('show'), 100);
      const timeout = setTimeout(() => {
        toast.classList.remove('show');
        setTimeout(() => toast.remove(), 300);
      }, 5000);
      toast.querySelector('.toast-close').addEventListener('click', () => {
        clearTimeout(timeout);
        toast.classList.remove('show');
        setTimeout(() => toast.remove(), 300);
      });
    }

    // Toggle mobile menu and collapsible sections
    document.addEventListener('DOMContentLoaded', function() {
      // Mobile menu toggle
      const mobileMenuBtn = document.getElementById('mobileMenuBtn');
      const sidebar = document.querySelector('aside');
      
      if (mobileMenuBtn) {
        mobileMenuBtn.addEventListener('click', function() {
          sidebar.classList.toggle('hidden');
          sidebar.classList.toggle('flex');
          sidebar.classList.toggle('fixed');
          sidebar.classList.toggle('inset-0');
          sidebar.classList.toggle('z-50');
        });
      }

      // Collapsible sections
      const collapsibleSections = document.querySelectorAll('.collapsible-section');
      
      collapsibleSections.forEach(section => {
        const button = section.querySelector('button');
        const content = section.querySelector('.collapsible-content');
        const arrow = section.querySelector('.collapsible-arrow');
        
        if (!button || !content) return;
        
        const isActive = section.querySelector('.active-nav');
        
        if (isActive) {
          content.style.maxHeight = content.scrollHeight + 'px';
          if (arrow) arrow.classList.add('rotate-180');
        } else {
          content.style.maxHeight = '0';
          if (arrow) arrow.classList.remove('rotate-180');
        }
        
        button.addEventListener('click', function(e) {
          e.preventDefault();
          
          const isOpen = content.style.maxHeight && content.style.maxHeight !== '0px';
          
          if (!isOpen) {
            content.style.maxHeight = content.scrollHeight + 'px';
            if (arrow) arrow.classList.add('rotate-180');
          } else {
            content.style.maxHeight = '0';
            if (arrow) arrow.classList.remove('rotate-180');
          }
        });
      });

      // Notification dropdown
      const notifBtn = document.getElementById('notifBtn');
      const notifCountEl = document.getElementById('notifCount');
      const notificationDropdown = document.getElementById('notificationDropdown');
      
      let notifications = 2;
      function initNotifications() {
        notifCountEl.textContent = notifications;
      }
      
      if (notifBtn) {
        notifBtn.addEventListener('click', () => {
          notificationDropdown.classList.toggle('hidden');
          if (!notificationDropdown.classList.contains('hidden')) {
            notifications = 0;
            notifCountEl.textContent = '0';
          }
        });
      }
      
      document.addEventListener('click', (e) => {
        if (!notifBtn?.contains(e.target) && !notificationDropdown?.contains(e.target)) {
          notificationDropdown.classList.add('hidden');
        }
      });

      // Simulate online users
      function simulateOnlineUsers() {
        const onlineCount = document.getElementById('onlineCount');
        if (onlineCount) {
          setInterval(() => {
            const baseCount = 20;
            const fluctuation = Math.floor(Math.random() * 10);
            onlineCount.textContent = (baseCount + fluctuation) + ' students online';
          }, 10000);
        }
      }

      // Initialize
      initNotifications();
      simulateOnlineUsers();

      // Module Modal Functionality
      const modal = document.getElementById('moduleModal');
      const modalClose = document.getElementById('modalClose');
      const cancelModule = document.getElementById('cancelModule');
      const moduleTitle = document.getElementById('moduleTitle');
      const moduleDescription = document.getElementById('moduleDescription');
      const moduleSubject = document.getElementById('moduleSubject');
      const moduleDuration = document.getElementById('moduleDuration');
      const moduleFileLink = document.getElementById('moduleFileLink');
      const moduleIdInput = document.getElementById('moduleIdInput');
      const markCompleteBtn = document.getElementById('markCompleteBtn');

      // View module details
      document.addEventListener('click', (e) => {
        const btn = e.target.closest('.view-btn');
        if (btn) {
          const moduleId = btn.dataset.moduleId;
          const moduleTitleText = btn.dataset.moduleTitle;
          const moduleDescriptionText = btn.dataset.moduleDescription || 'No description available.';
          const moduleSubjectText = btn.dataset.moduleSubject || 'General';
          const moduleDurationText = btn.dataset.moduleDuration + ' minutes';
          const moduleFilePath = btn.dataset.moduleFile || '#';
          const isCompleted = btn.dataset.moduleCompleted === '1';

          moduleTitle.textContent = moduleTitleText;
          moduleDescription.textContent = moduleDescriptionText;
          moduleSubject.textContent = moduleSubjectText;
          moduleDuration.textContent = moduleDurationText;
          moduleFileLink.href = '../uploads/modules/' + moduleFilePath;
          moduleIdInput.value = moduleId;

          if (isCompleted) {
            markCompleteBtn.innerHTML = '<i class="fas fa-check-double"></i> Completed';
            markCompleteBtn.classList.remove('bg-school-primary', 'hover:bg-green-700');
            markCompleteBtn.classList.add('bg-green-500', 'hover:bg-green-600');
            markCompleteBtn.disabled = true;
          } else {
            markCompleteBtn.innerHTML = '<i class="fas fa-check"></i> Mark as Completed';
            markCompleteBtn.classList.remove('bg-green-500', 'hover:bg-green-600');
            markCompleteBtn.classList.add('bg-school-primary', 'hover:bg-green-700');
            markCompleteBtn.disabled = false;
          }

          modal.classList.remove('hidden');
          modal.classList.add('flex');
          document.body.style.overflow = 'hidden';
          showToast(`Viewing module: ${moduleTitleText}`, 'info');
        }
      });

      // Close modal
      function closeModal() {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.style.overflow = 'auto';
      }

      if (modalClose) modalClose.addEventListener('click', closeModal);
      if (cancelModule) cancelModule.addEventListener('click', closeModal);
      window.addEventListener('click', (e) => {
        if (e.target === modal) {
          closeModal();
        }
      });

      // Search functionality
      const moduleSearch = document.getElementById('moduleSearch');
      const moduleTable = document.getElementById('moduleTable');
      
      if (moduleSearch && moduleTable) {
        moduleSearch.addEventListener('input', (e) => {
          const searchTerm = e.target.value.toLowerCase();
          const rows = moduleTable.getElementsByTagName('tr');
          
          for (let row of rows) {
            const cells = row.getElementsByTagName('td');
            let shouldShow = false;
            
            if (cells.length === 0) continue;
            
            for (let cell of cells) {
              if (cell.textContent.toLowerCase().includes(searchTerm)) {
                shouldShow = true;
                break;
              }
            }
            
            row.style.display = shouldShow ? '' : 'none';
          }
        });
      }

      // Logout confirmation
      const logoutBtn = document.getElementById('logout');
      if (logoutBtn) {
        logoutBtn.addEventListener('click', (e) => {
          e.preventDefault();
          if (confirm('Are you sure you want to sign out?')) {
            showToast('Signed out successfully', 'success');
            logoutBtn.closest('form').submit();
          }
        });
      }
    });
  </script>
</body>
</html>