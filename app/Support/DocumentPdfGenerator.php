<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

final class DocumentPdfGenerator
{
    public const MAX_PAGES = 100;

    /** @param array{title: string, status: string, revision: int, body_text: string, exported_at: string} $doc */
    public static function render(array $doc): string
    {
        $process = new Process([config('documents.node'), base_path('scripts/document-pdf.mjs')], base_path());
        $process->setTimeout(45);
        $process->setInput(json_encode([
            'document' => $doc,
            'maxPages' => self::MAX_PAGES,
            'browser' => config('documents.browser'),
        ], JSON_THROW_ON_ERROR));
        $process->run();

        if ($process->getExitCode() === 2) {
            throw new DocumentPageLimit('Document exceeds the PDF export limit of '.self::MAX_PAGES.' pages.');
        }
        if (! $process->isSuccessful() || ! str_starts_with($process->getOutput(), '%PDF-')) {
            throw new RuntimeException('Document PDF rendering failed. Check Node, Chrome and the installed PDF dependencies.');
        }

        return $process->getOutput();
    }
}
