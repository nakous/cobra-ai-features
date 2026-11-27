<?php

namespace CobraAI;

/**
 * Shared email layout and footer used by all features (Register, EmailMarketing, etc.)
 * Stored in wp_options as cobra_ai_email_layout and cobra_ai_email_footer.
 *
 * Layout placeholders: {{subject}}, {{header}}, {{site_name}}, {{site_url}}, {{logo}}, {{brand_color}},
 * {{content}}, {{footer}}. Footer placeholders: {{site_name}}, {{site_url}}, {{unsubscribe_url}},
 * {{preferences_url}}. Single braces are accepted too (older saved layouts).
 *
 * A site can adapt each message (brand colour, logo, extra footer...) with the filter
 * `cobra_ai_email_context` ($context, $user_id, $type, $email).
 */
class SharedEmailLayout
{
    const OPTION_LAYOUT = 'cobra_ai_email_layout';
    const OPTION_FOOTER = 'cobra_ai_email_footer';
    const DEFAULT_COLOR = '#1a73e8';

    public static function get_layout(): string
    {
        $saved = get_option(self::OPTION_LAYOUT, '');
        return $saved !== '' ? $saved : self::default_layout();
    }

    public static function get_footer(): string
    {
        $saved = get_option(self::OPTION_FOOTER, '');
        return $saved !== '' ? $saved : self::default_footer();
    }

    public static function save_layout(string $html): void
    {
        update_option(self::OPTION_LAYOUT, $html, false);
    }

    public static function save_footer(string $html): void
    {
        update_option(self::OPTION_FOOTER, $html, false);
    }

    /**
     * Context of one message, adjustable by the site.
     *
     * @param int    $user_id Recipient account (0 when there is none).
     * @param string $type    Identifier of the message (verification, password_reset...).
     * @param string $email   Recipient address.
     */
    public static function context(int $user_id = 0, string $type = '', string $email = ''): array
    {
        $defaults = [
            'site_name'   => get_bloginfo('name'),
            'site_url'    => home_url(),
            'brand_color' => self::DEFAULT_COLOR,
            'logo_url'    => '',
            'footer_extra' => '',
        ];
        $context = apply_filters('cobra_ai_email_context', $defaults, $user_id, $type, $email);

        return is_array($context) ? array_merge($defaults, $context) : $defaults;
    }

    /**
     * Full HTML message: the content inside the shared layout and footer.
     *
     * @param string $content HTML of the message.
     * @param array  $vars    subject, preheader, unsubscribe_url, preferences_url and anything of context().
     *                        Without unsubscribe_url, the unsubscribe paragraph of the footer is removed
     *                        (transactional messages).
     */
    public static function render(string $content, array $vars = []): string
    {
        $vars = array_merge([
            'subject'         => '',
            'preheader'       => '',
            'site_name'       => get_bloginfo('name'),
            'site_url'        => home_url(),
            'brand_color'     => self::DEFAULT_COLOR,
            'logo_url'        => '',
            'unsubscribe_url' => '',
            'preferences_url' => '',
            'footer_extra'    => '',
        ], $vars);

        $site_name = esc_html(wp_specialchars_decode($vars['site_name'], ENT_QUOTES));
        $color = sanitize_hex_color($vars['brand_color']) ?: self::DEFAULT_COLOR;
        $logo = $vars['logo_url']
            ? '<img src="' . esc_url($vars['logo_url']) . '" alt="" width="72" height="72" style="display:block;margin:0 auto 10px;border:0;">'
            : '';

        $footer = self::get_footer();
        if (!$vars['unsubscribe_url']) {
            $footer = preg_replace('#<p\b[^>]*>(?:(?!</p>).)*\{\{?unsubscribe_url\}\}?(?:(?!</p>).)*</p>\s*#is', '', $footer);
        }
        $footer = self::replace($footer, [
            'site_name'       => $site_name,
            'site_url'        => esc_url($vars['site_url']),
            'unsubscribe_url' => esc_url($vars['unsubscribe_url']),
            'preferences_url' => esc_url($vars['preferences_url']),
        ]);

        $html = self::replace(self::get_layout(), [
            'site_name'   => $site_name,
            'site_url'    => esc_url($vars['site_url']),
            'subject'     => esc_html($vars['subject']),
            'header'      => esc_html($vars['subject']),
            'brand_color' => $color,
            'logo'        => $logo,
            'content'     => self::replace($content, ['brand_color' => $color]),
            'footer'      => $vars['footer_extra'] . $footer,
        ]);

        if ($vars['preheader'] !== '') {
            $preheader = '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">' . esc_html($vars['preheader']) . '</div>';
            $html = preg_match('#<body\b[^>]*>#i', $html)
                ? preg_replace_callback('#<body\b[^>]*>#i', function ($m) use ($preheader) {
                    return $m[0] . $preheader;
                }, $html, 1)
                : $preheader . $html;
        }

        return $html;
    }

    /** Plain text version of an HTML message. */
    public static function to_text(string $html): string
    {
        $text = preg_replace('#<(head|style|script)\b[^>]*>.*?</\1>#is', '', $html);
        $text = preg_replace('#<div style="display:none[^>]*>.*?</div>#is', '', $text);
        $text = preg_replace_callback('#<a\b[^>]*?href=(["\'])(.*?)\1[^>]*>(.*?)</a>#is', function ($m) {
            $label = trim(wp_strip_all_tags($m[3]));
            $url = $m[2];
            if ($label === '' || $label === $url || strpos($url, 'mailto:') === 0) {
                return $label !== '' ? $label : $url;
            }
            return $label . ' : ' . $url;
        }, $text);
        $text = preg_replace('#\s+#', ' ', $text);
        $text = preg_replace('#<li\b[^>]*>#i', "\n- ", $text);
        $text = preg_replace('#<br\s*/?>|</(p|div|tr|h[1-6]|ul|ol|table)>#i', "\n", $text);
        $text = preg_replace('#</t[dh]>#i', ' ', $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('#[ \t\x{00a0}]+#u', ' ', $text);
        $text = preg_replace('# ?\n ?#', "\n", $text);

        return trim(preg_replace("#\n{3,}#", "\n\n", $text));
    }

    /** Sends an HTML message together with its plain text version. */
    public static function send($to, string $subject, string $html, array $headers = []): bool
    {
        $text = self::to_text($html);
        $set_text = function ($phpmailer) use ($text) {
            $phpmailer->AltBody = $text;
        };
        $has_type = false;
        foreach ($headers as $header) {
            $has_type = $has_type || stripos($header, 'Content-Type:') === 0;
        }
        if (!$has_type) {
            $headers[] = 'Content-Type: text/html; charset=UTF-8';
        }

        add_action('phpmailer_init', $set_text, 20);
        try {
            return (bool) wp_mail($to, $subject, $html, $headers);
        } finally {
            remove_action('phpmailer_init', $set_text, 20);
        }
    }

    private static function replace(string $template, array $variables): string
    {
        $search = [];
        $values = [];
        foreach ($variables as $key => $value) {
            $search[] = '{{' . $key . '}}';
            $values[] = $value;
        }
        $template = str_replace($search, $values, $template);
        // Single braces (older layouts), without touching CSS blocks
        foreach (['content', 'footer', 'site_name', 'site_url', 'subject', 'header', 'unsubscribe_url'] as $key) {
            if (isset($variables[$key])) {
                $template = str_replace('{' . $key . '}', $variables[$key], $template);
            }
        }

        return $template;
    }

    public static function default_layout(): string
    {
        return '<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{subject}}</title>
</head>
<body style="margin:0;padding:0;background-color:#f4f4f4;font-family:Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background-color:#f4f4f4;padding:20px 0;">
  <tr><td align="center">
    <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.08);">
      <!-- Header -->
      <tr><td style="background:{{brand_color}};padding:26px 24px;text-align:center;">
        {{logo}}<h1 style="margin:0;color:#ffffff;font-size:22px;font-weight:700;">{{site_name}}</h1>
      </td></tr>
      <!-- Content -->
      <tr><td style="padding:32px 24px;color:#333333;font-size:15px;line-height:1.6;">
        {{content}}
      </td></tr>
      <!-- Footer -->
      <tr><td style="background:#f8f8f8;padding:20px 24px;border-top:1px solid #eeeeee;">
        {{footer}}
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>';
    }

    public static function default_footer(): string
    {
        $site_name = get_bloginfo('name');
        $site_url  = home_url();
        $year      = date('Y');

        return '<p style="margin:0 0 6px;font-size:12px;color:#6b6b6b;text-align:center;">
  Cet email a été envoyé par <strong>' . esc_html($site_name) . '</strong>.
</p>
<p style="margin:0 0 6px;font-size:12px;color:#6b6b6b;text-align:center;">
  <a href="' . esc_url($site_url) . '" style="color:#6b6b6b;">' . esc_html($site_url) . '</a>
</p>
<p style="margin:0 0 6px;font-size:12px;color:#6b6b6b;text-align:center;">
  <a href="{{unsubscribe_url}}" style="color:#6b6b6b;text-decoration:underline;">Se désinscrire</a>
</p>
<p style="margin:0;font-size:11px;color:#767676;text-align:center;">
  &copy; ' . $year . ' ' . esc_html($site_name) . '. Tous droits réservés.
</p>';
    }
}
