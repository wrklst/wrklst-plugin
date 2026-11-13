<?php
/**
 * @package WrkLstPlugin
 */

namespace WrkLst\Plugin;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WrkLst's WordPress-integration endpoints (`https://{account}.wrklst.com/ext/api/wordpress/…`),
 * called with the account and token from the settings.
 */
final class ApiClient
{
    /**
     * @param string               $path  Below `/ext/api/wordpress/`, e.g. `exhibitions/12`.
     * @param array<string, mixed> $query Query arguments, unencoded.
     * @return array{0: int, 1: mixed}|\WP_Error HTTP status and decoded JSON body.
     */
    public static function get($path, array $query = [])
    {
        return self::request('GET', $path, $query);
    }

    /**
     * @param string               $path Below `/ext/api/wordpress/`.
     * @param array<string, mixed> $body Sent as JSON.
     * @return array{0: int, 1: mixed}|\WP_Error HTTP status and decoded JSON body.
     */
    public static function post($path, array $body)
    {
        return self::request('POST', $path, [], $body);
    }

    private static function request($method, $path, array $query, $body = null)
    {
        $token = Options::get('api');
        $account = Options::get('account');
        if (empty($token) || empty($account)) {
            return new \WP_Error('wrklst_not_configured', __('API settings not configured', 'wrklst-plugin'));
        }

        // Subdomain label only, so the token can never be sent to a foreign host.
        $account = preg_replace('/[^a-zA-Z0-9-]/', '', $account);
        // add_query_arg() does not encode values, so encode them here.
        $url = add_query_arg(array_map('rawurlencode', $query), 'https://' . $account . '.wrklst.com/ext/api/wordpress/' . ltrim($path, '/'));

        // The token travels in the header, never the query string, so it stays out of access logs and caches.
        $args = [
            'method' => $method,
            'headers' => ['Authorization' => 'Bearer ' . sanitize_text_field($token), 'Accept' => 'application/json'],
            'timeout' => 30,
        ];
        if (null !== $body) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return $response;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return new \WP_Error('wrklst_invalid_response', __('Invalid API response', 'wrklst-plugin'));
        }

        return [(int) wp_remote_retrieve_response_code($response), $data];
    }
}
