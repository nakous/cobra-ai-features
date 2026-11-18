<?php
/**
 * Compile the .po translation files into .mo files (same result as msgfmt).
 *
 * Usage (from anywhere):
 *   php languages/compile.php                 compile every languages/*.po
 *   php languages/compile.php fr_FR.po        compile one file
 *
 * fr_FR.po  ->  cobra-ai-fr_FR.mo  (the name the plugin loads first, see CobraAI::load_translations)
 *
 * Uses WordPress' own PO/MO classes (wp-includes/pomo), so plurals, escaped characters
 * (\n, \", \\) and the header are handled exactly like WordPress does when it reads the file.
 */

if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

// Find wp-includes/pomo: .../wp-content/plugins/<plugin>/languages -> WordPress root is 4 levels up
$pomo_dir = null;
foreach ([dirname(__DIR__, 4), dirname(__DIR__, 5)] as $root) {
    if (is_file($root . '/wp-includes/pomo/po.php')) {
        $pomo_dir = $root . '/wp-includes/pomo/';
        break;
    }
}
if ($pomo_dir === null) {
    fwrite(STDERR, "wp-includes/pomo not found: run this script from a plugin inside a WordPress install.\n");
    exit(1);
}

// pomo only needs these two WordPress functions when it is loaded outside of WordPress
if (!function_exists('__')) {
    function __($text, $domain = 'default') { return $text; }
}
if (!function_exists('apply_filters')) {
    function apply_filters($hook, $value) { return $value; }
}
// ... and these two helpers that WordPress polyfills in wp-includes/compat.php (missing before PHP 8.5)
if (!function_exists('array_first')) {
    function array_first(array $array) { return $array ? $array[array_key_first($array)] : null; }
}
if (!function_exists('array_last')) {
    function array_last(array $array) { return $array ? $array[array_key_last($array)] : null; }
}
foreach (['entry', 'translations', 'streams', 'po', 'mo'] as $file) {
    require_once $pomo_dir . $file . '.php';
}

$only = $argv[1] ?? null;
$files = $only ? [__DIR__ . '/' . basename($only)] : glob(__DIR__ . '/*.po');
$failed = 0;

foreach ($files as $po_file) {
    if (!is_file($po_file)) {
        fwrite(STDERR, "Not found: $po_file\n");
        $failed++;
        continue;
    }

    $po = new PO();
    if (!$po->import_from_file($po_file)) {
        fwrite(STDERR, "Cannot parse " . basename($po_file) . " (syntax error in the .po)\n");
        $failed++;
        continue;
    }

    $mo = new MO();
    $mo->headers = $po->headers;
    $mo->entries = $po->entries;

    $mo_file = __DIR__ . '/cobra-ai-' . basename($po_file, '.po') . '.mo';
    $tmp = $mo_file . '.tmp';
    if (!$mo->export_to_file($tmp)) {
        fwrite(STDERR, "Cannot write $tmp\n");
        $failed++;
        continue;
    }

    // Read it back before replacing the real file
    $check = new MO();
    if (!$check->import_from_file($tmp) || count($check->entries) !== count($po->entries)) {
        @unlink($tmp);
        fwrite(STDERR, "Verification failed for " . basename($mo_file) . ", file left untouched.\n");
        $failed++;
        continue;
    }
    rename($tmp, $mo_file);

    echo basename($po_file) . ' -> ' . basename($mo_file) . ': ' . count($po->entries) . ' entries, ' . filesize($mo_file) . " bytes\n";
}

exit($failed ? 1 : 0);
