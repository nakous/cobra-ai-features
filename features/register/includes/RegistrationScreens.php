<?php

namespace CobraAI\Features\Register;

/**
 * « Check your inbox » screen after a registration, and logout links whose token is no longer valid.
 */
class RegistrationScreens
{
    const TRANSIENT = 'cobra_reg_';

    private $feature;

    public function __construct($feature)
    {
        $this->feature = $feature;
    }

    public function hooks(): void
    {
        add_action('template_redirect', [$this, 'handle_resend'], 5);
        add_action('login_form_logout', [$this, 'handle_stale_logout']);
    }

    /* ---------- After the registration ---------- */

    /**
     * Where the visitor goes once the account is created: the page chosen in the settings, or the
     * « check your inbox » screen of the registration page.
     */
    public function after_register_url(int $user_id, string $register_url): string
    {
        $settings = $this->feature->get_settings();
        $choice = $settings['redirects']['after_register'] ?? '';

        if (is_numeric($choice) && (int) $choice > 0) {
            $choice = (string) get_permalink((int) $choice);
        }
        if ((string) $choice !== '') {
            return (string) $choice;
        }

        $key = wp_generate_password(24, false);
        set_transient(self::TRANSIENT . $key, $user_id, HOUR_IN_SECONDS);

        return add_query_arg('cobra_registered', $key, $register_url);
    }

    /** @return string The screen, or an empty string when the key of the address bar is unknown. */
    public function check_inbox_screen(string $login_url): string
    {
        $key = isset($_GET['cobra_registered']) ? sanitize_text_field(wp_unslash($_GET['cobra_registered'])) : '';
        $user = $key !== '' ? get_user_by('id', (int) get_transient(self::TRANSIENT . $key)) : false;
        if (!$user) {
            return '';
        }

        $address = EmailVerification::mask_email($user->user_email);
        $status = isset($_GET['sent']) ? sanitize_key($_GET['sent']) : '';
        $status = in_array($status, ['sent', 'wait'], true) ? $status : '';
        $message = $status === 'wait' ? EmailVerification::send_refusal($user->ID) : '';
        if ($status === 'wait' && $message === '') {
            $status = '';
        }

        ob_start();
        include $this->feature->get_path() . 'views/forms/check-inbox.php';
        return (string) ob_get_clean();
    }

    /** « Send the email again » button of the screen, for a visitor who is not signed in. */
    public function handle_resend(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_POST['cobra_resend_confirmation'])) {
            return;
        }
        $key = sanitize_text_field(wp_unslash($_POST['cobra_resend_confirmation']));
        $nonce = sanitize_text_field(wp_unslash($_POST['_resend_nonce'] ?? ''));
        $user_id = (int) get_transient(self::TRANSIENT . $key);

        if (!$user_id || !wp_verify_nonce($nonce, 'cobra_resend_confirmation')) {
            return;
        }

        $status = 'wait';
        if (EmailVerification::is_unverified($user_id) && EmailVerification::send_refusal($user_id) === '') {
            if ($this->feature->registration->send_new_confirmation($user_id)) {
                EmailVerification::record_send($user_id);
                $status = 'sent';
            }
        }

        wp_safe_redirect(add_query_arg(
            ['cobra_registered' => rawurlencode($key), 'sent' => $status],
            remove_query_arg(['cobra_registered', 'sent'])
        ));
        exit;
    }

    /* ---------- Logout ---------- */

    /**
     * A logout link kept from an older page has no valid token any more: WordPress then shows its own
     * « Do you really want to log out? » screen. A click coming from this site logs out; any other
     * request is sent to a page of the site, without logging out.
     */
    public function handle_stale_logout(): void
    {
        $nonce = isset($_REQUEST['_wpnonce']) ? sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])) : '';
        if (wp_verify_nonce($nonce, 'log-out') || !apply_filters('cobra_register_replace_logout_screen', true)) {
            return;
        }

        $requested = isset($_REQUEST['redirect_to']) ? esc_url_raw(wp_unslash($_REQUEST['redirect_to'])) : '';
        $target = wp_validate_redirect($requested, home_url('/'));

        if (is_user_logged_in()) {
            $host = function ($url) {
                return preg_replace('/^www\./', '', strtolower((string) wp_parse_url((string) $url, PHP_URL_HOST)));
            };
            $referer = wp_get_raw_referer();

            if ($referer && $host($referer) === $host(home_url())) {
                wp_logout();
            } else {
                $settings = $this->feature->get_settings();
                $account = !empty($settings['pages']['account']) ? get_permalink($settings['pages']['account']) : '';
                $target = $account ?: home_url('/');
            }
        }

        wp_safe_redirect($target);
        exit;
    }
}
