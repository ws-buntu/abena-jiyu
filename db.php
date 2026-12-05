<?php
$env_file = __DIR__ . '/.env';
if (is_readable($env_file)) {
    $lines = file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }

        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value, " \t\n\r\0\x0B\"'");
        if ($name !== '' && getenv($name) === false) {
            putenv("{$name}={$value}");
            $_ENV[$name] = $value;
        }
    }
}

$env = static function (string $name): string {
    $value = getenv($name);
    if ($value === false) {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? '';
    }
    return is_string($value) ? trim($value) : '';
};

$db_host = $env('DB_HOST');
$db_name = $env('DB_NAME');
$db_user = $env('DB_USER');
$db_pass = $env('DB_PASS');

$required_db_settings = [
    'DB_HOST' => $db_host,
    'DB_NAME' => $db_name,
    'DB_USER' => $db_user,
];
$missing_db_settings = array_keys(array_filter(
    $required_db_settings,
    static fn (string $value): bool => $value === ''
));

if ($missing_db_settings !== []) {
    error_log('Missing database environment variables: ' . implode(', ', $missing_db_settings));
    http_response_code(500);
    die('Database configuration is incomplete.');
}

if (!in_array('mysql', PDO::getAvailableDrivers(), true)) {
    error_log('The PHP PDO MySQL driver is not installed.');
    http_response_code(500);
    die('Database support is unavailable on this server.');
}

try {
    $dsn = "mysql:host={$db_host};dbname={$db_name};charset=utf8mb4";
    $pdo = new PDO($dsn, $db_user, $db_pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    // Automatically trigger migration check on application load
    require_once __DIR__ . '/migrate.php';
    if (function_exists('run_database_migrations')) {
        run_database_migrations($pdo);
    }
} catch (PDOException $e) {
    error_log("Database Connection/Migration Error: " . $e->getMessage());
    http_response_code(500);
    die("Database connection unavailable.");
}
