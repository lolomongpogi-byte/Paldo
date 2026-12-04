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
        foreach (split_sql(file_get_contents(__DIR__ . '/database.sql')) as $sql) {
            // database.sql targets MariaDB; MySQL 8 has no "ADD COLUMN/INDEX IF NOT EXISTS".
            $mysqlCompat = preg_replace('/\b(ADD\s+(?:COLUMN|INDEX))\s+IF\s+NOT\s+EXISTS\b/i', '$1', $sql, -1, $n);
            try {
                $pdo->exec($mysqlCompat);
            } catch (PDOException $e) {
                // 1060 duplicate column, 1061 duplicate key name: already applied.
                if ($n > 0 && in_array((int)($e->errorInfo[1] ?? 0), [1060, 1061], true)) { continue; }
                throw $e;
            }
        }
        fwrite(STDERR, "init_db: imported database.sql\n");
    } else {
        fwrite(STDERR, "init_db: schema already present\n");
    }
} catch (PDOException $e) {
    fwrite(STDERR, "init_db: failed: {$e->getMessage()}\n");
}

// Splits SQL on semicolons that are outside quotes and comments.
function split_sql(string $sql): array
{
    $out = []; $cur = ''; $q = null;
    $len = strlen($sql);
    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];
        if ($q !== null) {
            $cur .= $c;
            if ($c === '\\' && $i + 1 < $len) { $cur .= $sql[++$i]; }
            elseif ($c === $q) { $q = null; }
            continue;
        }
        if ($c === "'" || $c === '"' || $c === '`') { $q = $c; $cur .= $c; continue; }
        if ($c === '-' && substr($sql, $i, 2) === '--') {
            $e = strpos($sql, "\n", $i); $i = $e === false ? $len : $e; continue;
        }
        if ($c === ';') { if (trim($cur) !== '') { $out[] = $cur; } $cur = ''; continue; }
        $cur .= $c;
    }
    if (trim($cur) !== '') { $out[] = $cur; }
    return $out;
}
