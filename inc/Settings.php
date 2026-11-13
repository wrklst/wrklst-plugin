<?php
/**
 * @package WrkLstPlugin
 */

namespace WrkLst\Plugin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The WrkLst admin menu (Works, Exhibitions, Settings) and the settings page behind `wrklst_options`.
 */
final class Settings
{
    const PAGE = 'wrklst_settings';

    /** Options that switch a post type on or off: changing one changes the site's URLs. */
    const POST_TYPE_SWITCHES = ['cptartist', 'cptexhibition', 'cptartfair'];

    public function register()
    {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_filter('plugin_action_links_' . WRKLST_PLUGIN_BASENAME, [$this, 'action_links']);
        add_action('update_option_' . Options::NAME, [$this, 'refresh_rewrite_rules'], 10, 2);
        add_action('add_option_' . Options::NAME, [$this, 'refresh_rewrite_rules'], 10, 2);
    }

    public function add_menu()
    {
        add_menu_page('WrkLst', '<i>W</i>rkLst', 'manage_options', 'wrklst_works', [$this, 'render_works'], WRKLST_PLUGIN_URL . 'assets/img/wrklst-logo.png', 11);
        add_submenu_page('wrklst_works', 'WrkLst', __('Works', 'wrklst-plugin'), 'manage_options', 'wrklst_works', [$this, 'render_works']);
        add_submenu_page('wrklst_works', __('Exhibitions', 'wrklst-plugin'), __('Exhibitions', 'wrklst-plugin'), 'manage_options', 'wrklst_exhibitions', [$this, 'render_exhibitions']);
        add_submenu_page('wrklst_works', __('Settings', 'wrklst-plugin'), __('Settings', 'wrklst-plugin'), 'manage_options', self::PAGE, [$this, 'render_settings']);
    }

    public function render_works()
    {
        require WRKLST_PLUGIN_PATH . 'templates/works.php';
    }

    public function render_exhibitions()
    {
        require WRKLST_PLUGIN_PATH . 'templates/exhibitions.php';
    }

    public function render_settings()
    {
        require WRKLST_PLUGIN_PATH . 'templates/settings.php';
    }

    public function action_links($links)
    {
        $links[] = '<a href="' . esc_url(admin_url('admin.php?page=' . self::PAGE)) . '">' . esc_html__('Settings', 'wrklst-plugin') . '</a>';

        return $links;
    }

    /**
     * A post type switched on or off: the rewrite rules are rebuilt on the next request,
     * when the post types are registered as the new options say.
     *
     * @param mixed $old The old value (update), or the option name (add).
     * @param mixed $new The new value.
     */
    public function refresh_rewrite_rules($old, $new)
    {
        $old = is_array($old) ? $old : [];
        $new = is_array($new) ? $new : [];
        foreach (self::POST_TYPE_SWITCHES as $key) {
            if (empty($old[$key]) !== empty($new[$key])) {
                delete_option('rewrite_rules');

                return;
            }
        }
    }

    public function register_settings()
    {
        register_setting(Options::NAME, Options::NAME, ['sanitize_callback' => [$this, 'sanitize']]);

        $sections = [
            'wrklst_options_section' => [__('API Connection to WrkLst', 'wrklst-plugin'), __('Enter your WrkLst API credentials to connect this WordPress website with your WrkLst account.', 'wrklst-plugin')],
            'wrklst_options_section2' => [__('Custom Post Types', 'wrklst-plugin'), __('Define which Custom Post Types should be created through this plugin.', 'wrklst-plugin')],
            'wrklst_options_section3' => [__('Biography Webhook Connection', 'wrklst-plugin'), __('Settings for connecting the WrkLst Biographies module with this WordPress website.', 'wrklst-plugin')],
            'wrklst_options_section4' => [__('Work Caption Settings', 'wrklst-plugin'), __('Settings for work captions and what they include.', 'wrklst-plugin')],
            'wrklst_options_section5' => [__('Image Settings', 'wrklst-plugin'), __('Choose the image format delivered by imgproxy for media library thumbnails and uploads.', 'wrklst-plugin')],
        ];
        foreach ($sections as $id => $section) {
            $text = $section[1];
            add_settings_section($id, $section[0], function () use ($id, $text) {
                echo esc_html($text);
                // The boxes below are ticked as a suggestion; a post type exists only once the settings were saved.
                if ('wrklst_options_section2' === $id && false === get_option(Options::NAME)) {
                    echo ' <strong>' . esc_html__('None is active yet: save the settings to create the ticked ones.', 'wrklst-plugin') . '</strong>';
                }
            }, self::PAGE);
        }

        // [field id, title, section, id of the input (the label's `for`), renderer]
        $fields = [
            ['account-id', __('Account ID', 'wrklst-plugin'), 'wrklst_options_section', 'account-id', [$this, 'field_account']],
            ['api-id', __('WrkLst API Key', 'wrklst-plugin'), 'wrklst_options_section', 'api-id', [$this, 'field_token']],
            ['cpt-artist', __('CPT Artist', 'wrklst-plugin'), 'wrklst_options_section2', 'cptartist', $this->checkbox('cptartist', 1)],
            ['cpt-exhibition', __('CPT Exhibition', 'wrklst-plugin'), 'wrklst_options_section2', 'cptexhibition', $this->checkbox('cptexhibition', 1)],
            ['cpt-artfair', __('CPT Art Fair', 'wrklst-plugin'), 'wrklst_options_section2', 'cptartfair', $this->checkbox('cptartfair', 1)],
            ['wlbiowebhook', __('Activate Bio Webhook Connection', 'wrklst-plugin'), 'wrklst_options_section3', 'wlbiowebhook', $this->checkbox('wlbiowebhook', 0)],
            ['musformatbio', __('Biography Format', 'wrklst-plugin'), 'wrklst_options_section3', 'musformatbio', $this->textarea('musformatbio', Options::BIO_TEMPLATE)],
            ['musformatnews', __('News Format', 'wrklst-plugin'), 'wrklst_options_section3', 'musformatnews', $this->textarea('musformatnews', Options::NEWS_TEMPLATE)],
            ['whapikey', __('Webhook Auth Token', 'wrklst-plugin'), 'wrklst_options_section3', 'whapikey', [$this, 'field_webhook']],
            ['workdcaptioninvnr', __('Include Inventory # in Caption', 'wrklst-plugin'), 'wrklst_options_section4', 'workdcaptioninvnr', $this->checkbox('workdcaptioninvnr', 1)],
            ['imageformat', __('Image Format', 'wrklst-plugin'), 'wrklst_options_section5', 'imageformat', [$this, 'field_image_format']],
        ];
        foreach ($fields as $field) {
            add_settings_field($field[0], $field[1], $field[4], self::PAGE, $field[2], ['label_for' => $field[3], 'class' => $field[0] . '-class']);
        }
    }

    /**
     * What is stored when the settings form is saved.
     *
     * @param mixed $input The posted `wrklst_options`.
     * @return array<string, mixed>
     */
    public function sanitize($input)
    {
        $input = is_array($input) ? $input : [];
        $options = Options::all();

        $options['api'] = isset($input['api']) ? sanitize_text_field($input['api']) : '';
        // The account is a wrklst.com subdomain label. Anything else would send the API key to a foreign host.
        $options['account'] = isset($input['account']) ? strtolower(preg_replace('/[^a-zA-Z0-9-]/', '', (string) $input['account'])) : '';

        foreach (['cptartist', 'cptexhibition', 'cptartfair', 'wlbiowebhook', 'workdcaptioninvnr'] as $key) {
            $options[$key] = empty($input[$key]) ? 0 : 1;
        }

        // The templates are HTML with Mustache tags, written by an administrator; what they render
        // goes through wp_kses_post() before it is saved as a biography (BiographyWebhook).
        $options['musformatbio'] = !empty($input['musformatbio']) ? (string) $input['musformatbio'] : Options::BIO_TEMPLATE;
        $options['musformatnews'] = !empty($input['musformatnews']) ? (string) $input['musformatnews'] : Options::NEWS_TEMPLATE;

        $options['whapikey'] = !empty($input['whapikey']) ? sanitize_text_field($input['whapikey']) : wp_generate_password(32, false);
        $options['imageformat'] = (isset($input['imageformat']) && in_array($input['imageformat'], Options::IMAGE_FORMATS, true)) ? $input['imageformat'] : 'jpg';

        return $options;
    }

    private function checkbox($key, $default)
    {
        return function () use ($key, $default) {
            printf(
                '<input type="checkbox" value="1" id="%1$s" name="%2$s[%1$s]"%3$s />',
                esc_attr($key),
                esc_attr(Options::NAME),
                checked((bool) Options::get($key, $default), true, false)
            );
        };
    }

    private function textarea($key, $default)
    {
        return function () use ($key, $default) {
            printf(
                '<textarea id="%1$s" name="%2$s[%1$s]" rows="12" cols="50">%3$s</textarea>',
                esc_attr($key),
                esc_attr(Options::NAME),
                esc_textarea(Options::get($key, $default))
            );
        };
    }

    public function field_account()
    {
        printf(
            '<input type="text" class="regular-text" id="account-id" name="%s[account]" value="%s" placeholder="%s" autocomplete="off" /><span>.wrklst.com</span>',
            esc_attr(Options::NAME),
            esc_attr(Options::get('account')),
            esc_attr__('Enter your account Id', 'wrklst-plugin')
        );
    }

    public function field_token()
    {
        $account = Options::get('account');
        $tokens_url = 'https://' . ($account ? $account : '[your account id]') . '.wrklst.com/settings/apitokens';

        printf(
            '<input type="password" class="regular-text" id="api-id" name="%s[api]" value="%s" placeholder="%s" autocomplete="off" />',
            esc_attr(Options::NAME),
            esc_attr(Options::get('api')),
            esc_attr__('Paste your WordPress plugin token', 'wrklst-plugin')
        );
        echo '<p class="description">'
            . 'Create a <strong>WordPress plugin</strong> token in WrkLst under Settings &rarr; API tokens'
            . ($account ? ': <a href="' . esc_url($tokens_url) . '" target="_blank" rel="noopener">' . esc_html($tokens_url) . '</a>' : ' (enter your Account ID above and save to get the link)')
            . '. A WordPress plugin token shows works and exhibitions only &mdash; no prices, nothing confidential.'
            . ' For the newsletter form (<code>[wrklst_newsletter]</code>), switch on <strong>Newsletter signup form</strong> when you create the token.'
            . '</p>';
    }

    public function field_webhook()
    {
        $account = Options::get('account');
        // Shown before it is stored: saving the form keeps the suggestion.
        $token = Options::get('whapikey') ?: wp_generate_password(32, false);
        $settings_url = 'https://' . ($account ? $account : '[your personal account slug]') . '.wrklst.com/settings/generalaccount';
        $listener_url = get_site_url() . '/?webhook-listener=wl-biography';

        printf(
            '<input type="text" class="regular-text" style="width: 100%%; max-width:580px;" id="whapikey" name="%s[whapikey]" value="%s" placeholder="%s" autocomplete="off" /><br /><br />',
            esc_attr(Options::NAME),
            esc_attr($token),
            esc_attr__('Define Bio Webhook Authentication Token', 'wrklst-plugin')
        );
        echo 'Please go to '
            . ($account ? '<a href="' . esc_url($settings_url) . '" target="_blank" rel="noopener">' . esc_html($settings_url) . '</a>' : esc_html($settings_url))
            . ' and then to "Webhook Sync". <br />'
            . 'Activate "Sync Biographies via Webhook with your webpage" and enter the following URL as well as your Bio Webhook Authentication Token:<br />'
            . esc_html($listener_url) . '<br /><br />'
            . '<a href="' . esc_url(admin_url('edit.php?post_type=wlbiography')) . '">Created Biography Content Pages</a><br /><br />'
            . 'Example shortcode to include Biography in WordPress: <strong>[wrklst_bio_content id=123]</strong> (id is the artist\'s id in WrkLst)<br /><br />';
    }

    public function field_image_format()
    {
        $current = Options::image_format();

        echo '<select id="imageformat" name="' . esc_attr(Options::NAME) . '[imageformat]">'
            . '<option value="jpg"' . selected($current, 'jpg', false) . '>JPEG</option>'
            . '<option value="webp"' . selected($current, 'webp', false) . '>WebP</option>'
            . '</select>';
    }
}
