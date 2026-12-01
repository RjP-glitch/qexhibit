<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

function unavailable(string $reason): never
{
    // Log fixed diagnostic labels only; never log credentials or file paths.
    error_log("QEXHIBIT autofill: " . $reason);
    http_response_code(404);
    echo '{}';
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    unavailable('GET required');
}

$host = strtolower($_SERVER['HTTP_HOST'] ?? '');
$local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    && preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?$/D', $host);
$https = in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on', '1'], true);
$protected = $https
    && strcasecmp($_SERVER['AUTH_TYPE'] ?? '', 'Basic') === 0
    && !empty($_SERVER['REMOTE_USER']);

$role = $_GET['role'] ?? '';
if (!in_array($role, ['school', 'sdo'], true)) {
    unavailable('Invalid demo role');
}

$publicSchool = !$local && !$protected && $https && $role === 'school';
$publicSdo = !$local && !$protected && $https && $role === 'sdo';
if (!$local && !$protected && !$publicSchool && !$publicSdo) {
    unavailable('HTTPS or protected access required');
}

try {
    $root = dirname(__DIR__);
    require_once $root . '/vendor/autoload.php';
    $env = Dotenv\Dotenv::createArrayBacked($root)->safeLoad();
    if (!preg_match('/(?:^|_)qexhibit_stage$/D', $env['DB_NAME'] ?? '')) {
        unavailable('Database is not an exhibit database');
    }
    $configuredPath = $env['STAGING_DEMO_CREDENTIALS_FILE'] ?? '';
    $serverRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if ($configuredPath === '' || $serverRoot === '') {
        unavailable('Credentials file configuration missing');
    }
    $path = realpath($configuredPath);
    $documentRoot = realpath($serverRoot);
    if (!$path || !$documentRoot || !is_file($path)) {
        unavailable('Credentials file or document root unavailable');
    }
    $rootPrefix = strtolower(str_replace('\\', '/', rtrim($documentRoot, '/\\'))) . '/';
    $filePath = strtolower(str_replace('\\', '/', $path));
    $sitePrefix = strtolower(str_replace('\\', '/', realpath($root))) . '/';
    if (str_starts_with($filePath, $rootPrefix) || str_starts_with($filePath, $sitePrefix)) {
        unavailable('Credentials file must be outside public directories');
    }
    $contents = @file_get_contents($path, false, null, 0, 4096);
    $label = $role === 'school' ? 'School' : 'SDO';
    if (!$contents
        || !preg_match('/^' . $label . ' email: ([^\r\n]+)\r?$/m', $contents, $email)
        || !preg_match('/^' . $label . ' password: ([^\r\n]+)\r?$/m', $contents, $password)) {
        unavailable('Credentials entries missing or unreadable');
    }
    if ($publicSchool) {
        // Only the seeded school account in the isolated exhibit database is public.
        if ($email[1] !== 'school@qexhibit-stage.test') {
            unavailable('School demo email mismatch');
        }

        require_once $root . '/config/database.php';
        $account = getDB()->prepare(
            "SELECT 1 FROM users u
             JOIN private_schools s ON s.id = u.private_school_id
             WHERE u.email = :email AND u.account_type = 'portal_user'
               AND u.role = 'teacher' AND u.status = 'active' AND u.email_verified = 1
               AND u.school_type = 'private' AND s.school_id_no = '900001'"
        );
        $account->execute(['email' => $email[1]]);
        if (!$account->fetchColumn()) {
            unavailable('School demo account validation failed');
        }
    }

    if ($role === 'sdo' && !$local) {
        // Only the dedicated restricted reviewer in the isolated exhibit is public.
        if ($email[1] !== 'reviewer@qexhibit-stage.test') {
            unavailable('SDO demo email mismatch');
        }

        require_once $root . '/config/database.php';
        $pdo = getDB();
        if (!($pdo instanceof PDO)) {
            unavailable('SDO database connection unavailable');
        }
        if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== ($env['DB_NAME'] ?? '')) {
            unavailable('SDO database does not match exhibit configuration');
        }

        $account = $pdo->prepare(
            "SELECT id, account_type, role, status, email_verified,
                    two_factor_enabled, password
             FROM users WHERE id = 2 AND email = :email LIMIT 1"
        );
        $account->execute(['email' => $email[1]]);
        $reviewer = $account->fetch(PDO::FETCH_ASSOC);
        if (!$reviewer) {
            unavailable('SDO demo account not found');
        }
        if ($reviewer['account_type'] !== 'sdo_personnel') {
            unavailable('SDO demo account type mismatch');
        }
        if ($reviewer['role'] !== 'admin' || !$protected) {
            unavailable('SDO admin demo requires protected access');
        }
        if ($reviewer['status'] !== 'active' || (int)$reviewer['email_verified'] !== 1) {
            unavailable('SDO demo account inactive or unverified');
        }
        if ($reviewer['two_factor_enabled'] === null || (int)$reviewer['two_factor_enabled'] !== 0) {
            unavailable('SDO demo account requires interactive verification');
        }
        if (!password_verify($password[1], (string)$reviewer['password'])) {
            unavailable('SDO configured password does not match account');
        }
    }

    echo json_encode(['email' => $email[1], 'password' => $password[1]], JSON_THROW_ON_ERROR);
} catch (Throwable) {
    unavailable('Endpoint exception');
}
