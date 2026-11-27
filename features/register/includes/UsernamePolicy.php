<?php

namespace CobraAI\Features\Register;

/** Rule of the user names chosen on the registration form: same on the field, the live check and the server. */
class UsernamePolicy
{
    /** Regular expression without delimiters, usable in an HTML « pattern » attribute. */
    public static function pattern(): string
    {
        return (string) apply_filters('cobra_register_username_pattern', '[a-zA-Z0-9_\-]{3,}');
    }

    public static function message(): string
    {
        return (string) apply_filters(
            'cobra_register_username_message',
            __('Username must be at least 3 characters and may only contain letters, numbers, underscores and hyphens', 'cobra-ai')
        );
    }

    /** @return string Error message, or an empty string when the name is accepted. */
    public static function error(string $username): string
    {
        $accepted = validate_username($username)
            && preg_match('~^(?:' . str_replace('~', '\~', self::pattern()) . ')$~u', $username);

        return $accepted ? '' : self::message();
    }
}
