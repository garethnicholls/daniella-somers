<?php
// Only test that the installation exists. A blank database must never start the web installer.
if (PHP_SAPI !== 'cli') { exit(1); }
$endpoint = getenv('WORDPRESS_DB_HOST') ?: '';
$parts = explode(':', $endpoint, 2);
$host = $parts[0];
$port = isset($parts[1]) ? (int) $parts[1] : 3306;
if (!$host || !$port || !getenv('WORDPRESS_DB_NAME')) { exit(1); }
mysqli_report(MYSQLI_REPORT_OFF);
try {
    $db = mysqli_init();
    $db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 4);
    if (!@$db->real_connect($host, getenv('WORDPRESS_DB_USER'), getenv('WORDPRESS_DB_PASSWORD'), getenv('WORDPRESS_DB_NAME'), $port)) {
        echo "Database is unreachable or login failed.\n";
        exit(1);
    }
    $prefix = getenv('WORDPRESS_TABLE_PREFIX') ?: 'wp_';
    if (!preg_match('/^[a-zA-Z0-9_]+$/D', $prefix)) { exit(1); }
    $installed = $db->query("SELECT 1 FROM `{$prefix}options` WHERE option_name='siteurl' AND option_value<>'' LIMIT 1");
    if (!$installed || !$installed->num_rows) {
        echo "Existing WordPress installation not detected.\n";
        exit(1);
    }
    echo "Existing WordPress installation available.\n";
} catch (Throwable $e) {
    echo "Database readiness check could not complete.\n";
    exit(1);
}
