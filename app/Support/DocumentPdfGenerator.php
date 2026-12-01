<?php

namespace App\Support;

use RuntimeException;

final class DocumentPdfGenerator
{
    public const MAX_PAGES = 100;

    /**
     * Render clean white-page PDF (%PDF-1.4) directly from document data without dark app UI chrome (8.10, AC5).
     *
     * @param  array{title: string, status: string, revision: int, body_text: string, exported_at: string}  $doc
     */
    public static function render(array $doc): string
    {
        $title = self::cleanText((string) ($doc['title'] ?? 'Untitled Document'));
        $status = strtoupper((string) ($doc['status'] ?? 'DRAFT'));
        $revision = (int) ($doc['revision'] ?? 1);
        $exportedAt = self::cleanText((string) ($doc['exported_at'] ?? now()->toDateTimeString()));
        $body = self::cleanText((string) ($doc['body_text'] ?? ''));

        $wrappedLines = self::wrapParagraphs($body, 88);
        $linesPerPage = 44;
        $chunks = array_chunk($wrappedLines !== [] ? $wrappedLines : [''], $linesPerPage);

        if (count($chunks) > self::MAX_PAGES) {
            throw new RuntimeException('Document exceeds maximum PDF export limit of '.self::MAX_PAGES.' pages.');
        }

        $totalPages = max(1, count($chunks));
        $pageObjects = [];

        foreach ($chunks as $pageIdx => $pageLines) {
            $pageNum = $pageIdx + 1;
            $stream = "BT\n/F1 16 Tf\n50 760 Td\n(".self::escapePdf($title).") Tj\n";
            $stream .= "/F1 9 Tf\n0 -16 Td\n(".self::escapePdf("Status: {$status} | Revision v{$revision} | Exported {$exportedAt}"). ") Tj\n";
            $stream .= "/F1 11 Tf\n0 -24 Td\n";

            foreach ($pageLines as $line) {
                $stream .= '('.self::escapePdf($line).") Tj\n0 -14 Td\n";
            }

            $stream .= "ET\nBT\n/F1 8 Tf\n50 32 Td\n(".self::escapePdf("Page {$pageNum} of {$totalPages} — FameWoven Document Export (White Paper Print View)").") Tj\nET\n";
            $pageObjects[] = $stream;
        }

        $objects = [];
        // 1: Catalog, 2: Pages, 3: Font
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $pageKids = [];
        $objId = 4;

        $contentIds = [];
        $pageIds = [];
        foreach ($pageObjects as $stream) {
            $contentId = $objId++;
            $pageId = $objId++;
            $objects[$contentId] = "<< /Length ".strlen($stream)." >>\nstream\n{$stream}endstream";
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >> >> /Contents {$contentId} 0 R >>";
            $pageKids[] = "{$pageId} 0 R";
        }

        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $pageKids).'] /Count '.count($pageKids).' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $num => $bodyObj) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$bodyObj}\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $maxObj = max(array_keys($objects));
        $pdf .= "xref\n0 ".($maxObj + 1)."\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxObj; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size ".($maxObj + 1)." /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

        return $pdf;
    }

    private static function wrapParagraphs(string $text, int $width): array
    {
        $lines = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $para) {
            $trimmed = trim($para);
            if ($trimmed === '') {
                $lines[] = '';
                continue;
            }
            $wrapped = wordwrap($trimmed, $width, "\n", true);
            foreach (explode("\n", $wrapped) as $wl) {
                $lines[] = $wl;
            }
        }

        return $lines;
    }

    private static function cleanText(string $value): string
    {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        return preg_replace('/[^\x0A\x0D\x20-\x7E]/', ' ', $ascii !== false ? $ascii : $value) ?? '';
    }

    private static function escapePdf(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}
