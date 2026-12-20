<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function promptUsername(): string
{
    fwrite(STDOUT, 'Username to associate with the token: ');
    $username = fgets(STDIN);

    if ($username === false) {
        throw new RuntimeException('Unable to read username.');
    }

    $username = trim($username);
    if ($username === '' || strlen($username) > 255) {
        throw new InvalidArgumentException('Username must contain between 1 and 255 bytes.');
    }

    return $username;
}

function createToken(PDO $pdo): void
{
    $username = promptUsername();
    $findUser = $pdo->prepare('SELECT id FROM users WHERE username = :username');
    $findUser->execute(['username' => $username]);
    $userId = $findUser->fetchColumn();

    if ($userId === false) {
        throw new InvalidArgumentException('No user exists with that username.');
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);

    $insertToken = $pdo->prepare(
        'INSERT INTO access_tokens (user_id, token_hash) VALUES (:user_id, :token_hash)'
    );
    $insertToken->execute([
        'user_id' => $userId,
        'token_hash' => $tokenHash,
    ]);

    fwrite(STDOUT, "Token created. Copy it now; it will not be shown again:\n");
    fwrite(STDOUT, $token . PHP_EOL);
    fwrite(STDOUT, "Send it in the HTTP header: Authorization: Bearer <access_token>\n");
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

    createToken($pdo);
} catch (InvalidArgumentException | RuntimeException $error) {
    fwrite(STDERR, 'Error: ' . $error->getMessage() . PHP_EOL);
    exit(1);
} catch (PDOException $error) {
    fwrite(STDERR, "Database error while creating the token. Check the database config and schema.\n");
    exit(1);
} catch (Throwable $error) {
    fwrite(STDERR, "Error while creating the token.\n");
    exit(1);
}