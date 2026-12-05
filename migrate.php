<?php
// Idempotent schema migrations. Brings databases created from an older
// database.sql up to the schema api.php expects. Run from railway-entrypoint.sh.
declare(strict_types=1);

$host = getenv('CTU_DB_HOST') ?: getenv('MYSQLHOST');
$name = getenv('CTU_DB_NAME') ?: getenv('MYSQLDATABASE');
$user = getenv('CTU_DB_USER') ?: getenv('MYSQLUSER');
$pass = getenv('CTU_DB_PASSWORD') ?: getenv('MYSQLPASSWORD');
$port = getenv('CTU_DB_PORT') ?: getenv('MYSQLPORT') ?: '3306';

$db = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

function has_column(PDO $db, string $table, string $column): bool
{
    $s = $db->prepare('SELECT COUNT(*) FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
    $s->execute(['t' => $table, 'c' => $column]);
    return (int)$s->fetchColumn() > 0;
}

function add_column(PDO $db, string $table, string $column, string $definition): void
{
    if (!has_column($db, $table, $column)) {
        $db->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        echo "migrate: added $table.$column\n";
    }
}

// Student ID verification for sign-ups. Existing accounts default to 'approved';
// api.php creates new sign-ups as 'pending' until an administrator approves them.
add_column($db, 'users', 'verification_status', "ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'approved'");
add_column($db, 'users', 'verification_photo', "VARCHAR(100) NOT NULL DEFAULT ''");
add_column($db, 'users', 'verification_note', 'VARCHAR(500) NULL');
add_column($db, 'users', 'verified_by', 'BIGINT UNSIGNED NULL DEFAULT NULL');
add_column($db, 'users', 'verified_at', 'TIMESTAMP NULL DEFAULT NULL');

add_column($db, 'rentals', 'pickup_station', 'VARCHAR(100) NULL DEFAULT NULL');
add_column($db, 'rentals', 'return_station', 'VARCHAR(100) NULL DEFAULT NULL');
$db->exec("CREATE TABLE IF NOT EXISTS rental_messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  rental_id BIGINT UNSIGNED NOT NULL,
  sender_role ENUM('student', 'admin') NOT NULL,
  sender_name VARCHAR(140) NOT NULL,
  message TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT rental_messages_rental_fk FOREIGN KEY (rental_id) REFERENCES rentals(id) ON DELETE CASCADE,
  INDEX rental_messages_rental_idx (rental_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

add_column($db, 'rentals', 'pickup_time', "VARCHAR(30) NOT NULL DEFAULT '09:00 AM'");
add_column($db, 'rentals', 'return_time', "VARCHAR(30) NOT NULL DEFAULT '05:00 PM'");
add_column($db, 'rentals', 'picked_up_at', 'TIMESTAMP NULL DEFAULT NULL');
add_column($db, 'rentals', 'student_confirmed_at', 'TIMESTAMP NULL DEFAULT NULL');
// New requests start as 'pending' and move through approved/active/returned/rejected.
$db->exec("ALTER TABLE rentals MODIFY COLUMN status
    ENUM('pending', 'approved', 'active', 'returned', 'rejected') NOT NULL DEFAULT 'pending'");

add_column($db, 'system_settings', 'hub_open_time', "VARCHAR(20) NOT NULL DEFAULT '08:00 AM'");
add_column($db, 'system_settings', 'hub_close_time', "VARCHAR(20) NOT NULL DEFAULT '05:00 PM'");

add_column($db, 'payment_records', 'void_reason', 'VARCHAR(500) NULL');
add_column($db, 'payment_records', 'voided_by', 'BIGINT UNSIGNED NULL');
add_column($db, 'payment_records', 'voided_at', 'TIMESTAMP NULL DEFAULT NULL');

add_column($db, 'overdue_records', 'assessed_amount', 'DECIMAL(10,2) UNSIGNED NULL DEFAULT NULL');
add_column($db, 'overdue_records', 'assessed_by', 'BIGINT UNSIGNED NULL DEFAULT NULL');
add_column($db, 'overdue_records', 'assessed_at', 'TIMESTAMP NULL DEFAULT NULL');

add_column($db, 'damage_reports', 'assessed_cost', 'DECIMAL(10,2) UNSIGNED NULL');
add_column($db, 'damage_reports', 'assessment_notes', 'VARCHAR(500) NULL');
add_column($db, 'damage_reports', 'assessed_by', 'BIGINT UNSIGNED NULL');
add_column($db, 'damage_reports', 'assessed_at', 'TIMESTAMP NULL DEFAULT NULL');

add_column($db, 'used_item_listings', 'contact_consent_at', 'TIMESTAMP NULL DEFAULT NULL');
add_column($db, 'used_item_listings', 'listing_type', "ENUM('sale', 'rent') NOT NULL DEFAULT 'sale'");
add_column($db, 'used_item_listings', 'daily_rate', 'DECIMAL(10,2) UNSIGNED NULL');
add_column($db, 'used_item_listings', 'deposit', 'DECIMAL(10,2) UNSIGNED NULL');
add_column($db, 'used_item_listings', 'stock_total', 'INT UNSIGNED NULL');
add_column($db, 'used_item_listings', 'category', "ENUM('microcontroller', 'prototyping', 'iot', 'cables', 'stationery') NULL");
add_column($db, 'used_item_listings', 'meetup_location', 'VARCHAR(255) NULL DEFAULT NULL');
add_column($db, 'used_item_listings', 'meetup_date', 'DATE NULL DEFAULT NULL');
add_column($db, 'used_item_listings', 'meetup_time', 'VARCHAR(60) NULL DEFAULT NULL');
$db->exec('ALTER TABLE used_item_listings MODIFY COLUMN asking_price DECIMAL(10,2) UNSIGNED NULL');

$db->exec("CREATE TABLE IF NOT EXISTS support_messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  sender_role ENUM('student', 'admin') NOT NULL,
  sender_name VARCHAR(140) NOT NULL,
  message TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT support_messages_user_fk FOREIGN KEY (user_id) REFERENCES users(id),
  INDEX support_messages_user_idx (user_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$db->exec("CREATE TABLE IF NOT EXISTS chat_feedback (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  resolved VARCHAR(60) NOT NULL DEFAULT '',
  ease TINYINT UNSIGNED NULL,
  remarks VARCHAR(1000) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chat_feedback_user_fk FOREIGN KEY (user_id) REFERENCES users(id),
  INDEX chat_feedback_created_idx (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

echo "migrate: schema up to date\n";
