<?php
/**
 * Checks of the [wrklst_newsletter] form and its endpoints: wp eval-file tests/newsletter.php
 *
 * WrkLst is mocked — what is checked is what this site sends to it and what it passes on to the
 * browser. The requests and answers are those of wrklst-app's NewsletterSignupController, whose
 * own tests (ExtApiV1NewsletterSignupTest) cover the other side. Run it in a throwaway WordPress.
 */

if (!defined('ABSPATH')) {
    exit;
}

$failed = [];
$checks = 0;
$check = function ($ok, $label) use (&$failed, &$checks) {
    $checks++;
    if (!$ok) {
        $failed[] = $label;
    }
};

$requests = [];
$answers = [];
add_filter('pre_http_request', function ($pre, $args, $url) use (&$requests, &$answers) {
    if (false === strpos($url, '.wrklst.com/')) {
        return new WP_Error('blocked', 'Nothing leaves the machine in this test.');   // update checks and the like
    }
    $requests[] = ['method' => $args['method'], 'url' => $url, 'headers' => $args['headers'], 'body' => isset($args['body']) ? json_decode((string) $args['body'], true) : null];
    $answer = array_shift($answers);
    if (null === $answer) {
        return new WP_Error('unexpected', 'A request the test did not expect.');
    }
    if ($answer instanceof WP_Error) {
        return $answer;
    }

    return ['headers' => [], 'body' => wp_json_encode($answer[1]), 'response' => ['code' => $answer[0], 'message' => ''], 'cookies' => []];
}, 10, 3);

$form = [
    'available' => true, 'lang' => 'de', 'account' => 'Galerie <Brandt>', 'mode' => 'topic', 'confirmation' => 'code',
    'topics' => [['id' => 'tpc1', 'name' => 'Exhibitions & <fairs>', 'default' => true], ['id' => 'tpc2', 'name' => 'Editions', 'default' => false]],
    'wording' => ['text' => 'I want news. <script>alert(1)</script>', 'hash' => 'hash-1'],
    'privacy_url' => 'https://gallery.example/privacy', 'imprint_url' => 'https://gallery.example/imprint', 'privacy_label' => 'Privacy', 'imprint_label' => 'Imprint',
    'page_url' => 'https://nl.example/nl/s/1.tpc1',
    'strings' => array_fill_keys([
        'signup_title', 'signup_intro', 'email', 'first_name', 'last_name', 'topics_legend', 'topics_hint', 'agree', 'subscribe', 'privacy_short', 'privacy_wrklst',
        'errors', 'too_many', 'check_failed', 'choose_topic', 'inbox_title', 'inbox_text', 'subscribed_title', 'subscribed_text', 'code_title', 'code_text', 'code_label',
        'code_submit', 'code_resend', 'code_link_hint', 'code_wrong', 'code_dead', 'code_resent', 'code_resend_limit', 'wording_changed',
    ], 'S') + ['x' => 1],
];
$form['strings']['agree'] = 'By subscribing you agree:';

$reset = function ($ip = '203.0.113.9') use (&$requests, &$answers) {
    global $wpdb;
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '%wrklst_nl_%'");
    wp_cache_flush();
    $requests = [];
    $answers = [];
    $_SERVER['REMOTE_ADDR'] = $ip;
    $_SERVER['HTTPS'] = 'on';
};
$call = function ($route, array $body, array $headers = []) {
    $request = new WP_REST_Request('POST', '/wrklst/v1/newsletter/' . $route);
    $request->set_header('Content-Type', 'application/json');
    $request->set_header('User-Agent', 'Visitor/1 <b>');
    foreach ($headers as $name => $value) {
        $request->set_header($name, $value);
    }
    $request->set_body(wp_json_encode($body));
    $response = rest_get_server()->dispatch($request);

    return [$response->get_status(), $response->get_data()];
};
$admin = get_users(['role' => 'administrator', 'number' => 1])[0]->ID;
$saved = get_option('wrklst_options');
$home = home_url();
$signup = ['email' => ' Ada@Example.org ', 'first_name' => ' Ada <i>L</i> ', 'last_name' => '', 'topics' => ['tpc1', 5, ''], 'lang' => 'de', 'text_hash' => 'hash-1', 'website' => '', 'page' => $home . '/news/?utm=1#form'];

// ---- not configured: nothing for visitors, the reason for an administrator, nothing sent
$reset();
update_option('wrklst_options', ['api' => '', 'account' => '']);
wp_set_current_user(0);
$check('' === do_shortcode('[wrklst_newsletter]'), 'not configured: a visitor sees nothing');
wp_set_current_user($admin);
$check(false !== strpos(do_shortcode('[wrklst_newsletter]'), 'API settings not configured'), 'not configured: an administrator sees why');
$check([] === $requests, 'not configured: WrkLst is not asked');
list($status) = $call('signup', $signup);
$check(502 === $status, 'not configured: a signup fails as a 502');

update_option('wrklst_options', ['api' => 'tok-0123456789012345678901234567890123456789', 'account' => 'brandt']);
wp_set_current_user(0);

// ---- the form
$reset();
$answers = [[200, $form]];
$html = do_shortcode('[wrklst_newsletter lang="de_DE"]');
$check('GET' === $requests[0]['method'] && 'https://brandt.wrklst.com/ext/api/wordpress/newsletter/signup-form?lang=de' === $requests[0]['url'], 'form: asked from the WordPress door, in the language');
$check('Bearer tok-0123456789012345678901234567890123456789' === $requests[0]['headers']['Authorization'], 'form: the token travels in the header');
$check(false === strpos($html, 'tok-0123'), 'form: the token is not in the page');
$check(false !== strpos($html, 'type="email"') && false !== strpos($html, 'name="website"'), 'form: email field and honeypot');
$check(false === strpos($html, 'name="first_name"'), 'form: no name fields unless asked for');
$check(false !== strpos($html, 'By subscribing you agree: I want news. &lt;script&gt;'), 'form: the wording is shown, escaped');
$check(false === strpos($html, '<script>alert'), 'form: no markup from WrkLst reaches the page');
$check(false !== strpos($html, 'value="tpc1" checked') && false !== strpos($html, 'value="tpc2">') && false !== strpos($html, 'Exhibitions &amp; &lt;fairs&gt;'), 'form: topics, the default ticked');
$check(false !== strpos($html, 'href="https://gallery.example/privacy"') && false !== strpos($html, 'href="https://gallery.example/imprint"'), 'form: legal links');
preg_match('/data-wl-nl="([^"]+)"/', $html, $found);
$config = json_decode(html_entity_decode($found[1], ENT_QUOTES), true);
$check('hash-1' === $config['hash'] && 'de' === $config['lang'] && rest_url('wrklst/v1/newsletter/signup') === $config['signup'] && rest_url('wrklst/v1/newsletter/code') === $config['code'], 'form: the script gets hash, language and endpoints');
$check(wp_script_is('wrklst-newsletter', 'enqueued') && wp_style_is('wrklst-newsletter', 'enqueued'), 'form: script and style are enqueued with it');

$html = do_shortcode('[wrklst_newsletter lang="de" names="both"]');
$check(1 === count($requests), 'form: kept for the next page view, WrkLst is not asked again');
$check(false !== strpos($html, 'name="first_name"') && false !== strpos($html, 'name="last_name"') && false !== strpos($html, 'id="wl-nl-2-email"'), 'form: names on request, a second form has its own ids');

unset($_SERVER['HTTPS']);
$check('' === do_shortcode('[wrklst_newsletter lang="de"]'), 'form: not on a page without HTTPS');
$_SERVER['HTTPS'] = 'on';

$reset();
$answers = [[200, ['available' => false, 'reason' => 'no_imprint', 'lang' => 'en']], [404, ['error' => 404]], [403, ['error' => 403, 'code' => 'no_newsletter_signup', 'message' => 'x']]];
$check('' === do_shortcode('[wrklst_newsletter lang="en"]'), 'unavailable: a visitor sees nothing');
wp_set_current_user($admin);
$check(false !== strpos(do_shortcode('[wrklst_newsletter lang="en"]'), 'no_imprint'), 'unavailable: an administrator sees the reason');
$check(false !== strpos(do_shortcode('[wrklst_newsletter lang="fr"]'), 'no newsletter'), 'no newsletter in the account: said so');
$check(false !== strpos(do_shortcode('[wrklst_newsletter lang="it"]'), 'Newsletter signup form'), 'a plugin token made without the newsletter form: said so, with what to do');
wp_set_current_user(0);
$check('' === do_shortcode('[wrklst_newsletter lang="it"]'), 'a plugin token made without the newsletter form: a visitor sees nothing');

// ---- a signup
$reset();
$answers = [[202, ['status' => 'code_sent', 'ref' => '7.abcdefghijklmnopqrst.sig', 'masked_email' => 'a***@example.org']]];
list($status, $data) = $call('signup', $signup, ['Origin' => $home]);
$check(200 === $status && ['status' => 'code_sent', 'ref' => '7.abcdefghijklmnopqrst.sig', 'masked_email' => 'a***@example.org'] === $data, 'signup: the answer is passed on');
$sent = $requests[0];
$check('POST' === $sent['method'] && 'https://brandt.wrklst.com/ext/api/wordpress/newsletter/signups' === $sent['url'], 'signup: posted to the WordPress door');
$check('Bearer tok-0123456789012345678901234567890123456789' === $sent['headers']['Authorization'] && 'application/json' === $sent['headers']['Content-Type'], 'signup: token in the header, JSON body');
$check([
    'email' => 'Ada@Example.org', 'first_name' => 'Ada L', 'last_name' => null, 'topics' => ['tpc1'], 'lang' => 'de', 'text_hash' => 'hash-1',
    'consent' => ['ip' => '203.0.113.9', 'user_agent' => 'Visitor/1', 'page' => preg_replace('/^http:/', 'http:', $home) . '/news/'],
] === $sent['body'], 'signup: the body WrkLst validates — cleaned fields, the visitor\'s IP and browser, the page without its query: ' . wp_json_encode($sent['body']));

$reset();
list($status, $data) = $call('signup', ['website' => 'http://spam.example'] + $signup);
$check(200 === $status && 'check_inbox' === $data['status'] && [] === $requests, 'honeypot: answered like a signup, nothing sent');

$reset();
list($status, $data) = $call('signup', ['email' => 'not-an-address'] + $signup);
$check(422 === $status && 'invalid' === $data['error'] && [] === $requests, 'a bad address: 422, nothing sent');

$reset();
list($status) = $call('signup', $signup, ['Origin' => 'https://evil.example']);
$check(403 === $status && [] === $requests, 'another website\'s page: 403, nothing sent');
list($status) = $call('code', ['ref' => '7.a.b', 'code' => '123456'], ['Origin' => 'https://evil.example']);
$check(403 === $status && [] === $requests, 'another website\'s page: the code step too');

$reset();
$answers = [[202, ['status' => 'check_inbox', 'ref' => null, 'masked_email' => 'a***@example.org']]];
list($status, $data) = $call('signup', ['page' => 'https://evil.example/page', 'topics' => 'tpc1'] + $signup);
$check(200 === $status && 'check_inbox' === $data['status'] && null === $data['ref'], 'link mode: check your inbox');
$check(null === $requests[0]['body']['consent']['page'] && ['tpc1'] === $requests[0]['body']['topics'], 'a page that is not this site\'s is not reported');

$reset();
set_transient('wrklst_nl_form_de', $form, 300);
$answers = [[409, ['error' => 409, 'code' => 'wording_changed', 'wording' => ['text' => 'New text', 'hash' => 'hash-2']]]];
list($status, $data) = $call('signup', $signup);
$check(409 === $status && ['error' => 'wording_changed', 'wording' => ['text' => 'New text', 'hash' => 'hash-2']] === $data, 'changed wording: the new text reaches the form');
$check(false === get_transient('wrklst_nl_form_de'), 'changed wording: the kept form is dropped');

$reset();
$answers = [
    [422, ['error' => 422, 'message' => 'x', 'errors' => ['email' => ['Use another address.']]]],
    [422, ['error' => 422, 'code' => 'not_https', 'errors' => ['consent.page' => ['Only pages served over HTTPS.']]]],
    [429, ['error' => 429, 'code' => 'too_many']],
    new WP_Error('http_request_failed', 'timeout'),
    [500, ['message' => 'Server Error']],
    [403, ['error' => 403, 'message' => 'This is not a WordPress plugin token.']],
];
list($status, $data) = $call('signup', $signup);
$check(422 === $status && 'Use another address.' === $data['message'], 'WrkLst refuses the address: its message is passed on');
list($status, $data) = $call('signup', $signup);
$check(422 === $status && 'invalid' === $data['error'], 'not https: a 422');
list($status, $data) = $call('signup', $signup);
$check(429 === $status && 'too_many' === $data['error'], 'too many: a 429');
foreach (['WrkLst unreachable', 'WrkLst fails', 'a token that is no WordPress token'] as $case) {
    list($status, $data) = $call('signup', $signup);
    $check(502 === $status && ['error' => 'failed'] === $data, $case . ': a 502 that says nothing more');
}

// ---- the code
$reset();
$answers = [
    [200, ['status' => 'confirmed', 'preferences' => 'https://nl.example/nl/p/7.secret']],
    [200, ['status' => 'wrong', 'tries_left' => 4]],
    [200, ['status' => 'dead']],
    [404, ['error' => 404, 'message' => 'Signup not found.']],
];
list($status, $data) = $call('code', ['ref' => '7.abcdefghijklmnopqrst.s-i_g', 'code' => ' 123 456 ', 'page' => $home . '/news/']);
$check(200 === $status && ['status' => 'confirmed'] === $data, 'code: confirmed, and the preference link stays on the server');
$check('https://brandt.wrklst.com/ext/api/wordpress/newsletter/signups/7.abcdefghijklmnopqrst.s-i_g/code' === $requests[0]['url'], 'code: posted for its ref');
$check(['code' => '123456', 'consent' => ['ip' => '203.0.113.9', 'user_agent' => 'Visitor/1', 'page' => $home . '/news/']] === $requests[0]['body'], 'code: without spaces, with the visitor\'s details');
list($status, $data) = $call('code', ['ref' => '7.a.b', 'code' => '000000']);
$check(['status' => 'wrong', 'tries_left' => 4] === $data, 'code: wrong, tries left');
list(, $data) = $call('code', ['ref' => '7.a.b', 'code' => '000000']);
$check(['status' => 'dead'] === $data, 'code: dead');
list($status, $data) = $call('code', ['ref' => '7.a.b', 'code' => '000000']);
$check(200 === $status && ['status' => 'dead'] === $data, 'code: an unknown ref is a dead code');
$sent_before = count($requests);
foreach ([['ref' => '../../v1/contacts', 'code' => '1'], ['ref' => '7.a.b', 'code' => ''], ['ref' => '', 'code' => '1'], ['ref' => '7.a.b', 'code' => str_repeat('1', 21)]] as $bad) {
    list($status) = $call('code', $bad);
    $check(422 === $status, 'code: refused before WrkLst is asked — ' . wp_json_encode($bad));
}
$check(count($requests) === $sent_before, 'code: a bad ref or code sends nothing');

// ---- limits and the IP
$reset('198.51.100.7');
for ($i = 0; $i < 30; $i++) {
    list($status) = $call('signup', ['website' => 'x'] + $signup);
}
$check(200 === $status, 'limit: 30 requests of one IP in 15 minutes are taken');
list($status, $data) = $call('signup', $signup);
$check(429 === $status && 'too_many' === $data['error'] && [] === $requests, 'limit: the 31st is a 429, nothing sent');
list($status) = $call('code', ['ref' => '7.a.b', 'code' => '1']);
$check(429 === $status, 'limit: the code step counts with it');
$_SERVER['REMOTE_ADDR'] = '198.51.100.8';
$answers = [[202, ['status' => 'check_inbox', 'ref' => null, 'masked_email' => '']]];
list($status) = $call('signup', $signup);
$check(200 === $status, 'limit: another IP is not held up');

$reset('10.0.0.1');
add_filter('wrklst_newsletter_client_ip', function () {
    return '2001:db8::1';
});
$answers = [[202, ['status' => 'check_inbox', 'ref' => null, 'masked_email' => '']]];
$call('signup', $signup);
$check('2001:db8::1' === $requests[0]['body']['consent']['ip'], 'a site behind a proxy names the visitor\'s address through the filter');
remove_all_filters('wrklst_newsletter_client_ip');
add_filter('wrklst_newsletter_client_ip', function () {
    return 'not an ip';
});
$answers = [[202, ['status' => 'check_inbox', 'ref' => null, 'masked_email' => '']]];
$call('signup', $signup);
$check(null === $requests[1]['body']['consent']['ip'], 'an address that is none is reported as unknown');

// ---- clean up
$reset();
if (false === $saved) {
    delete_option('wrklst_options');
} else {
    update_option('wrklst_options', $saved);
}

if ($failed) {
    echo "newsletter: FAILED\n - " . implode("\n - ", $failed) . "\n";
    exit(1);
}
echo "newsletter: {$checks} checks ok\n";
