<?php
/**
 * @package WrkLstPlugin
 */

namespace WrkLst\Plugin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Wires the plugin's parts into WordPress. Each part is a class with a register() that adds its hooks.
 */
final class Plugin
{
    public static function boot()
    {
        $services = [
            new Settings(),
            new Assets(),
            new Ajax(),
            new PostTypes(),
            new Biography(),
            new BiographyWebhook(),
            new Newsletter(),
        ];
        foreach ($services as $service) {
            $service->register();
        }
        add_action('init', [self::class, 'after_update'], 99);
    }

    /**
     * An update does not run the activation hook. Once per version the rewrite rules are dropped,
     * and WordPress rebuilds them on this request: addresses of a post type that changed or went
     * away would otherwise linger until somebody saves the permalink settings.
     */
    public static function after_update()
    {
        if (get_option('wrklst_plugin_version') !== WRKLST_PLUGIN_VERSION) {
            update_option('wrklst_plugin_version', WRKLST_PLUGIN_VERSION);
            delete_option('rewrite_rules');
        }
    }

    public static function activate()
    {
        // Activation runs after `init`, so the post types are registered by hand here:
        // without them the flush below would write rules that know no biography or artist URL.
        (new PostTypes())->register_post_types();
        (new Biography())->register_post_type();
        flush_rewrite_rules();
    }

    public static function deactivate()
    {
        flush_rewrite_rules();
    }
}
