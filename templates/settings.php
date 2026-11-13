<?php
/**
 * @package WrkLstPlugin
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap">
    <h1><?php esc_html_e('Settings', 'wrklst-plugin'); ?></h1>
    <?php settings_errors(); ?>
    <form method="post" action="options.php" autocomplete="off">
        <?php
        settings_fields(WrkLst\Plugin\Options::NAME);
        do_settings_sections(WrkLst\Plugin\Settings::PAGE);
        submit_button();
        ?>
    </form>
</div>
