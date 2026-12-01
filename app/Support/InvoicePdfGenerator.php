<?php

namespace App\Support;

final class InvoicePdfGenerator
{
    /**
     * Render a self-contained multi-page PDF 1.4 document with wrapped descriptions,
     * page-continuation line item tables, frozen org/customer snapshots, totals, and terms.
     */
    public static function render(array $invoiceData): string
    {
        $lines = self::buildTextLines($invoiceData);
        $pages = array_chunk($lines, 42);
        if ($pages === []) {
            $pages = [['Invoice '.($invoiceData['invoice_number'] ?? '')]];
        }

        $totalPages = count($pages);
        $objects = [];

        // Object 1: Catalog, Object 2: Pages (placeholder), Object 3: Helvetica font
        $objects[1] = '1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj';
        $objects[3] = '3 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj';

        $pageRefs = [];
        $nextId = 4;

        foreach ($pages as $index => $pageLines) {
            $pageNum = $index + 1;
            $pageLines[] = '';
            $pageLines[] = "Page {$pageNum} of {$totalPages} — ".($invoiceData['invoice_number'] ?? '');

            $stream = self::buildPageStream($pageLines);
            $contentId = $nextId++;
            $pageId = $nextId++;

            $objects[$contentId] = "{$contentId} 0 obj << /Length ".strlen($stream)." >> stream\n{$stream}\nendstream endobj";
            $objects[$pageId] = "{$pageId} 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >> >> /Contents {$contentId} 0 R >> endobj";
            $pageRefs[] = "{$pageId} 0 R";
        }

        $objects[2] = '2 0 obj << /Type /Pages /Kids ['.implode(' ', $pageRefs).'] /Count '.count($pageRefs).' >> endobj';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $body."\n";
        }

        $xrefOffset = strlen($pdf);
        $maxId = max(array_keys($objects));
        $pdf .= "xref\n0 ".($maxId + 1)."\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= $maxId; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer << /Size ".($maxId + 1)." /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }

    private static function buildTextLines(array $d): array
    {
        $out = [];
        $out[] = 'INVOICE: '.($d['invoice_number'] ?? '').'  ['.strtoupper((string) ($d['status'] ?? 'issued')).']';
        $out[] = 'From: '.($d['org_legal_name'] ?? 'FameWoven Operations LLC').' — '.($d['org_address'] ?? '');
        $out[] = 'Tax ID: '.($d['org_tax_id'] ?? 'N/A').' | Template: '.($d['template'] ?? 'standard');
        $out[] = 'Bill To: '.($d['client_name'] ?? '');
        if (! empty($d['customer_billing_address'])) {
            foreach (self::wrap((string) $d['customer_billing_address'], 80) as $w) {
                $out[] = '  '.$w;
            }
        }
        $out[] = 'Issue Date: '.($d['issue_date'] ?? '').' | Due Date: '.($d['due_date'] ?? '').' | Currency: '.($d['currency'] ?? 'USD');
        $out[] = str_repeat('-', 78);
        $out[] = 'LINE ITEMS:';

        foreach (($d['items'] ?? []) as $idx => $item) {
            $desc = trim((string) ($item['description'] ?? 'Service'));
            $qty = (string) ($item['quantity'] ?? '1');
            $unit = trim((string) ($item['unit'] ?? ''));
            $price = (string) ($item['unit_price'] ?? '0');
            $amt = (string) ($item['amount'] ?? '0');
            $wrapped = self::wrap(($idx + 1).'. '.$desc, 74);
            foreach ($wrapped as $line) {
                $out[] = $line;
            }
            $out[] = '   Qty: '.$qty.($unit !== '' ? ' '.$unit : '').'  x  Unit Price: '.$price.'  =  Amount: '.$amt.' '.($d['currency'] ?? '');
        }

        $out[] = str_repeat('-', 78);
        $out[] = 'Subtotal: '.($d['subtotal'] ?? '0.00').' '.($d['currency'] ?? '');
        $out[] = 'Discount: '.($d['discount_amount'] ?? '0.00').' '.($d['currency'] ?? '');
        $out[] = 'Net: '.($d['net_amount'] ?? '0.00').' '.($d['currency'] ?? '');
        $out[] = 'Tax ('.($d['tax_mode'] ?? 'none').' @ '.($d['tax_rate'] ?? '0').'%): '.($d['tax_amount'] ?? '0.00').' '.($d['currency'] ?? '');
        $out[] = 'TOTAL DUE: '.($d['total'] ?? '0.00').' '.($d['currency'] ?? '');

        if (! empty($d['payment_terms'])) {
            $out[] = '';
            $out[] = 'Payment Terms:';
            foreach (self::wrap((string) $d['payment_terms'], 78) as $w) {
                $out[] = '  '.$w;
            }
        }
        if (! empty($d['notes'])) {
            $out[] = 'Notes:';
            foreach (self::wrap((string) $d['notes'], 78) as $w) {
                $out[] = '  '.$w;
            }
        }

        return $out;
    }

    private static function buildPageStream(array $lines): string
    {
        $commands = ["BT", "/F1 10 Tf", "48 748 Td", "15 TL"];
        $first = true;
        foreach ($lines as $line) {
            $escaped = self::escapePdfText($line);
            $commands[] = $first ? "({$escaped}) Tj" : "T* ({$escaped}) Tj";
            $first = false;
        }
        $commands[] = "ET";

        return implode("\n", $commands);
    }

    private static function wrap(string $text, int $width): array
    {
        $clean = preg_replace('/[^\x20-\x7E]/', ' ', str_replace(["\r\n", "\r", "\n"], ' ', $text));
        $wrapped = wordwrap(trim((string) $clean), $width, "\n", true);

        return $wrapped === '' ? [''] : explode("\n", $wrapped);
    }

    private static function escapePdfText(string $text): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '';

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);
    }
}
