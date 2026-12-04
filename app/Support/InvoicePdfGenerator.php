<?php

namespace App\Support;

final class InvoicePdfGenerator
{
    private const WIDTH = 595.28;

    private const HEIGHT = 841.89;

    private const LEFT = 46;

    private const RIGHT = 549;

    private const BODY_END = 776;

    private const PALETTES = [
        'light' => ['paper' => '0.984 0.988 0.976', 'ink' => '0.078 0.094 0.075', 'muted' => '0.318 0.345 0.314', 'line' => '0.749 0.773 0.714', 'panel' => '0.949 0.957 0.929'],
        'dark' => ['paper' => '0.063 0.082 0.063', 'ink' => '0.949 0.961 0.925', 'muted' => '0.702 0.737 0.682', 'line' => '0.325 0.376 0.306', 'panel' => '0.09 0.118 0.082'],
    ];

    private const ACCENTS = ['lime' => '0.784 0.949 0.235', 'black' => '0.078 0.094 0.075'];

    private array $pages = [];

    private array $commands = [];

    private float $y = 0;

    private readonly array $colors;

    private function __construct(private readonly array $invoice)
    {
        $this->colors = self::PALETTES[($invoice['invoice_theme'] ?? '') === 'dark' ? 'dark' : 'light'] + self::ACCENTS;
    }

    public static function render(array $invoiceData): string
    {
        $pdf = new self($invoiceData);

        return $pdf->document();
    }

    private function document(): string
    {
        $this->startPage(first: true);
        $this->billing();
        $this->items();
        $this->paymentAndTotals();
        $this->notes();
        $this->signatures();
        $this->pages[] = $this->commands;

        return $this->serialize();
    }

    private function startPage(bool $first = false): void
    {
        if ($this->commands !== []) {
            $this->pages[] = $this->commands;
        }

        $this->commands = ['q 1 0 0 -1 0 '.self::HEIGHT.' cm'];
        $this->box(0, 0, self::WIDTH, self::HEIGHT, 'paper');
        if (! $first) {
            $this->text(self::LEFT, 57, 'Famewoven', 16, bold: true);
            $this->text(self::RIGHT, 57, 'Invoice '.$this->value('invoice_number'), 10, right: true, color: 'muted');
            $this->rule(self::LEFT, self::RIGHT, 72);
            $this->y = 91;

            return;
        }

        $this->box(self::LEFT, 46, 44, 44, 'lime', radius: 9);
        $this->commands[] = $this->colors['black'].' rg 55 60 m 63 60 l 68 67 l 72 60 l 82 60 l 78 67 l 72 67 l 68 74 l 65 78 l h f 70 71 m 76 71 l 73 76 l 71 76 l h f';
        $this->text(103, 64, 'Famewoven', 17, bold: true);
        $this->text(103, 80, 'where influence is woven', 9, color: 'muted');
        $this->text(533, 75, 'I N V O I C E', 25, right: true);
        $this->box(541, 70, 5, 5, 'lime', radius: 2.5);
        if (in_array($this->value('status'), ['draft', 'voided'], true)) {
            $this->text(self::RIGHT, 91, strtoupper($this->value('status')), 8.5, bold: true, right: true);
        }
        $this->rule(self::LEFT, self::RIGHT, 106);

        $seller = $this->value('org_legal_name', 'FameWoven Operations LLC');
        $address = $this->value('org_address');
        $taxId = $this->value('org_tax_id');
        $sellerLines = self::wrap($seller.($address === '' ? '' : '  |  '.$address).($taxId === '' ? '' : '  |  Tax ID '.$taxId), 345, 8.5);
        foreach ($sellerLines as $index => $line) {
            $this->text(self::LEFT, 121 + 11 * $index, $line, 8.5, color: 'muted');
        }
        $this->text(self::RIGHT, 121, $this->value('support_email'), 8.5, right: true, color: 'muted', maxWidth: 148);
        $this->y = 140 + (count($sellerLines) - 1) * 11;
    }

    private function billing(): void
    {
        $columns = [
            ['Invoice no.', $this->value('invoice_number')],
            ['Issue date', $this->value('issue_date')],
            ['Due date', $this->value('due_date')],
        ];
        foreach ($columns as $index => [$label, $value]) {
            $x = self::LEFT + $index * 172;
            $this->label($x, $this->y, $label);
            $this->text($x, $this->y + 21, $value, 12, bold: true, maxWidth: 155);
            $this->rule($x, $x + 155, $this->y + 28, 'ink');
        }
        $this->y += 54;

        $party = $this->fieldLines([
            'Client / company name' => $this->value('customer_name', $this->value('client_name')),
            'Billing address' => $this->value('customer_billing_address'),
            'Contact name' => $this->value('customer_contact_name'),
            'Billing email' => $this->value('customer_billing_email'),
            'Customer tax ID' => $this->value('customer_tax_id'),
        ], 216);
        $project = $this->fieldLines([
            'Project name / reference' => $this->value('project_reference'),
            'Currency' => $this->value('currency', 'USD'),
            'PO / client ref.' => $this->value('customer_reference'),
            'Service period' => implode(' to ', array_filter([$this->value('service_start_date'), $this->value('service_end_date')], static fn (string $value): bool => $value !== '')),
        ], 216);
        do {
            $this->ensureRoom(125);
            $available = self::BODY_END - $this->y - 28;
            $partyPage = $this->takeFields($party, $available);
            $projectPage = $this->takeFields($project, $available);
            $height = max(97, $this->fieldHeight($partyPage), $this->fieldHeight($projectPage));
            $this->label(self::LEFT, $this->y, 'Billed to');
            $this->label(310, $this->y, 'Project details');
            $this->fieldBox(self::LEFT, $this->y + 10, 239, $height, $partyPage);
            $this->fieldBox(310, $this->y + 10, 239, $height, $projectPage);
            $this->y += $height + 28;
        } while ($party !== [] || $project !== []);
    }

    private function items(): void
    {
        $this->ensureRoom(58);
        $this->tableHeader();
        $items = $this->invoice['items'] ?? [];
        foreach ($items as $item) {
            $description = self::wrap((string) ($item['description'] ?? ''), 252, 9.5);
            $rowHeight = max(25, count($description) * 12 + 13);
            if ($this->y + $rowHeight > self::BODY_END) {
                $this->startPage();
                $this->tableHeader();
            }

            foreach ($description as $index => $line) {
                $this->text(self::LEFT + 3, $this->y + 14 + 12 * $index, $line, 9.5);
            }
            $quantity = trim(($item['quantity'] ?? '').' '.($item['unit'] ?? ''));
            $this->text(369, $this->y + 14, $quantity, 9, right: true, maxWidth: 58);
            $this->text(452, $this->y + 14, (string) ($item['unit_price'] ?? ''), 9.5, right: true, maxWidth: 77);
            $this->text(self::RIGHT - 3, $this->y + 14, (string) ($item['amount'] ?? ''), 9.5, bold: true, right: true, maxWidth: 85);
            $this->y += $rowHeight;
            $this->rule(self::LEFT, self::RIGHT, $this->y);
        }
        for ($blank = count($items); $blank < 4 && $this->y + 25 <= self::BODY_END; $blank++) {
            $this->y += 25;
            $this->rule(self::LEFT, self::RIGHT, $this->y);
        }
        $this->y += 23;
    }

    private function tableHeader(): void
    {
        $this->rule(self::LEFT, self::RIGHT, $this->y, 'ink', 1.1);
        $this->box(self::LEFT + 1, $this->y + 9, 4, 4, 'lime', radius: 2);
        $this->label(self::LEFT + 13, $this->y + 15, 'Description');
        $this->label(369, $this->y + 15, 'Qty', right: true);
        $this->label(452, $this->y + 15, 'Rate', right: true);
        $this->label(self::RIGHT - 3, $this->y + 15, 'Amount', right: true);
        $this->y += 23;
        $this->rule(self::LEFT, self::RIGHT, $this->y, 'ink');
    }

    private function paymentAndTotals(): void
    {
        $payment = $this->fieldLines([
            'Bank / platform' => $this->value('payment_platform'),
            'Account holder name' => $this->value('payment_account_name'),
            'Account no. / IBAN / email' => $this->value('payment_account_reference'),
        ], 249, showEmpty: true);
        $height = max(87, $this->fieldHeight($payment));
        $this->ensureRoom(max($height + 12, 124));
        $this->label(self::LEFT, $this->y, 'Payment details');
        $this->fieldBox(self::LEFT, $this->y + 10, 272, $height, $payment);

        $totals = [
            'Subtotal' => $this->value('subtotal', '0.00'),
            'Discount' => $this->value('discount', $this->value('discount_amount', '0.00')),
            $this->value('tax_mode') === 'inclusive' ? 'Tax included' : 'Tax' => $this->value('tax', $this->value('tax_amount', '0.00')),
        ];
        $currency = $this->value('currency', 'USD');
        $x = 349;
        $top = $this->y;
        foreach ($totals as $label => $value) {
            $this->label($x, $top, $label);
            $this->text(self::RIGHT, $top, $value.' '.$currency, 9.5, bold: true, right: true, maxWidth: 108);
            $this->rule($x, self::RIGHT, $top + 9);
            $top += 21;
        }
        $this->box($x, $top - 3, self::RIGHT - $x, 34, 'lime', radius: 7);
        $this->text($x + 11, $top + 18, 'TOTAL DUE', 9.5, bold: true, color: 'black');
        $this->text(self::RIGHT - 11, $top + 18, $this->value('total', '0.00').' '.$currency, 12, bold: true, right: true, color: 'black', maxWidth: 108);
        $this->y = max($top + 31, $this->y + $height + 10) + 19;
    }

    private function notes(): void
    {
        $lines = [];
        foreach (['Payment terms' => $this->value('terms', $this->value('payment_terms')), 'Notes' => $this->value('notes')] as $label => $value) {
            if ($value !== '') {
                array_push($lines, ...self::wrap($label.': '.$value, 477, 9.5));
            }
        }
        $chunks = array_chunk($lines === [] ? [''] : $lines, 41);
        foreach ($chunks as $chunk) {
            $height = max(34, 16 + count($chunk) * 12);
            $this->ensureRoom($height + 13);
            $this->label(self::LEFT, $this->y, 'Notes / terms');
            $this->box(self::LEFT, $this->y + 9, self::RIGHT - self::LEFT, $height, 'panel', 'line', 7);
            foreach ($chunk as $index => $line) {
                $this->text(self::LEFT + 11, $this->y + 25 + $index * 12, $line, 9.5);
            }
            $this->y += $height + 26;
        }
    }

    private function signatures(): void
    {
        $this->ensureRoom(49);
        foreach ([['Invoice prepared by', 'prepared_by'], ['Authorized by', 'authorized_by']] as $index => [$label, $field]) {
            $x = self::LEFT + $index * 264;
            $this->label($x, $this->y, $label);
            $this->text($x, $this->y + 23, $this->value($field), 10, maxWidth: 239);
            $this->rule($x, $x + 239, $this->y + 29, 'ink');
        }
    }

    private function fieldLines(array $fields, float $width, bool $showEmpty = false): array
    {
        $lines = [];
        foreach ($fields as $label => $value) {
            if ($showEmpty || $value !== '') {
                $lines[$label] = self::wrap($value, $width, 9.5);
            }
        }

        return $lines;
    }

    private function fieldHeight(array $fields): float
    {
        return 14 + count($fields) * 13 + array_sum(array_map('count', $fields)) * 11;
    }

    private function takeFields(array &$fields, float $available): array
    {
        $page = [];
        $left = $available - 14;
        foreach ($fields as $label => $lines) {
            $capacity = (int) floor(($left - 13) / 11);
            if ($capacity < 1) {
                break;
            }
            $page[$label] = array_slice($lines, 0, $capacity);
            $left -= 13 + count($page[$label]) * 11;
            if ($capacity < count($lines)) {
                $fields[$label] = array_slice($lines, $capacity);
                break;
            }
            unset($fields[$label]);
        }

        return $page;
    }

    private function fieldBox(float $x, float $y, float $width, float $height, array $fields): void
    {
        $this->box($x, $y, $width, $height, 'panel', 'line', 7);
        $top = $y + 14;
        foreach ($fields as $label => $lines) {
            $this->text($x + 11, $top, $label, 7.5, color: 'muted');
            foreach ($lines as $line) {
                $top += 11;
                $this->text($x + 11, $top, $line, 9.5);
            }
            $top += 13;
        }
    }

    private function ensureRoom(float $height): void
    {
        if ($this->y + $height > self::BODY_END) {
            $this->startPage();
        }
    }

    private function value(string $key, string $default = ''): string
    {
        return (string) ($this->invoice[$key] ?? $default);
    }

    private function label(float $x, float $y, string $label, bool $right = false): void
    {
        $this->text($x, $y, strtoupper($label), 7.8, bold: true, right: $right);
    }

    private function rule(float $from, float $to, float $y, string $color = 'line', float $weight = .55): void
    {
        $this->commands[] = sprintf('%s RG %.2F w %.2F %.2F m %.2F %.2F l S', $this->colors[$color], $weight, $from, $y, $to, $y);
    }

    private function box(float $x, float $y, float $width, float $height, string $fill, ?string $border = null, float $radius = 0): void
    {
        $right = $x + $width;
        $bottom = $y + $height;
        $c = $radius * .5523;
        $path = $radius === 0.0
            ? sprintf('%.2F %.2F %.2F %.2F re', $x, $y, $width, $height)
            : sprintf('%.2F %.2F m %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c h',
                $x + $radius, $y, $right - $radius, $y, $right - $radius + $c, $y, $right, $y + $radius - $c, $right, $y + $radius,
                $right, $bottom - $radius, $right, $bottom - $radius + $c, $right - $radius + $c, $bottom, $right - $radius, $bottom,
                $x + $radius, $bottom, $x + $radius - $c, $bottom, $x, $bottom - $radius + $c, $x, $bottom - $radius,
                $x, $y + $radius, $x, $y + $radius - $c, $x + $radius - $c, $y, $x + $radius, $y);

        $stroke = $border === null ? '' : $this->colors[$border].' RG 0.55 w ';
        $this->commands[] = $this->colors[$fill].' rg '.$stroke.$path.($border === null ? ' f' : ' B');
    }

    private function text(float $x, float $y, string $text, float $size, bool $bold = false, bool $right = false, string $color = 'ink', ?float $maxWidth = null): void
    {
        $text = self::encodeText($text);
        $width = self::textWidth($text, $size);
        if ($maxWidth !== null && $width > $maxWidth) {
            $size *= $maxWidth / $width;
            $width = $maxWidth;
        }
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
        $this->commands[] = sprintf('BT %s rg /%s %.2F Tf 1 0 0 -1 %.2F %.2F Tm (%s) Tj ET',
            $this->colors[$color], $bold ? 'F2' : 'F1', $size, $right ? $x - $width : $x, $y, $escaped);
    }

    private static function encodeText(string $text): string
    {
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? '';

        return iconv('UTF-8', 'Windows-1252//TRANSLIT', $text) ?: preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '';
    }

    private static function textWidth(string $text, float $size): float
    {
        $width = 0.0;
        foreach (str_split($text) as $char) {
            $width += match (true) {
                str_contains(' ilI.,:;!|', $char) => .28,
                str_contains('mwMW@%&', $char) => .86,
                ctype_upper($char) => .68,
                default => .56,
            };
        }

        return $width * $size;
    }

    private static function wrap(string $text, float $width, float $size): array
    {
        $words = preg_split('/\s+/u', trim($text), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $lines = [];
        $line = '';
        foreach ($words as $word) {
            $candidate = $line === '' ? $word : $line.' '.$word;
            if ($line !== '' && self::textWidth(self::encodeText($candidate), $size) > $width) {
                $lines[] = $line;
                $line = '';
            }
            if (self::textWidth(self::encodeText($word), $size) <= $width) {
                $line = $line === '' ? $word : $line.' '.$word;
                continue;
            }
            foreach (preg_split('//u', $word, flags: PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
                if ($line !== '' && self::textWidth(self::encodeText($line.$char), $size) > $width) {
                    $lines[] = $line;
                    $line = '';
                }
                $line .= $char;
            }
        }
        $lines[] = $line;

        return $lines;
    }

    private function serialize(): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $pageRefs = [];
        $count = count($this->pages);
        foreach ($this->pages as $index => $commands) {
            $this->commands = $commands;
            $this->rule(self::LEFT, self::RIGHT, 800);
            $this->text(self::LEFT, 815, $this->value('org_legal_name', 'Famewoven'), 8, color: 'muted', maxWidth: 230);
            $this->text(self::RIGHT, 815, 'Page '.($index + 1).' of '.$count.'  |  '.$this->value('invoice_number'), 8, right: true, color: 'muted', maxWidth: 250);
            $stream = implode("\n", $this->commands)."\nQ\n";
            $objects[] = '<< /Length '.strlen($stream)." >> stream\n".$stream.'endstream';
            $contents = array_key_last($objects);
            $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::WIDTH.' '.self::HEIGHT.'] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.$contents.' 0 R >>';
            $pageRefs[] = array_key_last($objects).' 0 R';
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $pageRefs).'] /Count '.$count.' >>';

        $binary = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($binary);
            $binary .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($binary);
        $size = count($objects) + 1;
        $binary .= "xref\n0 {$size}\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $binary .= sprintf("%010d 00000 n \n", $offset);
        }

        return $binary."trailer << /Size {$size} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
