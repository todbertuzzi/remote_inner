<?php
/** WordPress gettext substitutes for isolated CLI tests; no effect in WordPress. */
if (!function_exists('__')) {
    function __($text, $domain = 'default') {
        return $GLOBALS['ipt_test_translations'][$domain][$text] ?? $text;
    }
}
if (!function_exists('esc_html__')) {
    function esc_html__($text, $domain = 'default') {
        return htmlspecialchars(__($text, $domain), ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('esc_attr__')) {
    function esc_attr__($text, $domain = 'default') {
        return htmlspecialchars(__($text, $domain), ENT_QUOTES, 'UTF-8');
    }
}
