<?php

declare(strict_types=1);

namespace Windwalker\Core\Mailer;

/**
 * Replaces `:name` variables with opaque alphanumeric markers before Markdown is parsed, then fills in the
 * values when the final HTML is printed. Values never reach the Markdown parser, so they only need to be
 * escaped for the HTML context which they end up in.
 *
 * @internal
 */
class MailBindings
{
    protected const string VARIABLE_REGEX = '/(?:(?<!\\\\)(\\\\+)|(?<![A-Za-z0-9\\\\])):([A-Za-z](?:\w*[A-Za-z0-9])?)/';

    protected const string TAG_REGEX = '/<[a-z](?:"[^"]*"|\'[^\']*\'|[^>"\'])*>/i';

    protected const string ATTRIBUTE_REGEX = '/([^\s"\'<>\/=]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/';

    protected const array URL_ATTRIBUTES = ['href', 'src'];

    protected array $values = [];

    protected string $prefix;

    public function __construct()
    {
        // Random prefix, so bound values and message text can not forge a marker.
        $this->prefix = 'wwb' . bin2hex(random_bytes(8));
    }

    public function set(string $name, string $value): void
    {
        $this->values[$name] = $value;
    }

    public function mark(string $text, bool $markdown): string
    {
        return preg_replace_callback(
            self::VARIABLE_REGEX,
            function (array $matches) use ($markdown) {
                $count = strlen($matches[1]);
                $escaped = $count % 2 === 1;

                // The Markdown parser will collapse the remaining backslash pairs by itself.
                $slashes = str_repeat('\\', $markdown ? $count - $count % 2 : intdiv($count, 2));

                return $slashes . $this->prefix . ($escaped ? 'e' : 'v') . bin2hex($matches[2]) . 'z';
            },
            $text
        );
    }

    public function resolve(string $html): string
    {
        if (!str_contains($html, $this->prefix)) {
            return $html;
        }

        $html = preg_replace_callback(
            self::TAG_REGEX,
            fn(array $tag) => preg_replace_callback(
                self::ATTRIBUTE_REGEX,
                fn(array $attr) => $this->resolveAttribute($attr[0], $attr[1], $attr[3] ?? $attr[2]),
                $tag[0]
            ),
            $html
        );

        return $this->replaceMarkers($html, static fn(string $value) => static::escapeHtml($value));
    }

    protected function resolveAttribute(string $origin, string $name, string $value): string
    {
        if (!str_contains($value, $this->prefix)) {
            return $origin;
        }

        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $value = in_array(strtolower($name), self::URL_ATTRIBUTES, true)
            ? $this->resolveUrl($value)
            : $this->replaceMarkers($value, static fn(string $value) => $value);

        return $name . '="' . static::escapeHtml($value) . '"';
    }

    protected function resolveUrl(string $url): string
    {
        $isMail = stripos($url, 'mailto:') === 0;

        $url = $this->replaceMarkers(
            $url,
            static function (string $value, int $offset) use ($isMail) {
                // A leading variable may hold a whole URL, so its delimiters must be kept.
                if ($offset === 0) {
                    return preg_replace_callback(
                        '/[^A-Za-z0-9\-._~:\/?#\[\]@!$&\'()*+,;=%]|%(?![0-9A-Fa-f]{2})/',
                        static fn(array $matches) => rawurlencode($matches[0]),
                        $value
                    );
                }

                $value = rawurlencode($value);

                return $isMail ? str_replace('%40', '@', $value) : $value;
            }
        );

        return preg_match('/^(?:javascript|vbscript|file|data):/i', $url) ? '' : $url;
    }

    /**
     * @param  string                         $text
     * @param  \Closure(string, int): string  $escape
     *
     * @return  string
     */
    protected function replaceMarkers(string $text, \Closure $escape): string
    {
        return preg_replace_callback(
            '/' . $this->prefix . '([ev])([0-9a-f]+)z/',
            function (array $matches) use ($escape) {
                $name = hex2bin($matches[2][0]);

                if ($matches[1][0] === 'e' || !array_key_exists($name, $this->values)) {
                    return ':' . $name;
                }

                return $escape($this->values[$name], $matches[0][1]);
            },
            $text,
            flags: PREG_OFFSET_CAPTURE
        );
    }

    protected static function escapeHtml(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
