<?php
/**
 * @package WrkLstPlugin
 */

namespace WrkLst\Plugin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The admin-ajax actions behind the Works and Exhibitions pages and the media modal:
 * browse WrkLst, and import an image into the Media Library.
 */
final class Ajax
{
    const NONCE = 'wrklst_security_nonce';

    /** Hosts an imported image may come from. */
    const IMAGE_HOSTS = ['img.wrklst.com', 'images.wrklst.com'];

    const ACTIONS = [
        'wrklst_api_cred' => 'handle_api_credentials',
        'wrklst_get_inventories' => 'handle_get_inventories',
        'wrklst_get_inv_items' => 'handle_get_inventory_items',
        'wrklst_get_exhibitions' => 'handle_get_exhibitions',
        'wrklst_get_exhibition_items' => 'handle_get_exhibition_items',
        'wrklst_upload' => 'handle_image_upload',
    ];

    public function register()
    {
        foreach (self::ACTIONS as $action => $method) {
            add_action('wp_ajax_' . $action, [$this, $method]);
            add_action('wp_ajax_nopriv_' . $action, [$this, 'handle_unauthorized']);
        }
    }

    public function handle_unauthorized()
    {
        wp_send_json_error(['message' => __('Unauthorized access', 'wrklst-plugin')], 401);
    }

    public function handle_api_credentials()
    {
        $this->check_permissions();

        wp_send_json_success(['wrklst_nonce' => wp_create_nonce(self::NONCE)]);
    }

    public function handle_get_inventories()
    {
        $this->verify_request();

        wp_send_json_success($this->cached('wrklst_inventories', 240, 'inventories'));
    }

    public function handle_get_inventory_items()
    {
        $this->verify_request();

        $work_status = sanitize_text_field($this->input('work_status'));
        $per_page = absint($this->input('per_page', 20));
        $page = absint($this->input('page', 1));
        // 'all' means no filter.
        $inv_sec_id = absint($this->input('inv_sec_id', 'all'));
        $search = sanitize_text_field($this->input('search'));

        $query = [
            'work_status' => $work_status,
            'per_page' => $per_page,
            'page' => $page,
            'search' => $search,
        ];
        if ($inv_sec_id > 0) {
            $query['inv_sec_id'] = $inv_sec_id;
        }

        $cache_key = sprintf('wrklst_inv_req_%s|%d|%d|%d|%s', $work_status, $per_page, $page, $inv_sec_id, $search);
        wp_send_json_success($this->mark_imported($this->cached($cache_key, 30, '', $this->with_caption_option($query))));
    }

    public function handle_get_exhibitions()
    {
        $this->verify_request();

        $per_page = absint($this->input('per_page', 30));
        $page = absint($this->input('page', 1));
        $search = sanitize_text_field($this->input('search'));

        $cache_key = sprintf('wrklst_exh_list_%d|%d|%s', $per_page, $page, $search);
        wp_send_json_success($this->cached($cache_key, 60, 'exhibitions', [
            'per_page' => $per_page,
            'page' => $page,
            'search' => $search,
        ]));
    }

    public function handle_get_exhibition_items()
    {
        $this->verify_request();

        $exhibition_id = absint($this->input('exhibition_id', 0));
        if ($exhibition_id < 1) {
            wp_send_json_error(['message' => __('Invalid exhibition id', 'wrklst-plugin')], 400);
        }

        $data = $this->cached('wrklst_exh_items_' . $exhibition_id, 30, 'exhibitions/' . $exhibition_id, $this->with_caption_option([]));
        wp_send_json_success($this->mark_imported($data));
    }

    public function handle_image_upload()
    {
        $this->verify_request();

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $image_url = esc_url_raw($this->input('image_url'));
        $invnr = sanitize_text_field($this->input('invnr'));
        $artist = sanitize_text_field($this->input('artist'));
        $search_query = sanitize_text_field($this->input('search_query'));

        if (empty($image_url) || !filter_var($image_url, FILTER_VALIDATE_URL)) {
            wp_send_json_error(['message' => __('Invalid image URL', 'wrklst-plugin')], 400);
        }
        if (!in_array(wp_parse_url($image_url, PHP_URL_HOST), self::IMAGE_HOSTS, true)) {
            wp_send_json_error(['message' => __('Invalid image host', 'wrklst-plugin')], 400);
        }

        $tmp = download_url(set_url_scheme($image_url, 'https'), 300);
        if (is_wp_error($tmp)) {
            wp_send_json_error(['message' => $tmp->get_error_message()], 500);
        }

        $file = [
            'name' => $this->safe_filename($artist, $invnr, $search_query),
            'tmp_name' => $tmp,
        ];
        $filetype = wp_check_filetype_and_ext($file['tmp_name'], $file['name']);
        if (!$filetype['type'] || !$filetype['ext']) {
            wp_delete_file($tmp);
            wp_send_json_error(['message' => __('Invalid file type', 'wrklst-plugin')], 400);
        }

        // WordPress expects slashed data here and unslashes it itself (wp_insert_post, update_post_meta).
        $attach_id = media_handle_sideload($file, 0, null, wp_slash([
            'post_title' => sanitize_text_field($this->input('title')),
            // wp_kses_post (rather than sanitize_textarea_field) so inline italic
            // markup like <i>Title</i> survives the import — matches the kses
            // WordPress applies to post_content/post_excerpt on its own save path.
            'post_excerpt' => wp_kses_post($this->input('image_caption')),
            'post_content' => wp_kses_post($this->input('image_description')),
        ]));
        if (is_wp_error($attach_id)) {
            wp_delete_file($tmp);
            wp_send_json_error(['message' => $attach_id->get_error_message()], 500);
        }

        $meta = [
            '_wp_attachment_image_alt' => sanitize_text_field($this->input('image_alt')),
            'wrklst_id' => sanitize_text_field($this->input('import_source_id')),
            'wrklst_image_id' => absint($this->input('image_id', 0)),
            'wrklst_inventory_id' => absint($this->input('import_inventory_id', 0)),
            'wrklst_artist_name' => $artist,
            'wrklst_inv_nr' => $invnr,
        ];
        foreach ($meta as $key => $value) {
            update_post_meta($attach_id, $key, wp_slash($value));
        }

        wp_send_json_success(['id' => $attach_id]);
    }

    /** Ends the request unless it carries the nonce and comes from somebody who may upload. */
    private function verify_request()
    {
        // The nonce is sanitised by wp_verify_nonce() comparing it; nothing else is done with it.
        if (!wp_verify_nonce($this->input('wpnonce'), self::NONCE)) {
            wp_send_json_error(['message' => __('Security check failed', 'wrklst-plugin')], 403);
        }
        $this->check_permissions();
    }

    private function check_permissions()
    {
        if (!is_user_logged_in()) {
            wp_send_json_error(['message' => __('Not logged in', 'wrklst-plugin')], 401);
        }

        // Every action here browses or imports into the Media Library, so gate on upload_files.
        // edit_posts alone would let Contributors sideload files WordPress itself refuses them.
        if (!current_user_can('upload_files')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'wrklst-plugin')], 403);
        }
    }

    /**
     * One posted field as the browser sent it: WordPress adds slashes to $_POST, they are taken off here.
     * The caller sanitises the value for its use.
     */
    private function input($key, $default = '')
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verify_request() checks the nonce, every caller sanitises.
        return isset($_POST[$key]) && is_scalar($_POST[$key]) ? (string) wp_unslash($_POST[$key]) : (string) $default;
    }

    /** @param array<string, mixed> $query */
    private function with_caption_option(array $query)
    {
        if (Options::get('workdcaptioninvnr')) {
            $query['incinvnr'] = 1;
        }

        return $query;
    }

    /**
     * A GET of the WrkLst API, kept in the object cache for `$seconds` (a site without a persistent
     * object cache asks every time). Ends the request with a JSON error when WrkLst cannot be asked
     * or refuses; an error is never kept.
     *
     * @param array<string, mixed> $query
     * @return mixed The decoded body.
     */
    private function cached($cache_key, $seconds, $path, array $query = [])
    {
        $data = wp_cache_get($cache_key);
        if (false === $data) {
            $response = ApiClient::get($path, $query);
            if (is_wp_error($response)) {
                wp_send_json_error(['message' => $response->get_error_message()], 500);
            }
            list($status, $data) = $response;
            if ($status >= 400) {
                wp_send_json_error(['message' => $this->refusal($status, $data)], 502);
            }
            wp_cache_set($cache_key, $data, '', $seconds);
        }

        return $data;
    }

    /**
     * What to tell the editor when WrkLst answers with an error instead of data.
     *
     * @param int   $status The HTTP status.
     * @param mixed $data   The decoded body, `{error, message}` as a rule.
     */
    private function refusal($status, $data)
    {
        if (401 === $status || 403 === $status) {
            return __('WrkLst did not accept the API key. Check the Account ID and the WordPress plugin token under WrkLst → Settings.', 'wrklst-plugin');
        }
        $said = is_array($data) && isset($data['message']) && is_string($data['message']) ? ' ' . sanitize_text_field($data['message']) : '';

        /* translators: %d: HTTP status code */
        return sprintf(__('WrkLst answered with an error (%d).', 'wrklst-plugin'), $status) . $said;
    }

    /**
     * Adds to every hit whether it is in the Media Library already — `exists` 0, 1 (some of its
     * images) or 2 (all of several images) — and the nonce its import needs.
     *
     * @param mixed $data A WrkLst answer with `hits`.
     * @return mixed
     */
    private function mark_imported($data)
    {
        if (!isset($data['hits']) || !is_array($data['hits'])) {
            return $data;
        }

        $ids = array_values(array_unique(array_map(function ($id) {
            return sanitize_text_field((string) $id);
        }, array_column($data['hits'], 'import_source_id'))));
        if (empty($ids)) {
            return $data;
        }

        // One query for the page (and one for its meta): which works, and which of their images, were imported.
        $attachments = get_posts([
            'post_status' => 'inherit',
            'post_type' => 'attachment',
            'posts_per_page' => -1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the import is found by its WrkLst id, which lives in post meta.
            'meta_query' => [['key' => 'wrklst_id', 'value' => $ids, 'compare' => 'IN']],
        ]);
        $imported = [];
        foreach ($attachments as $attachment) {
            $imported[get_post_meta($attachment->ID, 'wrklst_id', true)][absint(get_post_meta($attachment->ID, 'wrklst_image_id', true))] = true;
        }

        $nonce = wp_create_nonce(self::NONCE);
        foreach ($data['hits'] as &$hit) {
            $images = isset($hit['import_source_id'], $imported[$hit['import_source_id']]) ? $imported[$hit['import_source_id']] : [];
            $hit['multi_img'] = empty($hit['multi_img']) ? 0 : (int) $hit['multi_img'];
            $hit['wpnonce'] = $nonce;
            $hit['exists'] = 0;

            if ($hit['multi_img'] && isset($hit['imgs']) && is_array($hit['imgs'])) {
                $count = 0;
                foreach ($hit['imgs'] as &$img) {
                    $img['exists'] = isset($img['id'], $images[absint($img['id'])]) ? 1 : 0;
                    $count += $img['exists'];
                }
                unset($img);

                if ($count === count($hit['imgs']) && $count > 1) {
                    $hit['exists'] = 2;
                } elseif ($count > 0) {
                    $hit['exists'] = 1;
                }
            } elseif ($images) {
                $hit['exists'] = 1;
            }
        }
        unset($hit);

        return $data;
    }

    private function safe_filename($artist, $invnr, $search_query)
    {
        $tags = array_slice(array_merge([$artist, $invnr], explode(' ', $search_query)), 0, 3);
        $tags = array_filter(array_map(function ($tag) {
            return preg_replace('/[^a-zA-Z0-9_-]/', '', $tag);
        }, $tags));

        // WordPress corrects the extension when the file is not a JPEG (wp_handle_sideload).
        return implode('_', $tags) . '_' . time() . '.jpg';
    }
}
