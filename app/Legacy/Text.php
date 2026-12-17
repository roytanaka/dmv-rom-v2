<?php

namespace App\Legacy;

/**
 * Legacy text to UTF-8 (spec #1114).
 *
 * Legacy's tables are latin1, and the Legacy app writes to them over a latin1 connection, mostly
 * from UTF-8 pages. So a latin1 column usually holds UTF-8 bytes: "’" is stored as the three
 * bytes E2 80 99, which read as "â€™" when taken for latin1. Older rows and a few
 * windows-1252 pages stored real cp1252 bytes instead: "’" as the one byte 92. Over the `legacy`
 * connection, which is latin1 too, the server hands back those bytes as they were written (for
 * the few columns declared utf8 it converts back to the same bytes).
 *
 * So: bytes that are valid UTF-8 are already right. Anything else is cp1252, where the 80 to 9F
 * range holds the curly quotes and dashes that plain ISO-8859-1 would turn into control codes.
 */
final class Text
{
    public static function toUtf8(string $bytes): string
    {
        if (mb_check_encoding($bytes, 'UTF-8')) {
            return $bytes;
        }

        return mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
    }
}
