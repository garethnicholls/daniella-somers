<?php
// Run from the container entrypoint only. Log counts, never paths, data or credentials.
if (PHP_SAPI !== 'cli') { exit(1); }
$media = $archives = $databaseFiles = $other = $support = $otherBytes = 0;
try {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
        '/var/www/html/wp-content/uploads', FilesystemIterator::SKIP_DOTS
    ));
    foreach ($files as $file) {
        if ($file->isLink() || !$file->isFile()) { continue; }
        $name = $file->getFilename();
        if (preg_match('/\.(jpg|jpeg|png|webp|avif|gif|ico|svg|heic)$/i', $name)) { $media++; }
        elseif (preg_match('/\.(sql(\..+)?|sqlite3?|db|ibd|frm|wpress|dump|mysql|db3|wpstg|daf|xml)$/i', $name) || str_starts_with($name, 'ibdata')) { $databaseFiles++; }
        elseif (preg_match('/\.(zip|gz|tar|tgz|xz|bz2|7z|zst|rar|bak|backup|bkp|jpa|jps)$/i', $name)) { $archives++; }
        elseif (in_array(strtolower($name), ['.htaccess', 'index.php', 'index.html', 'index.htm', '.ds_store', 'web.config', 'robots.txt'], true) && $file->getSize() < 16384) { $support++; }
        else { $other++; $otherBytes += $file->getSize(); }
    }
    echo "Uploads inventory: media=$media database-or-export=$databaseFiles archives=$archives support=$support other=$other bytes-unclassified=$otherBytes\n";
} catch (Throwable $e) {
    echo "Uploads inventory incomplete.\n";
}

$endpoint = getenv('WORDPRESS_DB_HOST') ?: '';
$parts = explode(':', $endpoint, 2);
$host = $parts[0];
$port = isset($parts[1]) ? (int) $parts[1] : 3306;
$local = in_array(strtolower($host), ['mysql', 'mysql.railway.internal', 'mysql.railway.internal.'], true);
echo 'Database target: ' . ($local ? 'project mysql' : 'other') . "\n";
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
