<?php
session_start();
require_once __DIR__ . '/db.php';

$is_admin = $_SESSION['admin_logged_in'] ?? false;
$secret_token = 'abena_secure_backup_key_2026';
$provided_token = $_GET['token'] ?? '';

if (!$is_admin && $provided_token !== $secret_token) {
    http_response_code(403);
    die("Access denied. Authentication required.");
}

$backup_dir = __DIR__ . '/backups/';
if (!is_dir($backup_dir)) {
    mkdir($backup_dir, 0755, true);
}

$htaccess_file = $backup_dir . '.htaccess';
if (!file_exists($htaccess_file)) {
    file_put_contents($htaccess_file, "Deny from all\n");
}

try {
    $tables = [];
    $stmt = $pdo->query("SHOW TABLES");
    while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
        $tables[] = $row[0];
    }

    $sql_dump = "-- Abena-Jiyu MySQL Database Backup\n";
    $sql_dump .= "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
    $sql_dump .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

    foreach ($tables as $table) {
        $stmt = $pdo->query("SHOW CREATE TABLE `$table`");
        $row = $stmt->fetch(PDO::FETCH_NUM);
        $sql_dump .= "DROP TABLE IF EXISTS `$table`;\n";
        $sql_dump .= $row[1] . ";\n\n";

        $rows_stmt = $pdo->query("SELECT * FROM `$table`");
        $rowCount = 0;
        
        while ($rowData = $rows_stmt->fetch(PDO::FETCH_ASSOC)) {
            $fields = array_keys($rowData);
            $values = array_values($rowData);

            $escaped_values = array_map(function($val) use ($pdo) {
                if ($val === null) return "NULL";
                return $pdo->quote($val);
            }, $values);

            if ($rowCount === 0) {
                $sql_dump .= "INSERT INTO `$table` (`" . implode("`, `", $fields) . "`) VALUES \n";
            } else {
                $sql_dump .= ",\n";
            }

            $sql_dump .= "(" . implode(", ", $escaped_values) . ")";
            $rowCount++;
        }

        if ($rowCount > 0) {
            $sql_dump .= ";\n\n";
        }
    }

    $sql_dump .= "SET FOREIGN_KEY_CHECKS=1;\n";

    $filename = "backup_" . date('Y-m-d_H-i-s') . ".sql";
    $filepath = $backup_dir . $filename;
    
    if (file_put_contents($filepath, $sql_dump)) {
        $days_to_keep = 30;
        $cutoff_time = time() - ($days_to_keep * 86400);
        $deleted_count = 0;

        if ($handle = opendir($backup_dir)) {
            while (false !== ($file = readdir($handle))) {
                if ($file !== '.' && $file !== '..' && pathinfo($file, PATHINFO_EXTENSION) === 'sql') {
                    $file_path = $backup_dir . $file;
                    if (is_file($file_path) && filemtime($file_path) < $cutoff_time) {
                        @unlink($file_path);
                        $deleted_count++;
                    }
                }
            }
            closedir($handle);
        }

        if ($is_admin) {
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . filesize($filepath));
            readfile($filepath);
            exit;
        } else {
            echo json_encode([
                "status" => "success", 
                "file" => $filename, 
                "expired_files_removed" => $deleted_count,
                "message" => "Backup created and cleanup executed successfully."
            ]);
        }
    } else {
        throw new Exception("Failed to write backup file to disk.");
    }
} catch (Exception $e) {
    error_log("Backup Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Backup failed: " . $e->getMessage()]);
}
