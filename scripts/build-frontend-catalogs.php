<?php
/** Run from any directory: php scripts/build-frontend-catalogs.php */
$root = dirname(__DIR__);
$bundles = [
    'hello-elementor-child' => 'themes/hello-theme-child-master',
    'innerplay-inviti-manager' => 'plugins/innerplay-inviti-manager',
    'innerplay-access-control' => 'plugins/innerplay-access-control',
    'innerplay-api-giochi' => 'plugins/innerplay-api-giochi',
    'scrivania-collaborativa-api' => 'plugins/scrivania-collaborativa-api',
    'fatture-in-cloud-sync' => 'plugins/fatture-in-cloud-sync',
];
function po_quote($value) { return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
foreach ($bundles as $domain => $relative) {
    $dir = "$root/$relative";
    $messages = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = $file->getPathname();
        if ($file->getExtension() !== 'php' || preg_match('~/(?:vendor|tests|js/app)/~', $path)) continue;
        $tokens = token_get_all(file_get_contents($path));
        $tokens = array_values(array_filter($tokens, static fn($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
        foreach ($tokens as $i => $token) {
            if (!is_array($token) || $token[0] !== T_STRING || !in_array($token[1], ['__', 'esc_html__', 'esc_attr__'], true)) continue;
            if (($tokens[$i + 1] ?? '') !== '(' || ($tokens[$i + 2][0] ?? 0) !== T_CONSTANT_ENCAPSED_STRING
                || ($tokens[$i + 3] ?? '') !== ',' || ($tokens[$i + 4][0] ?? 0) !== T_CONSTANT_ENCAPSED_STRING) continue;
            // Only literal PHP string tokens are evaluated, never arbitrary source expressions.
            $text = eval('return ' . $tokens[$i + 2][1] . ';');
            $found_domain = eval('return ' . $tokens[$i + 4][1] . ';');
            if ($domain !== $found_domain || $text === '') continue;
            $messages[$text][] = substr($path, strlen($dir) + 1) . ':' . $token[2];
        }
    }
    ksort($messages);
    $header = "Project-Id-Version: $domain\nMIME-Version: 1.0\nContent-Type: text/plain; charset=UTF-8\nContent-Transfer-Encoding: 8bit\nX-Domain: $domain\nX-Generator: Inplayce frontend catalogue builder\n";
    $output = "# Frontend strings only. Source language: Italian.\nmsgid \"\"\nmsgstr " . po_quote($header) . "\n\n";
    foreach ($messages as $text => $refs) {
        if (preg_match('/\{\w+\}/', $text)) $output .= "#. Keep named placeholders such as {name} and {count} unchanged.\n";
        $output .= '#: ' . implode(' ', array_unique($refs)) . "\n";
        if (preg_match('/%(?:\d+\$)?[sd]/', $text)) $output .= "#, php-format\n";
        $output .= 'msgid ' . po_quote($text) . "\nmsgstr \"\"\n\n";
    }
    if (!is_dir("$dir/languages")) mkdir("$dir/languages", 0775, true);
    file_put_contents("$dir/languages/$domain.pot", $output);
    echo "$domain: " . count($messages) . " strings\n";
}
