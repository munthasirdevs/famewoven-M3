<?php

namespace App\Support;

final class PdfDocument
{
    public static function serialize(array $streams, float $width, float $height): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $pageRefs = [];
        foreach ($streams as $stream) {
            $objects[] = '<< /Length '.strlen($stream)." >> stream\n".$stream.'endstream';
            $contents = array_key_last($objects);
            $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$width} {$height}] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$contents} 0 R >>";
            $pageRefs[] = array_key_last($objects).' 0 R';
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $pageRefs).'] /Count '.count($streams).' >>';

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
