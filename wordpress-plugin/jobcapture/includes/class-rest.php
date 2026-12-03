<?php
/**
 * The authed receiver for the Job Capture control plane. Registers the SAME `jobcapture/v1/job` +
 * `/job/delete` contract the companion plugin exposes, so the control plane's push works against a
 * standalone site with no change. Auth is a standard WordPress Application Password (Basic auth); the route
 * authorizes via {@see ServiceUser::can_manage()} (the `jc_manage_jobs` service cap, or `edit_posts`).
 *
 * @package JobCapture\Plugin
 */

namespace JobCapture\Plugin;

use WP_REST_Request;
use WP_REST_Response;

if (! defined('ABSPATH')) {
    exit;
}

final class Rest
{
    private const NS = 'jobcapture/v1';

    public function register(): void
    {
        $auth = [$this, 'can_manage'];

        register_rest_route(self::NS, '/job', [
            'methods' => 'POST',
            'callback' => [$this, 'job'],
            'permission_callback' => $auth,
        ]);

        register_rest_route(self::NS, '/job/delete', [
            'methods' => 'POST',
            'callback' => [$this, 'delete_job'],
            'permission_callback' => $auth,
        ]);

        // The control plane's connect-and-verify ping — the SAME route the Job Capture plugin serves, gated
        // on the same service capability, so a site running only JobCapture connects without the companion.
        register_rest_route(self::NS, '/status', [
            'methods' => 'GET',
            'callback' => [$this, 'status'],
            'permission_callback' => $auth,
        ]);

        // Public, read-only: did the Authorization header reach WordPress? Lets the control plane tell "the
        // header is stripped in transit (Cloudflare / nginx / FastCGI)" from "the Application Password is
        // wrong" instead of one ambiguous 401. No more of an auth oracle than WP's own Basic-auth 401/200.
        register_rest_route(self::NS, '/auth-check', [
            'methods' => 'GET',
            'callback' => [$this, 'auth_check'],
            'permission_callback' => '__return_true',
        ]);
    }

    /** What this site is running — enough for the control plane to confirm the connection and the plugin. */
    public function status(): WP_REST_Response
    {
        return new WP_REST_Response([
            'ok' => true,
            'plugin' => 'jobcapture',
            'plugin_version' => JOBCAPTURE_VERSION,
            'standalone' => ! Plugin::companion_active(),
            'companion_active' => Plugin::companion_active(),
            'wp_version' => get_bloginfo('version'),
            'php_version' => PHP_VERSION,
            'site_url' => home_url('/'),
            'is_ssl' => is_ssl(),
            'application_passwords_available' => function_exists('wp_is_application_passwords_available')
                ? wp_is_application_passwords_available()
                : null,
        ], 200);
    }

    /** The auth-arrival diagnostic the control plane reads on a 401 (same keys as the companion's). */
    public function auth_check(): WP_REST_Response
    {
        $header = '';
        if (function_exists('getallheaders')) {
            foreach ((array) getallheaders() as $name => $value) {
                if (strtolower((string) $name) === 'authorization') {
                    $header = (string) $value;
                }
            }
        }
        if ($header === '' && isset($_SERVER['HTTP_AUTHORIZATION'])) {
            $header = (string) $_SERVER['HTTP_AUTHORIZATION'];
        }
        if ($header === '' && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $header = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        $scheme = $header !== '' ? strtolower((string) strtok($header, ' ')) : null;
        $username = null;
        if ($scheme === 'basic') {
            $decoded = base64_decode(trim((string) substr($header, 6)), true);
            $username = is_string($decoded) && str_contains($decoded, ':') ? strstr($decoded, ':', true) : null;
        }

        $response = new WP_REST_Response([
            'authorization_received' => $header !== '',
            'scheme' => $scheme,
            'username' => $username,
            'application_passwords_available' => function_exists('wp_is_application_passwords_available')
                ? wp_is_application_passwords_available()
                : null,
            'is_ssl' => is_ssl(),
            'plugin' => 'jobcapture',
            'plugin_version' => JOBCAPTURE_VERSION,
        ], 200);
        $response->header('Cache-Control', 'no-store');

        return $response;
    }

    public function can_manage(): bool
    {
        return ServiceUser::can_manage();
    }

    public function job(WP_REST_Request $request): WP_REST_Response
    {
        $result = ( new JobStore() )->upsert((array) $request->get_json_params());

        return new WP_REST_Response($result, ($result['status'] ?? '') === 'error' ? 422 : 200);
    }

    public function delete_job(WP_REST_Request $request): WP_REST_Response
    {
        $params = (array) $request->get_json_params();
        $result = ( new JobStore() )->delete((string) ($params['job_id'] ?? ''));

        if (! empty($result['deleted'])) {
            $status = 200;
        } elseif (($result['error'] ?? '') === 'job_id required') {
            $status = 422;
        } else {
            $status = 500;
        }

        return new WP_REST_Response($result, $status);
    }
}
