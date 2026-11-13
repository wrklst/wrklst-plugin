<?php
/**
 * @package WrkLstPlugin
 */

namespace WrkLst\Plugin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The admin scripts and styles: on the WrkLst pages, and wherever WordPress opens the media modal.
 */
final class Assets
{
    public function register()
    {
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin']);
        add_action('wp_enqueue_media', [$this, 'enqueue_media']);
    }

    /** @param string $hook The admin page's hook suffix. */
    public function enqueue_admin($hook)
    {
        // The menu icon's size: needed on every admin page.
        wp_enqueue_style('wrklstStyle', WRKLST_PLUGIN_URL . 'assets/style.css', [], WRKLST_PLUGIN_VERSION);

        if (strpos((string) $hook, 'wrklst') === false) {
            return;
        }

        $this->enqueue_base();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads which admin page is shown, changes nothing.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';

        if ('wrklst_works' === $page) {
            wp_enqueue_script('wrklst-works', WRKLST_PLUGIN_URL . 'assets/wrklst-works.js', ['jquery', 'wrklst-ajax', 'wrklst-debounce', 'wrklst-base'], WRKLST_PLUGIN_VERSION, true);
            wp_enqueue_style('wrklst-works', WRKLST_PLUGIN_URL . 'assets/wrklst-works.css', [], WRKLST_PLUGIN_VERSION);
        }
        if ('wrklst_exhibitions' === $page) {
            wp_enqueue_script('wrklst-exhibitions', WRKLST_PLUGIN_URL . 'assets/wrklst-exhibitions.js', ['jquery', 'wrklst-ajax', 'wrklst-debounce', 'wrklst-base'], WRKLST_PLUGIN_VERSION, true);
            wp_enqueue_style('wrklst-works', WRKLST_PLUGIN_URL . 'assets/wrklst-works.css', [], WRKLST_PLUGIN_VERSION);
            wp_enqueue_style('wrklst-exhibitions', WRKLST_PLUGIN_URL . 'assets/wrklst-exhibitions.css', [], WRKLST_PLUGIN_VERSION);
        }
    }

    /** The WrkLst tabs of the media modal. */
    public function enqueue_media()
    {
        $this->enqueue_base();
        wp_enqueue_script('wl-media-upload-extension', WRKLST_PLUGIN_URL . 'assets/media_upload_extension_original.js', ['jquery', 'wrklst-ajax', 'media-views', 'wrklst-debounce', 'backbone', 'wrklst-base'], WRKLST_PLUGIN_VERSION, true);
        wp_add_inline_script('wl-media-upload-extension', 'var ajaxurl = ajaxurl || ' . wp_json_encode(admin_url('admin-ajax.php')) . ';', 'before');
    }

    /** What every WrkLst view needs: the AJAX helper with its nonce, and the shared base view. */
    private function enqueue_base()
    {
        wp_enqueue_script('wrklst-debounce', WRKLST_PLUGIN_URL . 'assets/debounce.js', ['jquery'], WRKLST_PLUGIN_VERSION, true);
        wp_enqueue_script('wrklst-ajax', WRKLST_PLUGIN_URL . 'assets/wrklst-ajax.js', ['jquery'], WRKLST_PLUGIN_VERSION, true);
        wp_localize_script('wrklst-ajax', 'wrklst_ajax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(Ajax::NONCE),
        ]);

        wp_enqueue_script('wrklst-base', WRKLST_PLUGIN_URL . 'assets/wrklst-base.js', ['jquery', 'wrklst-ajax', 'media-views', 'backbone'], WRKLST_PLUGIN_VERSION, true);
        wp_localize_script('wrklst-base', 'wrklst_image_config', ['format' => Options::image_format()]);
        // wrklst-base.js builds icon URLs from this. Without it the fallback assumes
        // /wp-content/plugins/wrklst-plugin/, which is wrong for a renamed plugin folder
        // (e.g. a GitHub zip download) or a WordPress install in a subdirectory.
        if (!wp_scripts()->get_data('wrklst-base', 'before')) {
            wp_add_inline_script('wrklst-base', 'var wrklst_plugin_url = ' . wp_json_encode(WRKLST_PLUGIN_URL) . ';', 'before');
        }
    }
}
