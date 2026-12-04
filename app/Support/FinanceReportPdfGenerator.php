<?php

namespace App\Support;

final class FinanceReportPdfGenerator
{
    private const WIDTH = 595.28;

    private const HEIGHT = 841.89;

    private const LEFT = 44;

    private const RIGHT = 551;

    private const BODY_END = 771;

    private const COLORS = [
        'graphite' => '0.079 0.106 0.075',
        'moss' => '0.155 0.220 0.120',
        'lime' => '0.831 0.961 0.310',
        'ink' => '0.089 0.116 0.084',
        'muted' => '0.300 0.350 0.285',
        'line' => '0.819 0.854 0.795',
        'tint' => '0.934 0.955 0.908',
        'paper' => '0.992 0.994 0.985',
    ];

    private array $pages = [];

    private array $commands = [];

    private int $y;

    private function __construct(private readonly array $report) {}

    public static function render(array $report): string
    {
        return (new self($report))->document();
    }

    private function document(): string
    {
        $this->startPage(first: true);
        $this->metrics();

        foreach ($this->report['statements'] as $statement) {
            $this->statement($statement);
        }

        $this->ensureRoom(85);
        $this->text(self::LEFT, $this->y + 13, 'Reporting basis', 11, bold: true);
        $this->y += 21;
        foreach ($this->report['notes'] as $note) {
            foreach (explode("\n", wordwrap($note, 98)) as $line) {
                $this->y += 13;
                $this->text(self::LEFT, $this->y, $line, 9, color: 'muted');
            }
            $this->y += 5;
        }
        $this->pages[] = $this->commands;

        $streams = [];
        $totalPages = count($this->pages);
        foreach ($this->pages as $index => $commands) {
            $this->commands = $commands;
            $this->box(self::LEFT, 797, self::RIGHT - self::LEFT, 1, 'line');
            $this->text(self::LEFT, 815, 'FAMEWOVEN   /   FINANCIAL REPORT', 8, bold: true, color: 'muted');
            $this->text(self::RIGHT, 815, 'Page '.($index + 1).' of '.$totalPages, 9, color: 'muted', right: true);
            $streams[] = implode("\n", $this->commands)."\nQ\n";
        }

        return PdfDocument::serialize($streams, self::WIDTH, self::HEIGHT);
    }

    private function startPage(bool $first = false): void
    {
        if ($this->commands !== []) {
            $this->pages[] = $this->commands;
        }
        $this->commands = ['q 1 0 0 -1 0 '.self::HEIGHT.' cm'];
        $this->box(0, 0, self::WIDTH, self::HEIGHT, 'paper');
        $dates = $this->report['from'].' to '.$this->report['to'];
        $currency = $this->report['currency'];

        if (! $first) {
            $this->box(self::LEFT, 39, 5, 45, 'lime');
            $this->text(self::LEFT + 16, 56, 'Financial report', 19, bold: true);
            $this->text(self::LEFT + 16, 75, $dates.'  /  '.$currency, 9, color: 'muted');
            $this->y = 101;

            return;
        }

        $this->box(0, 0, self::WIDTH, 174, 'graphite');
        $this->commands[] = self::COLORS['moss'].' rg 451 0 m 595.28 0 l 595.28 174 l 377 174 l h f';
        $this->box(self::LEFT, 39, 29, 4, 'lime');
        $this->text(self::LEFT, 64, $this->report['company'], 12, bold: true, color: 'lime', maxWidth: 385);
        $this->text(self::LEFT, 112, 'Financial report', 36, bold: true, color: 'paper');
        $this->text(self::LEFT, 142, $dates, 11, color: 'paper');
        $this->box(482, 116, 69, 30, 'lime');
        $this->text(534, 135, $currency, 12, bold: true, right: true);
        $this->y = 194;
    }

    private function metrics(): void
    {
        foreach ($this->report['metrics'] as $index => [$label, $amount]) {
            $x = self::LEFT + 172 * $index;
            $this->box($x, $this->y, 163, 57, 'tint');
            $this->text($x + 12, $this->y + 20, $label, 9, color: 'muted');
            $this->text($x + 12, $this->y + 41, $amount, 16, bold: true, maxWidth: 139);
        }
        $this->y += 75;
    }

    private function statement(array $statement): void
    {
        $columns = count($statement['columns']) === 2
            ? [self::LEFT + 7, self::RIGHT - 7]
            : [self::LEFT + 7, 302, 381, 460, self::RIGHT - 7];
        $notesSpace = $statement['title'] === 'Trial balance' ? 90 : 0;
        $this->ensureRoom(min(560, 74 + $notesSpace + 17 * count($statement['rows'])));
        $this->statementHeader($statement, $columns);

        foreach ($statement['rows'] as $row) {
            if ($this->y + 17 > self::BODY_END) {
                $this->startPage();
                $this->statementHeader($statement, $columns);
            }
            $this->tableRow($row['cells'], $columns, $row['total']);
        }
        $this->y += 15;
    }

    private function statementHeader(array $statement, array $columns): void
    {
        $this->text(self::LEFT, $this->y + 15, $statement['title'], 18, bold: true);
        $this->text(self::LEFT, $this->y + 32, $statement['detail'], 9, color: 'muted', maxWidth: self::RIGHT - self::LEFT);
        $this->y += 43;
        $this->tableRow($statement['columns'], $columns, true);
    }

    private function tableRow(array $cells, array $columns, bool $emphasis): void
    {
        if ($emphasis) {
            $this->box(self::LEFT, $this->y, self::RIGHT - self::LEFT, 17, 'tint');
        }
        foreach ($cells as $index => $cell) {
            $width = $index === 0 ? $columns[1] - $columns[0] - 85 : 72;
            $this->text($columns[$index], $this->y + 11.5, $cell, 9, bold: $emphasis, right: $index > 0, maxWidth: $width);
        }
        $this->y += 17;
        $this->box(self::LEFT, $this->y, self::RIGHT - self::LEFT, .45, 'line');
    }

    private function ensureRoom(int $height): void
    {
        if ($this->y + $height > self::BODY_END) {
            $this->startPage();
        }
    }

    private function box(float $x, float $y, float $width, float $height, string $color): void
    {
        $this->commands[] = sprintf('%s rg %.2F %.2F %.2F %.2F re f', self::COLORS[$color], $x, $y, $width, $height);
    }

    private function text(
        float $x,
        float $y,
        string $text,
        float $size,
        bool $bold = false,
        string $color = 'ink',
        bool $right = false,
        float $maxWidth = 508,
    ): void {
        $text = (string) preg_replace('/\s+/u', ' ', trim($text));
        $text = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text) ?: (string) preg_replace('/[^\x20-\x7E]/', '?', $text);
        $width = 0.0;
        foreach (str_split($text) as $character) {
            $width += match (true) {
                str_contains(' .,:;ilI', $character) => 0.28,
                str_contains('mwMW%&', $character) => 0.82,
                ctype_upper($character) => 0.68,
                default => 0.556,
            };
        }
        $width *= $size;
        if ($width > $maxWidth) {
            $size *= $maxWidth / $width;
            $width = $maxWidth;
        }
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\(', '\)'], $text);
        $this->commands[] = sprintf('BT %s rg /%s %.2F Tf 1 0 0 -1 %.2F %.2F Tm (%s) Tj ET',
            self::COLORS[$color], $bold ? 'F2' : 'F1', $size, $right ? $x - $width : $x, $y, $escaped);
    }
}
