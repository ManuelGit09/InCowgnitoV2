<?php
/**
 * Adds what the mobile app needs to the existing database. Safe to run again.
 * Nothing is deleted. Run:  C:\xampp\php\php.exe database\migrate.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../includes/db.php';
if (!$conn) { exit("Cannot connect to the database\n"); }
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$first = mysqli_query($conn, "SHOW COLUMNS FROM cow_registrations LIKE 'approval'")->num_rows === 0;

$steps = [
    // Accounts: only farmers ('user') and Market Officials ('admin'). An earlier plan also had 'staff', which is the same position.
    "UPDATE users SET user_type = 'admin' WHERE user_type = 'staff'",
    "ALTER TABLE users MODIFY user_type ENUM('user','admin') NOT NULL DEFAULT 'user'",
    "ALTER TABLE users
        ADD COLUMN IF NOT EXISTS status ENUM('active','pending','suspended') NOT NULL DEFAULT 'active',
        ADD COLUMN IF NOT EXISTS phone VARCHAR(40) DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS place VARCHAR(255) DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS place_code CHAR(10) DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS street VARCHAR(90) DEFAULT NULL",
    "ALTER TABLE users MODIFY place VARCHAR(255) DEFAULT NULL",

    // Cows: approval, owners without an account, marks, PIN
    "ALTER TABLE cow_registrations MODIFY user_id INT NULL",
    "ALTER TABLE cow_registrations
        ADD COLUMN IF NOT EXISTS approval ENUM('pending','correction','approved','rejected') NOT NULL DEFAULT 'pending',
        ADD COLUMN IF NOT EXISTS decision_reason VARCHAR(255) DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS decided_by INT DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS decided_at DATETIME DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS entered_by INT DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS owner_name VARCHAR(150) DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS owner_place VARCHAR(255) DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS owner_place_code CHAR(10) DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS owner_phone VARCHAR(40) DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS purpose VARCHAR(50) DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS certificate_type VARCHAR(10) DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS certificate_no VARCHAR(100) DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS marks LONGTEXT DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS pin_hash VARCHAR(255) DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS pin_tries TINYINT NOT NULL DEFAULT 0,
        ADD COLUMN IF NOT EXISTS pin_locked_until DATETIME DEFAULT NULL,
        ADD COLUMN IF NOT EXISTS app_ref VARCHAR(40) DEFAULT NULL",
    "ALTER TABLE cow_registrations MODIFY owner_place VARCHAR(255) DEFAULT NULL",
    // When somebody last confirmed that the cow is active, and when the owner was reminded
    "ALTER TABLE cow_registrations ADD COLUMN IF NOT EXISTS confirmed_at DATETIME DEFAULT NULL, ADD COLUMN IF NOT EXISTS reminded_at DATETIME DEFAULT NULL",
    "ALTER TABLE cow_registrations ADD UNIQUE INDEX IF NOT EXISTS uq_app_ref (app_ref)",
    "ALTER TABLE ownership_history MODIFY user_id INT NULL",

    // A log-in on one phone. Only a hash of the key is stored.
    "CREATE TABLE IF NOT EXISTS app_tokens (
        token_hash CHAR(64) PRIMARY KEY, user_id INT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, last_used DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB",
    // Numbers set aside for one phone, so two offline phones never use the same one
    "CREATE TABLE IF NOT EXISTS reserved_numbers (
        cow_id VARCHAR(50) PRIMARY KEY, token_hash CHAR(64) NOT NULL,
        FOREIGN KEY (token_hash) REFERENCES app_tokens(token_hash) ON DELETE CASCADE) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS login_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY, who VARCHAR(190) NOT NULL, at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_who (who, at)) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS transfers (
        id INT AUTO_INCREMENT PRIMARY KEY, cow_registration_id INT NOT NULL, seller_id INT NOT NULL, buyer_id INT NOT NULL,
        price DECIMAL(12,2) DEFAULT NULL,
        status ENUM('buyer','official','completed','rejected','cancelled') NOT NULL DEFAULT 'buyer',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, decided_by INT DEFAULT NULL, decided_at DATETIME DEFAULT NULL,
        FOREIGN KEY (cow_registration_id) REFERENCES cow_registrations(id) ON DELETE CASCADE,
        FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS listings (
        id INT AUTO_INCREMENT PRIMARY KEY, cow_registration_id INT NOT NULL, seller_id INT NOT NULL, title VARCHAR(150) NOT NULL,
        price DECIMAL(12,2) NOT NULL, age VARCHAR(40) NOT NULL, weight VARCHAR(40) NOT NULL, city VARCHAR(100) NOT NULL, province VARCHAR(100) NOT NULL DEFAULT '',
        active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (cow_registration_id) REFERENCES cow_registrations(id) ON DELETE CASCADE,
        FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS saved_listings (
        user_id INT NOT NULL, listing_id INT NOT NULL, PRIMARY KEY (user_id, listing_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE CASCADE) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS chats (
        id INT AUTO_INCREMENT PRIMARY KEY, listing_id INT NOT NULL, buyer_id INT NOT NULL, seller_id INT NOT NULL,
        UNIQUE KEY uq_chat (listing_id, buyer_id),
        FOREIGN KEY (listing_id) REFERENCES listings(id) ON DELETE CASCADE,
        FOREIGN KEY (buyer_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS chat_messages (
        id INT AUTO_INCREMENT PRIMARY KEY, chat_id INT NOT NULL, user_id INT NOT NULL, body TEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (chat_id) REFERENCES chats(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB",
    // Two people of a transfer can also write to each other without a listing
    "ALTER TABLE chats MODIFY listing_id INT NULL",
    "ALTER TABLE chat_messages ADD COLUMN IF NOT EXISTS is_read TINYINT(1) NOT NULL DEFAULT 0",
    "CREATE TABLE IF NOT EXISTS reports (
        id INT AUTO_INCREMENT PRIMARY KEY, kind ENUM('Report','Message') NOT NULL, title VARCHAR(190) NOT NULL, detail TEXT NOT NULL,
        by_id INT DEFAULT NULL, about_id INT DEFAULT NULL, done TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (by_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (about_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB",
    // Forgotten passwords. Only a fingerprint of the link is kept.
    "CREATE TABLE IF NOT EXISTS password_resets (
        id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, token_hash CHAR(64) DEFAULT NULL UNIQUE,
        status ENUM('sent','ended') NOT NULL, sent_at DATETIME DEFAULT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB",
    // way: official = the person logged in with a one-time password and must now choose their own
    "ALTER TABLE password_resets ADD COLUMN IF NOT EXISTS way ENUM('email','official') NOT NULL DEFAULT 'email'",
    // Made by a Market Official. The old password works until the person has chosen a new one.
    "CREATE TABLE IF NOT EXISTS one_time_passwords (
        id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, password_hash VARCHAR(255) NOT NULL, given_by INT DEFAULT NULL,
        status ENUM('waiting','used','cancelled') NOT NULL DEFAULT 'waiting', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_user (user_id, status), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS claims (
        id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, cow_registration_id INT NOT NULL,
        status ENUM('waiting','accepted','declined') NOT NULL DEFAULT 'waiting', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, decided_by INT DEFAULT NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (cow_registration_id) REFERENCES cow_registrations(id) ON DELETE CASCADE) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS health_records (
        id INT AUTO_INCREMENT PRIMARY KEY, cow_registration_id INT NOT NULL, type VARCHAR(30) NOT NULL, detail VARCHAR(255) NOT NULL,
        record_date DATE NOT NULL, added_by INT DEFAULT NULL,
        FOREIGN KEY (cow_registration_id) REFERENCES cow_registrations(id) ON DELETE CASCADE) ENGINE=InnoDB",
    "CREATE TABLE IF NOT EXISTS verifications (
        id INT AUTO_INCREMENT PRIMARY KEY, cow_registration_id INT NOT NULL, user_id INT DEFAULT NULL, at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (cow_registration_id) REFERENCES cow_registrations(id) ON DELETE CASCADE) ENGINE=InnoDB",
];
foreach ($steps as $sql) mysqli_query($conn, $sql);

if ($first) {
    // Cows registered before approvals existed were already accepted by the old website.
    mysqli_query($conn, "UPDATE cow_registrations SET approval = 'approved', entered_by = user_id");
    echo mysqli_affected_rows($conn) . " earlier cow(s) kept as approved\n";
}
require __DIR__ . '/history.php';
echo "Database '$db_name' is ready for the app\n";
