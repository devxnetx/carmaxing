<?php

namespace App\Support;

/** The plain text part of an email, made from the designed one. Spam filters expect it, and some people read only it. */
class EmailText
{
    public static function from(string $html): string
    {
        $text = preg_replace(['#<head\b.*?</head>#is', '#<style\b.*?</style>#is', '#<!--.*?-->#s', '#<div data-preheader.*?</div>#is'], '', $html) ?? $html;

        // Line breaks in the source mean nothing, except in text that a person typed.
        $text = preg_replace_callback('#<div data-typed[^>]*>(.*?)</div>#is', fn (array $m) => '<br>'.nl2br(trim($m[1])).'<br>', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        $text = preg_replace_callback('#<a\b[^>]*href="([^"]*)"[^>]*>(.*?)</a>#is', function (array $link) {
            $label = trim(strip_tags($link[2]));
            $url = html_entity_decode($link[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

            return match (true) {
                $label === '' => '',
                str_contains($url, html_entity_decode($label, ENT_QUOTES | ENT_HTML5, 'UTF-8')) => $label,
                default => $label.': '.e($url),
            };
        }, $text) ?? $text;

        $text = preg_replace('#<li\b[^>]*>#i', "\n• ", $text) ?? $text;
        $text = preg_replace('#<br\s*/?>|</tr>|</li>#i', "\n", $text) ?? $text;
        $text = preg_replace('#</(p|h[1-6]|div|table|ul|ol)>#i', "\n\n", $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[^\S\n]*\n[^\S\n]*/u', "\n", $text) ?? $text;
        $text = preg_replace('/[^\S\n]{2,}/u', ' ', $text) ?? $text;

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text)."\n";
    }
}
