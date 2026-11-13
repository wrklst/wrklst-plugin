<?php
/**
 * @package WrkLstPlugin
 */

namespace WrkLst\Plugin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WrkLst posts an artist's biography (and the news) to `/?webhook-listener=wl-biography` whenever
 * it changes; the body carries the token from the settings. Each is rendered with its Mustache
 * template and saved as a `wlbiography` post.
 */
final class BiographyWebhook
{
    /** A value carrying this marker is put into the page as it is (still through wp_kses_post). */
    const RAW_MARKER = '*[[DONOTESCAPE]]*';

    public function register()
    {
        if (!is_admin()) {
            add_action('init', [$this, 'listen']);
        }
    }

    public function listen()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a server-to-server call, authenticated by the token in its body.
        if (!isset($_GET['webhook-listener']) || 'wl-biography' !== $_GET['webhook-listener'] || !Options::get('wlbiowebhook')) {
            return;
        }

        $body = file_get_contents('php://input');
        if (empty($body)) {
            $this->respond(400, 'No data received');
        }

        $input = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->respond(400, 'Invalid JSON data');
        }
        if (!$this->token_is_valid($input)) {
            $this->respond(401, 'Unauthorized');
        }

        $this->save($input);

        // Purge the SiteGround page cache so the updated biography shows immediately
        if (function_exists('sg_cachepress_purge_everything')) {
            sg_cachepress_purge_everything();
        }

        $this->respond(200, '1');
    }

    /** @return never */
    private function respond($status, $text)
    {
        status_header($status);
        echo esc_html($text);
        exit;
    }

    private function token_is_valid($input)
    {
        $expected = Options::get('whapikey');

        return is_array($input) && !empty($input['token']) && is_string($input['token'])
            && is_string($expected) && strlen($expected) > 30
            && hash_equals($expected, $input['token']);
    }

    /** @param array<string, mixed> $input */
    private function save(array $input)
    {
        if (empty($input['artist']['id']) || !isset($input['categories'])) {
            return;
        }

        $mustache = new \Mustache\Engine([
            'escape' => function ($value) {
                $value = (string) $value;
                if (strpos($value, self::RAW_MARKER) !== false) {
                    return str_replace(self::RAW_MARKER, '', $value);
                }

                return htmlspecialchars($value, ENT_COMPAT, 'UTF-8');
            },
        ]);

        $bio_template = Options::get('musformatbio');
        if (!empty($bio_template)) {
            $artist_id = sanitize_text_field($input['artist']['id']);
            $name = isset($input['artist']['display']) ? (string) $input['artist']['display'] : '';
            $this->save_post($artist_id, $mustache->render($bio_template, $input), sanitize_text_field($name), sanitize_title('WrkLst ' . $name . ' ' . $artist_id));
        }

        $news_template = Options::get('musformatnews');
        if (isset($input['news']) && !empty($news_template)) {
            $this->save_post('news', $mustache->render($news_template, $input), 'News', 'wrklst-news');
        }
    }

    /** Creates the artist's biography post, or overwrites the one there is. */
    private function save_post($artist_id, $content, $title, $slug)
    {
        $existing = Biography::query($artist_id, ['fields' => 'ids'])->posts;

        $post_id = wp_insert_post(wp_slash([
            'ID' => $existing ? $existing[0] : 0,
            'post_content' => wp_kses_post($content),
            'post_title' => $title,
            'post_name' => $slug,
            'post_status' => 'publish',
            'post_type' => Biography::POST_TYPE,
        ]));

        if ($post_id && !is_wp_error($post_id)) {
            update_post_meta($post_id, Biography::META, ['artist_id' => $artist_id]);
        }
    }
}
