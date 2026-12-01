<?php

namespace App\Support;

use RuntimeException;

class SpreadsheetCsv
{
    private const UNSAFE_TEXT_PREFIX = '/\A[\p{Z}\p{Cf}]*(?:\p{Cc}|[=+\-@＝＋－＠])/u';

    /**
     * @param  resource  $stream
     * @param  list<string|int|float|bool|null>  $fields
     */
    public static function writeRow($stream, array $fields): void
    {
        if (fputcsv($stream, array_map(self::cell(...), $fields), escape: '') === false) {
            throw new RuntimeException('The CSV row could not be written.');
        }
    }

    private static function cell(string|int|float|bool|null $value): string|int|float|bool|null
    {
        // Treat malformed UTF-8 as text too when the prefix check cannot classify it.
        if (is_string($value) && preg_match(self::UNSAFE_TEXT_PREFIX, $value) !== 0) {
            return "'".$value;
        }

        return $value;
    }
}
