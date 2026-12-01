<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

function unavailable(): never
{
    http_response_code(404);
    echo '{}';
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    unavailable();
}

$host = strtolower($_SERVER['HTTP_HOST'] ?? '');
$local = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    && preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?$/D', $host);
$protected = in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on', '1'], true)
    && strcasecmp($_SERVER['AUTH_TYPE'] ?? '', 'Basic') === 0
    && !empty($_SERVER['REMOTE_USER']);
if (!$local && !$protected) {
    unavailable();
}

$role = $_GET['role'] ?? '';
if (!in_array($role, ['school', 'sdo'], true)) {
    unavailable();
}

try {
    $root = dirname(__DIR__);
    require_once $root . '/vendor/autoload.php';
    $env = Dotenv\Dotenv::createArrayBacked($root)->safeLoad();
    if (!preg_match('/(?:^|_)qexhibit_stage$/D', $env['DB_NAME'] ?? '')) {
        unavailable();
    }
    $configuredPath = $env['STAGING_DEMO_CREDENTIALS_FILE'] ?? '';
    $serverRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
    if ($configuredPath === '' || $serverRoot === '') {
        unavailable();
    }
    $path = realpath($configuredPath);
    $documentRoot = realpath($serverRoot);
    if (!$path || !$documentRoot || !is_file($path)) {
        unavailable();
    }
    $rootPrefix = strtolower(str_replace('\\', '/', rtrim($documentRoot, '/\\'))) . '/';
    $filePath = strtolower(str_replace('\\', '/', $path));
    $sitePrefix = strtolower(str_replace('\\', '/', realpath($root))) . '/';
    if (str_starts_with($filePath, $rootPrefix) || str_starts_with($filePath, $sitePrefix)) {
        unavailable();
    }
    $contents = @file_get_contents($path, false, null, 0, 4096);
    $label = $role === 'school' ? 'School' : 'SDO';
    if (!$contents
        || !preg_match('/^' . $label . ' email: ([^\r\n]+)\r?$/m', $contents, $email)
        || !preg_match('/^' . $label . ' password: ([^\r\n]+)\r?$/m', $contents, $password)) {
        unavailable();
    }
    echo json_encode(['email' => $email[1], 'password' => $password[1]], JSON_THROW_ON_ERROR);
} catch (Throwable) {
    unavailable();
}
