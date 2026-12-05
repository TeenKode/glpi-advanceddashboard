<?php
namespace GlpiPlugin\Advanceddashboard;

/** Values destined for core chart labels and click-through URLs. */
final class SafeDisplay
{
    public static function chartText(string $text): string
    {
        // Charts can pass labels to HTML tooltip formatters. Do not send HTML
        // delimiters or ASCII control characters to chart renderers.
        $text = preg_replace('/[\x00-\x1f\x7f]/', ' ', $text);
        return strtr($text, ['<' => '‹', '>' => '›', '&' => '＆']);
    }

    public static function localUrl(string $url): string
    {
        // Only same-origin root-relative paths.
        if (!str_starts_with($url, '/') || str_starts_with($url, '//')
            || preg_match('/[\x00-\x20\x7f\\\\<>"\']|%(?:0[0-9a-f]|1[0-9a-f]|7f|5c)/i', $url)) {
            return '';
        }
        return $url;
    }
}
