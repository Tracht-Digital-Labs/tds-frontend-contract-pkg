<?php
declare(strict_types=1);

namespace Tds\Frontend\Contract;

/**
 * Turns a {@see MailTemplate} and its values into subject, HTML and plain text.
 *
 * The body is plain text with little markup, so an editor can break neither the
 * layout nor the escaping:
 *
 *   - a blank line starts a new paragraph,
 *   - lines starting with `> ` form a highlighted box,
 *   - `**bold**` and `[label](https://…)`,
 *   - `{{name}}` is a value, `{{button}}` on its own line places the button
 *     (without it the button follows the text).
 *
 * A line whose placeholders are all empty is left out ("Firma: {{company}}").
 *
 * Values come from visitors. They are inserted in one pass and escaped, so
 * neither markup nor a `{{…}}` inside a value has any effect.
 *
 * The HTML is a fragment; the base's Mailer puts the brand frame around it.
 */
final class MailTemplateRenderer
{
    /** Marks the place of the button; not available as a placeholder name. */
    public const BUTTON = 'button';

    private const SUBJECT_MAX = 200;

    /** tds-shared's tokens `--color-accent`, `--color-ink`, `--color-soft`; a mail cannot read CSS variables. */
    private const ACCENT = '#820933';
    private const INK = '#1a1a17';
    private const SOFT = '#f1efe8';

    private const INLINE = '/\*\*(?<bold>.+?)\*\*|\[(?<label>[^\]\n]+)\]\((?<url>[^)\s]+)\)|\{\{\s*(?<name>[a-z][a-z0-9_]*)\s*\}\}/u';

    /**
     * @param array<string,scalar|null> $values
     * @param array<string,string>      $texts  replacements for {@see MailTemplate::defaults()}
     * @return array{subject:string,html:string,text:string}
     */
    public static function render(MailTemplate $template, array $values, array $texts = []): array
    {
        $values = array_map(static fn ($value): string => trim(str_replace("\r\n", "\n", (string) $value)), $values);
        $parts = [...$template->defaults(), ...$texts];

        $html = [];
        $text = [];
        $heading = self::plain($parts['heading'], $values);
        if ($heading !== '') {
            $html[] = '<h1 style="margin:0 0 20px;font-size:24px;line-height:1.3;font-weight:bold;color:' . self::INK . '">'
                . self::escape($heading) . '</h1>';
            $text[] = $heading;
        }

        $button = self::button($template, $parts['button'], $values);
        foreach (self::blocks($parts['body'], $values) as $block) {
            if ($block === self::BUTTON) {
                if ($button !== null) {
                    $html[] = $button['html'];
                    $text[] = $button['text'];
                    $button = null;
                }
                continue;
            }
            $html[] = self::block($block['lines'], $block['boxed'], $values);
            $text[] = implode("\n", array_map(static fn (string $line): string => self::plain($line, $values), $block['lines']));
        }
        if ($button !== null) {
            $html[] = $button['html'];
            $text[] = $button['text'];
        }

        return [
            'subject' => self::subject($parts['subject'], $values),
            'html' => implode("\n", $html),
            'text' => implode("\n\n", $text) . "\n",
        ];
    }

    /**
     * A short text with the same bold and links but no values, such as the footer.
     *
     * @return array{html:string,text:string}
     */
    public static function markup(string $source): array
    {
        $lines = preg_split('/\R/u', trim($source)) ?: [];
        return [
            'html' => implode('<br>', array_map(static fn (string $line): string => self::html($line, []), $lines)),
            'text' => implode("\n", array_map(static fn (string $line): string => self::plain($line, []), $lines)),
        ];
    }

    /** @return list<string> the placeholder names a text uses, in order */
    public static function placeholdersIn(string $text): array
    {
        preg_match_all('/\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/u', $text, $found);
        return $found[1];
    }

    /** https and mailto; http on localhost only. */
    public static function isSafeUrl(string $url): bool
    {
        if (preg_match('/[\s\p{C}]/u', $url) !== 0) {
            return false;
        }
        $parts = parse_url($url);
        return match ($parts['scheme'] ?? '') {
            'https' => ($parts['host'] ?? '') !== '',
            'mailto' => ($parts['path'] ?? '') !== '',
            'http' => in_array($parts['host'] ?? '', ['localhost', '127.0.0.1'], true),
            default => false,
        };
    }

    /**
     * @param array<string,string> $values
     * @return list<array{lines:list<string>,boxed:bool}|string> a paragraph, a box or {@see BUTTON}
     */
    private static function blocks(string $body, array $values): array
    {
        $blocks = [];
        $lines = [];
        $boxed = false;
        $close = static function () use (&$blocks, &$lines, &$boxed): void {
            if ($lines !== []) {
                $blocks[] = ['lines' => $lines, 'boxed' => $boxed];
            }
            $lines = [];
        };
        foreach (preg_split('/\R/u', trim($body)) ?: [] as $line) {
            $line = rtrim($line);
            if ($line === '') {
                $close();
                continue;
            }
            if (preg_match('/^\s*\{\{\s*' . self::BUTTON . '\s*\}\}$/', $line) === 1) {
                $close();
                $blocks[] = self::BUTTON;
                continue;
            }
            $isBoxed = str_starts_with($line, '>');
            if ($isBoxed !== $boxed) {
                $close();
                $boxed = $isBoxed;
            }
            $line = $isBoxed ? ltrim(substr($line, 1)) : $line;
            if (!self::hasOnlyEmptyValues($line, $values)) {
                $lines[] = $line;
            }
        }
        $close();
        return $blocks;
    }

    /** @param array<string,string> $values */
    private static function hasOnlyEmptyValues(string $line, array $values): bool
    {
        $names = self::placeholdersIn($line);
        return $names !== [] && implode('', array_map(static fn (string $name): string => $values[$name] ?? '', $names)) === '';
    }

    /**
     * @param list<string>         $lines
     * @param array<string,string> $values
     */
    private static function block(array $lines, bool $boxed, array $values): string
    {
        $html = implode('<br>', array_map(static fn (string $line): string => self::html($line, $values), $lines));
        if (!$boxed) {
            return '<p style="margin:0 0 16px;line-height:1.6">' . $html . '</p>';
        }
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px">'
            . '<tr><td bgcolor="' . self::SOFT . '" style="padding:16px 20px;background-color:' . self::SOFT
            . ';border-left:4px solid ' . self::ACCENT . ';line-height:1.7;word-break:break-word">' . $html . '</td></tr></table>';
    }

    /**
     * @param array<string,string> $values
     * @return array{html:string,text:string}|null
     */
    private static function button(MailTemplate $template, string $label, array $values): ?array
    {
        $url = $values[$template->buttonPlaceholder] ?? '';
        if (!self::isSafeUrl($url)) {
            return null;
        }
        $label = self::plain($label, $values);
        // An emptied label must not take the link with it.
        $label = $label !== '' ? $label : self::plain($template->button, $values);
        // Outlook ignores the padding of a link, so the cell brings it there.
        $html = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 24px"><tr>'
            . '<td bgcolor="' . self::ACCENT . '" style="background-color:' . self::ACCENT . ';border-radius:6px;mso-padding-alt:13px 24px">'
            . '<a href="' . self::escape($url) . '" style="display:inline-block;padding:13px 24px;color:#ffffff;'
            . 'font-weight:bold;text-decoration:none">' . self::escape($label) . '</a></td></tr></table>';
        return ['html' => $html, 'text' => "{$label}: {$url}"];
    }

    /** @param array<string,string> $values */
    private static function html(string $text, array $values): string
    {
        return self::replace(
            $text,
            self::escape(...),
            static fn (string $value): string => nl2br(self::escape($value), false),
            static fn (string $inner): string => '<strong>' . self::html($inner, $values) . '</strong>',
            static fn (string $label, string $url): string => '<a href="' . self::escape($url) . '" style="color:'
                . self::ACCENT . '">' . self::html($label, $values) . '</a>',
            $values,
        );
    }

    /** @param array<string,string> $values */
    private static function plain(string $text, array $values): string
    {
        return trim(self::replace(
            $text,
            static fn (string $literal): string => $literal,
            static fn (string $value): string => $value,
            static fn (string $inner): string => self::plain($inner, $values),
            static fn (string $label, string $url): string => self::plain($label, $values) . ": {$url}",
            $values,
        ));
    }

    /**
     * Walks the template text once; what a callback returns is never read again.
     *
     * @param callable(string):string        $literal
     * @param callable(string):string        $value
     * @param callable(string):string        $bold
     * @param callable(string,string):string $link
     * @param array<string,string>           $values
     */
    private static function replace(
        string $text,
        callable $literal,
        callable $value,
        callable $bold,
        callable $link,
        array $values,
    ): string {
        $out = '';
        $offset = 0;
        preg_match_all(self::INLINE, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        foreach ($matches as $match) {
            [$whole, $start] = $match[0];
            $out .= $literal(substr($text, $offset, $start - $offset));
            $offset = $start + strlen($whole);
            if ($match['bold'][0] !== null) {
                $out .= $bold($match['bold'][0]);
            } elseif ($match['name'][0] !== null) {
                $out .= $value($values[$match['name'][0]] ?? '');
            } else {
                $url = self::replaceValues($match['url'][0], $values);
                $out .= self::isSafeUrl($url) ? $link($match['label'][0], $url) : $literal($match['label'][0]);
            }
        }
        return $out . $literal(substr($text, $offset));
    }

    /** @param array<string,string> $values */
    private static function replaceValues(string $text, array $values): string
    {
        return (string) preg_replace_callback(
            '/\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/u',
            static fn (array $match): string => $values[$match[1]] ?? '',
            $text,
        );
    }

    /**
     * One line without control characters: a value must not add a header.
     *
     * @param array<string,string> $values
     */
    private static function subject(string $text, array $values): string
    {
        $line = (string) preg_replace('/[\p{C}\s]+/u', ' ', self::replaceValues($text, $values));
        return mb_substr(trim($line), 0, self::SUBJECT_MAX);
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
