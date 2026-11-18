<?php
/**
 * Lists translatable strings of the plugin (text domain "cobra-ai") that have no translation in a .po file.
 *
 * Usage:
 *   php tools/i18n-check.php                     summary, using languages/fr_FR.po
 *   php tools/i18n-check.php --list              also list every missing string with its location
 *   php tools/i18n-check.php languages/xx_XX.po  check another .po file
 *
 * Detects __(), _e(), esc_html__(), esc_html_e(), esc_attr__(), esc_attr_e(), _x(), _ex(), esc_html_x(),
 * esc_attr_x(), _n(), _nx() with a literal string. Strings that are identical in French (e.g. "Canada",
 * "Date") or already written in French in the code show up as "missing" and need no entry.
 */

if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

$args = array_slice($argv, 1);
$list = in_array('--list', $args, true);
$args = array_values(array_filter($args, fn($a) => $a !== '--list'));

$dir = str_replace('\\', '/', dirname(__DIR__));
$poFile = $args[0] ?? $dir . '/languages/fr_FR.po';
if (!is_file($poFile)) {
    fwrite(STDERR, "File not found: $poFile\n");
    exit(1);
}

// function => [msgid arg, plural arg, context arg, domain arg]
$funcs = [
    '__' => [0, null, null, 1], '_e' => [0, null, null, 1],
    'esc_html__' => [0, null, null, 1], 'esc_html_e' => [0, null, null, 1],
    'esc_attr__' => [0, null, null, 1], 'esc_attr_e' => [0, null, null, 1],
    '_x' => [0, null, 1, 2], '_ex' => [0, null, 1, 2], 'esc_html_x' => [0, null, 1, 2], 'esc_attr_x' => [0, null, 1, 2],
    '_n' => [0, 1, null, 3], '_nx' => [0, 1, 3, 4],
];

$literal = function (array $arg) {
    $s = '';
    $any = false;
    foreach ($arg as $t) {
        if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT], true)) continue;
        if ($t === '.') continue;
        if (is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING) {
            $body = substr($t[1], 1, -1);
            $s .= $t[1][0] === "'" ? preg_replace("/\\\\(['\\\\])/", '$1', $body) : stripcslashes($body);
            $any = true;
            continue;
        }
        return null; // variable / function call: cannot be extracted statically
    }
    return $any ? $s : null;
};

// --- strings used in the code
$found = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
foreach ($it as $file) {
    $path = str_replace('\\', '/', $file->getPathname());
    if (substr($path, -4) !== '.php') continue;
    $rel = substr($path, strlen($dir) + 1);
    if (preg_match('#^(vendor|tools|dist|docs|node_modules)/#', $rel)) continue;

    $toks = token_get_all(file_get_contents($path));
    $n = count($toks);
    for ($i = 0; $i < $n; $i++) {
        if (!is_array($toks[$i]) || $toks[$i][0] !== T_STRING || !isset($funcs[$toks[$i][1]])) continue;

        $j = $i - 1;
        while ($j >= 0 && is_array($toks[$j]) && in_array($toks[$j][0], [T_WHITESPACE, T_COMMENT], true)) $j--;
        if ($j >= 0 && is_array($toks[$j]) && in_array($toks[$j][0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true)) continue;

        $k = $i + 1;
        while ($k < $n && is_array($toks[$k]) && $toks[$k][0] === T_WHITESPACE) $k++;
        if (($toks[$k] ?? null) !== '(') continue;

        $callArgs = [];
        $cur = [];
        $depth = 0;
        for ($m = $k; $m < $n; $m++) {
            $t = $toks[$m];
            $s = is_array($t) ? $t[1] : $t;
            if ($s === '(' || $s === '[' || $s === '{') { $depth++; if ($depth === 1) continue; }
            elseif ($s === ')' || $s === ']' || $s === '}') { $depth--; if ($depth === 0) { $callArgs[] = $cur; break; } }
            elseif ($s === ',' && $depth === 1) { $callArgs[] = $cur; $cur = []; continue; }
            $cur[] = $t;
        }

        [$mi, $pi, $ci, $di] = $funcs[$toks[$i][1]];
        if (!isset($callArgs[$di]) || $literal($callArgs[$di]) !== 'cobra-ai') continue;
        $id = $literal($callArgs[$mi] ?? []);
        if ($id === null) continue;
        $ctx = $ci !== null ? $literal($callArgs[$ci] ?? []) : null;
        $key = ($ctx !== null ? $ctx . "\x04" : '') . $id;
        $found[$key]['id'] = $id;
        $found[$key]['where'][] = $rel . ':' . $toks[$i][2];
    }
}

// --- translated strings in the .po
$have = [];
$cur = [];
$field = null;
$flush = function () use (&$cur, &$have) {
    if (isset($cur['msgid']) && $cur['msgid'] !== '') {
        $tr = $cur['msgstr'] ?? ($cur['msgstr[0]'] ?? '');
        if ($tr !== '') $have[(isset($cur['msgctxt']) ? $cur['msgctxt'] . "\x04" : '') . $cur['msgid']] = true;
    }
    $cur = [];
};
foreach (file($poFile, FILE_IGNORE_NEW_LINES) as $ln) {
    $ln = trim($ln);
    if ($ln === '') { $flush(); $field = null; continue; }
    if ($ln[0] === '#') continue;
    if (preg_match('/^(msgctxt|msgid_plural|msgid|msgstr(?:\[\d+\])?)\s+"(.*)"$/', $ln, $mm)) {
        $field = $mm[1];
        $cur[$field] = ($cur[$field] ?? '') . stripcslashes($mm[2]);
    } elseif ($ln[0] === '"' && $field) {
        $cur[$field] .= stripcslashes(substr($ln, 1, -1));
    }
}
$flush();

$missing = array_diff_key($found, $have);
echo basename($poFile), ': ', count($found) - count($missing), ' of ', count($found), " strings translated, ", count($missing), " without translation\n";

$byArea = [];
foreach ($missing as $m) {
    $p = explode('/', $m['where'][0]);
    $area = $p[0] === 'features' ? "features/{$p[1]}" : 'core';
    $byArea[$area] = ($byArea[$area] ?? 0) + 1;
}
arsort($byArea);
foreach ($byArea as $area => $c) {
    printf("  %-28s %d\n", $area, $c);
}

if ($list) {
    echo "\n";
    foreach ($missing as $m) {
        echo json_encode($m['id'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '  <- ', $m['where'][0], "\n";
    }
}
exit(0);
