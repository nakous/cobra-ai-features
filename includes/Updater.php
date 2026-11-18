<?php

declare(strict_types=1);

namespace CobraAI;

defined('ABSPATH') || exit;

/**
 * Self-hosted plugin updater.
 *
 * Asks a small JSON file on our own server whether a newer version exists and plugs the
 * answer into the native WordPress update system (Plugins page, Dashboard > Updates,
 * auto-updates). See tools/build-release.ps1 for how that JSON and the zip are produced.
 *
 * Expected JSON (info.json):
 * {
 *   "version": "2.0.1",
 *   "download_url": "https://example.com/updates/cobra-ai-features/cobra-ai-features-2.0.1.zip",
 *   "requires": "5.8", "requires_php": "8.0", "tested": "6.8",
 *   "last_updated": "2026-11-16",
 *   "sections": { "description": "...", "changelog": "<ul><li>...</li></ul>" }
 * }
 */
final class Updater
{
    private const CACHE_KEY = 'cobra_ai_update_info';
    private const CACHE_TTL = 12 * HOUR_IN_SECONDS;
    private const FAILURE_TTL = HOUR_IN_SECONDS;

    private string $plugin_basename;
    private string $slug;
    private string $version;
    private string $info_url;

    public function __construct(string $plugin_basename, string $version, string $info_url)
    {
        $this->plugin_basename = $plugin_basename;
        $this->slug = dirname($plugin_basename);
        $this->version = $version;
        $this->info_url = $info_url;
    }

    public function init(): void
    {
        if ($this->info_url === '') {
            return;
        }

        add_filter('pre_set_site_transient_update_plugins', [$this, 'check_update']);
        add_filter('plugins_api', [$this, 'plugin_information'], 20, 3);
        add_action('upgrader_process_complete', [$this, 'clear_cache_after_update'], 10, 2);
        add_filter('plugin_action_links_' . $this->plugin_basename, [$this, 'add_action_link']);
    }

    /**
     * Tell WordPress when a newer version is available.
     *
     * @param mixed $transient
     * @return mixed
     */
    public function check_update($transient)
    {
        if (!is_object($transient)) {
            return $transient;
        }

        $info = $this->get_remote_info($this->is_forced_check());
        if ($info === null) {
            return $transient; // server unreachable / invalid: leave WordPress' data untouched
        }

        $item = (object) [
            'id' => $this->info_url,
            'slug' => $this->slug,
            'plugin' => $this->plugin_basename,
            'new_version' => $info['version'],
            'url' => $info['homepage'] ?? '',
            'package' => $info['download_url'],
        ];

        foreach (['tested', 'requires', 'requires_php'] as $key) {
            if (!empty($info[$key])) {
                $item->$key = $info[$key];
            }
        }

        if (version_compare($info['version'], $this->version, '>')) {
            $transient->response[$this->plugin_basename] = $item;
            unset($transient->no_update[$this->plugin_basename]);
        } else {
            // Listed as "up to date": lets WordPress show the auto-update toggle.
            $item->new_version = $this->version;
            $item->package = '';
            $transient->no_update[$this->plugin_basename] = $item;
            unset($transient->response[$this->plugin_basename]);
        }

        return $transient;
    }

    /**
     * Fill the "View details" popup on the Plugins page.
     *
     * @param mixed $result
     * @param string $action
     * @param mixed $args
     * @return mixed
     */
    public function plugin_information($result, $action, $args)
    {
        if ($action !== 'plugin_information' || !is_object($args) || ($args->slug ?? '') !== $this->slug) {
            return $result;
        }

        $info = $this->get_remote_info(false);
        if ($info === null) {
            return $result;
        }

        $sections = [];
        foreach (($info['sections'] ?? []) as $name => $html) {
            if (is_string($html) && $html !== '') {
                $sections[sanitize_key((string) $name)] = wp_kses_post($html);
            }
        }

        return (object) [
            'name' => $info['name'] ?? 'Cobra AI Features',
            'slug' => $this->slug,
            'version' => $info['version'],
            'author' => $info['author'] ?? '<a href="https://onlevelup.com">Nakous Mustapha</a>',
            'homepage' => $info['homepage'] ?? '',
            'requires' => $info['requires'] ?? '',
            'requires_php' => $info['requires_php'] ?? '',
            'tested' => $info['tested'] ?? '',
            'last_updated' => $info['last_updated'] ?? '',
            'download_link' => $info['download_url'],
            'sections' => $sections ?: ['description' => ''],
        ];
    }

    /**
     * Forget the cached answer once we have been updated.
     *
     * @param mixed $upgrader
     * @param array $options
     */
    public function clear_cache_after_update($upgrader, $options): void
    {
        if (
            ($options['action'] ?? '') === 'update'
            && ($options['type'] ?? '') === 'plugin'
            && in_array($this->plugin_basename, (array) ($options['plugins'] ?? []), true)
        ) {
            delete_transient(self::CACHE_KEY);
        }
    }

    /**
     * "Check for updates" link on the Plugins page row.
     */
    public function add_action_link(array $links): array
    {
        if (current_user_can('update_plugins')) {
            $links[] = sprintf(
                '<a href="%s">%s</a>',
                esc_url(admin_url('update-core.php?force-check=1')),
                esc_html__('Check for updates', 'cobra-ai')
            );
        }
        return $links;
    }

    /**
     * "Dashboard > Updates > Check again" (update-core.php?force-check=1) bypasses our cache.
     */
    private function is_forced_check(): bool
    {
        return is_admin() && isset($_GET['force-check']) && current_user_can('update_plugins');
    }

    /**
     * Fetch (and cache) the remote info. Returns null when unavailable or invalid.
     *
     * @return array<string,mixed>|null
     */
    private function get_remote_info(bool $force): ?array
    {
        if (!$force) {
            $cached = get_transient(self::CACHE_KEY);
            if (is_array($cached)) {
                return $cached['info'] ?? null; // a cached failure is stored as ['info' => null]
            }
        }

        $info = $this->fetch_remote_info();
        set_transient(
            self::CACHE_KEY,
            ['info' => $info],
            $info === null ? self::FAILURE_TTL : self::CACHE_TTL
        );

        return $info;
    }

    /**
     * @return array<string,mixed>|null
     */
    private function fetch_remote_info(): ?array
    {
        if (!$this->is_allowed_url($this->info_url)) {
            $this->log('Update URL must use HTTPS: ' . $this->info_url);
            return null;
        }

        $response = wp_remote_get($this->info_url, [
            'timeout' => 10,
            'headers' => ['Accept' => 'application/json'],
        ]);

        if (is_wp_error($response)) {
            $this->log('Update check failed: ' . $response->get_error_message());
            return null;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            $this->log('Update check failed: HTTP ' . $code);
            return null;
        }

        // Strip a UTF-8 BOM (added by some Windows editors) before decoding.
        $body = preg_replace('/^\xEF\xBB\xBF/', '', wp_remote_retrieve_body($response));
        $data = json_decode((string) $body, true);

        if (
            !is_array($data)
            || empty($data['version']) || !is_string($data['version'])
            || !preg_match('/^\d+(\.\d+){1,3}([-+.][0-9A-Za-z.-]+)?$/', $data['version'])
            || empty($data['download_url']) || !is_string($data['download_url'])
            || !$this->is_allowed_url($data['download_url'])
        ) {
            $this->log('Update check failed: invalid info.json');
            return null;
        }

        return $data;
    }

    /**
     * HTTPS only (plain HTTP tolerated for local development hosts).
     */
    private function is_allowed_url(string $url): bool
    {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        if ($parts['scheme'] === 'https') {
            return true;
        }
        return $parts['scheme'] === 'http'
            && in_array($parts['host'], ['localhost', '127.0.0.1'], true);
    }

    private function log(string $message): void
    {
        // Logging must never break the update check.
        try {
            Database::get_instance()->log('warning', '[updater] ' . $message);
        } catch (\Throwable $e) {
            // ignore
        }
    }
}
