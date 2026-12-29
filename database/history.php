<?php
/** Part of migrate.php: notifications, messages to owners and the action history. Safe to run again. */
if (!isset($conn)) { http_response_code(404); exit; }
$isNew = mysqli_query($conn, "SHOW TABLES LIKE 'action_log'")->num_rows === 0;
foreach ([
    "ALTER TABLE cow_registrations ADD COLUMN IF NOT EXISTS owner_email VARCHAR(190) DEFAULT NULL AFTER owner_phone",
    // What a person sees in their account
    "CREATE TABLE IF NOT EXISTS notifications (
        id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, cow_id VARCHAR(50) DEFAULT NULL, title VARCHAR(190) NOT NULL, body TEXT NOT NULL, link VARCHAR(190) NOT NULL DEFAULT '',
        is_read TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_mine (user_id, id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB",
    // Messages outside the system. waiting: an email that worker.php sends. todo: an official must text or call.
    "CREATE TABLE IF NOT EXISTS outbox (
        id INT AUTO_INCREMENT PRIMARY KEY, to_name VARCHAR(150) NOT NULL, email VARCHAR(190) DEFAULT NULL, phone VARCHAR(40) DEFAULT NULL, for_official TINYINT(1) NOT NULL DEFAULT 0,
        cow_id VARCHAR(50) DEFAULT NULL, subject VARCHAR(190) NOT NULL, body TEXT NOT NULL,
        status ENUM('waiting','sent','todo','told','failed') NOT NULL, tries TINYINT NOT NULL DEFAULT 0, next_try DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, problem VARCHAR(190) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, done_at DATETIME DEFAULT NULL, done_by INT DEFAULT NULL,
        KEY idx_status (status, next_try)) ENGINE=InnoDB",
    // Who did what. Names are copied, so the history stays complete when an account or a cow is removed.
    "CREATE TABLE IF NOT EXISTS action_log (
        id BIGINT AUTO_INCREMENT PRIMARY KEY, at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, user_id INT DEFAULT NULL, who VARCHAR(150) NOT NULL, role VARCHAR(10) NOT NULL,
        via VARCHAR(20) NOT NULL, kind VARCHAR(12) NOT NULL, action VARCHAR(120) NOT NULL, cow_id VARCHAR(50) DEFAULT NULL, target VARCHAR(190) NOT NULL DEFAULT '', changes TEXT DEFAULT NULL,
        KEY idx_user (user_id, id), KEY idx_cow (cow_id, id), KEY idx_kind (kind, id)) ENGINE=InnoDB",
] as $sql) mysqli_query($conn, $sql);

if ($isNew) {
    // Older registrations and decisions, as far as the records still know them
    mysqli_query($conn, "INSERT INTO action_log (at, user_id, who, role, via, kind, action, cow_id, target)
        SELECT * FROM (
            SELECT c.registered_at AS at, u.id, u.full_name, u.user_type, 'Older record', 'cow', 'Registered a cow', c.cow_id, COALESCE(o.full_name, c.owner_name, '') FROM cow_registrations c
                JOIN users u ON u.id = COALESCE(c.entered_by, c.user_id) LEFT JOIN users o ON o.id = c.user_id
            UNION ALL
            SELECT c.decided_at, u.id, u.full_name, u.user_type, 'Older record', 'cow', CASE c.approval WHEN 'approved' THEN 'Approved a cow' WHEN 'rejected' THEN 'Rejected a cow' ELSE 'Sent a cow back for correction' END, c.cow_id, COALESCE(o.full_name, c.owner_name, '')
                FROM cow_registrations c JOIN users u ON u.id = c.decided_by LEFT JOIN users o ON o.id = c.user_id WHERE c.decided_at IS NOT NULL
        ) old ORDER BY at");
    echo mysqli_affected_rows($conn) . " older action(s) added to the history\n";
}
// The history can only grow. Nobody can change or remove a line with the website, the app or a normal command.
foreach (['UPDATE', 'DELETE'] as $what) {
    mysqli_query($conn, "CREATE OR REPLACE TRIGGER action_log_no_" . strtolower($what) . " BEFORE $what ON action_log FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The action history cannot be changed'");
}
