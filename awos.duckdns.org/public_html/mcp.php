<?php
declare(strict_types=1);

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function sendRpc(int $status, array $response): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($response, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function rpcError(mixed $id, int $code, string $message, int $httpStatus = 200): never
{
    sendRpc($httpStatus, [
        'jsonrpc' => '2.0',
        'id' => $id,
        'error' => ['code' => $code, 'message' => $message],
    ]);
}

function toolResult(mixed $id, mixed $data, bool $isError = false): never
{
    $text = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    sendRpc(200, [
        'jsonrpc' => '2.0',
        'id' => $id,
        'result' => [
            'content' => [['type' => 'text', 'text' => $text === false ? '{}' : $text]],
            'isError' => $isError,
        ],
    ]);
}

function getProperty(object $object, string $name, mixed $default = null): mixed
{
    return property_exists($object, $name) ? $object->{$name} : $default;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    sendRpc(405, [
        'jsonrpc' => '2.0',
        'id' => null,
        'error' => ['code' => -32000, 'message' => 'MCP endpoint accepts POST requests only.'],
    ]);
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (!preg_match('/^application\/json(?:\s*;|$)/i', $contentType)) {
    sendRpc(415, [
        'jsonrpc' => '2.0',
        'id' => null,
        'error' => ['code' => -32000, 'message' => 'Content-Type must be application/json.'],
    ]);
}

$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', $authorization, $matches)) {
    sendRpc(401, [
        'jsonrpc' => '2.0',
        'id' => null,
        'error' => ['code' => -32000, 'message' => 'A valid Bearer access token is required.'],
    ]);
}
$tokenHash = hash('sha256', strtolower($matches[1]));
unset($authorization, $matches);

$rawBody = file_get_contents('php://input');
if ($rawBody === false || $rawBody === '' || strlen($rawBody) > 65536) {
    sendRpc(400, [
        'jsonrpc' => '2.0',
        'id' => null,
        'error' => ['code' => -32700, 'message' => 'Request body is empty or too large.'],
    ]);
}

try {
    $request = json_decode($rawBody, false, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $error) {
    sendRpc(400, [
        'jsonrpc' => '2.0',
        'id' => null,
        'error' => ['code' => -32700, 'message' => 'Request body is not valid JSON.'],
    ]);
}

if (!$request instanceof stdClass || ($request->jsonrpc ?? null) !== '2.0' || !is_string($request->method ?? null)) {
    rpcError($request->id ?? null, -32600, 'Invalid JSON-RPC request.', 400);
}

$requestId = $request->id ?? null;
$isNotification = !property_exists($request, 'id');
$method = $request->method;
$params = $request->params ?? new stdClass();
if (!$params instanceof stdClass) {
    rpcError($requestId, -32602, 'Request params must be a JSON object.', 400);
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
    $pdo->exec("SET time_zone = '+00:00'");

    $authStatement = $pdo->prepare(
        'SELECT user_id FROM access_tokens WHERE token_hash = :token_hash LIMIT 1'
    );
    $authStatement->execute(['token_hash' => $tokenHash]);
    $userId = $authStatement->fetchColumn();
} catch (Throwable $error) {
    error_log('AWOS MCP: authentication or database initialization failed.');
    sendRpc(503, [
        'jsonrpc' => '2.0',
        'id' => $requestId,
        'error' => ['code' => -32000, 'message' => 'AWOS data service is unavailable.'],
    ]);
}

if ($userId === false) {
    sendRpc(401, [
        'jsonrpc' => '2.0',
        'id' => $requestId,
        'error' => ['code' => -32000, 'message' => 'Invalid access token.'],
    ]);
}
$userId = (int) $userId;

if ($isNotification) {
    http_response_code(202);
    exit;
}

if ($method === 'initialize') {
    $requestedVersion = getProperty($params, 'protocolVersion', '2025-03-26');
    $supportedVersions = ['2025-03-26', '2025-06-18', '2025-11-25'];
    $protocolVersion = in_array($requestedVersion, $supportedVersions, true) ? $requestedVersion : '2025-03-26';

    sendRpc(200, [
        'jsonrpc' => '2.0',
        'id' => $requestId,
        'result' => [
            'protocolVersion' => $protocolVersion,
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => ['name' => 'awos-readings', 'version' => '1.0.0'],
            'instructions' => 'AWOS MCP provides read-only access to the authenticated user\'s UPS readings. Use list_readings to find records, get_reading to inspect one, and get_metric_history to analyze a numeric field.',
        ],
    ]);
}

if ($method === 'ping') {
    sendRpc(200, ['jsonrpc' => '2.0', 'id' => $requestId, 'result' => new stdClass()]);
}

if ($method === 'tools/list') {
    sendRpc(200, [
        'jsonrpc' => '2.0',
        'id' => $requestId,
        'result' => [
            'tools' => [
                [
                    'name' => 'list_readings',
                    'description' => 'Use this first to find a user\'s UPS readings. Returns recent reading IDs, device, local display time (Europe/Riga), status and key numeric values. Returns an explicit message when none match.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'search' => ['type' => 'string', 'description' => 'Optional device name, field name, status or raw value search.'],
                            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
                [
                    'name' => 'get_reading',
                    'description' => 'Use this to inspect all stored fields and values for one reading ID returned by list_readings. Returns an explicit not-found message if that reading is not available to the authenticated user.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => ['reading_id' => ['type' => 'integer', 'minimum' => 1]],
                        'required' => ['reading_id'],
                        'additionalProperties' => false,
                    ],
                ],
                [
                    'name' => 'get_metric_history',
                    'description' => 'Use this to analyze one numeric APC field over a recent period, for example LINEV, BATTV, LOADPCT or BCHARGE. It only returns the authenticated user\'s values and explicitly reports when no numeric points are found.',
                    'inputSchema' => [
                        'type' => 'object',
                        'properties' => [
                            'field_name' => ['type' => 'string', 'description' => 'APC field name, such as LINEV, BATTV, LOADPCT or BCHARGE.'],
                            'hours' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 168, 'default' => 24],
                        ],
                        'required' => ['field_name'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
        ],
    ]);
}

if ($method !== 'tools/call') {
    rpcError($requestId, -32601, 'Method not found.');
}

$toolName = getProperty($params, 'name');
$arguments = getProperty($params, 'arguments', new stdClass());
if (!is_string($toolName) || !$arguments instanceof stdClass) {
    rpcError($requestId, -32602, 'Tool name and object arguments are required.');
}

try {
    if ($toolName === 'list_readings') {
        $limit = getProperty($arguments, 'limit', 20);
        $search = getProperty($arguments, 'search', '');
        if (!is_int($limit) || $limit < 1 || $limit > 100 || !is_string($search) || strlen($search) > 100) {
            toolResult($requestId, ['error' => 'limit must be 1..100 and search must be at most 100 characters.'], true);
        }

        $sql = 'SELECT r.id, r.device_name, DATE_FORMAT(r.received_at, \'%Y-%m-%dT%H:%i:%sZ\') AS received_at_utc, '
            . 'MAX(CASE WHEN f.field_name = \'STATUS\' THEN f.text_value END) AS status, '
            . 'MAX(CASE WHEN f.field_name = \'LINEV\' THEN f.numeric_value END) AS line_voltage, '
            . 'MAX(CASE WHEN f.field_name = \'BATTV\' THEN f.numeric_value END) AS battery_voltage, '
            . 'MAX(CASE WHEN f.field_name = \'BCHARGE\' THEN f.numeric_value END) AS battery_charge, '
            . 'MAX(CASE WHEN f.field_name = \'LOADPCT\' THEN f.numeric_value END) AS load_percent '
            . 'FROM apc_readings AS r LEFT JOIN apc_reading_fields AS f ON f.reading_id = r.id '
            . 'WHERE r.user_id = :user_id ';
        $queryParams = ['user_id' => $userId];
        if ($search !== '') {
            $sql .= 'AND (r.device_name LIKE :device_search OR EXISTS '
                . '(SELECT 1 FROM apc_reading_fields sf WHERE sf.reading_id = r.id '
                . 'AND (sf.field_name LIKE :field_search OR sf.raw_value LIKE :value_search))) ';
            $like = '%' . $search . '%';
            $queryParams['device_search'] = $like;
            $queryParams['field_search'] = $like;
            $queryParams['value_search'] = $like;
        }
        $sql .= 'GROUP BY r.id ORDER BY r.received_at DESC LIMIT ' . $limit;
        $statement = $pdo->prepare($sql);
        $statement->execute($queryParams);
        $rows = $statement->fetchAll();
        toolResult($requestId, $rows === [] ? ['message' => 'No readings found for the requested search.', 'readings' => []] : ['readings' => $rows]);
    }

    if ($toolName === 'get_reading') {
        $readingId = getProperty($arguments, 'reading_id');
        if (!is_int($readingId) || $readingId < 1) {
            toolResult($requestId, ['error' => 'reading_id must be a positive integer.'], true);
        }

        $readingStatement = $pdo->prepare(
            'SELECT id, device_name, source_timestamp, DATE_FORMAT(received_at, \'%Y-%m-%dT%H:%i:%sZ\') AS received_at_utc '
            . 'FROM apc_readings WHERE id = :reading_id AND user_id = :user_id LIMIT 1'
        );
        $readingStatement->execute(['reading_id' => $readingId, 'user_id' => $userId]);
        $reading = $readingStatement->fetch();
        if (!$reading) {
            toolResult($requestId, ['message' => 'Reading not found.', 'reading_id' => $readingId]);
        }

        $fieldsStatement = $pdo->prepare(
            'SELECT field_name, raw_value, numeric_value, text_value, unit '
            . 'FROM apc_reading_fields WHERE reading_id = :reading_id ORDER BY field_name'
        );
        $fieldsStatement->execute(['reading_id' => $readingId]);
        $reading['fields'] = $fieldsStatement->fetchAll();
        toolResult($requestId, ['reading' => $reading]);
    }

    if ($toolName === 'get_metric_history') {
        $fieldName = getProperty($arguments, 'field_name');
        $hours = getProperty($arguments, 'hours', 24);
        if (!is_string($fieldName) || !preg_match('/^[A-Za-z0-9_ ]{1,64}$/', $fieldName) || !is_int($hours) || $hours < 1 || $hours > 168) {
            toolResult($requestId, ['error' => 'field_name must be a valid APC field and hours must be 1..168.'], true);
        }

        $historyStatement = $pdo->prepare(
            'SELECT r.id AS reading_id, DATE_FORMAT(r.received_at, \'%Y-%m-%dT%H:%i:%sZ\') AS received_at_utc, '
            . 'r.device_name, f.numeric_value, f.unit '
            . 'FROM apc_readings r INNER JOIN apc_reading_fields f ON f.reading_id = r.id '
            . 'WHERE r.user_id = :user_id AND f.field_name = :field_name '
            . 'AND f.numeric_value IS NOT NULL AND r.received_at >= UTC_TIMESTAMP() - INTERVAL ' . $hours . ' HOUR '
            . 'ORDER BY r.received_at ASC'
        );
        $historyStatement->execute(['user_id' => $userId, 'field_name' => $fieldName]);
        $points = $historyStatement->fetchAll();
        toolResult($requestId, $points === []
            ? ['message' => 'No numeric values found for this field and period.', 'field_name' => $fieldName, 'hours' => $hours, 'points' => []]
            : ['field_name' => $fieldName, 'hours' => $hours, 'points' => $points]);
    }

    toolResult($requestId, ['error' => 'Unknown tool. Use tools/list to see available read-only tools.'], true);
} catch (Throwable $error) {
    error_log('AWOS MCP: read-only tool query failed.');
    toolResult($requestId, ['error' => 'Unable to query AWOS readings.'], true);
}
*** End Patch