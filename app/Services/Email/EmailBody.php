<?php

namespace App\Services\Email;

/**
 * Turns an email's editable text into the email itself. The text is the
 * admin editor's format: **bold**, *italic*, __underline__, [label](link),
 * "- " and "1." lists, one line per line. {{name}} placeholders are filled
 * in after the formatting, always escaped, so nothing a visitor typed into
 * a form can add links or markup. {{details}} alone on a line becomes a
 * table of label => value.
 */
final class EmailBody
{
    private const LIST_LINE = '/^\s*(?:([-*•])|(\d+)[.)])\s+(.*)$/u';

    /** Fills placeholders in a one-line value (subject, heading, address): plain text, no markup. */
    public static function fill(?string $text, array $data): string
    {
        return trim((string) preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', function (array $m) use ($data): string {
            if (! array_key_exists($m[1], $data)) {
                return $m[0];
            }

            return self::flat($data[$m[1]]);
        }, (string) $text));
    }

    public static function html(?string $text, array $data): string
    {
        $blocks = [];
        $paragraph = [];
        $list = null;
        $flushParagraph = function () use (&$paragraph, &$blocks): void {
            if ($paragraph !== []) {
                $blocks[] = '<p style="margin:0 0 16px;line-height:1.6;">'.implode('<br>', $paragraph).'</p>';
                $paragraph = [];
            }
        };
        $flushList = function () use (&$list, &$blocks): void {
            if ($list !== null) {
                $tag = $list['tag'];
                $items = implode('', array_map(fn ($i) => '<li style="margin:0 0 6px;line-height:1.6;">'.$i.'</li>', $list['items']));
                $blocks[] = "<{$tag} style=\"margin:0 0 16px;padding-left:22px;\">{$items}</{$tag}>";
                $list = null;
            }
        };

        foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
            if (trim($line) === '') {
                $flushParagraph();
                $flushList();

                continue;
            }
            if (preg_match('/^\s*\{\{\s*details\s*\}\}\s*$/i', $line)) {
                $flushParagraph();
                $flushList();
                $blocks[] = self::detailsTable($data['details'] ?? null);

                continue;
            }
            if (preg_match(self::LIST_LINE, $line, $m)) {
                $flushParagraph();
                $tag = $m[1] !== '' ? 'ul' : 'ol';
                if ($list !== null && $list['tag'] !== $tag) {
                    $flushList();
                }
                $list ??= ['tag' => $tag, 'items' => []];
                $list['items'][] = self::inline($m[3], $data);

                continue;
            }
            $flushList();
            $paragraph[] = self::inline($line, $data);
        }
        $flushParagraph();
        $flushList();

        return implode("\n", $blocks);
    }

    public static function text(?string $text, array $data): string
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
            if (preg_match('/^\s*\{\{\s*details\s*\}\}\s*$/i', $line)) {
                $details = $data['details'] ?? null;
                if (is_array($details)) {
                    foreach ($details as $label => $value) {
                        $out[] = "{$label}: ".self::flat($value);
                    }
                } elseif ($details !== null) {
                    $out[] = self::flat($details);
                }

                continue;
            }
            $line = preg_replace('/\[([^\]]+)\]\(([^)\s]+)\)/', '$1 ($2)', $line);
            $line = preg_replace('/\*\*(.+?)\*\*|__(.+?)__|(?<![*\w])\*(?=\S)(.+?)(?<=\S)\*(?![*\w])/', '$1$2$3', $line);
            $out[] = self::fill($line, $data);
        }

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $out)));
    }

    /** The placeholders a text uses. */
    public static function placeholdersIn(?string ...$texts): array
    {
        preg_match_all('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', implode(' ', array_map('strval', $texts)), $m);

        return array_values(array_unique($m[1]));
    }

    private static function inline(string $line, array $data): string
    {
        $html = e($line);
        $html = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function (array $m) use ($data): string {
            $url = self::fill(html_entity_decode($m[2], ENT_QUOTES), $data);
            if (! preg_match('#^(https?:|mailto:|tel:)#i', $url)) {
                return $m[1];
            }

            return '<a href="'.e($url).'" style="color:#012169;font-weight:bold;">'.$m[1].'</a>';
        }, $html);
        $html = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $html);
        $html = preg_replace('/__(.+?)__/', '<u>$1</u>', $html);
        $html = preg_replace('/(?<![*\w])\*(?=\S)(.+?)(?<=\S)\*(?![*\w])/', '<em>$1</em>', $html);

        return preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', function (array $m) use ($data): string {
            if (! array_key_exists($m[1], $data)) {
                return $m[0];
            }

            return nl2br(e(self::flat($data[$m[1]])), false);
        }, $html);
    }

    private static function detailsTable(mixed $details): string
    {
        if (! is_array($details)) {
            return $details === null || $details === '' ? '' : '<p style="margin:0 0 16px;line-height:1.6;">'.nl2br(e(self::flat($details)), false).'</p>';
        }
        $rows = '';
        foreach ($details as $label => $value) {
            $value = self::flat($value);
            if ($value === '') {
                continue;
            }
            $rows .= '<tr><td style="padding:9px 12px;border-bottom:1px solid #e6ebf3;color:#5b6b86;font-size:13px;width:38%;vertical-align:top;">'.e((string) $label).'</td>'
                .'<td style="padding:9px 12px;border-bottom:1px solid #e6ebf3;color:#0f1f3d;font-size:14px;vertical-align:top;">'.nl2br(e($value), false).'</td></tr>';
        }

        return $rows === '' ? '' : '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px;border:1px solid #e6ebf3;border-radius:12px;border-collapse:separate;overflow:hidden;background:#f8fafd;">'.$rows.'</table>';
    }

    private static function flat(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (is_array($value)) {
            return implode(', ', array_filter(array_map(fn ($v) => self::flat($v), $value), fn ($v) => $v !== ''));
        }

        return trim((string) $value);
    }
}
