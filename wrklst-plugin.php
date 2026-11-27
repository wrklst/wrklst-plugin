<?php
/**
 * Plugin Name: WrkLst Plugin
 * Plugin URI: https://github.com/wrklst/wrklst-plugin
 * Description: Integrate your WrkLst Database with your WordPress Website.
 * Version: 3.24
 * Author: Tobias Vielmetter-Diekmann
 * Author URI: https://wrklst.art/
 * License: GPLv2 or later
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * Text Domain: wrklst-plugin
 * Domain Path: /languages
 *
 * @package WrkLstPlugin
 */

if (!defined('ABSPATH')) {
    exit;
}

define('WRKLST_PLUGIN_VERSION', '3.24');
define('WRKLST_PLUGIN_FILE', __FILE__);
define('WRKLST_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('WRKLST_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WRKLST_PLUGIN_BASENAME', plugin_basename(__FILE__));

// vendor/ is committed, so the plugin runs straight from a checkout or a release zip.
require_once WRKLST_PLUGIN_PATH . 'vendor/autoload.php';

// Self-hosted updates from GitHub releases.
// Reads tags from https://github.com/wrklst/wrklst-plugin so a `git push --tags`
// of a tag whose name parses as a version newer than WRKLST_PLUGIN_VERSION
// surfaces this plugin in WP's Dashboard → Updates flow.
if (class_exists('YahnisElsts\\PluginUpdateChecker\\v5\\PucFactory')) {
    $wrklst_update_checker = \YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
        'https://github.com/wrklst/wrklst-plugin/',
        __FILE__,
        'wrklst-plugin'
    );
    $wrklst_update_checker->getVcsApi()->enableReleaseAssets();
}

register_activation_hook(__FILE__, ['WrkLst\\Plugin\\Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['WrkLst\\Plugin\\Plugin', 'deactivate']);

WrkLst\Plugin\Plugin::boot();
