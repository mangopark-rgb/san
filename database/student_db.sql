-- Create the student database if it doesn't exist
CREATE DATABASE IF NOT EXISTS `student_db`;
USE `student_db`;

-- Disable foreign key checks temporarily to drop tables safely
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `book_recommendations`;
DROP TABLE IF EXISTS `book_loans`;
DROP TABLE IF EXISTS `books`;
DROP TABLE IF EXISTS `class_schedule`;
DROP TABLE IF EXISTS `students`;
DROP TABLE IF EXISTS `announcement_views`;
DROP TABLE IF EXISTS `announcements`;
SET FOREIGN_KEY_CHECKS = 1;

-- Students table
CREATE TABLE IF NOT EXISTS `students` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) NOT NULL,
  `student_id` VARCHAR(20) NOT NULL,
  `first_name` VARCHAR(50) NOT NULL,
  `last_name` VARCHAR(50) NOT NULL,
  `middle_name` VARCHAR(50) DEFAULT NULL,
  `grade_level` INT(11) NOT NULL,
  `section` VARCHAR(10) NOT NULL,
  `school_year` VARCHAR(20) NOT NULL,
  `birthdate` DATE DEFAULT NULL,
  `gender` ENUM('Male', 'Female', 'Other') DEFAULT NULL,
  `address` VARCHAR(255) DEFAULT NULL,
  `parent_name` VARCHAR(100) DEFAULT NULL,
  `parent_contact` VARCHAR(20) DEFAULT NULL,
  `phone` VARCHAR(20) DEFAULT NULL,
  `status` ENUM('Active', 'Inactive', 'Graduated', 'Transferred') DEFAULT 'Active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `student_id` (`student_id`),
  UNIQUE KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Class Sections table
CREATE TABLE IF NOT EXISTS `class_sections` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `section` varchar(10) NOT NULL,
  `grade_level` int(11) NOT NULL,
  `school_year` varchar(20) NOT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_section` (`section`,`grade_level`,`school_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Enrollments table
CREATE TABLE IF NOT EXISTS `enrollments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `student_id` varchar(20) NOT NULL,
  `grade_level` int(11) NOT NULL,
  `section` varchar(10) DEFAULT NULL,
  `school_year` varchar(20) NOT NULL,
  `status` enum('active','inactive','completed') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_enrollment` (`student_id`,`school_year`),
  CONSTRAINT `fk_enrollment_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`student_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Modules table
CREATE TABLE IF NOT EXISTS `modules` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `module_code` VARCHAR(20) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `subject` VARCHAR(100) NOT NULL,
  `grade_level` INT(11) NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `thumbnail` VARCHAR(255) DEFAULT 'default_module.jpg',
  `description` TEXT,
  `duration_minutes` INT(11) DEFAULT 30,
  `is_active` TINYINT(1) DEFAULT 1,
  `order_number` INT(11) DEFAULT 0,
  `prerequisite_module_id` INT(11) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `module_code` (`module_code`),
  KEY `idx_subject` (`subject`),
  KEY `idx_grade_level` (`grade_level`),
  KEY `idx_active` (`is_active`),
  CONSTRAINT `fk_prerequisite_module` 
    FOREIGN KEY (`prerequisite_module_id`) 
    REFERENCES `modules` (`id`) 
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Student module progress tracking
CREATE TABLE IF NOT EXISTS `student_module_progress` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `student_id` INT(11) NOT NULL,
  `module_id` INT(11) NOT NULL,
  `status` ENUM('not_started', 'in_progress', 'completed') NOT NULL DEFAULT 'not_started',
  `progress` INT(3) DEFAULT 0,
  `last_accessed` TIMESTAMP NULL DEFAULT NULL,
  `completed_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_student_module` (`student_id`, `module_id`),
  KEY `module_id` (`module_id`),
  CONSTRAINT `fk_smp_module` 
    FOREIGN KEY (`module_id`) 
    REFERENCES `modules` (`id`) 
    ON DELETE CASCADE,
  CONSTRAINT `fk_smp_student` 
    FOREIGN KEY (`student_id`) 
    REFERENCES `students` (`user_id`) 
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert sample modules
INSERT INTO `modules` (`module_code`, `title`, `subject`, `grade_level`, `file_path`, `description`, `duration_minutes`, `is_active`, `order_number`) VALUES
('MATH-501', 'Introduction to Fractions', 'Mathematics', 5, 'math_fractions.pdf', 'Learn the basics of fractions and how to work with them.', 45, 1, 1),
('SCI-501', 'The Solar System', 'Science', 5, 'solar_system.pdf', 'Explore our solar system and its planets.', 60, 1, 2),
('ENG-501', 'Reading Comprehension', 'English', 5, 'reading_comp.pdf', 'Improve your reading and understanding skills.', 30, 1, 3),
('MATH-502', 'Decimal Numbers', 'Mathematics', 5, 'math_decimals.pdf', 'Learn about decimal numbers and operations.', 50, 1, 4),
('SCI-502', 'States of Matter', 'Science', 5, 'states_matter.pdf', 'Understand the different states of matter.', 40, 1, 5);

-- Module resources (additional files for each module)
CREATE TABLE IF NOT EXISTS `module_resources` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `module_id` INT(11) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `file_type` VARCHAR(50) NOT NULL,
  `file_size` INT(11) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `module_id` (`module_id`),
  CONSTRAINT `fk_resource_module` 
    FOREIGN KEY (`module_id`) 
    REFERENCES `modules` (`id`) 
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Create grades table to track student grades
CREATE TABLE IF NOT EXISTS `grades` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `student_id` INT(11) NOT NULL,
  `subject` VARCHAR(100) NOT NULL,
  `grade_level` INT(11) NOT NULL,
  `quarter` ENUM('1st', '2nd', '3rd', '4th') NOT NULL,
  `written_work` DECIMAL(5,2) DEFAULT 0,
  `performance_task` DECIMAL(5,2) DEFAULT 0,
  `quarterly_assessment` DECIMAL(5,2) DEFAULT 0,
  `final_grade` DECIMAL(5,2) DEFAULT 0,
  `remarks` VARCHAR(50) DEFAULT 'In Progress',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_grade_entry` (`student_id`, `subject`, `grade_level`, `quarter`),
  KEY `idx_student` (`student_id`),
  KEY `idx_subject` (`subject`),
  KEY `idx_grade_level` (`grade_level`),
  CONSTRAINT `fk_grade_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- First, ensure we have a user in the users table
-- Note: This assumes you have a users table with at least one user
-- If not, you'll need to create the users table and insert a user first

-- Insert sample student data
-- Make sure the user_id exists in your users table
-- Replace 1 with an actual user_id from your users table
INSERT IGNORE INTO `students` (`user_id`, `student_id`, `first_name`, `last_name`, `grade_level`, `section`, `birthdate`, `address`, `parent_name`, `parent_contact`) VALUES
(1, '2023-0001', 'John', 'Doe', 5, 'A', '2015-05-15', '123 Main St', 'Jane Doe', '09123456789');

-- Now insert grades for the student we just created
-- Using LAST_INSERT_ID() to get the user_id of the student we just inserted
SET @student_user_id = 1; -- Replace with actual user_id if different

-- Only insert grades if we have a valid student
INSERT INTO `grades` (`student_id`, `subject`, `grade_level`, `quarter`, `written_work`, `performance_task`, `quarterly_assessment`, `final_grade`, `remarks`) 
SELECT 
    @student_user_id as student_id,
    subject,
    grade_level,
    quarter,
    written_work,
    performance_task,
    quarterly_assessment,
    final_grade,
    remarks
FROM (
    SELECT 'Mathematics' as subject, 5 as grade_level, '1st' as quarter, 85.50 as written_work, 88.75 as performance_task, 90.00 as quarterly_assessment, 87.50 as final_grade, 'Passed' as remarks
    UNION ALL SELECT 'Science', 5, '1st', 90.00, 92.50, 89.50, 90.75, 'Passed'
    UNION ALL SELECT 'English', 5, '1st', 88.00, 85.50, 90.50, 87.75, 'Passed'
    UNION ALL SELECT 'Filipino', 5, '1st', 92.00, 90.25, 91.50, 91.25, 'Passed'
    UNION ALL SELECT 'Araling Panlipunan', 5, '1st', 89.50, 88.00, 90.00, 89.00, 'Passed'
) as grades_data
WHERE EXISTS (
    SELECT 1 FROM `students` WHERE `user_id` = @student_user_id
);

-- Additional sample students
INSERT IGNORE INTO `students` (`user_id`, `student_id`, `first_name`, `last_name`, `grade_level`, `section`, `birthdate`, `address`, `parent_name`, `parent_contact`) 
VALUES
(2, '2023-0002', 'Maria', 'Santos', 5, 'A', '2012-07-22', '456 Oak St, San Agustin', 'Juan Santos', '09123456780'),
(3, '2023-0003', 'Pedro', 'Reyes', 5, 'A', '2012-03-10', '789 Pine St, San Agustin', 'Ana Reyes', '09123456781');

-- Insert sample grades for other students
-- Note: Make sure user_ids 2 and 3 exist in your users table
INSERT INTO `grades` (`student_id`, `subject`, `grade_level`, `quarter`, `written_work`, `performance_task`, `quarterly_assessment`, `final_grade`, `remarks`) 
SELECT 
    student_id,
    subject,
    grade_level,
    quarter,
    written_work,
    performance_task,
    quarterly_assessment,
    final_grade,
    remarks
FROM (
    -- Maria's grades
    SELECT 2 as student_id, 'Mathematics' as subject, 5 as grade_level, '1st' as quarter, 88.50 as written_work, 90.75 as performance_task, 92.00 as quarterly_assessment, 90.25 as final_grade, 'Passed' as remarks
    UNION ALL SELECT 2, 'Science', 5, '1st', 92.00, 94.50, 91.50, 92.75, 'Passed'
    UNION ALL SELECT 2, 'English', 5, '1st', 90.00, 87.50, 92.50, 89.75, 'Passed'
    -- Pedro's grades
    UNION ALL SELECT 3, 'Mathematics', 5, '1st', 82.50, 85.75, 88.00, 85.25, 'Passed'
    UNION ALL SELECT 3, 'Science', 5, '1st', 88.00, 90.50, 87.50, 88.75, 'Passed'
    UNION ALL SELECT 3, 'English', 5, '1st', 85.00, 83.50, 88.50, 85.75, 'Passed'
) as additional_grades
WHERE EXISTS (
    SELECT 1 FROM `students` WHERE `user_id` = additional_grades.student_id
);

-- Insert sample modules with enhanced data
INSERT INTO `modules` (`module_code`, `title`, `subject`, `grade_level`, `file_path`, `thumbnail`, `description`, `duration_minutes`, `order_number`) VALUES
-- Grade 1 Modules
('MATH-1-001', 'Basic Addition', 'Mathematics', 1, 'modules/math1_addition.pdf', 'math1.jpg', 'Introduction to basic addition for grade 1 students', 30, 1),
('MATH-1-002', 'Basic Subtraction', 'Mathematics', 1, 'modules/math1_subtraction.pdf', 'math1.jpg', 'Introduction to basic subtraction for grade 1 students', 30, 2),
('ENG-1-001', 'Alphabet and Phonics', 'English', 1, 'modules/eng1_alphabet.pdf', 'english1.jpg', 'Learning the alphabet and basic phonics', 45, 1),

-- Grade 2 Modules
('MATH-2-001', 'Two-Digit Addition', 'Mathematics', 2, 'modules/math2_addition.pdf', 'math2.jpg', 'Learn to add two-digit numbers', 35, 1),
('SCI-2-001', 'Parts of Plants', 'Science', 2, 'modules/sci2_plants.pdf', 'science2.jpg', 'Learn about different parts of plants and their functions', 40, 1),

-- Grade 3 Modules
('ENG-3-001', 'Basic Grammar', 'English', 3, 'modules/eng3_grammar.pdf', 'english3.jpg', 'Introduction to basic English grammar rules', 45, 1),
('MATH-3-001', 'Multiplication Basics', 'Mathematics', 3, 'modules/math3_multiplication.pdf', 'math3.jpg', 'Learn the basics of multiplication', 40, 1),

-- Grade 4 Modules
('FIL-4-001', 'Pangngalan', 'Filipino', 4, 'modules/fil4_pangngalan.pdf', 'filipino4.jpg', 'Aralin tungkol sa mga uri ng pangngalan', 35, 1),
('SCI-4-001', 'Water Cycle', 'Science', 4, 'modules/sci4_water_cycle.pdf', 'science4.jpg', 'Understanding the water cycle and its importance', 45, 1),

-- Grade 5 Modules
('MATH-5-001', 'Fractions', 'Mathematics', 5, 'modules/math5_fractions.pdf', 'math5.jpg', 'Understanding and working with fractions', 50, 1),
('MATH-5-002', 'Decimals', 'Mathematics', 5, 'modules/math5_decimals.pdf', 'math5.jpg', 'Introduction to decimal numbers', 45, 2),
('SCI-5-001', 'Human Body Systems', 'Science', 5, 'modules/sci5_human_body.pdf', 'science5.jpg', 'Explore different systems of the human body', 55, 1),

-- Grade 6 Modules
('SCI-6-001', 'Solar System', 'Science', 6, 'modules/sci6_solar_system.pdf', 'science6.jpg', 'Exploring our solar system and planets', 60, 1),
('MATH-6-001', 'Basic Algebra', 'Mathematics', 6, 'modules/math6_algebra.pdf', 'math6.jpg', 'Introduction to basic algebraic concepts', 50, 1),
('ENG-6-001', 'Reading Comprehension', 'English', 6, 'modules/eng6_reading.pdf', 'english6.jpg', 'Improving reading comprehension skills', 45, 1);

-- Update prerequisite modules (example: MATH-1-002 requires MATH-1-001)
UPDATE `modules` SET `prerequisite_module_id` = (SELECT id FROM (SELECT id FROM `modules` WHERE module_code = 'MATH-1-001') as temp) WHERE module_code = 'MATH-1-002';
UPDATE `modules` SET `prerequisite_module_id` = (SELECT id FROM (SELECT id FROM `modules` WHERE module_code = 'MATH-5-001') as temp) WHERE module_code = 'MATH-5-002';

-- Insert sample module progress for student with user_id = 1
-- First, ensure the modules exist
SET @math501 = (SELECT id FROM `modules` WHERE module_code = 'MATH-5-001' LIMIT 1);
SET @math502 = (SELECT id FROM `modules` WHERE module_code = 'MATH-5-002' LIMIT 1);
SET @sci501 = (SELECT id FROM `modules` WHERE module_code = 'SCI-5-001' LIMIT 1);

-- Insert progress only if modules exist
INSERT IGNORE INTO `student_module_progress` 
(`student_id`, `module_id`, `status`, `progress`, `last_accessed`, `completed_at`) 
SELECT 
    1 as student_id,
    module_id,
    status,
    progress,
    last_accessed,
    completed_at
FROM (
    SELECT 
        @math501 as module_id, 
        'completed' as status, 
        100 as progress, 
        NOW() - INTERVAL 2 DAY as last_accessed,
        NOW() - INTERVAL 5 DAY as completed_at
    WHERE @math501 IS NOT NULL
    
    UNION ALL
    
    SELECT 
        @math502 as module_id, 
        'in_progress' as status, 
        65 as progress, 
        NOW() - INTERVAL 1 DAY as last_accessed,
        NULL as completed_at
    WHERE @math502 IS NOT NULL
    
    UNION ALL
    
    SELECT 
        @sci501 as module_id, 
        'not_started' as status, 
        0 as progress, 
        NULL as last_accessed,
        NULL as completed_at
    WHERE @sci501 IS NOT NULL
) as progress_data
WHERE module_id IS NOT NULL;

-- Create books table if it doesn't exist
CREATE TABLE IF NOT EXISTS `books` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `book_id` VARCHAR(20) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `author` VARCHAR(100) NOT NULL,
  `isbn` VARCHAR(20) DEFAULT NULL,
  `publisher` VARCHAR(100) DEFAULT NULL,
  `publication_year` YEAR DEFAULT NULL,
  `category` VARCHAR(50) DEFAULT NULL,
  `total_copies` INT(11) NOT NULL DEFAULT 1,
  `available_copies` INT(11) NOT NULL DEFAULT 1,
  `location` VARCHAR(50) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `cover_image` VARCHAR(255) DEFAULT 'default_book_cover.jpg',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `book_id` (`book_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Add indexes to books table
ALTER TABLE `books`
  ADD KEY `idx_category` (`category`),
  ADD KEY `idx_title` (`title`),
  ADD KEY `idx_author` (`author`);

-- Book Recommendations table
CREATE TABLE IF NOT EXISTS `book_recommendations` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `book_id` INT(11) NOT NULL,
  `student_id` INT(11) DEFAULT NULL,
  `grade_level` INT(11) DEFAULT NULL,
  `reason` TEXT DEFAULT NULL,
  `recommended_by` ENUM('system', 'librarian', 'teacher') NOT NULL DEFAULT 'system',
  `score` FLOAT DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `book_id` (`book_id`),
  KEY `student_id` (`student_id`),
  KEY `grade_level` (`grade_level`),
  CONSTRAINT `fk_recommendation_book` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_recommendation_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Book Loans table
CREATE TABLE IF NOT EXISTS `book_loans` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `book_id` INT(11) NOT NULL,
  `student_id` INT(11) NOT NULL,
  `borrow_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `return_date` DATE DEFAULT NULL,
  `status` ENUM('borrowed', 'returned', 'overdue') NOT NULL DEFAULT 'borrowed',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `book_id` (`book_id`),
  KEY `student_id` (`student_id`),
  KEY `status` (`status`),
  CONSTRAINT `fk_book_loan` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_student_loan` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Class Schedule table
CREATE TABLE IF NOT EXISTS `class_schedule` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `subject` VARCHAR(100) NOT NULL,
  `teacher` VARCHAR(100) NOT NULL,
  `days` VARCHAR(50) NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `room` VARCHAR(50) NOT NULL,
  `grade_level` INT(11) NOT NULL,
  `section` VARCHAR(10) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `grade_section` (`grade_level`, `section`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert sample books data
INSERT INTO `books` 
(`book_id`, `title`, `author`, `isbn`, `publisher`, `publication_year`, `category`, `total_copies`, `available_copies`, `location`, `description`, `cover_image`) 
VALUES
('BK001', 'The Hobbit', 'J.R.R. Tolkien', '9780547928227', 'Houghton Mifflin Harcourt', 2012, 'Fantasy', 5, 3, 'Fiction A1', 'A great fantasy novel about Bilbo Baggins and his adventure with a group of dwarves.', 'hobbit.jpg'),
('BK002', 'Charlotte''s Web', 'E.B. White', '9780061124952', 'HarperCollins', 2012, 'Children', 3, 2, 'Children B2', 'A heartwarming story of friendship between a pig named Wilbur and a spider named Charlotte.', 'charlottes_web.jpg'),
('BK003', 'Harry Potter and the Sorcerer''s Stone', 'J.K. Rowling', '9780590353427', 'Scholastic', 1998, 'Fantasy', 7, 5, 'Fiction A3', 'The first book in the magical Harry Potter series.', 'harry_potter.jpg'),
('BK004', 'The Cat in the Hat', 'Dr. Seuss', '9780394800011', 'Random House', 1957, 'Children', 4, 4, 'Children A1', 'A classic children''s book about a mischievous cat who brings fun and chaos.', 'cat_in_hat.jpg'),
('BK005', 'To Kill a Mockingbird', 'Harper Lee', '9780061120084', 'Harper Perennial', 2006, 'Fiction', 6, 3, 'Fiction B2', 'A powerful story of racial injustice and moral growth in the American South.', 'mockingbird.jpg'),
('BK006', 'The Great Gatsby', 'F. Scott Fitzgerald', '9780743273565', 'Scribner', 2004, 'Classic', 4, 2, 'Fiction C1', 'A story of decadence and excess in the Jazz Age.', 'great_gatsby.jpg'),
('BK007', '1984', 'George Orwell', '9780451524935', 'Signet Classic', 1961, 'Dystopian', 5, 3, 'Fiction D1', 'A dystopian novel about totalitarianism and surveillance.', '1984.jpg'),
('BK008', 'The Diary of a Young Girl', 'Anne Frank', '9780553296983', 'Bantam', 1993, 'Biography', 3, 1, 'Biography A1', 'The diary of a Jewish girl during World War II.', 'anne_frank.jpg'),
('BK009', 'The Giver', 'Lois Lowry', '9780544336261', 'HMH Books', 2014, 'Dystopian', 4, 2, 'Fiction E1', 'A story about a seemingly perfect society without pain or suffering.', 'giver.jpg'),
('BK010', 'Matilda', 'Roald Dahl', '9780142410370', 'Puffin Books', 2007, 'Children', 5, 4, 'Children C2', 'The story of a brilliant girl with magical powers and a love of reading.', 'matilda.jpg');

-- Insert sample book loans data
INSERT INTO `book_loans` 
(`book_id`, `student_id`, `borrow_date`, `due_date`, `return_date`, `status`) 
VALUES
(1, 1, '2025-09-20', '2025-09-27', NULL, 'borrowed'),
(2, 1, '2025-09-20', '2025-09-27', '2025-09-25', 'returned'),
(3, 1, '2025-09-22', '2025-09-29', NULL, 'borrowed'),
(4, 1, '2025-09-15', '2025-09-29', NULL, 'borrowed'),
(5, 1, '2025-09-10', '2025-09-24', NULL, 'overdue');

-- Announcements table
CREATE TABLE IF NOT EXISTS `announcements` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(255) NOT NULL,
  `description` TEXT NOT NULL,
  `image_path` VARCHAR(255) DEFAULT NULL,
  `priority` ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
  `start_date` DATETIME NOT NULL,
  `end_date` DATETIME DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT(11) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_priority` (`priority`),
  KEY `idx_active` (`is_active`),
  KEY `idx_dates` (`start_date`, `end_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Announcement views table to track read status
CREATE TABLE IF NOT EXISTS `announcement_views` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `announcement_id` INT(11) NOT NULL,
  `student_id` INT(11) NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `read_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_announcement_student` (`announcement_id`, `student_id`),
  KEY `idx_student_read` (`student_id`, `is_read`),
  CONSTRAINT `fk_av_announcement` 
    FOREIGN KEY (`announcement_id`) 
    REFERENCES `announcements` (`id`) 
    ON DELETE CASCADE,
  CONSTRAINT `fk_av_student` 
    FOREIGN KEY (`student_id`) 
    REFERENCES `students` (`user_id`) 
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Insert sample announcements
INSERT INTO `announcements` 
(`title`, `description`, `image_path`, `priority`, `start_date`, `end_date`, `is_active`, `created_by`) 
VALUES 
('School Event Next Week', 'Join us for the annual school fair next week! There will be games, food, and fun activities for everyone.', 'uploads/announcements/fair.jpg', 'high', '2025-10-01 08:00:00', '2025-10-07 17:00:00', 1, 1),
('Library Books Due', 'Friendly reminder that all library books are due next Monday. Please return or renew them to avoid late fees.', 'uploads/announcements/books.jpg', 'medium', '2025-09-28 08:00:00', '2025-10-05 17:00:00', 1, 1),
('Parent-Teacher Conference', 'Parent-teacher conferences will be held on October 10-12. Please schedule your appointment with the class adviser.', NULL, 'high', '2025-10-01 00:00:00', '2025-10-12 23:59:59', 1, 1),
('Science Fair Winners', 'Congratulations to all participants of the Science Fair! Winners will be announced in the auditorium at 2 PM today.', 'uploads/announcements/science-fair.jpg', 'low', '2025-09-27 08:00:00', '2025-09-27 17:00:00', 1, 1);

-- Insert sample book recommendations data
INSERT INTO `book_recommendations` 
(`book_id`, `student_id`, `grade_level`, `reason`, `recommended_by`, `score`) 
VALUES
-- Personal recommendations for student ID 1 (Juan Dela Cruz)
(1, 1, NULL, 'Based on your interest in adventure books', 'system', 0.85),
(3, 1, NULL, 'Popular among students your age', 'system', 0.78),
(6, 1, NULL, 'Classic literature for young readers', 'system', 0.72),
(9, 1, NULL, 'Thought-provoking dystopian novel', 'system', 0.68),
(10, 1, NULL, 'Fun and engaging story for young readers', 'system', 0.82),
-- Grade-level recommendations
(2, NULL, 6, 'Great for developing reading skills', 'librarian', 0.75),
(4, NULL, 6, 'Encourages creativity and imagination', 'librarian', 0.80),
(5, NULL, 6, 'Important themes about justice and morality', 'teacher', 0.85),
(7, NULL, 6, 'Introduces important historical concepts', 'teacher', 0.70),
(8, NULL, 6, 'Inspiring true story of courage', 'librarian', 0.78);

-- Insert sample schedule data
INSERT INTO `class_schedule` 
(`subject`, `teacher`, `days`, `start_time`, `end_time`, `room`, `grade_level`, `section`) 
VALUES
('Mathematics', 'Ms. Smith', 'Mon,Wed,Fri', '08:00:00', '09:00:00', 'Room 101', 5, 'A'),
('English', 'Mr. Johnson', 'Mon,Tue,Thu,Fri', '09:00:00', '10:00:00', 'Room 102', 5, 'A'),
('Science', 'Ms. Brown', 'Mon-Fri', '10:00:00', '11:00:00', 'Room 103', 5, 'A'),
('Filipino', 'Ms. Reyes', 'Tue,Thu', '11:00:00', '12:00:00', 'Room 104', 5, 'A'),
('Araling Panlipunan', 'Mr. Santos', 'Wed,Fri', '13:00:00', '14:00:00', 'Room 105', 5, 'A');

-- Re-enable foreign key checks
SET FOREIGN_KEY_CHECKS = 1;