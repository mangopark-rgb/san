<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/database.php';

class Auth {
    private $conn;
    private $db;

    public function __construct() {
        $this->db = new Database();
        $this->conn = $this->db->getLoginConnection();
    }

    // Check if user is logged in
    public function isLoggedIn() {
        return isset($_SESSION['user_id']);
    }

    // Redirect to login if not logged in
    public function requireLogin() {
        if (!$this->isLoggedIn()) {
            header("Location: /San%20Agustin/login.php");
            exit();
        }
    }

    // Redirect to dashboard based on role if logged in
    public function redirectIfLoggedIn() {
        if ($this->isLoggedIn()) {
            $role = $_SESSION['role'];
            header("Location: /San%20Agustin/$role/dashboard.php");
            exit();
        }
    }

    // Login user
    public function login($username, $password) {
        try {
            $query = "SELECT id, username, password, role FROM users WHERE username = :username LIMIT 1";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':username', $username);
            $stmt->execute();
            
            if ($stmt->rowCount() > 0) {
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                $hashed_password = $row['password'];
                
                if (password_verify($password, $hashed_password)) {
                    // Set session variables
                    $_SESSION['user_id'] = $row['id'];
                    $_SESSION['username'] = $row['username'];
                    $_SESSION['role'] = $row['role'];
                    
                    // Redirect to appropriate dashboard
                    $this->redirectToDashboard($row['role']);
                    return true;
                }
            }
            return false;
        } catch(PDOException $e) {
            echo "Error: " . $e->getMessage();
            return false;
        }
    }

    // Logout user
    public function logout() {
        // Unset all session variables
        $_SESSION = array();
        
        // Destroy the session
        session_destroy();
        
        // Redirect to login page
        header("Location: /San%20Agustin/login.php");
        exit();
    }

    // Redirect to dashboard based on role
    private function redirectToDashboard($role) {
        switch($role) {
            case 'student':
                header("Location: /San%20Agustin/student/dashboard.php");
                break;
            case 'teacher':
                header("Location: /San%20Agustin/teacher/dashboard.php");
                break;
            case 'librarian':
                header("Location: /San%20Agustin/librarian/dashboard.php");
                break;
            case 'registrar':
                header("Location: /San%20Agustin/registrar/dashboard.php");
                break;
            default:
                header("Location: /San%20Agustin/login.php");
        }
        exit();
    }
}
?>
