<?php
declare(strict_types=1);

final class PdfReportService
{
    public function streamTextReport(string $title, array $lines, string $filename): void
    {
        $stream = $this->buildContentStream($title, $lines);
        $pdf = $this->buildPdf($stream);

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-zA-Z0-9\-_\.]/', '_', $filename) . '"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
    }

    private function buildContentStream(string $title, array $lines): string
    {
        $y = 800;
        $content = '';
        $content .= $this->textLine($title, 14, 40, $y);
        $y -= 24;
        $content .= $this->textLine('Generado: ' . date('Y-m-d H:i:s'), 10, 40, $y);
        $y -= 20;

        foreach ($lines as $line) {
            if ($y <= 40) {
                break;
            }
            $content .= $this->textLine((string) $line, 10, 40, $y);
            $y -= 14;
        }

        return $content;
    }

    private function textLine(string $text, int $size, int $x, int $y): string
    {
        $encoded = iconv('UTF-8', 'windows-1252//TRANSLIT', $text);
        if ($encoded === false) {
            $encoded = $text;
        }

        $encoded = str_replace(
            ['\\', '(', ')', "\r", "\n"],
            ['\\\\', '\(', '\)', ' ', ' '],
            $encoded
        );

        return "BT /F1 {$size} Tf {$x} {$y} Td ({$encoded}) Tj ET\n";
    }

    private function buildPdf(string $stream): string
    {
        $objects = [];
        $objects[] = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj";
        $objects[] = "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj";
        $objects[] = "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>\nendobj";
        $objects[] = "4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj";
        $objects[] = "5 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n{$stream}endstream\nendobj";

        $pdf = "%PDF-1.4\n";
        $offsets = [0];

        foreach ($objects as $object) {
            $offsets[] = strlen($pdf);
            $pdf .= $object . "\n";
        }

        $xrefPosition = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";

        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf('%010d 00000 n ', $offsets[$i]) . "\n";
        }

        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefPosition}\n%%EOF";

        return $pdf;
    }
}
