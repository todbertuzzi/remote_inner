<?php
/** Run: php tests/i18n/frontend.php. No WordPress, network or email delivery. */
require __DIR__ . '/wp-stubs.php';
define('ABSPATH', __DIR__);
function add_action($hook, $callback, $priority = 10) { $GLOBALS['hooks'][$hook][] = $callback; }
function wp_json_encode($data, $flags = 0) { return json_encode($data, $flags); }
$root = dirname(__DIR__, 2);
$domains = [
 'hello-elementor-child' => 'themes/hello-theme-child-master',
 'scrivania-collaborativa-api' => 'plugins/scrivania-collaborativa-api',
];
foreach ($domains as $domain => $dir) {
    $GLOBALS['hooks'] = [];
    require "$root/$dir/languages/frontend-js.php";
    ob_start(); ($GLOBALS['hooks']['wp_head'][0])(); $html = ob_get_clean();
    preg_match('/\]\s*=(.*);<\/script>$/s', $html, $match);
    $messages = json_decode($match[1] ?? '', true, 512, JSON_THROW_ON_ERROR);
    $key = array_key_first($messages);
    $value = '</script><script>alert("test")</script> & à {name}';
    $GLOBALS['ipt_test_translations'][$domain][$key] = $value;
    ob_start(); ($GLOBALS['hooks']['wp_head'][0])(); $translated = ob_get_clean();
    if (substr_count($translated, '</script>') !== 1 || str_contains($translated, '<script>alert')) throw new Exception('Unsafe script encoding');
    preg_match('/\]\s*=(.*);<\/script>$/s', $translated, $match);
    $decoded = json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
    if ($decoded[$key] !== $value) throw new Exception('Translation or placeholders lost');
    foreach (array_keys($messages) as $text) {
        if (!str_contains(file_get_contents("$root/$dir/languages/$domain.pot"), 'msgid ' . json_encode($text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))) throw new Exception('Missing POT entry');
    }
}
echo "PASS: PHP to JS translation bridge, fallback catalogue, placeholders and script escaping.\n";
