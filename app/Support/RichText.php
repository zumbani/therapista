<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Text from the formatting editor is stored as Markdown. This gives the words alone. */
class RichText
{
    /** For emails, search engines, checks and anywhere else that cannot show formatting. */
    public static function plain(?string $text): string
    {
        if (blank($text)) {
            return '';
        }

        $html = Str::markdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => "\n"]]);
        // An address matters more than the words it hides behind, for example to join a session.
        $html = (string) preg_replace_callback('#<a href="([^"]*)"[^>]*>(.*?)</a>#s', function (array $match): string {
            $address = (string) preg_replace('/^(mailto|tel):/', '', $match[1]);

            return $address === '' || strip_tags($match[2]) === $address ? $match[2] : "{$match[2]} ({$address})";
        }, $html);
        $html = (string) preg_replace(['#<li>\s*(<p>)?#', '#<br\s*/?>\n?#'], ['• ', "\n"], $html);

        return trim((string) preg_replace('/\n{2,}/', "\n", html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }
}
