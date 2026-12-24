<?php
/** Daniella Somers block theme setup. */
if (!defined('ABSPATH')) { exit; }

/** One authoritative stylesheet for the public site and Gutenberg. */
function daniella_theme_styles() {
    return array('style.css');
}

add_action('wp_enqueue_scripts', function () {
    $previous = array();
    foreach (daniella_theme_styles() as $file) {
        $handle = 'daniella-somers-' . sanitize_title(basename($file, '.css'));
        $path = get_theme_file_path($file);
        wp_enqueue_style(
            $handle,
            $file === 'style.css' ? get_stylesheet_uri() : get_theme_file_uri($file),
            $previous,
            is_readable($path) ? (string) filemtime($path) : wp_get_theme()->get('Version')
        );
        $previous = array($handle);
    }
}, 20);

add_action('after_setup_theme', function () {
    add_theme_support('wp-block-styles');
    add_theme_support('responsive-embeds');
    add_theme_support('editor-styles');
    add_editor_style(daniella_theme_styles());
});

/** Add useful alternatives to the three known homepage images when older saved blocks have none. */
add_filter('render_block_core/image', function ($html, $block) {
    if (!$html || stripos($html, '<img') === false || !class_exists('WP_HTML_Tag_Processor')) { return $html; }

    $processor = new WP_HTML_Tag_Processor($html);
    if (!$processor->next_tag('img')) { return $html; }
    if (trim((string) $processor->get_attribute('alt')) !== '') { return $html; }

    $src = (string) $processor->get_attribute('src');
    $classes = (string) ($block['attrs']['className'] ?? '');
    $alt = '';
    if (str_contains($classes, 'ds-hero') || str_contains($src, 'daniella-portrait') || str_contains($src, 'daniella-hero')) {
        $alt = 'Daniella Somers, counsellor and psychotherapist';
    } elseif (str_contains($classes, 'ds-room') || str_contains($classes, 'ds-about-room') || str_contains($src, '830c5ec1-f6a4-4938-9308-d38bf7f0e5c8')) {
        $alt = 'The calm counselling room used for in-person sessions';
    } elseif (str_contains($classes, 'ds-bacp') || str_contains($classes, 'ds-qualification-bacp') || str_contains($src, '322ce5f9-a060-4d8e-922c-1f3dfcc3cb27')) {
        $alt = 'BACP Registered Member, MBACP, accredited register mark';
    }

    if ($alt === '') { return $html; }
    $processor->set_attribute('alt', $alt);
    return $processor->get_updated_html();
}, 10, 2);

/** Let administrators choose when to switch from drafts to a configured contact form. */
add_shortcode('daniella_email_draft', static function () {
    wp_enqueue_script('daniella-email-draft', get_theme_file_uri('email-draft.js'), array(), '1.0', true);
    ob_start();
    ?>
    <form class="ds-email-draft" method="post" action="#contact">
        <label>Your name<input type="text" autocomplete="name" maxlength="100" required></label>
        <label>Your email<input type="email" autocomplete="email" maxlength="254" required></label>
        <label>How can I help?<textarea rows="4" maxlength="800" required></textarea></label>
        <input type="submit" value="Open email draft" disabled>
        <p role="status" hidden></p>
        <noscript>Please use the email or telephone link to get in touch.</noscript>
    </form>
    <?php
    return ob_get_clean();
});

/** Render the first published Contact Form 7 form without a site-specific ID. */
add_shortcode('daniella_contact_form', function () {
    if (!shortcode_exists('contact-form-7')) {
        return current_user_can('manage_options')
            ? '<p class="ds-contact-note">Contact Form 7 is not active yet.</p>' : '';
    }
    $forms = get_posts(array(
        'post_type' => 'wpcf7_contact_form',
        'post_status' => 'publish',
        'numberposts' => 1,
        'orderby' => 'ID',
        'order' => 'ASC',
        'no_found_rows' => true,
    ));
    if (!$forms) {
        return current_user_can('manage_options')
            ? '<p class="ds-contact-note">Create a Contact Form 7 form and it will appear here automatically.</p>' : '';
    }
    $form = $forms[0];
    return do_shortcode(sprintf(
        '[contact-form-7 id="%d" title="%s"]',
        absint($form->ID), esc_attr($form->post_title)
    ));
});

/** IndexNow uses a public verification key, not a private credential. */
define('DANIELLA_INDEXNOW_KEY', '7b6e3a8f4e5c4fda8f28d64ce731b1ab');

add_action('template_redirect', function () {
    $requested_path = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
    if ($requested_path !== DANIELLA_INDEXNOW_KEY . '.txt') { return; }
    nocache_headers();
    header('Content-Type: text/plain; charset=UTF-8');
    echo DANIELLA_INDEXNOW_KEY;
    exit;
});

function daniella_indexnow_submit($urls) {
    $urls = array_values(array_unique(array_filter(array_map('esc_url_raw', (array) $urls))));
    if (!$urls) { return false; }
    $home = home_url('/');
    $host = wp_parse_url($home, PHP_URL_HOST);
    if (!$host) { return false; }
    $response = wp_remote_post('https://api.indexnow.org/indexnow', array(
        'timeout' => 10,
        'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
        'body' => wp_json_encode(array(
            'host' => $host,
            'key' => DANIELLA_INDEXNOW_KEY,
            'keyLocation' => home_url('/' . DANIELLA_INDEXNOW_KEY . '.txt'),
            'urlList' => $urls,
        )),
    ));
    if (is_wp_error($response)) { return false; }
    return in_array((int) wp_remote_retrieve_response_code($response), array(200, 202), true);
}

add_action('save_post', function ($post_id, $post, $update) {
    if (PHP_SAPI === 'cli' || wp_installing()) { return; }
    if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) { return; }
    if (!$post || $post->post_status !== 'publish') { return; }
    if (!is_post_type_viewable($post->post_type)) { return; }
    $url = get_permalink($post_id);
    if ($url) { daniella_indexnow_submit(array($url)); }
}, 20, 3);

require_once get_theme_file_path('inc/editable-home.php');
