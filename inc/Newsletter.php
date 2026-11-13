<?php
/**
 * @package WrkLstPlugin
 */

namespace WrkLst\Plugin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The newsletter signup form, `[wrklst_newsletter]`, for the newsletter a gallery sends with WrkLst.
 *
 * The form's words (labels, the consent wording, the messages) come from WrkLst in the page's
 * language. A signup goes browser → this site (REST) → WrkLst, with the WordPress plugin token
 * from the settings, so the token never reaches a browser. WrkLst then mails the visitor a
 * confirmation — a code to enter here, or a link — and only that confirmation subscribes them.
 *
 * Shortcode attributes: `lang` (default: the site's language), `names` = none | first | both.
 */
final class Newsletter
{
    const REST_NAMESPACE = 'wrklst/v1';

    /** Requests one visitor IP may make in 15 minutes, as WrkLst allows on its own signup page. */
    const IP_LIMIT = 30;

    private static $instances = 0;

    public function register()
    {
        add_shortcode('wrklst_newsletter', [$this, 'render_shortcode']);
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes()
    {
        // Public by design: these are the form's own endpoints for visitors who are not logged in.
        foreach (['signup' => 'handle_signup', 'code' => 'handle_code'] as $route => $method) {
            register_rest_route(self::REST_NAMESPACE, '/newsletter/' . $route, [
                'methods' => 'POST',
                'callback' => [$this, $method],
                'permission_callback' => '__return_true',
            ]);
        }
    }

    // ------------------------------------------------------------------ the form

    public function render_shortcode($atts)
    {
        $atts = shortcode_atts(['lang' => '', 'names' => 'none'], $atts, 'wrklst_newsletter');
        $form = $this->form($this->lang($atts['lang'] ? $atts['lang'] : determine_locale()));

        if (empty($form['available']) || !is_ssl()) {
            // Visitors see nothing; whoever runs the site sees why.
            if (!current_user_can('manage_options')) {
                return '';
            }
            $reason = !empty($form['available']) ? 'this page is not served over HTTPS' : (isset($form['reason']) ? $form['reason'] : 'unknown');

            return '<p class="wl-nl-unavailable">' . esc_html(sprintf(
                /* translators: %s: the reason, e.g. no_imprint */
                __('The WrkLst newsletter form is not shown: %s. Only administrators see this note.', 'wrklst-plugin'),
                $reason
            )) . '</p>';
        }

        wp_enqueue_script('wrklst-newsletter', WRKLST_PLUGIN_URL . 'assets/wrklst-newsletter.js', [], WRKLST_PLUGIN_VERSION, true);
        wp_enqueue_style('wrklst-newsletter', WRKLST_PLUGIN_URL . 'assets/wrklst-newsletter.css', [], WRKLST_PLUGIN_VERSION);

        $strings = $form['strings'];
        $uid = 'wl-nl-' . (++self::$instances);
        $config = [
            'signup' => rest_url(self::REST_NAMESPACE . '/newsletter/signup'),
            'code' => rest_url(self::REST_NAMESPACE . '/newsletter/code'),
            'lang' => $form['lang'],
            'hash' => $form['wording']['hash'],
            'strings' => $strings,
        ];
        $fields = ['email' => ['email', 'email', true]];
        if ('first' === $atts['names'] || 'both' === $atts['names']) {
            $fields['first_name'] = ['text', 'given-name', false];
        }
        if ('both' === $atts['names']) {
            $fields['last_name'] = ['text', 'family-name', false];
        }

        ob_start();
        ?>
        <div class="wl-nl" id="<?php echo esc_attr($uid); ?>" data-wl-nl="<?php echo esc_attr(wp_json_encode($config)); ?>">
            <form class="wl-nl-form" novalidate>
                <?php foreach ($fields as $name => $field) : ?>
                    <p class="wl-nl-field">
                        <label class="wl-nl-label" for="<?php echo esc_attr($uid . '-' . $name); ?>"><?php echo esc_html($strings[$name]); ?></label>
                        <input class="wl-nl-input" type="<?php echo esc_attr($field[0]); ?>" name="<?php echo esc_attr($name); ?>" id="<?php echo esc_attr($uid . '-' . $name); ?>" autocomplete="<?php echo esc_attr($field[1]); ?>" maxlength="190"<?php echo $field[2] ? ' required' : ''; ?>>
                    </p>
                <?php endforeach; ?>
                <?php if (!empty($form['topics'])) : ?>
                    <fieldset class="wl-nl-topics">
                        <legend class="wl-nl-label"><?php echo esc_html($strings['topics_legend']); ?></legend>
                        <?php foreach ($form['topics'] as $topic) : ?>
                            <label class="wl-nl-check"><input type="checkbox" name="topics" value="<?php echo esc_attr($topic['id']); ?>"<?php checked(!empty($topic['default'])); ?>> <?php echo esc_html($topic['name']); ?></label>
                        <?php endforeach; ?>
                        <p class="wl-nl-hint"><?php echo esc_html($strings['topics_hint']); ?></p>
                    </fieldset>
                <?php endif; ?>
                <?php // A field people do not see and bots fill in. ?>
                <p class="wl-nl-trap" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>
                <p class="wl-nl-wording" tabindex="-1"><?php echo esc_html($strings['agree'] . ' ' . $form['wording']['text']); ?></p>
                <p class="wl-nl-wording wl-nl-legal">
                    <?php if (!empty($form['privacy_url'])) : ?>
                        <?php echo esc_html($strings['privacy_short']); ?>
                        <a href="<?php echo esc_url($form['privacy_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($form['privacy_label']); ?></a>
                    <?php else : ?>
                        <?php echo esc_html($strings['privacy_wrklst']); ?>
                    <?php endif; ?>
                    <?php if (!empty($form['imprint_url'])) : ?>
                        · <a href="<?php echo esc_url($form['imprint_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($form['imprint_label']); ?></a>
                    <?php endif; ?>
                </p>
                <button class="wl-nl-button" type="submit"><?php echo esc_html($strings['subscribe']); ?></button>
                <p class="wl-nl-message" role="status" aria-live="polite"></p>
            </form>
            <?php if (!empty($form['page_url'])) : ?>
                <noscript><a href="<?php echo esc_url($form['page_url']); ?>"><?php echo esc_html($strings['subscribe']); ?></a></noscript>
            <?php endif; ?>
        </div>
        <?php

        return ob_get_clean();
    }

    /**
     * What the form says in `$lang`, from WrkLst — kept for 5 minutes, 1 minute while there is no form.
     *
     * @return array<string, mixed> `available` true with the form's words, or false with a `reason`.
     */
    private function form($lang)
    {
        $key = 'wrklst_nl_form_' . $lang;
        $form = get_transient($key);
        if (is_array($form)) {
            return $form;
        }

        $response = ApiClient::get('newsletter/signup-form', ['lang' => $lang]);
        if (is_wp_error($response)) {
            $form = ['available' => false, 'reason' => $response->get_error_message()];
        } elseif (200 === $response[0] && isset($response[1]['available'])) {
            $form = $response[1];
        } elseif (403 === $response[0] && isset($response[1]['code']) && 'no_newsletter_signup' === $response[1]['code']) {
            $form = ['available' => false, 'reason' => 'the API key may not take newsletter signups — in WrkLst, create a WordPress plugin token with "Newsletter signup form" switched on (Settings → API tokens) and paste it under WrkLst → Settings'];
        } elseif (404 === $response[0]) {
            $form = ['available' => false, 'reason' => 'the WrkLst account has no newsletter'];
        } else {
            $form = ['available' => false, 'reason' => 'WrkLst answered ' . $response[0] . ' — is the API key a WordPress plugin token?'];
        }
        set_transient($key, $form, empty($form['available']) ? MINUTE_IN_SECONDS : 5 * MINUTE_IN_SECONDS);

        return $form;
    }

    /** `de_DE` → `de`. WrkLst falls back to English for a language it does not speak. */
    private function lang($locale)
    {
        $lang = strtolower(substr(preg_replace('/[^A-Za-z]/', '', (string) $locale), 0, 2));

        return $lang ? $lang : 'en';
    }

    // ------------------------------------------------------------------ the form's endpoints

    public function handle_signup(\WP_REST_Request $request)
    {
        $refused = $this->refused($request);
        if ($refused) {
            return $refused;
        }

        // The answer a real signup gets, so a bot learns nothing; nothing is sent to WrkLst.
        if ('' !== trim((string) $request['website'])) {
            return new \WP_REST_Response(['status' => 'check_inbox', 'ref' => null, 'masked_email' => '']);
        }

        $email = sanitize_email((string) $request['email']);
        if (!is_email($email)) {
            return $this->error(422, 'invalid');
        }

        $response = ApiClient::post('newsletter/signups', [
            'email' => $email,
            'first_name' => $this->text($request['first_name'], 190),
            'last_name' => $this->text($request['last_name'], 190),
            'topics' => array_values(array_filter(array_map('sanitize_text_field', array_filter((array) $request['topics'], 'is_string')))),
            'lang' => $this->text($request['lang'], 10),
            'text_hash' => (string) $this->text($request['text_hash'], 64),
            'consent' => $this->consent($request),
        ]);
        if (is_wp_error($response)) {
            return $this->error(502, 'failed');
        }
        list($status, $data) = $response;
        $data = is_array($data) ? $data : [];

        if (202 === $status && isset($data['status'])) {
            return new \WP_REST_Response([
                'status' => $data['status'],
                'ref' => isset($data['ref']) ? $data['ref'] : null,
                'masked_email' => isset($data['masked_email']) ? $data['masked_email'] : '',
            ]);
        }
        if (409 === $status && isset($data['wording']['text'], $data['wording']['hash'])) {
            // The page showed an older text: the form shows the new one and the visitor submits again.
            delete_transient('wrklst_nl_form_' . $this->lang($request['lang']));

            return $this->error(409, 'wording_changed', ['wording' => ['text' => $data['wording']['text'], 'hash' => $data['wording']['hash']]]);
        }
        if (429 === $status) {
            return $this->error(429, 'too_many');
        }
        if (422 === $status) {
            // WrkLst names the field, in the form's language where it has the words.
            $errors = isset($data['errors']) && is_array($data['errors']) ? $data['errors'] : [];
            $first = $errors ? reset($errors) : null;

            return $this->error(422, 'invalid', ['message' => is_array($first) && isset($first[0]) && is_string($first[0]) ? $first[0] : null]);
        }

        return $this->error(502, 'failed');
    }

    public function handle_code(\WP_REST_Request $request)
    {
        $refused = $this->refused($request);
        if ($refused) {
            return $refused;
        }

        $ref = (string) $request['ref'];
        $code = preg_replace('/\s+/', '', (string) $request['code']);
        if (!preg_match('/^[A-Za-z0-9._-]{1,200}$/', $ref) || '' === $code || strlen($code) > 20) {
            return $this->error(422, 'invalid');
        }

        $response = ApiClient::post('newsletter/signups/' . $ref . '/code', ['code' => $code, 'consent' => $this->consent($request)]);
        if (is_wp_error($response)) {
            return $this->error(502, 'failed');
        }
        list($status, $data) = $response;

        if (404 === $status) {
            return new \WP_REST_Response(['status' => 'dead']);
        }
        if (429 === $status) {
            return $this->error(429, 'too_many');
        }
        if (200 !== $status || !isset($data['status'])) {
            return $this->error(502, 'failed');
        }

        // WrkLst also answers with the reader's preference link. It is a long-lived personal link
        // and stays out of the page; the reader has it in every newsletter's footer.
        $answer = ['status' => $data['status']];
        if (isset($data['tries_left'])) {
            $answer['tries_left'] = (int) $data['tries_left'];
        }

        return new \WP_REST_Response($answer);
    }

    /** Why this request is not taken at all — another website's page, or too many from one address — or null. */
    private function refused(\WP_REST_Request $request)
    {
        // A browser names the page's origin on a cross-site POST: only this site's own form may post here.
        $origin = $request->get_header('origin');
        if ($origin && wp_parse_url($origin, PHP_URL_HOST) !== wp_parse_url(home_url(), PHP_URL_HOST)) {
            return $this->error(403, 'forbidden');
        }

        // ponytail: a counter per IP in a transient, renewed with every request. Behind a proxy that
        // hides the visitor's address all visitors share it — give the real one through the filter below.
        $key = 'wrklst_nl_ip_' . md5((string) $this->ip());
        $count = (int) get_transient($key);
        if ($count >= self::IP_LIMIT) {
            return $this->error(429, 'too_many');
        }
        set_transient($key, $count + 1, 15 * MINUTE_IN_SECONDS);

        return null;
    }

    /**
     * What WrkLst's consent trail records beside the signup: the visitor's IP address and browser,
     * and the page the form is on — as this site saw them, null where it does not know.
     *
     * @return array{ip: ?string, user_agent: ?string, page: ?string}
     */
    private function consent(\WP_REST_Request $request)
    {
        // The page without its query, and only a page of this site.
        $page = strtok(esc_url_raw((string) $request['page']), '?#');
        if (!$page || wp_parse_url($page, PHP_URL_HOST) !== wp_parse_url(home_url(), PHP_URL_HOST)) {
            $page = null;
        }

        return [
            'ip' => $this->ip(),
            'user_agent' => $this->text($request->get_header('user_agent'), 500),
            'page' => $page ? substr($page, 0, 500) : null,
        ];
    }

    /** @return string|null */
    private function ip()
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validated as an IP address below.
        $ip = isset($_SERVER['REMOTE_ADDR']) ? wp_unslash($_SERVER['REMOTE_ADDR']) : '';
        /**
         * The visitor's IP address. A site behind a proxy or CDN returns the forwarded address here.
         *
         * @param string $ip REMOTE_ADDR.
         */
        $ip = apply_filters('wrklst_newsletter_client_ip', $ip);

        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }

    /** @return string|null A trimmed plain text of at most `$max` characters, null when empty. */
    private function text($value, $max)
    {
        $value = is_string($value) ? substr(sanitize_text_field($value), 0, $max) : '';

        return '' === $value ? null : $value;
    }

    /** @param array<string, mixed> $extra */
    private function error($status, $code, array $extra = [])
    {
        return new \WP_REST_Response(['error' => $code] + $extra, $status);
    }
}
