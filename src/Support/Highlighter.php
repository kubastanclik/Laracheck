<?php

namespace Phpguard\Laracheck\Support;

/**
 * Syntax highlighting for stack-trace code and SQL, rendered on the server into escaped HTML with
 * tok-* classes (colours come from the dashboard theme, so light and dark both work).
 */
class Highlighter
{
    private const PHP_CLASSES = [
        T_VARIABLE => 'tok-var',
        T_CONSTANT_ENCAPSED_STRING => 'tok-str',
        T_ENCAPSED_AND_WHITESPACE => 'tok-str',
        T_LNUMBER => 'tok-num',
        T_DNUMBER => 'tok-num',
        T_COMMENT => 'tok-cmt',
        T_DOC_COMMENT => 'tok-cmt',
    ];

    private const SQL_KEYWORDS = ['select', 'from', 'where', 'and', 'or', 'not', 'in', 'is', 'null', 'as', 'on', 'join', 'inner',
        'left', 'right', 'outer', 'cross', 'group', 'by', 'order', 'having', 'limit', 'offset', 'insert', 'into', 'values',
        'update', 'set', 'delete', 'distinct', 'union', 'all', 'exists', 'between', 'like', 'ilike', 'case', 'when', 'then',
        'else', 'end', 'asc', 'desc', 'count', 'sum', 'avg', 'min', 'max', 'create', 'table', 'alter', 'drop', 'index',
        'returning', 'with', 'for', 'lock', 'share', 'mode', 'true', 'false', 'default', 'begin', 'commit', 'rollback',
        'savepoint', 'release', 'pragma', 'show', 'using', 'coalesce', 'cast', 'interval', 'primary', 'key', 'unique',
        'references', 'foreign', 'constraint', 'if', 'replace', 'ignore', 'duplicate', 'conflict', 'do', 'nothing'];

    /**
     * @param  array<int, string>  $lines  line number => code (a few lines around the error)
     * @return array<int, string> line number => highlighted HTML
     */
    public static function php(array $lines): array
    {
        if ($lines === []) {
            return [];
        }

        $numbers = array_keys($lines);
        $code = implode("\n", $lines);

        // The excerpt may start in the middle of a doc block: reopen it so the tokenizer sees a comment.
        $prefix = self::startsInsideComment($lines) ? '/*' : '';

        $tokens = @token_get_all("<?php {$prefix}".$code);
        array_shift($tokens); // the open tag

        $out = [''];
        $previous = null;
        foreach ($tokens as $i => $token) {
            [$id, $text] = is_array($token) ? [$token[0], $token[1]] : [null, $token];

            if ($prefix !== '' && $i === 0) {
                $text = substr($text, strlen($prefix));
            }

            $class = $id === null ? null : self::phpClass($id, $text, $tokens, $i, $previous);
            if ($id !== T_WHITESPACE) {
                $previous = $id ?? $text;
            }

            foreach (explode("\n", $text) as $n => $part) {
                if ($n > 0) {
                    $out[] = '';
                }
                if ($part !== '') {
                    $escaped = e($part);
                    $out[count($out) - 1] .= $class ? "<span class=\"{$class}\">{$escaped}</span>" : $escaped;
                }
            }
        }

        $result = [];
        foreach ($numbers as $index => $number) {
            $result[$number] = $out[$index] ?? '';
        }

        return $result;
    }

    private const JS_KEYWORDS = ['await', 'async', 'break', 'case', 'catch', 'class', 'const', 'continue', 'default', 'delete', 'do',
        'else', 'export', 'extends', 'finally', 'for', 'from', 'function', 'if', 'import', 'in', 'instanceof', 'let', 'new', 'of',
        'return', 'static', 'super', 'switch', 'this', 'throw', 'try', 'typeof', 'var', 'void', 'while', 'yield', 'true', 'false',
        'null', 'undefined'];

    /**
     * JavaScript / TypeScript lines (source-mapped browser frames). Line by line: a comment or template
     * string spanning lines is only highlighted on its own lines, which is fine for a short excerpt.
     *
     * @param  array<int, string>  $lines
     * @return array<int, string>
     */
    public static function js(array $lines): array
    {
        $pattern = '~(//.*$|/\*.*?(?:\*/|$))|("(?:[^"\\\\]|\\\\.)*"?|\'(?:[^\'\\\\]|\\\\.)*\'?|`(?:[^`\\\\]|\\\\.)*`?)|(\b\d+(?:\.\d+)?\b)|([A-Za-z_$][\w$]*)(?=\s*\()|([A-Za-z_$][\w$]*)|([\s\S])~';

        return array_map(fn (string $line) => preg_replace_callback($pattern, function (array $m) {
            $text = e($m[0]);

            return match (true) {
                ($m[1] ?? '') !== '' => "<span class=\"tok-cmt\">{$text}</span>",
                ($m[2] ?? '') !== '' => "<span class=\"tok-str\">{$text}</span>",
                ($m[3] ?? '') !== '' => "<span class=\"tok-num\">{$text}</span>",
                ($m[4] ?? '') !== '' => in_array($m[0], self::JS_KEYWORDS, true) ? "<span class=\"tok-kw\">{$text}</span>" : "<span class=\"tok-fn\">{$text}</span>",
                ($m[5] ?? '') !== '' && in_array($m[0], self::JS_KEYWORDS, true) => "<span class=\"tok-kw\">{$text}</span>",
                ($m[5] ?? '') !== '' && ctype_upper($m[0][0]) => "<span class=\"tok-cls\">{$text}</span>",
                default => $text,
            };
        }, $line), $lines);
    }

    public static function sql(?string $sql): string
    {
        if ($sql === null || $sql === '') {
            return '';
        }

        // strings | quoted identifiers | placeholders | numbers | words | anything else (escaped as is)
        $pattern = '/(\'(?:[^\'\\\\]|\\\\.|\'\')*\'?)|("[^"]*"?|`[^`]*`?)|(\?|(?<![\w:]):[a-z_]\w*|\$\d+)|(\b\d+(?:\.\d+)?\b)|([a-z_]\w*)|([\s\S])/i';

        return preg_replace_callback($pattern, function (array $m) {
            $text = e($m[0]);

            return match (true) {
                ($m[1] ?? '') !== '' => "<span class=\"tok-str\">{$text}</span>",
                ($m[2] ?? '') !== '' => "<span class=\"tok-id\">{$text}</span>",
                ($m[3] ?? '') !== '' => "<span class=\"tok-var\">{$text}</span>",
                ($m[4] ?? '') !== '' => "<span class=\"tok-num\">{$text}</span>",
                ($m[5] ?? '') !== '' && in_array(strtolower($m[0]), self::SQL_KEYWORDS, true) => "<span class=\"tok-kw\">{$text}</span>",
                default => $text,
            };
        }, $sql);
    }

    private static function phpClass(int $id, string $text, array $tokens, int $i, mixed $previous): ?string
    {
        if (isset(self::PHP_CLASSES[$id])) {
            return self::PHP_CLASSES[$id];
        }

        if ($id === T_STRING || $id === T_NAME_QUALIFIED || $id === T_NAME_FULLY_QUALIFIED) {
            if (in_array(strtolower($text), ['true', 'false', 'null'], true)) {
                return 'tok-kw';
            }
            if (in_array($previous, [T_NEW, T_EXTENDS, T_IMPLEMENTS, T_INSTANCEOF, T_CATCH], true)
                || self::nextSignificant($tokens, $i) === T_DOUBLE_COLON
                || ctype_upper($text[0] ?? '') && $id !== T_STRING) {
                return 'tok-cls';
            }
            if (self::nextSignificant($tokens, $i) === '(') {
                return 'tok-fn';
            }

            return null;
        }

        $name = token_name($id);
        if ($name === 'T_STRING_CAST' || str_ends_with($name, '_CAST')) {
            return 'tok-kw';
        }

        return preg_match('/^[a-z_]+$/i', $text) && ! in_array($id, [T_WHITESPACE, T_INLINE_HTML], true) ? 'tok-kw' : null;
    }

    /** " * @param …" lines followed by the comment's end (or nothing but such lines). */
    private static function startsInsideComment(array $lines): bool
    {
        if (! str_starts_with(ltrim((string) reset($lines)), '*')) {
            return false;
        }

        foreach ($lines as $line) {
            if (str_contains($line, '/*')) {
                return false;
            }
            if (str_contains($line, '*/')) {
                return true;
            }
            if (! str_starts_with(ltrim($line), '*')) {
                return false;
            }
        }

        return true;
    }

    private static function nextSignificant(array $tokens, int $i): mixed
    {
        for ($j = $i + 1; $j < count($tokens); $j++) {
            $token = $tokens[$j];
            if (is_array($token) && $token[0] === T_WHITESPACE) {
                continue;
            }

            return is_array($token) ? $token[0] : $token;
        }

        return null;
    }
}
