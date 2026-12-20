<?php

$config = require __DIR__ . '/../config/database.php';

$pdo = new PDO(
    'mysql:host=' . $config['host'] .
    ';dbname=' . $config['database'] .
    ';charset=utf8mb4',
    $config['username'],
    $config['password'],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

# create a users table
$pdo->exec("
    CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(255) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

$pdo->exec("
    CREATE TABLE IF NOT EXISTS access_tokens (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_access_tokens_user
            FOREIGN KEY (user_id) REFERENCES users(id)
            ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

$pdo->exec("
    CREATE TABLE IF NOT EXISTS apc_readings (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        device_name VARCHAR(255) NULL,
        source_timestamp VARCHAR(40) NULL,
        received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_apc_readings_user_received (user_id, received_at),
        CONSTRAINT fk_apc_readings_user
            FOREIGN KEY (user_id) REFERENCES users(id)
            ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

$pdo->exec("
    CREATE TABLE IF NOT EXISTS apc_reading_fields (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        reading_id BIGINT UNSIGNED NOT NULL,
        field_name VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        raw_value VARCHAR(255) NOT NULL,
        numeric_value DECIMAL(14,4) NULL,
        text_value VARCHAR(255) NULL,
        unit VARCHAR(32) NULL,
        UNIQUE KEY uq_apc_reading_field (reading_id, field_name),
        INDEX idx_apc_field_numeric (field_name, numeric_value),
        CONSTRAINT fk_apc_fields_reading
            FOREIGN KEY (reading_id) REFERENCES apc_readings(id)
            ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");