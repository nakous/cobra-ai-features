<?php
/**
 * Small SVG icon set for the public forms, so that the front end depends on no icon font.
 * A site can replace any icon with the `cobra_ai_icon` filter:
 *
 *     add_filter('cobra_ai_icon', function ($svg, $name, $class) {
 *         return $name === 'send' ? '<svg ...>' : $svg;
 *     }, 10, 3);
 *
 * @package CobraAI
 */

defined('ABSPATH') || exit;

if (!function_exists('cobra_ai_icon')) {
    /**
     * Decorative icon sized and coloured like the surrounding text.
     *
     * @param string $name  eye, eye-off, check, close, send or spinner.
     * @param string $class Extra CSS classes.
     * @return string SVG markup, or an empty string for an unknown name.
     */
    function cobra_ai_icon(string $name, string $class = ''): string
    {
        static $paths = [
            'eye'     => '<path d="M2.5 12C4.7 7.6 8.1 5.5 12 5.5s7.3 2.1 9.5 6.5c-2.2 4.4-5.6 6.5-9.5 6.5S4.7 16.4 2.5 12z"/><circle cx="12" cy="12" r="3"/>',
            'eye-off' => '<path d="M4 4l16 16M10 5.7c.6-.1 1.3-.2 2-.2 3.9 0 7.3 2.1 9.5 6.5a13 13 0 01-2.4 3.2M6.3 7.3A12.6 12.6 0 002.5 12c2.2 4.4 5.6 6.5 9.5 6.5 1.5 0 2.9-.3 4.2-1M9.9 9.9a3 3 0 004.2 4.2"/>',
            'mail'    => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M4 7l8 6 8-6"/>',
            'check'   => '<path d="M4.5 12.5l5 5L19.5 7"/>',
            'close'   => '<path d="M6 6l12 12M18 6L6 18"/>',
            'send'    => '<path d="M21 3L10.5 13.5M21 3l-7 18-3.5-7.5L3 10z"/>',
            'spinner' => '<path d="M12 3a9 9 0 109 9"/>',
        ];

        $svg = '';
        if (isset($paths[$name])) {
            $svg = sprintf(
                '<svg class="%s" width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%s</svg>',
                esc_attr(trim('cobra-ai-icon cobra-ai-icon-' . $name . ' ' . $class)),
                $paths[$name]
            );
        }

        return (string) apply_filters('cobra_ai_icon', $svg, $name, $class);
    }
}

if (!function_exists('cobra_ai_icon_styles')) {
    /** Shared styles of the icons, printed once per page. */
    function cobra_ai_icon_styles(): void
    {
        static $printed = false;
        if ($printed) {
            return;
        }
        $printed = true;
        echo '<style>.cobra-ai-icon{display:inline-block;vertical-align:-.125em;flex-shrink:0}'
            . '.cobra-ai-eye{display:inline-flex;font-size:18px;line-height:1}.cobra-ai-eye__hide,.is-visible .cobra-ai-eye__show{display:none}.is-visible .cobra-ai-eye__hide{display:inline-flex}'
            . '.cobra-ai-spin{animation:cobra-ai-spin 1s linear infinite}@keyframes cobra-ai-spin{to{transform:rotate(360deg)}}'
            . '@media (prefers-reduced-motion:reduce){.cobra-ai-spin{animation-duration:3s}}</style>';
    }
}

if (!function_exists('cobra_ai_password_toggle_icon')) {
    /** Content of a « show password » button; add the class `is-visible` once the password is shown. */
    function cobra_ai_password_toggle_icon(): string
    {
        return '<span class="cobra-ai-eye"><span class="cobra-ai-eye__show">' . cobra_ai_icon('eye') . '</span>'
            . '<span class="cobra-ai-eye__hide">' . cobra_ai_icon('eye-off') . '</span></span>';
    }
}
