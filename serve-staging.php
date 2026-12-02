<?php

// Router khusus STAGING TERISOLASI. Nilai lingkungan ditanam di proses
// server (bukan dari .env) supaya uji live browser tidak pernah menyentuh
// database/rahasia produksi.
$staging = [
    'APP_ENV' => 'testing',
    'APP_DEBUG' => 'true',
    'APP_KEY' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
    'APP_URL' => 'http://127.0.0.1:8899',
    'DB_CONNECTION' => 'mysql',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3307',
    'DB_DATABASE' => 'percetakan_erp_finishing_testing',
    'DB_USERNAME' => 'root',
    'DB_PASSWORD' => '',
    'SESSION_DRIVER' => 'file',
    'CACHE_STORE' => 'file',
    'QUEUE_CONNECTION' => 'sync',
    'MAIL_MAILER' => 'array',
    'LOG_CHANNEL' => 'single',
];

foreach ($staging as $key => $value) {
    putenv($key . '=' . $value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

$publicPath = __DIR__ . '/public';
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');

if ($uri !== '/' && is_file($publicPath . $uri)) {
    return false;
}

require $publicPath . '/index.php';
