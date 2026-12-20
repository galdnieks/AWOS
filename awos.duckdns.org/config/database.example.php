<?php
declare(strict_types=1);

/*
 * Local setup:
 * 1. Copy this file to database.php in the same directory.
 * 2. Replace the host, database name, username, and password below with the
 *    values provided by your database administrator or hosting provider.
 * 3. Keep database.php private. It is excluded from Git by the root .gitignore.
 *
 * Example PDO connection in an application file:
 *
 * $config = require __DIR__ . '/../config/database.php';
 * $dsn = sprintf(
 *     'mysql:host=%s;dbname=%s;charset=utf8mb4',
 *     $config['host'],
 *     $config['database']
 * );
 * $pdo = new PDO($dsn, $config['username'], $config['password']);
 */

return [
    // Replace these values with the connection details from your database host.
    'host' => 'localhost',
    'database' => 'YOUR_DATABASE',
    'username' => 'YOUR_DATABASE_USER',
    'password' => 'REPLACE_WITH_DATABASE_PASSWORD',
];