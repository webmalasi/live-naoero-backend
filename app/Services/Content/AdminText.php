<?php

namespace App\Services\Content;

/**
 * Text typed in the admin panel, in the forms the website and the app read.
 *
 * The admin panel's editor (Quill) saves HTML such as "<p>Text</p>". Most
 * places on the website and in the app show a field as plain words, where
 * the tags would appear as they are. These conversions run when a record is
 * saved (see CleansAdminText):
 *
 *  - marks(): the small marked-text format of "Website & App Pages" that the
 *    website and the app both draw: a blank line starts a paragraph, "- " and
 *    "1. " lines are lists, **bold**, *italic*, __underline__, [label](link).
 *  - plain(): the words only, for a spot that shows plain text.
 *
 * Text without HTML is returned unchanged by both, so plain text and marks
 * typed by hand are never altered. The same rules as the app's
 * MarkedText.toMarks (lib/widgets/marked_text.dart).
 */
class AdminText
{
    private const TAG = '/<\/?[a-z][a-z0-9]*\b[^>]*>/i';

    public static function hasHtml(?string $text): bool
    {
        return $text !== null && preg_match(self::TAG, $text) === 1;
    }

    public static function marks(?string $text): ?string
    {
        if (! self::hasHtml($text)) {
            return $text;
        }

        $s = str_replace(["\r\n", "\r"], "\n", $text);
        $s = preg_replace('/<(script|style)\b[^>]*>[\s\S]*?<\/\1>/i', '', $s);
        // The editor marks its own widgets (list markers and the like).
        $s = preg_replace('/<span\b[^>]*class="[^"]*\bql-ui\b[^"]*"[^>]*>[\s\S]*?<\/span>/i', '', $s);
        // A heading becomes a bold line of its own (before bold, so it is not marked twice).
        $s = preg_replace_callback('/<h[1-6]\b[^>]*>([\s\S]*?)<\/h[1-6]>/i', fn (array $m): string => "\n\n".self::wrap(strip_tags($m[1]), '**', '**')."\n\n", $s);

        $s = preg_replace_callback(
            '/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>([\s\S]*?)<\/a>/i',
            fn (array $m): string => self::wrap(strip_tags($m[2]), '[', ']('.html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5).')'),
            $s,
        );
        $s = preg_replace_callback('/<(strong|b)\b[^>]*>([\s\S]*?)<\/\1>/i', fn (array $m): string => self::wrap($m[2], '**', '**'), $s);
        $s = preg_replace_callback('/<(em|i)\b[^>]*>([\s\S]*?)<\/\1>/i', fn (array $m): string => self::wrap($m[2], '*', '*'), $s);
        $s = preg_replace_callback('/<u\b[^>]*>([\s\S]*?)<\/u>/i', fn (array $m): string => self::wrap($m[1], '__', '__'), $s);

        // Lists. The editor saves bullets inside <ol> too, marked data-list="bullet".
        $lists = [];
        $s = preg_replace_callback('/<(\/?)(ol|ul|li)\b([^>]*)>/i', function (array $m) use (&$lists): string {
            $closing = $m[1] === '/';
            $tag = strtolower($m[2]);
            if ($tag !== 'li') {
                if ($closing) {
                    array_pop($lists);
                } else {
                    $lists[] = ['ordered' => $tag === 'ol', 'n' => 0];
                }

                return "\n\n";
            }
            if ($closing) {
                return '';
            }
            $top = array_key_last($lists);
            $kind = preg_match('/data-list=["\'](\w+)["\']/i', $m[3], $d) ? strtolower($d[1]) : null;
            $ordered = $kind !== null ? $kind === 'ordered' : ($top !== null && $lists[$top]['ordered']);
            if (! $ordered) {
                return "\n- ";
            }
            $number = $top !== null ? ++$lists[$top]['n'] : 1;

            return "\n{$number}. ";
        }, $s);

        $s = preg_replace('/<br\s*\/?>/i', "\n", $s);
        $s = preg_replace('/<\/(p|div|blockquote|tr|table)>/i', "\n\n", $s);
        $s = preg_replace('/<[^>]+>/', '', $s);
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = str_replace("\u{00A0}", ' ', $s);
        $s = preg_replace('/[ \t]+\n/', "\n", $s);
        $s = preg_replace('/\n[ \t]+(?=\S)/', "\n", $s);
        $s = preg_replace('/\n{3,}/', "\n\n", $s);

        return trim($s);
    }

    /** The words only: HTML and the marks it carried are taken out. */
    public static function plain(?string $text): ?string
    {
        if (! self::hasHtml($text)) {
            return $text;
        }

        $s = self::marks($text);
        $s = preg_replace('/\[([^\]]+)\]\([^)\s]+\)/', '$1', $s);
        $s = preg_replace('/\*\*(.+?)\*\*(?!\*)/s', '$1', $s);
        $s = preg_replace('/(?<![\w\/])__(.+?)__(?!\w)/s', '$1', $s);
        $s = preg_replace('/(?<![*\w])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![*\w])/s', '$1', $s);

        return $s;
    }

    /** Marks go around the words; spaces stay outside, where a mark would not close. */
    private static function wrap(string $inner, string $open, string $close): string
    {
        if (! preg_match('/^(\s*)([\s\S]*?)(\s*)$/', $inner, $m) || $m[2] === '') {
            return $inner;
        }

        return $m[1].$open.$m[2].$close.$m[3];
    }
}
