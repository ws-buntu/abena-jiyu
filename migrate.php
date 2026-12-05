<?php
// migrate.php - Automated Schema Migration Runner
require_once __DIR__ . '/db.php';

function run_database_migrations($pdo) {
    $migrations_dir = __DIR__ . '/migrations/';

    if (!is_dir($migrations_dir)) {
        mkdir($migrations_dir, 0755, true);
        return 0;
    }

    $applied_migrations = [];
    try {
        $stmt = $pdo->query("SELECT migration_name FROM migrations_log");
        $applied_migrations = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS migrations_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            migration_name VARCHAR(255) NOT NULL UNIQUE,
            applied_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    }

    $files = scandir($migrations_dir);
    $migration_files = [];
    foreach ($files as $file) {
        if (pathinfo($file, PATHINFO_EXTENSION) === 'sql') {
            $migration_files[] = $file;
        }
    }
    sort($migration_files);

    $executed_count = 0;
    foreach ($migration_files as $migration) {
        if (!in_array($migration, $applied_migrations)) {
            $sql_path = $migrations_dir . $migration;
            $sql_content = file_get_contents($sql_path);

            try {
                $pdo->beginTransaction();
                $pdo->exec($sql_content);

                $stmt = $pdo->prepare("INSERT INTO migrations_log (migration_name) VALUES (?)");
                $stmt->execute([$migration]);

                $pdo->commit();
                $executed_count++;
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("Migration Failed for {$migration}: " . $e->getMessage());
                throw new Exception("Migration execution failed on file {$migration}: " . $e->getMessage());
            }
        }
    }
    return $executed_count;
}

if (basename($_SERVER['SCRIPT_FILENAME']) === basename(__FILE__)) {
    try {
        $count = run_database_migrations($pdo);
        echo "Migrations completed successfully. Executed {$count} new migration(s).\n";
    } catch (Exception $e) {
        http_response_code(500);
        echo "Migration Error: " . $e->getMessage() . "\n";
    }
}
