<?php
class Database {
    private $host = "localhost";
    private $username = "root";
    private $password = "";
    private $db_name = "";
    public $conn;

    // Get the database connection based on role
    public function getConnection($role = '') {
        $this->conn = null;

        // Set the database name based on role
        switch($role) {
            case 'student':
                $this->db_name = "student_db";
                break;
            case 'teacher':
                $this->db_name = "teacher_db";
                break;
            case 'librarian':
                $this->db_name = "librarian_db";
                break;
            case 'registrar':
                $this->db_name = "registrar_db";
                break;
            default:
                $this->db_name = "login_db";
        }

        try {
            $this->conn = new PDO("mysql:host=" . $this->host . ";dbname=" . $this->db_name, $this->username, $this->password);
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->exec("set names utf8");
        } catch(PDOException $exception) {
            echo "Connection error: " . $exception->getMessage();
        }

        return $this->conn;
    }

    // Get the login database connection
    public function getLoginConnection() {
        return $this->getConnection(''); // Empty string will use login_db
    }
}
?>
