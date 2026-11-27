<?php
/**
 * @package WrkLstPlugin
 */

namespace WrkLst\Plugin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Biographies as WrkLst sends them (BiographyWebhook): the `wlbiography` post type, the box that
 * ties a post to a WrkLst artist, and the shortcode that shows one — `[wrklst_bio_content id=123]`,
 * or `[wrklst_bio_content newspage=1]` for the news page.
 */
final class Biography
{
    const POST_TYPE = 'wlbiography';

    /** Post meta: `['artist_id' => '123']`, or `'news'` for the news page. */
    const META = 'wl_biography_data';

    public function register()
    {
        add_action('init', [$this, 'register_post_type']);
        add_action('add_meta_boxes_' . self::POST_TYPE, [$this, 'add_meta_box']);
        add_action('save_post_' . self::POST_TYPE, [$this, 'save_meta_box'], 10, 3);
        add_shortcode('wrklst_bio_content', [$this, 'render_shortcode']);
    }

    public function register_post_type()
    {
        register_post_type(self::POST_TYPE, [
            'labels' => [
                'name' => __('Biographies', 'wrklst-plugin'),
                'singular_name' => __('Biography', 'wrklst-plugin'),
                'menu_name' => __('WrkLst Biographies', 'wrklst-plugin'),
                'add_new' => __('Add New', 'wrklst-plugin'),
                'add_new_item' => __('Add New Biography', 'wrklst-plugin'),
                'edit_item' => __('Edit Biography', 'wrklst-plugin'),
                'new_item' => __('New Biography', 'wrklst-plugin'),
                'view_item' => __('View Biography', 'wrklst-plugin'),
                'search_items' => __('Search Biographies', 'wrklst-plugin'),
                'not_found' => __('No biographies found', 'wrklst-plugin'),
                'not_found_in_trash' => __('No biographies found in trash', 'wrklst-plugin'),
            ],
            // A biography is what the shortcode shows, not a page of its own: it has no address, no
            // archive, and is in no search, sitemap or REST answer. It is edited under WrkLst Biographies.
            'public' => false,
            'publicly_queryable' => false,
            'show_ui' => true,
            'show_in_menu' => true,
            'query_var' => false,
            'rewrite' => false,
            'capability_type' => 'post',
            'has_archive' => false,
            'hierarchical' => false,
            'menu_position' => null,
            'supports' => ['title', 'editor', 'author', 'thumbnail', 'excerpt', 'custom-fields'],
            // The REST API serves every published post of a type it knows to anybody, public or not.
            'show_in_rest' => false,
        ]);
    }

    /**
     * The biography of one WrkLst artist (or of `news`), as a query of at most one post.
     *
     * @param string|int           $artist_id
     * @param array<string, mixed> $args      Further WP_Query arguments.
     */
    public static function query($artist_id, array $args = [])
    {
        return new \WP_Query($args + [
            'post_type' => self::POST_TYPE,
            'posts_per_page' => 1,
            // The meta value is a serialised array, so it is matched as the string WordPress stored.
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
            'meta_query' => [['key' => self::META, 'value' => serialize(['artist_id' => (string) $artist_id]), 'compare' => '=']],
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);
    }

    public function add_meta_box()
    {
        add_meta_box('wl_bio_options_mb', __('WrkLst Biography Options', 'wrklst-plugin'), [$this, 'render_meta_box'], self::POST_TYPE, 'normal', 'high');
    }

    public function render_meta_box($post)
    {
        wp_nonce_field('wl_bio_meta_box', 'wl_bio_meta_box_nonce');

        $data = get_post_meta($post->ID, self::META, true);
        $artist_id = isset($data['artist_id']) ? $data['artist_id'] : '';
        ?>
        <p>
            <label for="wl_input_artist_id"><?php esc_html_e('Artist ID:', 'wrklst-plugin'); ?></label><br />
            <input type="text" id="wl_input_artist_id" name="wl_input_artist_id" value="<?php echo esc_attr($artist_id); ?>" class="widefat" />
        </p>
        <?php
    }

    public function save_meta_box($post_id, $post, $update)
    {
        if (!$update || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) {
            return;
        }
        if (!isset($_POST['wl_bio_meta_box_nonce'], $_POST['wl_input_artist_id']) || !wp_verify_nonce(sanitize_key(wp_unslash($_POST['wl_bio_meta_box_nonce'])), 'wl_bio_meta_box')) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        update_post_meta($post_id, self::META, ['artist_id' => sanitize_text_field(wp_unslash($_POST['wl_input_artist_id']))]);
    }

    public function render_shortcode($atts)
    {
        $atts = shortcode_atts(['id' => 0, 'newspage' => false], $atts, 'wrklst_bio_content');

        if (!empty($atts['id']) && is_numeric($atts['id'])) {
            $id = absint($atts['id']);
        } elseif ($atts['newspage']) {
            $id = 'news';
        } else {
            return '';
        }
        if (!$id) {
            return '';
        }

        $query = self::query($id);
        if (!$query->have_posts()) {
            return '';
        }

        $query->the_post();
        $content = get_the_content();
        wp_reset_postdata();

        return $content;
    }
}
