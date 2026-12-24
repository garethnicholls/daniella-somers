<?php
// One-time operation outside the web root. No web installer or public reset endpoint.
if (PHP_SAPI !== 'cli' || !in_array($argv[1] ?? '', ['init','verify'], true)) { exit(1); }
function recovery_error($message) {
    fwrite(STDERR, "Recovery stopped: " . $message . "\n");
    exit(1);
}
ini_set('display_errors', '0');
ini_set('log_errors', '0');
ini_set('zend.exception_ignore_args', '1');
set_exception_handler(static function (Throwable $e) {
    recovery_error('exception in ' . basename($e->getFile()) . ' line ' . $e->getLine());
});
$install = $argv[1] === 'init';
$admin_email = getenv('WP_INITIAL_ADMIN_EMAIL');
$secret = getenv('WP_INITIAL_ADMIN_PASSWORD');
if (strlen((string)$secret) < 30 || !filter_var($admin_email, FILTER_VALIDATE_EMAIL)) {
    recovery_error('administrator configuration unavailable');
}
if (explode(':', (string)getenv('WORDPRESS_DB_HOST'), 2)[0] !== 'mysql.railway.internal') {
    recovery_error('unexpected database host');
}
$domain = 'daniellasomerscounselling.co.uk';
$url = 'https://' . $domain;
$_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = $domain;
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
$_SERVER['HTTPS'] = 'on';
$_SERVER['SERVER_PORT'] = '443';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_FILENAME'] = getcwd() . '/index.php';
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
if ($install) { define('WP_INSTALLING', true); }
require getcwd() . '/wp-load.php';
add_filter('pre_wp_mail', '__return_true');
add_filter('pre_http_request', static function() { return new WP_Error('disabled'); });
if (untrailingslashit(home_url()) !== $url && defined('WP_HOME')) { recovery_error('unexpected home address'); }
if (!$install) {
    $id = (int)get_option('page_on_front');
    $account = wp_authenticate($admin_email, $secret);
    if (is_wp_error($account) || !user_can($account, 'manage_options') || !user_can($account, 'edit_post', $id)) {
        recovery_error('administrator access or page editing check failed');
    }
    if (!is_blog_installed() || get_stylesheet() !== 'daniella-somers' || get_option('show_on_front') !== 'page'
        || get_post_status($id) !== 'publish' || !has_blocks($id) || !shortcode_exists('daniella_email_draft')
        || untrailingslashit(home_url()) !== $url || untrailingslashit(site_url()) !== $url) {
        recovery_error('site verification did not pass');
    }
    echo "Verified WordPress authentication, editing rights, published blocks and active theme.\n";
    exit(0);
}
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
global $wpdb, $wp_rewrite;
$wpdb->hide_errors();
$tables = $wpdb->get_col('SHOW TABLES');
if ($wpdb->last_error || !is_array($tables)) { recovery_error('database inspection failed'); }
if (count($tables) !== 0) {
    if (is_blog_installed() && get_option('ds_initial_setup_complete')) {
        echo "Existing site found. No writes performed.\n";
        exit(0);
    }
    recovery_error('database is not empty');
}
$theme_dir = WP_CONTENT_DIR . '/themes/daniella-somers';
$content = file_get_contents($theme_dir . '/content/home-page.html');
if (!wp_get_theme('daniella-somers')->exists() || !has_blocks($content)
    || !str_contains($content, '[daniella_email_draft]')) { recovery_error('homepage source unavailable'); }
foreach (['daniella-hero.jpg','daniella-room.webp','daniella-bacp.webp'] as $image) {
    if (!is_readable($theme_dir . '/assets/' . $image)) { recovery_error('missing site artwork'); }
}
if (!is_email($admin_email)) { recovery_error('invalid administrator address'); }
echo "Empty database and theme verified. Creating WordPress.\n";
$title = 'Daniella Somers Counselling';
$result = wp_install($title, 'site-manager', $admin_email, true, '', $secret);
if (is_wp_error($result) || empty($result['user_id'])) { recovery_error('installation failed'); }
$uid = (int)$result['user_id'];
unset($result, $secret);
wp_installing(false);
wp_cache_flush();
wp_set_current_user($uid);
if (!current_user_can('manage_options')) { recovery_error('administrator was not provisioned'); }
wp_update_user(['ID'=>$uid, 'display_name'=>$title, 'nickname'=>$title]);
foreach (['siteurl'=>$url, 'home'=>$url, 'timezone_string'=>'Europe/London', 'show_avatars'=>0,
    'default_comment_status'=>'closed', 'default_ping_status'=>'closed','default_pingback_flag'=>0,
    'ping_sites'=>'', 'blogdescription'=>'Counselling & Psychotherapy · MBACP', 'wp_attachment_pages_enabled'=>0] as $k=>$v) {
    update_option($k, $v);
}
// Only the sample content just created by wp_install can exist here.
foreach (get_posts(['post_type'=>['post','page'], 'post_status'=>'publish','numberposts'=>-1]) as $sample) {
    wp_update_post(['ID'=>$sample->ID, 'post_status'=>'draft']);
}
switch_theme('daniella-somers');
$id = wp_insert_post(wp_slash([
    'post_title'=>'Home', 'post_name'=>'home', 'post_content'=>$content, 'post_author'=>$uid,
    'post_type'=>'page', 'post_status'=>'publish', 'comment_status'=>'closed', 'ping_status'=>'closed',
]), true);
if (is_wp_error($id) || !$id) { recovery_error('homepage creation failed'); }
update_option('page_on_front', $id);
update_option('show_on_front', 'page');
$wp_rewrite->set_permalink_structure('/%postname%/');
flush_rewrite_rules(false);
echo "Native block homepage published.\n";
// Link existing media in place without rewriting image files or creating new resizes.
$uploads = wp_upload_dir(null, false);
$base = $uploads['basedir'];
$images = [];
$originals = $derivatives = $unlinked = 0;
if (is_dir($base) && is_readable($base)) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
    foreach ($files as $item) {
        if (!$item->isFile() || $item->isLink() || !$item->isReadable()) { continue; }
        $file = $item->getPathname();
        $relative = substr($file, strlen($base)+1);
        if (!preg_match('~^\d{4}/(?:0[1-9]|1[012])/[^/.][^/]*\.(?:jpe?g|png|gif|webp|avif)$~iD', $relative)) { continue; }
        $dims = @getimagesize($file);
        if (!$dims || !in_array($dims['mime'], ['image/jpeg','image/webp','image/png','image/gif','image/avif'], true)) { continue; }
        $images[$relative] = ['width'=>$dims[0], 'height'=>$dims[1], 'mime-type'=>$dims['mime'], 'filesize'=>$item->getSize()];
    }
}
$sizes = [];
foreach ($images as $key=>$info) {
    if (!preg_match('~^(.+)-(\d+)x(\d+)(\.[^.]+)$~D', $key, $matches)) { continue; }
    $parent = $matches[1] . $matches[4];
    if (!isset($images[$parent]) && isset($images[$matches[1].'-scaled'.$matches[4]])) {
        $parent = $matches[1].'-scaled'.$matches[4];
    }
    if (!isset($images[$parent])) { continue; }
    $edge = max($info['width'], $info['height']);
    $size = [150=>'thumbnail',300=>'medium',768=>'medium_large',1024=>'large'][$edge] ?? $info['width'].'x'.$info['height'];
    $sizes[$parent][$size] = ['file'=>basename($key)] + $info;
    unset($images[$key]);
    ++$derivatives;
}
foreach ($images as $relative=>$info) {
    $file = $base . '/' . $relative;
    $link = $uploads['baseurl'] . '/' . implode('/', array_map('rawurlencode', explode('/', $relative)));
    $attachment = wp_insert_attachment(wp_slash([
        'post_title'=>sanitize_text_field(pathinfo($file, PATHINFO_FILENAME)), 'post_mime_type'=>$info['mime-type'],
        'guid'=>$link, 'post_status'=>'inherit', 'post_author'=>$uid,
    ]), $file, 0, true);
    if (is_wp_error($attachment) || !$attachment) { ++$unlinked; continue; }
    wp_update_attachment_metadata($attachment, [
        'width'=>$info['width'], 'height'=>$info['height'], 'file'=>$relative, 'filesize'=>$info['filesize'],
        'sizes'=>$sizes[$relative] ?? [], 'image_meta'=>[],
    ]);
    ++$originals;
}
echo "Media library: $originals images, $derivatives associated sizes, $unlinked registration errors.\n";
update_option('ds_initial_setup_complete', 1, false);
echo "Initial setup completed.\n";
