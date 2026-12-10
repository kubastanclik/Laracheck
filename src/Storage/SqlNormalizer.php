<?php

namespace Phpguard\Laracheck\Storage;

class SqlNormalizer
{
    /** Collapse whitespace and variable-length IN lists so the same query always hashes the same. */
    public static function normalize(string $sql): string
    {
        $sql = trim(preg_replace('/\s+/', ' ', $sql));
        $sql = preg_replace('/\bin\s*\(\s*\?(\s*,\s*\?)*\s*\)/i', 'in (?)', $sql);

        // VALUES (?, ?), (?, ?) ... in bulk inserts
        return preg_replace('/(\(\s*\?(\s*,\s*\?)*\s*\))(\s*,\s*\(\s*\?(\s*,\s*\?)*\s*\))+/', '$1, ...', $sql);
    }

    public static function hash(string $sql): string
    {
        return sha1(strtolower(self::normalize($sql)));
    }
}
