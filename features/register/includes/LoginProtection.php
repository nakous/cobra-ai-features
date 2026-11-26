<?php

namespace CobraAI\Features\Register;

use WP_Error;

defined('ABSPATH') || exit;

/**
 * Web login forms (this feature's form and wp-login.php): the same message whatever was
 * wrong, and a limit on failed attempts for one account from one address.
 *
 * Applications that log in through an API are not concerned.
 *
 * Filters: cobra_login_max_attempts (5), cobra_login_attempts_window (seconds, 900).
 */
class LoginProtection
{
    /** Failures that would tell whether an account exists */
    private const CREDENTIAL_ERRORS = ['invalid_username', 'invalid_email', 'incorrect_password', 'invalidcombo'];

    /** True while this feature's own login form is being processed */
    private static $own_form = false;

    public static function mark_own_form(): void
    {
        self::$own_form = true;
    }

    public function hooks(): void
    {
        // After the password check (and the other checks): a locked account stays locked
        add_filter('authenticate', [$this, 'block_if_limited'], 100, 3);
        add_action('wp_login_failed', [$this, 'count_failure'], 10, 2);
        add_action('wp_login', [$this, 'forget_failures'], 10, 2);
        add_filter('wp_login_errors', [$this, 'neutralise_core_errors']);
    }

    /**
     * Message to show for a refused login
     */
    public static function public_message(WP_Error $error): string
    {
        if (in_array($error->get_error_code(), self::CREDENTIAL_ERRORS, true)) {
            return self::neutral_message();
        }

        return $error->get_error_message();
    }

    public function block_if_limited($user, $username, $password)
    {
        if (!$this->is_web_login() || (string) $username === '') {
            return $user;
        }

        $attempts = $this->attempts((string) $username);
        if ($attempts['count'] < $this->max_attempts()) {
            return $user;
        }

        $minutes = max(1, (int) ceil(($attempts['until'] - time()) / 60));

        return new WP_Error(
            'too_many_attempts',
            sprintf(
                /* translators: %d: number of minutes */
                __('Too many attempts. Please try again in %d minutes.', 'cobra-ai'),
                $minutes
            )
        );
    }

    public function count_failure($username, $error = null): void
    {
        if (!$this->is_web_login() || !$error instanceof WP_Error
            || !in_array($error->get_error_code(), self::CREDENTIAL_ERRORS, true)) {
            return;
        }

        $attempts = $this->attempts((string) $username);
        $attempts['count']++;
        set_transient($this->key((string) $username), $attempts, max(1, $attempts['until'] - time()));
    }

    public function forget_failures($user_login, $user = null): void
    {
        delete_transient($this->key((string) $user_login));
        if ($user instanceof \WP_User) {
            delete_transient($this->key($user->user_email));
        }
    }

    /**
     * wp-login.php: do not say whether the account exists
     */
    public function neutralise_core_errors($errors)
    {
        if (!$errors instanceof WP_Error) {
            return $errors;
        }

        $found = array_intersect($errors->get_error_codes(), self::CREDENTIAL_ERRORS);
        if ($found) {
            foreach ($found as $code) {
                $errors->remove($code);
            }
            $errors->add('invalid_credentials', self::neutral_message());
        }

        return $errors;
    }

    private static function neutral_message(): string
    {
        return __('Incorrect username or password.', 'cobra-ai');
    }

    private function is_web_login(): bool
    {
        return self::$own_form || (($GLOBALS['pagenow'] ?? '') === 'wp-login.php' && isset($_POST['log']));
    }

    private function max_attempts(): int
    {
        return max(1, (int) apply_filters('cobra_login_max_attempts', 5));
    }

    private function key(string $username): string
    {
        // One counter per account and per address, so nobody can lock another person out
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (class_exists('CobraAI\\Features\\Recaptcha\\Includes\\ClientIp')) {
            $ip = \CobraAI\Features\Recaptcha\Includes\ClientIp::get();
        }

        $user = is_email($username) ? get_user_by('email', $username) : false;
        $account = strtolower($user ? $user->user_login : $username);

        return 'cobra_login_' . md5($ip . '|' . $account);
    }

    private function attempts(string $username): array
    {
        $attempts = get_transient($this->key($username));

        if (!is_array($attempts) || $attempts['until'] <= time()) {
            $window = max(60, (int) apply_filters('cobra_login_attempts_window', 15 * MINUTE_IN_SECONDS));
            $attempts = ['count' => 0, 'until' => time() + $window];
        }

        return $attempts;
    }
}
