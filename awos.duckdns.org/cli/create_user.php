<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function prompt(string $label): string
{
    fwrite(STDOUT, $label);
    $value = fgets(STDIN);

    if ($value === false) {
        throw new RuntimeException('Unable to read input.');
    }

    return trim($value);
}

function promptHidden(string $label): string
{
    if (!stream_isatty(STDIN) || !stream_isatty(STDOUT)) {
        throw new RuntimeException('Run this command from an interactive terminal to enter the password securely.');
    }

    if (PHP_OS_FAMILY === 'Windows') {
        throw new RuntimeException('Hidden password input is not implemented for Windows. Run this command in the Linux server terminal.');
    }

    $terminalMode = shell_exec('stty -g 2>/dev/null');
    if ($terminalMode === null || trim($terminalMode) === '') {
        throw new RuntimeException('Unable to configure hidden password input.');
    }

    fwrite(STDOUT, $label);
    exec('stty -echo 2>/dev/null', $output, $status);
    if ($status !== 0) {
        throw new RuntimeException('Unable to disable terminal password echo.');
    }

    try {
        $password = fgets(STDIN);
    } finally {
        exec('stty ' . escapeshellarg(trim($terminalMode)) . ' 2>/dev/null');
        fwrite(STDOUT, PHP_EOL);
    }

    if ($password === false) {
        throw new RuntimeException('Unable to read password.');
    }

    return rtrim($password, "\r\n");
}

function createUser(PDO $pdo): void
{
    $username = prompt('New username: ');
    if ($username === '' || strlen($username) > 255) {
        throw new InvalidArgumentException('Username must contain between 1 and 255 bytes.');
    }

    $password = promptHidden('New password: ');
    $confirmation = promptHidden('Confirm password: ');

    if ($password === '') {
        throw new InvalidArgumentException('Password must not be empty.');
    }
    if (!hash_equals($password, $confirmation)) {
        throw new InvalidArgumentException('The passwords do not match.');
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    if ($passwordHash === false) {
        throw new RuntimeException('Password hashing failed.');
    }

    $statement = $pdo->prepare(
        'INSERT INTO users (username, password) VALUES (:username, :password)'
    );
    $statement->execute([
        'username' => $username,
        'password' => $passwordHash,
    ]);

    fwrite(STDOUT, "User created successfully.\n");
}

try {
    $config = require __DIR__ . '/../config/database.php';
    $pdo = new PDO(
        'mysql:host=' . $config['host'] . ';dbname=' . $config['database'] . ';charset=utf8mb4',
        $config['username'],
        $config['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    createUser($pdo);
} catch (InvalidArgumentException | RuntimeException $error) {
    fwrite(STDERR, 'Error: ' . $error->getMessage() . PHP_EOL);
    exit(1);
} catch (PDOException $error) {
    if ($error->getCode() === '23000') {
        fwrite(STDERR, "Error: that username already exists.\n");
    } else {
        fwrite(STDERR, "Database error while creating the user. Check the database config and schema.\n");
    }
    exit(1);
} catch (Throwable $error) {
    fwrite(STDERR, "Error while creating the user.\n");
    exit(1);
}
