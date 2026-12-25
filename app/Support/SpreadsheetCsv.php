<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public static function download(string $filename, Builder $query, array $header, callable $row): StreamedResponse
    {
        return response()->streamDownload(static function () use ($query, $header, $row): void {
            $handle = fopen('php://output', 'wb');
            try {
                self::writeRow($handle, $header);
                foreach ($query->lazy(500) as $record) {
                    self::writeRow($handle, $row($record));
                }
            } finally {
                fclose($handle);
            }
        }, $filename, ['Content-Type' => 'text/csv']);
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
