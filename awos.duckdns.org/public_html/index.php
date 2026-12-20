<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
date_default_timezone_set('Europe/Riga');

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirectToHome(): never
{
    header('Location: /', true, 303);
    exit;
}

function displayLocalTime(?string $timestamp): string
{
    if ($timestamp === null || $timestamp === '') {
        return '—';
    }

    return (new DateTimeImmutable($timestamp, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Europe/Riga'))
        ->format('d.m.Y H:i:s');
}

$metricOptions = [
    'LINEV' => ['label' => 'Tīkla spriegums', 'unit' => 'Volts'],
    'LOADPCT' => ['label' => 'Slodze', 'unit' => 'Percent'],
    'BCHARGE' => ['label' => 'Akumulatora uzlāde', 'unit' => 'Percent'],
    'TIMELEFT' => ['label' => 'Atlikušais darbības laiks', 'unit' => 'Minutes'],
    'BATTV' => ['label' => 'Akumulatora spriegums', 'unit' => 'Volts'],
    'NUMXFERS' => ['label' => 'Pāreju skaits uz akumulatoru', 'unit' => ''],
];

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
} catch (Throwable $error) {
    error_log('AWOS dashboard: database connection failed.');
    http_response_code(503);
    $databaseUnavailable = true;
}

$loginError = '';
$formError = '';
$formSuccess = '';
if (empty($databaseUnavailable) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $submittedCsrf = $_POST['csrf_token'] ?? '';
    $knownCsrf = $_SESSION['csrf_token'] ?? '';

    if (!is_string($submittedCsrf) || !is_string($knownCsrf) || !hash_equals($knownCsrf, $submittedCsrf)) {
        http_response_code(400);
        if (!empty($_SESSION['user_id'])) {
            $formError = 'Sesija ir beigusies. Atjaunojiet lapu un mēģiniet vēlreiz.';
        } else {
            $loginError = 'Sesija ir beigusies. Atjaunojiet lapu un mēģiniet vēlreiz.';
        }
    } elseif (isset($_POST['logout'])) {
        $_SESSION = [];
        session_regenerate_id(true);
        session_destroy();
        redirectToHome();
    } elseif (!empty($_SESSION['user_id']) && ($_POST['action'] ?? '') === 'add_reading') {
        $deviceNameInput = $_POST['device_name'] ?? '';
        $fieldNameInput = $_POST['field_name'] ?? '';
        $numericInput = $_POST['numeric_value'] ?? '';

        if (!is_string($deviceNameInput) || trim($deviceNameInput) === '' || strlen(trim($deviceNameInput)) > 255) {
            $formError = 'Ierīces nosaukumam jābūt no 1 līdz 255 rakstzīmēm.';
        } elseif (!is_string($fieldNameInput) || !isset($metricOptions[$fieldNameInput])) {
            $formError = 'Izvēlieties atbalstītu mērījuma veidu.';
        } elseif (!is_string($numericInput) || trim($numericInput) === '' || !is_numeric($numericInput)) {
            $formError = 'Vērtībai jābūt derīgam skaitlim.';
        } elseif (!is_finite((float) $numericInput) || (float) $numericInput < -1000000 || (float) $numericInput > 1000000) {
            $formError = 'Vērtībai jābūt diapazonā no -1 000 000 līdz 1 000 000.';
        } else {
            $numericValue = number_format((float) $numericInput, 4, '.', '');
            $unit = $metricOptions[$fieldNameInput]['unit'];
            $rawValue = rtrim(rtrim($numericValue, '0'), '.') . ($unit !== '' ? ' ' . $unit : '');

            try {
                $pdo->beginTransaction();
                $readingInsert = $pdo->prepare(
                    'INSERT INTO apc_readings (user_id, device_name, source_timestamp) '
                    . 'VALUES (:user_id, :device_name, :source_timestamp)'
                );
                $readingInsert->execute([
                    'user_id' => (int) $_SESSION['user_id'],
                    'device_name' => trim($deviceNameInput),
                    'source_timestamp' => gmdate('Y-m-d H:i:s') . ' +0000',
                ]);
                $readingId = (int) $pdo->lastInsertId();

                $fieldInsert = $pdo->prepare(
                    'INSERT INTO apc_reading_fields '
                    . '(reading_id, field_name, raw_value, numeric_value, text_value, unit) '
                    . 'VALUES (:reading_id, :field_name, :raw_value, :numeric_value, NULL, :unit)'
                );
                $fieldInsert->execute([
                    'reading_id' => $readingId,
                    'field_name' => $fieldNameInput,
                    'raw_value' => $rawValue,
                    'numeric_value' => $numericValue,
                    'unit' => $unit !== '' ? $unit : null,
                ]);
                $pdo->commit();
                redirectToHome();
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('AWOS dashboard: manual reading insert failed.');
                http_response_code(500);
                $formError = 'Neizdevās saglabāt mērījumu. Mēģiniet vēlreiz.';
            }
        }
    } else {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';

        if (!is_string($username) || !is_string($password) || trim($username) === '' || strlen($username) > 255) {
            $loginError = 'Nepareizs lietotājvārds vai parole.';
        } else {
            try {
                $statement = $pdo->prepare(
                    'SELECT id, username, password FROM users WHERE username = :username LIMIT 1'
                );
                $statement->execute(['username' => trim($username)]);
                $user = $statement->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    session_regenerate_id(true);
                    $_SESSION = [
                        'user_id' => (int) $user['id'],
                        'username' => $user['username'],
                        'csrf_token' => bin2hex(random_bytes(32)),
                    ];
                    redirectToHome();
                }

                $loginError = 'Nepareizs lietotājvārds vai parole.';
            } catch (Throwable $error) {
                error_log('AWOS dashboard: login query failed.');
                http_response_code(500);
                $loginError = 'Neizdevās pieteikties. Mēģiniet vēlāk.';
            }
        }
    }
}

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$isLoggedIn = !empty($_SESSION['user_id']);
$view = $_GET['view'] ?? 'list';
if (!in_array($view, ['list', 'detail', 'form'], true)) {
    $view = 'list';
}
$searchQuery = trim((string) ($_GET['q'] ?? ''));
$charts = [];
$readingCount = 0;
$latestReadingAt = null;
$deviceName = 'APC UPS';
$readings = [];
$detail = null;
$detailFields = [];

if (empty($databaseUnavailable) && $isLoggedIn && $view === 'list') {
    try {
        $statement = $pdo->prepare(
            'SELECT r.id, r.device_name, r.received_at, f.field_name, f.numeric_value, f.unit '
            . 'FROM apc_readings AS r '
            . 'INNER JOIN apc_reading_fields AS f ON f.reading_id = r.id '
            . 'WHERE r.user_id = :user_id '
            . 'AND r.received_at >= CURRENT_TIMESTAMP - INTERVAL 24 HOUR '
            . 'AND f.numeric_value IS NOT NULL '
            . 'ORDER BY r.received_at ASC, r.id ASC'
        );
        $statement->execute(['user_id' => (int) $_SESSION['user_id']]);

        $readingIds = [];
        while ($row = $statement->fetch()) {
            $readingIds[(int) $row['id']] = true;
            $latestReadingAt = $row['received_at'];
            if (is_string($row['device_name']) && $row['device_name'] !== '') {
                $deviceName = $row['device_name'];
            }

            $fieldName = $row['field_name'];
            $unit = $row['unit'] ?? '';
            $chartKey = $fieldName . "\0" . $unit;

            if (!isset($charts[$chartKey])) {
                $charts[$chartKey] = [
                    'field' => $fieldName,
                    'unit' => $unit,
                    'labels' => [],
                    'values' => [],
                ];
            }

            $receivedAt = new DateTimeImmutable($row['received_at'], new DateTimeZone('UTC'));
            $charts[$chartKey]['labels'][] = $receivedAt
                ->setTimezone(new DateTimeZone('Europe/Riga'))
                ->format('d.m H:i');
            $charts[$chartKey]['values'][] = (float) $row['numeric_value'];
        }

        $readingCount = count($readingIds);
        $charts = array_values($charts);
    } catch (Throwable $error) {
        error_log('AWOS dashboard: readings query failed.');
        http_response_code(500);
        $dashboardError = 'Neizdevās ielādēt rādījumus.';
    }

    try {
        $listSql = 'SELECT r.id, r.device_name, r.received_at, '
            . 'MAX(CASE WHEN f.field_name = \'STATUS\' THEN f.text_value END) AS status, '
            . 'MAX(CASE WHEN f.field_name = \'BATTV\' THEN f.numeric_value END) AS battery_voltage, '
            . 'MAX(CASE WHEN f.field_name = \'BCHARGE\' THEN f.numeric_value END) AS battery_charge '
            . 'FROM apc_readings AS r '
            . 'LEFT JOIN apc_reading_fields AS f ON f.reading_id = r.id '
            . 'WHERE r.user_id = :user_id ';
        $listParams = ['user_id' => (int) $_SESSION['user_id']];
        if ($searchQuery !== '') {
            $listSql .= 'AND (r.device_name LIKE :device_query OR EXISTS '
                . '(SELECT 1 FROM apc_reading_fields AS search_field '
                . 'WHERE search_field.reading_id = r.id '
                . 'AND (search_field.field_name LIKE :field_query OR search_field.raw_value LIKE :value_query))) ';
            $likeQuery = '%' . $searchQuery . '%';
            $listParams['device_query'] = $likeQuery;
            $listParams['field_query'] = $likeQuery;
            $listParams['value_query'] = $likeQuery;
        }
        $listSql .= 'GROUP BY r.id ORDER BY r.received_at DESC LIMIT 100';
        $listStatement = $pdo->prepare($listSql);
        $listStatement->execute($listParams);
        $readings = $listStatement->fetchAll();
    } catch (Throwable $error) {
        error_log('AWOS dashboard: reading list query failed.');
        $dashboardError = 'Neizdevās ielādēt mērījumu sarakstu.';
    }
} elseif (empty($databaseUnavailable) && $isLoggedIn && $view === 'detail') {
    $detailId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($detailId === false || $detailId === null) {
        http_response_code(400);
        $dashboardError = 'Nederīgs mērījuma numurs.';
    } else {
        try {
            $detailStatement = $pdo->prepare(
                'SELECT id, device_name, source_timestamp, received_at FROM apc_readings '
                . 'WHERE id = :reading_id AND user_id = :user_id LIMIT 1'
            );
            $detailStatement->execute([
                'reading_id' => $detailId,
                'user_id' => (int) $_SESSION['user_id'],
            ]);
            $detail = $detailStatement->fetch() ?: null;
            if ($detail === null) {
                http_response_code(404);
                $dashboardError = 'Mērījums nav atrasts.';
            } else {
                $detailFieldStatement = $pdo->prepare(
                    'SELECT field_name, raw_value, numeric_value, text_value, unit '
                    . 'FROM apc_reading_fields WHERE reading_id = :reading_id ORDER BY field_name'
                );
                $detailFieldStatement->execute(['reading_id' => $detailId]);
                $detailFields = $detailFieldStatement->fetchAll();
            }
        } catch (Throwable $error) {
            error_log('AWOS dashboard: reading detail query failed.');
            http_response_code(500);
            $dashboardError = 'Neizdevās ielādēt mērījuma detaļas.';
        }
    }
}

$chartJson = json_encode(
    $charts,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
);
if ($chartJson === false) {
    $chartJson = '[]';
}
?>
<!doctype html>
<html lang="lv">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $isLoggedIn ? 'Rādījumi — AWOS' : 'Pieteikšanās — AWOS' ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --ink: #172a26;
            --muted: #64736e;
            --paper: #f5f7f3;
            --green: #2d654f;
            --line: #dce4dc;
            --mint: #e8f0e9;
        }

        body { background: var(--paper); color: var(--ink); font-family: "DM Sans", sans-serif; }
        h1, h2, h3, .brand { font-family: "Manrope", sans-serif; letter-spacing: 0; }
        .navbar { background: #fff; border-bottom: 1px solid var(--line); }
        .brand-mark { display: inline-grid; width: 2rem; height: 2rem; place-items: center; border-radius: 6px; background: var(--green); color: #fff; font-size: .85rem; font-weight: 800; }
        .eyebrow { color: var(--green); font-size: .75rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
        .btn-awos { background: var(--green); border-color: var(--green); color: #fff; }
        .btn-awos:hover { background: #214e3c; border-color: #214e3c; color: #fff; }
        .login-wrap { min-height: calc(100vh - 65px); display: grid; align-items: center; padding-block: 3rem; }
        .login-intro { max-width: 470px; }
        .login-intro h1 { font-size: clamp(2.4rem, 5vw, 4rem); line-height: 1.08; font-weight: 700; }
        .login-panel, .chart-panel { background: #fff; border: 1px solid var(--line); border-radius: 7px; }
        .login-panel { padding: clamp(1.5rem, 4vw, 2.5rem); }
        .form-control { min-height: 46px; border-color: #cbd6cc; }
        .form-control:focus { border-color: var(--green); box-shadow: 0 0 0 .2rem rgba(45, 101, 79, .13); }
        .dashboard { padding-block: 2.5rem 4rem; }
        .stat { border-left: 2px solid var(--green); padding-left: 1rem; }
        .stat-value { font-family: "Manrope", sans-serif; font-size: 1.5rem; font-weight: 700; }
        .stat-label { color: var(--muted); font-size: .85rem; }
        .chart-panel { padding: 1rem 1.1rem 1.25rem; height: 100%; }
        .chart-wrap { height: 260px; position: relative; }
        .chart-title { font-size: 1rem; font-weight: 700; }
        .empty-state { background: var(--mint); border-radius: 7px; padding: 1.5rem; }
        @media (max-width: 767.98px) { .login-wrap { align-items: start; padding-top: 2rem; } .chart-wrap { height: 230px; } }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="container py-2 d-flex justify-content-between align-items-center">
            <a class="navbar-brand brand d-flex align-items-center gap-2 fw-bold mb-0" href="/" aria-label="AWOS sākums">
                <span class="brand-mark">A</span><span>awos</span>
            </a>
            <?php if ($isLoggedIn): ?>
                <div class="d-flex align-items-center gap-2 gap-md-3 flex-wrap justify-content-end">
                    <a class="btn btn-sm <?= $view === 'list' ? 'btn-awos' : 'btn-outline-secondary' ?>" href="/?view=list">Mērījumi</a>
                    <a class="btn btn-sm <?= $view === 'form' ? 'btn-awos' : 'btn-outline-secondary' ?>" href="/?view=form">Pievienot</a>
                    <span class="small text-secondary d-none d-lg-inline"><?= h((string) $_SESSION['username']) ?></span>
                    <form method="post" action="/" class="m-0">
                        <input type="hidden" name="csrf_token" value="<?= h((string) $_SESSION['csrf_token']) ?>">
                        <button class="btn btn-sm btn-outline-secondary" type="submit" name="logout" value="1">Izrakstīties</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </nav>

    <?php if (!empty($databaseUnavailable)): ?>
        <main class="container py-5"><div class="alert alert-danger" role="alert">Pakalpojums pašlaik nav pieejams. Mēģiniet vēlāk.</div></main>
    <?php elseif (!$isLoggedIn): ?>
        <main class="container login-wrap">
            <div class="row align-items-center justify-content-between g-5 w-100">
                <section class="col-lg-6 login-intro">
                    <p class="eyebrow mb-3">Akumulatoru uzraudzība</p>
                    <h1 class="mb-4">Rādījumi. Skaidri un vienuviet.</h1>
                    <p class="fs-5 text-secondary mb-0">Piesakieties, lai apskatītu sava UPS pēdējo 24 stundu mērījumus.</p>
                </section>
                <section class="col-sm-10 col-lg-5 col-xl-4">
                    <div class="login-panel">
                        <h2 class="h4 fw-bold mb-1">Pieteikties</h2>
                        <p class="small text-secondary mb-4">Izmantojiet AWOS lietotāja kontu.</p>
                        <?php if ($loginError !== ''): ?>
                            <div class="alert alert-danger py-2" role="alert"><?= h($loginError) ?></div>
                        <?php endif; ?>
                        <form method="post" action="/" autocomplete="on">
                            <input type="hidden" name="csrf_token" value="<?= h((string) $_SESSION['csrf_token']) ?>">
                            <div class="mb-3">
                                <label for="username" class="form-label">Lietotājvārds</label>
                                <input class="form-control" id="username" name="username" type="text" maxlength="255" autocomplete="username" required autofocus>
                            </div>
                            <div class="mb-4">
                                <label for="password" class="form-label">Parole</label>
                                <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required>
                            </div>
                            <button class="btn btn-awos w-100 py-2" type="submit">Pieteikties</button>
                        </form>
                    </div>
                </section>
            </div>
        </main>
    <?php else: ?>
        <main class="container dashboard">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3 mb-4">
                <div>
                    <p class="eyebrow mb-2">AWOS / <?= $view === 'detail' ? 'Mērījuma detaļas' : ($view === 'form' ? 'Jauns mērījums' : 'Mērījumi') ?></p>
                    <h1 class="h2 fw-bold mb-1"><?php if ($view === 'detail' && $detail): ?><?= h((string) $detail['device_name']) ?><?php elseif ($view === 'form'): ?>Pievienot mērījumu<?php else: ?>UPS mērījumi<?php endif; ?></h1>
                    <p class="text-secondary mb-0"><?php if ($view === 'list'): ?>Pēdējās 24 stundas · ierīce: <?= h($deviceName) ?><?php elseif ($view === 'detail' && $detail): ?>Saņemts <?= h(displayLocalTime($detail['received_at'])) ?><?php else: ?>Laiki norādīti Latvijas laika zonā.<?php endif; ?></p>
                </div>
                <?php if ($view === 'list'): ?><div class="d-flex gap-4">
                    <div class="stat">
                        <div class="stat-value"><?= $readingCount ?></div>
                        <div class="stat-label">mērījumi</div>
                    </div>
                    <div class="stat">
                        <div class="stat-value small pt-1"><?= h(displayLocalTime($latestReadingAt)) ?></div>
                        <div class="stat-label">pēdējais saņemts</div>
                    </div>
                </div><?php endif; ?>
            </div>

            <?php if (!empty($dashboardError)): ?>
                <div class="alert alert-danger" role="alert"><?= h($dashboardError) ?></div>
            <?php elseif ($view === 'form'): ?>
                <section class="login-panel mx-auto" style="max-width: 680px">
                    <h2 class="h5 fw-bold mb-3">Jauna skaitliska vērtība</h2>
                    <?php if ($formError !== ''): ?><div class="alert alert-danger" role="alert"><?= h($formError) ?></div><?php endif; ?>
                    <form method="post" action="/?view=form" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= h((string) $_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="action" value="add_reading">
                        <div class="mb-3">
                            <label for="device_name" class="form-label">Ierīces nosaukums</label>
                            <input class="form-control" id="device_name" name="device_name" type="text" maxlength="255" required value="<?= h(is_string($_POST['device_name'] ?? null) ? (string) $_POST['device_name'] : '') ?>">
                        </div>
                        <div class="row g-3">
                            <div class="col-md-7">
                                <label for="field_name" class="form-label">Mērījuma veids</label>
                                <select class="form-select form-control" id="field_name" name="field_name" required>
                                    <?php foreach ($metricOptions as $metricKey => $metric): ?>
                                        <option value="<?= h($metricKey) ?>" <?= ($_POST['field_name'] ?? 'LINEV') === $metricKey ? 'selected' : '' ?>><?= h($metric['label']) ?><?= $metric['unit'] !== '' ? ' (' . h($metric['unit']) . ')' : '' ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label for="numeric_value" class="form-label">Vērtība</label>
                                <input class="form-control" id="numeric_value" name="numeric_value" type="number" step="0.0001" min="-1000000" max="1000000" required value="<?= h(is_string($_POST['numeric_value'] ?? null) ? (string) $_POST['numeric_value'] : '') ?>">
                            </div>
                        </div>
                        <div class="d-flex gap-2 mt-4">
                            <button class="btn btn-awos" type="submit">Saglabāt</button>
                            <a class="btn btn-outline-secondary" href="/?view=list">Atcelt</a>
                        </div>
                    </form>
                </section>
            <?php elseif ($view === 'detail'): ?>
                <?php if ($detail === null): ?>
                    <div class="empty-state" role="status">Šāds mērījums nav atrasts.</div>
                <?php else: ?>
                    <section class="chart-panel">
                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                            <span>Ierīce: <strong><?= h((string) $detail['device_name']) ?></strong></span>
                            <span>Saņemts: <strong><?= h(displayLocalTime($detail['received_at'])) ?></strong> (Latvijas laiks)</span>
                        </div>
                        <p class="small text-secondary">Avota laiks: <?= h((string) ($detail['source_timestamp'] ?? '—')) ?></p>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead><tr><th scope="col">Lauks</th><th scope="col">Vērtība</th><th scope="col">Mērvienība</th></tr></thead>
                                <tbody><?php foreach ($detailFields as $field): ?><tr><th scope="row"><?= h($field['field_name']) ?></th><td><?= h($field['raw_value']) ?></td><td><?= h((string) ($field['unit'] ?? '—')) ?></td></tr><?php endforeach; ?></tbody>
                            </table>
                        </div>
                    </section>
                    <a class="btn btn-outline-secondary mt-3" href="/?view=list">Atpakaļ uz sarakstu</a>
                <?php endif; ?>
            <?php elseif ($charts === []): ?>
                <div class="empty-state">
                    <h2 class="h5 fw-bold">Pēdējās 24 stundās nav skaitlisku rādījumu</h2>
                    <p class="mb-0 text-secondary">Kad ierīce nosūtīs nākamo mērījumu, tā grafiki būs redzami šeit.</p>
                </div>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($charts as $index => $chart): ?>
                        <div class="col-12 col-xl-6">
                            <section class="chart-panel" aria-labelledby="chart-title-<?= $index ?>">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <h2 class="chart-title mb-0" id="chart-title-<?= $index ?>"><?= h($chart['field']) ?></h2>
                                    <?php if ($chart['unit'] !== ''): ?>
                                        <span class="small text-secondary"><?= h($chart['unit']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="chart-wrap"><canvas id="chart-<?= $index ?>" aria-label="<?= h($chart['field']) ?> rādījumu grafiks pēdējās 24 stundās"></canvas></div>
                            </section>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($view === 'list' && empty($dashboardError)): ?>
                <form class="row g-2 align-items-end my-4" method="get" action="/" role="search">
                    <input type="hidden" name="view" value="list">
                    <div class="col-12 col-md-6 col-lg-4">
                        <label class="form-label" for="search-query">Meklēt ierīci vai APC lauku</label>
                        <input class="form-control" id="search-query" name="q" type="search" maxlength="100" value="<?= h($searchQuery) ?>" placeholder="Piemēram, giza vai BATTV">
                    </div>
                    <div class="col-auto"><button class="btn btn-awos" type="submit">Meklēt</button></div>
                    <?php if ($searchQuery !== ''): ?><div class="col-auto"><a class="btn btn-outline-secondary" href="/?view=list">Notīrīt</a></div><?php endif; ?>
                </form>
                <section class="chart-panel">
                    <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                        <h2 class="h5 fw-bold mb-0">Mērījumu saraksts</h2>
                        <span class="small text-secondary">Līdz 100 jaunākajiem</span>
                    </div>
                    <?php if ($readings === []): ?>
                        <p class="text-secondary mb-0"><?= $searchQuery !== '' ? 'Meklēšanas kritērijiem atbilstošu mērījumu nav.' : 'Mērījumu vēl nav.' ?></p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead><tr><th scope="col">Ierīce</th><th scope="col">Saņemts (Latvijas laiks)</th><th scope="col">Statuss</th><th scope="col">Akumulatora spriegums</th><th scope="col">Uzlāde</th><th scope="col"><span class="visually-hidden">Darbība</span></th></tr></thead>
                                <tbody>
                                    <?php foreach ($readings as $reading): ?>
                                        <tr>
                                            <th scope="row"><?= h((string) ($reading['device_name'] ?? 'Nezināma ierīce')) ?></th>
                                            <td><?= h(displayLocalTime($reading['received_at'])) ?></td>
                                            <td><?= h((string) ($reading['status'] ?? '—')) ?></td>
                                            <td><?= $reading['battery_voltage'] !== null ? h(number_format((float) $reading['battery_voltage'], 2, ',', ' ') . ' V') : '—' ?></td>
                                            <td><?= $reading['battery_charge'] !== null ? h(number_format((float) $reading['battery_charge'], 1, ',', ' ') . ' %') : '—' ?></td>
                                            <td><a class="btn btn-sm btn-outline-secondary" href="/?view=detail&amp;id=<?= (int) $reading['id'] ?>">Detaļas</a></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </main>
        <?php if ($view === 'list' && $charts !== []): ?>
            <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
            <script>
                const apcCharts = <?= $chartJson ?>;
                const palette = ['#2d654f', '#d56b4d', '#527b9b', '#b08a28', '#8a6c9e', '#388b82'];
                apcCharts.forEach((chart, index) => {
                    const color = palette[index % palette.length];
                    new Chart(document.getElementById(`chart-${index}`), {
                        type: 'line',
                        data: {
                            labels: chart.labels,
                            datasets: [{
                                data: chart.values,
                                borderColor: color,
                                backgroundColor: `${color}18`,
                                borderWidth: 2,
                                pointRadius: 2,
                                pointHoverRadius: 5,
                                tension: 0.25,
                                fill: true
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { display: false } },
                            scales: {
                                x: { grid: { display: false }, ticks: { maxTicksLimit: 7, maxRotation: 0 } },
                                y: {
                                    beginAtZero: false,
                                    title: { display: Boolean(chart.unit), text: chart.unit || '' },
                                    grid: { color: '#e8ede8' }
                                }
                            }
                        }
                    });
                });
            </script>
        <?php endif; ?>
    <?php endif; ?>
</body>
</html>