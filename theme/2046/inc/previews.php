<?php
if (!defined('ABSPATH')) {
    exit;
}

function nb2046_preview($html) {
    $html = preg_replace('~</(?:p|div|li|blockquote|h[1-6]|figcaption|td|tr)>|<br\s*/?>~i', ' ', $html);
    $text = trim(preg_replace('/\s+/u', ' ', wp_check_invalid_utf8(nb2046_plain($html))) ?? '');
    if (preg_match('/^.{0,100}$/usD', $text)) {
        return [$text, false];
    }

    // Count Unicode characters, but cut only between whole grapheme clusters.
    $end = 0;
    $used = 0;
    while (preg_match('/\G\X/u', $text, $match, 0, $end)) {
        $length = preg_match_all('/./us', $match[0]);
        if ($used + $length > 99) {
            break;
        }
        $used += $length;
        $end += strlen($match[0]);
    }
    return [rtrim(substr($text, 0, $end)) . '…', true];
}
