<?php
/**
 * Behaviour snapshot of the plugin, for refactoring without changing what it does.
 *
 * Run inside a WordPress that has the plugin active, as JSON on stdout:
 *   wp eval-file tests/snapshot.php > before.json   (old code)
 *   wp eval-file tests/snapshot.php > after.json    (new code)
 *   diff before.json after.json
 *
 * It names no plugin class, so it runs unchanged against any version. HTTP is mocked; nothing leaves the machine.
 * It writes to the site it runs in (options, posts, attachments) — use a throwaway install.
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once ABSPATH . 'wp-admin/includes/admin.php';

$snap = [];
$http_log = [];
$http_next = null;

// Every outgoing request is answered here and recorded.
add_filter('pre_http_request', function ($pre, $args, $url) use (&$http_log, &$http_next) {
    $http_log[] = [
        'method' => $args['method'],
        'url' => $url,
        'auth' => isset($args['headers']['Authorization']) ? $args['headers']['Authorization'] : null,
        'body' => $args['body'],
    ];
    if ($http_next instanceof WP_Error) {
        return $http_next;
    }
    if (!empty($args['stream'])) {
        // download_url(): write a real JPEG where WordPress asked for it.
        $img = imagecreatetruecolor(8, 8);
        imagejpeg($img, $args['filename']);
        return ['headers' => [], 'body' => '', 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => $args['filename']];
    }
    $body = is_string($http_next) ? $http_next : wp_json_encode($http_next);
    // An answer with an `error` number is sent with that HTTP status, as WrkLst does.
    $code = is_array($http_next) && isset($http_next['error']) ? (int) $http_next['error'] : 200;
    return ['headers' => [], 'body' => $body, 'response' => ['code' => $code, 'message' => ''], 'cookies' => []];
}, 10, 3);

add_filter('wp_doing_ajax', '__return_true');
add_filter('wp_die_ajax_handler', function () {
    return function () {
        throw new Exception('wp_die');
    };
});
$last_status = null;
add_filter('status_header', function ($header, $code) use (&$last_status) {
    $last_status = $code;
    return $header;
}, 10, 2);

/** Run one admin-ajax action as the browser would send it (slashed $_POST) and return [status, json, requests]. */
$ajax = function ($action, array $post, $api_response = null) use (&$http_log, &$http_next, &$last_status) {
    $http_log = [];
    $http_next = $api_response;
    $last_status = null;
    $_POST = wp_slash($post);
    $_REQUEST = $_POST;
    wp_cache_flush();
    ob_start();
    try {
        do_action(is_user_logged_in() ? 'wp_ajax_' . $action : 'wp_ajax_nopriv_' . $action);
    } catch (Exception $e) {
        // wp_send_json ended the request
    }
    $out = ob_get_clean();
    $json = json_decode($out, true);
    return ['status' => $last_status, 'response' => null === $json ? $out : $json, 'requests' => $http_log];
};

$normalize = function ($value) use (&$normalize) {
    if (is_array($value)) {
        return array_map($normalize, $value);
    }
    if (is_string($value)) {
        $value = preg_replace('/_?\d{10}(-\d+)?\.(jpg|webp)/', '_TIME.$2', $value);
        $value = preg_replace('/(\?|&|&#038;|&amp;)ver=[0-9.]+/', '$1ver=V', $value);
    }
    return $value;
};

$admin = get_users(['role' => 'administrator', 'number' => 1])[0]->ID;
$subscriber = username_exists('snapsub') ?: wp_create_user('snapsub', wp_generate_password(), 'snapsub@example.org');
$nonce_of = function () {
    return wp_create_nonce('wrklst_security_nonce');
};

// ---------------------------------------------------------------- registration
wp_set_current_user($admin);
$snap['shortcode'] = shortcode_exists('wrklst_bio_content');
foreach (['wrklst_api_cred', 'wrklst_get_inventories', 'wrklst_get_inv_items', 'wrklst_get_exhibitions', 'wrklst_get_exhibition_items', 'wrklst_upload'] as $a) {
    $snap['ajax_registered'][$a] = [(bool) has_action('wp_ajax_' . $a), (bool) has_action('wp_ajax_nopriv_' . $a)];
}
$pt = function ($name) {
    $o = get_post_type_object($name);
    if (!$o) {
        return null;
    }
    return [
        'labels' => (array) $o->labels, 'label' => $o->label, 'description' => $o->description, 'supports' => get_all_post_type_supports($name),
        'taxonomies' => $o->taxonomies, 'public' => $o->public, 'hierarchical' => $o->hierarchical, 'show_ui' => $o->show_ui,
        'show_in_menu' => $o->show_in_menu, 'menu_position' => $o->menu_position, 'menu_icon' => $o->menu_icon, 'has_archive' => $o->has_archive,
        'capability_type' => $o->capability_type, 'show_in_rest' => $o->show_in_rest, 'rest_base' => $o->rest_base, 'rewrite' => $o->rewrite,
        'exclude_from_search' => $o->exclude_from_search, 'publicly_queryable' => $o->publicly_queryable, 'show_in_nav_menus' => $o->show_in_nav_menus,
        'show_in_admin_bar' => $o->show_in_admin_bar, 'can_export' => $o->can_export, 'query_var' => $o->query_var,
    ];
};
// Which types exist depends on the options at load time: the runner calls this file once per option state (see tests/run.sh).
foreach (['wlbiography', 'wlartist', 'wlexhibition', 'wlartfair'] as $name) {
    $snap['post_types'][$name] = $pt($name);
}

// ---------------------------------------------------------------- admin menu, pages, settings
do_action('admin_menu');
global $menu, $submenu;
$snap['menu'] = array_values(array_filter((array) $menu, function ($m) {
    return isset($m[2]) && 'wrklst_works' === $m[2];
}));
$snap['submenu'] = isset($submenu['wrklst_works']) ? array_values($submenu['wrklst_works']) : null;
$snap['action_links'] = apply_filters('plugin_action_links_wrklst-plugin/wrklst-plugin.php', ['x']);

do_action('admin_init');
global $wp_settings_sections, $wp_settings_fields, $wp_registered_settings;
$snap['setting_registered'] = isset($wp_registered_settings['wrklst_options']);
foreach ((array) ($wp_settings_sections['wrklst_settings'] ?? []) as $id => $s) {
    $snap['sections'][$id] = $s['title'];
    foreach ((array) ($wp_settings_fields['wrklst_settings'][$id] ?? []) as $fid => $f) {
        $snap['fields'][$id][$fid] = [$f['title'], $f['args']];
    }
}

$saved = get_option('wrklst_options');
$inputs = [
    'empty' => [],
    'full' => [
        'api' => " tok<b>en\n ", 'account' => 'My-Gallery.evil.com/', 'cptartist' => '1', 'cptexhibition' => '1', 'cptartfair' => '1', 'wlbiowebhook' => '1',
        'musformatbio' => '<p>{{artist.display}}</p>', 'musformatnews' => '{{#news}}<p>{{display}}</p>{{/news}}', 'whapikey' => 'abcdefghijklmnopqrstuvwxyz0123456789', 'workdcaptioninvnr' => '1', 'imageformat' => 'webp',
    ],
    'odd' => ['imageformat' => 'gif', 'cptartist' => '0', 'whapikey' => ''],
];
foreach ($inputs as $name => $input) {
    delete_option('wrklst_options');
    $out = sanitize_option('wrklst_options', $input);
    if (empty($input['whapikey'])) {
        $out['whapikey'] = 'RANDOM' . strlen($out['whapikey']);
    }
    $snap['sanitize'][$name] = $out;
}
$render_settings = function () {
    ob_start();
    do_settings_sections('wrklst_settings');
    return preg_replace('/(name="wrklst_options\[whapikey\]" value=")[A-Za-z0-9]{32}(")/', '$1RANDOM$2', ob_get_clean());
};
delete_option('wrklst_options');
$snap['settings_html']['unset'] = $render_settings();
update_option('wrklst_options', sanitize_option('wrklst_options', $inputs['full']));
$snap['settings_html']['full'] = $render_settings();

foreach (['toplevel_page_wrklst_works', 'wrklst_page_wrklst_exhibitions', 'wrklst_page_wrklst_settings'] as $hook) {
    ob_start();
    do_action($hook);
    $snap['pages'][$hook] = preg_replace('/(name="_wpnonce" value=")[a-f0-9]+/', '$1NONCE', ob_get_clean());
}

// ---------------------------------------------------------------- assets
$assets = function ($hook, $page, $media = false) {
    global $wp_scripts, $wp_styles;
    $wp_scripts = new WP_Scripts();
    $wp_styles = new WP_Styles();
    $_GET['page'] = $page;
    if ($media) {
        do_action('wp_enqueue_media');
    } else {
        do_action('admin_enqueue_scripts', $hook);
    }
    $out = [];
    foreach ($wp_scripts->queue as $h) {
        if (false === strpos($h, 'wrklst') && false === strpos($h, 'wl-')) {
            continue;
        }
        $r = $wp_scripts->registered[$h];
        $out['scripts'][$h] = [
            'src' => $r->src, 'deps' => $r->deps, 'footer' => !empty($r->extra['group']),
            'data' => isset($r->extra['data']) ? preg_replace('/"nonce":"[a-f0-9]+"/', '"nonce":"NONCE"', $r->extra['data']) : null,
            'before' => isset($r->extra['before']) ? $r->extra['before'] : null,
        ];
    }
    foreach ($wp_styles->queue as $h) {
        if (false !== stripos($h, 'wrklst')) {
            $out['styles'][$h] = $wp_styles->registered[$h]->src;
        }
    }
    unset($_GET['page']);
    return $out;
};
$snap['assets']['dashboard'] = $assets('index.php', null);
$snap['assets']['works'] = $assets('toplevel_page_wrklst_works', 'wrklst_works');
$snap['assets']['exhibitions'] = $assets('wrklst_page_wrklst_exhibitions', 'wrklst_exhibitions');
$snap['assets']['settings'] = $assets('wrklst_page_wrklst_settings', 'wrklst_settings');
$snap['assets']['media'] = $assets('', null, true);

// ---------------------------------------------------------------- ajax
$hits = [
    'totalHits' => 2,
    'hits' => [
        ['import_source_id' => 11, 'multi_img' => '0', 'title' => 'One', 'inv_nr' => 'A1'],
        ['import_source_id' => 12, 'multi_img' => '1', 'title' => 'Two', 'imgs' => [['id' => 5], ['id' => 6]]],
    ],
];
$strip_nonce = function ($r) {
    if (isset($r['response']['data']['hits'])) {
        foreach ($r['response']['data']['hits'] as &$h) {
            if (isset($h['wpnonce'])) {
                $h['wpnonce'] = 'NONCE';
            }
        }
    }
    if (isset($r['response']['data']['wrklst_nonce'])) {
        $r['response']['data']['wrklst_nonce'] = 'NONCE';
    }
    return $r;
};

$snap['ajax']['cred'] = $strip_nonce($ajax('wrklst_api_cred', []));
$snap['ajax']['no_nonce'] = $ajax('wrklst_get_inventories', []);
$snap['ajax']['bad_nonce'] = $ajax('wrklst_get_inv_items', ['wpnonce' => 'nope']);
$snap['ajax']['inventories'] = $ajax('wrklst_get_inventories', ['wpnonce' => $nonce_of()], ['inventories' => [['id' => 1, 'inv_sec_id' => 1, 'display_lnf' => 'Main']]]);
$snap['ajax']['items_default'] = $strip_nonce($ajax('wrklst_get_inv_items', ['wpnonce' => $nonce_of()], $hits));
$snap['ajax']['items_filtered'] = $strip_nonce($ajax('wrklst_get_inv_items', [
    'wpnonce' => $nonce_of(), 'work_status' => 'available', 'per_page' => '50', 'page' => '3', 'inv_sec_id' => '7', 'search' => "Agnes Martin & co #1 <b>",
], $hits));
$snap['ajax']['items_all_inventories'] = $strip_nonce($ajax('wrklst_get_inv_items', ['wpnonce' => $nonce_of(), 'inv_sec_id' => 'all', 'search' => 'x'], ['totalHits' => 0, 'hits' => []]));
$snap['ajax']['items_no_hits_key'] = $ajax('wrklst_get_inv_items', ['wpnonce' => $nonce_of()], ['error' => 401, 'message' => 'Unauthorized']);
$snap['ajax']['api_402'] = $ajax('wrklst_get_exhibitions', ['wpnonce' => $nonce_of()], ['error' => 402, 'message' => 'Subscription <b>required</b>.']);
$snap['ajax']['items_quote'] = $strip_nonce($ajax('wrklst_get_inv_items', ['wpnonce' => $nonce_of(), 'search' => "O'Keeffe \"blue\""], ['totalHits' => 0, 'hits' => []]));
$snap['ajax']['api_wp_error'] = $ajax('wrklst_get_inventories', ['wpnonce' => $nonce_of()], new WP_Error('http_request_failed', 'cURL error 28'));
$snap['ajax']['api_bad_json'] = $ajax('wrklst_get_inventories', ['wpnonce' => $nonce_of()], '<html>oops');
$snap['ajax']['exhibitions'] = $ajax('wrklst_get_exhibitions', ['wpnonce' => $nonce_of(), 'search' => 'solo 2023', 'page' => '2'], ['totalHits' => 1, 'hits' => [['id' => 3, 'title' => 'Show']]]);
$snap['ajax']['exhibition_bad_id'] = $ajax('wrklst_get_exhibition_items', ['wpnonce' => $nonce_of(), 'exhibition_id' => 'abc']);
$snap['ajax']['exhibition_items'] = $strip_nonce($ajax('wrklst_get_exhibition_items', ['wpnonce' => $nonce_of(), 'exhibition_id' => '3'], $hits + ['exhibition' => ['id' => 3]]));

// Uploads: a single image, then two images of one work, then the lists again (exists flags).
$upload = [
    'wpnonce' => $nonce_of(), 'image_url' => 'http://img.wrklst.com/abc/plain/x.jpg@jpg', 'invnr' => 'A1', 'artist' => "Georgia O'Keeffe", 'title' => 'Say "hi" \\ <i>One</i>',
    'image_caption' => 'Cap <i>One</i> "q" <script>x</script>', 'image_description' => "Desc <i>it</i> O'K", 'image_alt' => 'Alt "a" <b>b</b>',
    'import_source_id' => '11', 'image_id' => '0', 'import_inventory_id' => '4', 'search_query' => 'agnes martin extra words',
];
$created = [];
$describe = function ($r) use (&$created) {
    if (empty($r['response']['data']['id'])) {
        return $r;
    }
    $id = $r['response']['data']['id'];
    $created[] = $id;
    $p = get_post($id);
    $r['response']['data']['id'] = 'ID';
    $r['attachment'] = [
        'title' => $p->post_title, 'excerpt' => $p->post_excerpt, 'content' => $p->post_content, 'mime' => $p->post_mime_type, 'parent' => $p->post_parent,
        'file' => basename(get_attached_file($id)),
        'meta' => array_map(function ($k) use ($id) {
            return get_post_meta($id, $k, true);
        }, array_combine($k = ['_wp_attachment_image_alt', 'wrklst_id', 'wrklst_image_id', 'wrklst_inventory_id', 'wrklst_artist_name', 'wrklst_inv_nr'], $k)),
    ];
    return $r;
};
$snap['upload']['single'] = $describe($ajax('wrklst_upload', $upload));
$snap['upload']['multi_5'] = $describe($ajax('wrklst_upload', ['import_source_id' => '12', 'image_id' => '5', 'artist' => '', 'invnr' => '', 'search_query' => ''] + $upload));
$snap['upload']['bad_host'] = $ajax('wrklst_upload', ['image_url' => 'https://evil.example/x.jpg'] + $upload);
$snap['upload']['no_url'] = $ajax('wrklst_upload', ['image_url' => ''] + $upload);
$snap['upload']['download_fails'] = $ajax('wrklst_upload', $upload, new WP_Error('http_request_failed', 'nope'));
$snap['ajax']['items_after_partial'] = $strip_nonce($ajax('wrklst_get_inv_items', ['wpnonce' => $nonce_of()], $hits));
$snap['upload']['multi_6'] = $describe($ajax('wrklst_upload', ['import_source_id' => '12', 'image_id' => '6'] + $upload));
$snap['ajax']['items_after_all'] = $strip_nonce($ajax('wrklst_get_inv_items', ['wpnonce' => $nonce_of()], $hits));

// Permissions.
wp_set_current_user($subscriber);
$snap['ajax']['subscriber'] = $ajax('wrklst_get_inventories', ['wpnonce' => $nonce_of()]);
$snap['ajax']['subscriber_cred'] = $ajax('wrklst_api_cred', []);
wp_set_current_user(0);
$snap['ajax']['logged_out'] = $ajax('wrklst_get_inventories', []);
wp_set_current_user($admin);

// Not configured.
update_option('wrklst_options', ['api' => '', 'account' => '']);
$snap['ajax']['not_configured'] = $ajax('wrklst_get_inventories', ['wpnonce' => $nonce_of()]);

// ---------------------------------------------------------------- biography meta box
$bio = wp_insert_post(['post_type' => 'wlbiography', 'post_title' => 'Bio', 'post_status' => 'publish', 'post_content' => '<p>Bio <b>text</b></p>']);
ob_start();
do_meta_boxes('wlbiography', 'normal', get_post($bio));
$snap['metabox']['registered_before_hook'] = ob_get_clean();
do_action('add_meta_boxes_wlbiography', get_post($bio));
ob_start();
do_meta_boxes('wlbiography', 'normal', get_post($bio));
$snap['metabox']['html'] = preg_replace(['/value="[a-f0-9]{10}"/', '/' . $bio . '/'], ['value="NONCE"', 'ID'], ob_get_clean());
$_POST = ['wl_bio_meta_box_nonce' => wp_create_nonce('wl_bio_meta_box'), 'wl_input_artist_id' => ' 77 <b>'];
wp_update_post(['ID' => $bio, 'post_title' => 'Bio 2']);
$snap['metabox']['saved'] = get_post_meta($bio, 'wl_biography_data', true);
$_POST = ['wl_input_artist_id' => '88'];
wp_update_post(['ID' => $bio, 'post_title' => 'Bio 3']);
$snap['metabox']['unchanged_without_nonce'] = get_post_meta($bio, 'wl_biography_data', true);
$snap['shortcode_out'] = [
    'id' => do_shortcode('[wrklst_bio_content id=77]'),
    'unknown' => do_shortcode('[wrklst_bio_content id=1234567]'),
    'none' => do_shortcode('[wrklst_bio_content]'),
    'text_id' => do_shortcode('[wrklst_bio_content id=abc]'),
    'news_missing' => do_shortcode('[wrklst_bio_content newspage=1]'),
];

// ---------------------------------------------------------------- clean up
foreach ($created as $id) {
    wp_delete_attachment($id, true);
}
wp_delete_post($bio, true);
if (false === $saved) {
    delete_option('wrklst_options');
} else {
    update_option('wrklst_options', $saved);
}

echo wp_json_encode($normalize($snap), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
