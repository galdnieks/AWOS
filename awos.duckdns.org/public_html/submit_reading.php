<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'Only POST requests are accepted.']);
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (!preg_match('/^application\/json(?:\s*;|$)/i', $contentType)) {
    respond(415, ['error' => 'Content-Type must be application/json.']);
}

$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $authorization, $matches)) {
    respond(401, ['error' => 'A valid Bearer access token is required.']);
}
$tokenHash = hash('sha256', strtolower($matches[1]));
unset($authorization, $matches);

$rawJson = file_get_contents('php://input');
if ($rawJson === false || $rawJson === '' || strlen($rawJson) > 16384) {
    respond(400, ['error' => 'Request body must contain JSON and be no larger than 16 KiB.']);
}

try {
    $decodedJson = json_decode($rawJson, false, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $error) {
    respond(400, ['error' => 'Request body is not valid JSON.']);
}

if (!is_object($decodedJson)) {
    respond(400, ['error' => 'Request body must be a JSON object.']);
}

$fields = get_object_vars($decodedJson);
if ($fields === [] || count($fields) > 64) {
    respond(400, ['error' => 'JSON object must contain between 1 and 64 fields.']);
}

$parsedFields = [];
foreach ($fields as $fieldName => $fieldValue) {
    if (!is_string($fieldName) || strlen($fieldName) > 64 || !preg_match('/^[\x20-\x7E]+$/', $fieldName)) {
        respond(400, ['error' => 'Field names must be printable ASCII and no longer than 64 bytes.']);
    }
    if (!is_string($fieldValue) && !is_int($fieldValue) && !is_float($fieldValue) && !is_bool($fieldValue)) {
        respond(400, ['error' => 'Each JSON field must have a scalar value.']);
    }

    $rawValue = is_bool($fieldValue) ? ($fieldValue ? 'true' : 'false') : (string) $fieldValue;
    if (strlen($rawValue) > 255) {
        respond(400, ['error' => 'Field values must not exceed 255 bytes.']);
    }

    $numericValue = null;
    $textValue = $rawValue;
    $unit = null;

    if (preg_match('/^([+-]?(?:\d+(?:\.\d*)?|\.\d+))(?:\s+(.+))?$/', trim($rawValue), $numericMatch)) {
        $numericValue = $numericMatch[1];
        $unit = isset($numericMatch[2]) ? trim($numericMatch[2]) : null;
        $textValue = null;

        if ($unit === '') {
            $unit = null;
        }
        if ($unit !== null && strlen($unit) > 32) {
            respond(400, ['error' => 'Units must not exceed 32 bytes.']);
        }
    }

    $parsedFields[] = [
        'name' => $fieldName,
        'raw' => $rawValue,
        'numeric' => $numericValue,
        'text' => $textValue,
        'unit' => $unit,
    ];
}

$deviceName = $fields['HOSTNAME'] ?? $fields['UPSNAME'] ?? null;
$sourceTimestamp = $fields['DATE'] ?? null;
if (!is_string($deviceName) || strlen($deviceName) > 255) {
    $deviceName = null;
}
if (!is_string($sourceTimestamp) || strlen($sourceTimestamp) > 40) {
    $sourceTimestamp = null;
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

    $tokenStatement = $pdo->prepare(
        'SELECT user_id FROM access_tokens WHERE token_hash = :token_hash LIMIT 1'
    );
    $tokenStatement->execute(['token_hash' => $tokenHash]);
    $userId = $tokenStatement->fetchColumn();
} catch (Throwable $error) {
    error_log('submit_reading.php: token authentication failed.');
    respond(500, ['error' => 'Unable to authenticate request.']);
}

if ($userId === false) {
    respond(401, ['error' => 'Invalid access token.']);
}

try {
    $pdo->beginTransaction();

    $readingStatement = $pdo->prepare(
        'INSERT INTO apc_readings (user_id, device_name, source_timestamp) '
        . 'VALUES (:user_id, :device_name, :source_timestamp)'
    );
    $readingStatement->execute([
        'user_id' => $userId,
        'device_name' => $deviceName,
        'source_timestamp' => $sourceTimestamp,
    ]);
    $readingId = (int) $pdo->lastInsertId();

    $fieldStatement = $pdo->prepare(
        'INSERT INTO apc_reading_fields '
        . '(reading_id, field_name, raw_value, numeric_value, text_value, unit) '
        . 'VALUES (:reading_id, :field_name, :raw_value, :numeric_value, :text_value, :unit)'
    );

    foreach ($parsedFields as $field) {
        $fieldStatement->execute([
            'reading_id' => $readingId,
            'field_name' => $field['name'],
            'raw_value' => $field['raw'],
            'numeric_value' => $field['numeric'],
            'text_value' => $field['text'],
            'unit' => $field['unit'],
        ]);
    }

    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('submit_reading.php: failed to store APC reading.');
    respond(500, ['error' => 'Unable to store reading.']);
}

respond(201, [
    'status' => 'stored',
    'reading_id' => $readingId,
    'fields_stored' => count($parsedFields),
]);
