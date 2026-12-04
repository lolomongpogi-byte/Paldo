<?php
// Imports database.sql on first start, when the schema is missing.
$host = getenv('CTU_DB_HOST') ?: '127.0.0.1';
$name = getenv('CTU_DB_NAME') ?: 'ctu_bsit_rentals';
$user = getenv('CTU_DB_USER') ?: 'root';
$pass = getenv('CTU_DB_PASSWORD') ?: '';

for ($i = 0; $i < 20; $i++) {
    try {
        $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => true,
        ]);
        break;
    } catch (PDOException $e) {
        fwrite(STDERR, "init_db: waiting for MySQL: {$e->getMessage()}\n");
        sleep(3);
    }
}
if (!isset($pdo)) { exit(0); }

try {
    $exists = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $pdo->quote($name) . " AND table_name = 'users'"
    )->fetchColumn();
    if ((int)$exists === 0) {
        $pdo->exec(file_get_contents(__DIR__ . '/database.sql'));
        fwrite(STDERR, "init_db: imported database.sql\n");
    } else {
        fwrite(STDERR, "init_db: schema already present\n");
    }
} catch (PDOException $e) {
    fwrite(STDERR, "init_db: failed: {$e->getMessage()}\n");
}
