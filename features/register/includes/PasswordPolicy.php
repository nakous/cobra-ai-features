<?php

namespace CobraAI\Features\Register;

/** Rule applied by the server to every new password chosen on the site. */
class PasswordPolicy
{
    public static function min_length(): int
    {
        return max(8, (int) apply_filters('cobra_register_password_min_length', 8));
    }

    /**
     * @param string $password New password, as posted.
     * @return string Error message, or an empty string when the password is accepted.
     */
    public static function error(string $password): string
    {
        $value  = wp_unslash($password);
        $length = function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);

        $accepted = $length >= self::min_length()
            && preg_match('/[\p{L}]/u', $value)
            && preg_match('/[0-9]/', $value);

        $message = $accepted ? '' : sprintf(
            /* translators: %d: minimum number of characters */
            __('Your password must be at least %d characters long and include a letter and a number.', 'cobra-ai'),
            self::min_length()
        );

        return (string) apply_filters('cobra_register_password_error', $message, $value);
    }
}
