<?php
declare(strict_types=1);

/*
 * A small PDF writer in plain PHP, enough for the clinic's reports: A4 pages, the built-in
 * Helvetica fonts (nothing embedded, every PDF reader has them), text, lines and filled boxes.
 *
 * Coordinates are in points (1/72 inch) from the TOP-left corner of the page; the class turns
 * them into PDF's bottom-left coordinates. Text is UTF-8 in, Windows-1252 out (the encoding the
 * built-in fonts use); characters outside it are replaced (pdf_encode below).
 */
class Pdf
{
    public float $w;
    public float $h;
    /** @var list<string> page content streams */
    private array $pages = [];
    private string $font = 'Helvetica';
    private float $size = 10;
    private string $title = '';
    /** Page that drawing goes to; null means the last page. */
    private ?int $current = null;

    /** @param 'P'|'L' $orientation */
    public function __construct(string $orientation = 'P')
    {
        [$this->w, $this->h] = $orientation === 'L' ? [841.89, 595.28] : [595.28, 841.89];
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->current = null;
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    public function setFont(bool $bold, float $size): void
    {
        $this->font = $bold ? 'Helvetica-Bold' : 'Helvetica';
        $this->size = $size;
    }

    /** Width of UTF-8 text in points at the current font and size. */
    public function width(string $text, ?bool $bold = null, ?float $size = null): float
    {
        $font = $bold === null ? $this->font : ($bold ? 'Helvetica-Bold' : 'Helvetica');
        $widths = PDF_FONT_WIDTHS[$font];
        $sum = 0;
        $enc = pdf_encode($text);
        for ($i = 0, $n = strlen($enc); $i < $n; $i++) {
            $sum += $widths[ord($enc[$i])] ?? 556;
        }
        return $sum * ($size ?? $this->size) / 1000;
    }

    /** Text with its top-left corner at (x, y). $align: L, R (x is the right edge) or C (x is the centre). */
    public function text(float $x, float $y, string $text, string $color = '#333333', string $align = 'L'): void
    {
        if ($align !== 'L') {
            $tw = $this->width($text);
            $x -= $align === 'R' ? $tw : $tw / 2;
        }
        $baseline = $this->h - $y - $this->size * 0.8;
        $font = $this->font === 'Helvetica-Bold' ? 'F2' : 'F1';
        $this->out(sprintf('BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET', pdf_rgb($color), $font, $this->size, $x, $baseline, pdf_escape(pdf_encode($text))));
    }

    /** Text that wraps at $maxWidth. Returns the height used. */
    public function paragraph(float $x, float $y, float $maxWidth, string $text, string $color = '#333333', float $leading = 1.35): float
    {
        $lines = $this->wrap($text, $maxWidth);
        foreach ($lines as $i => $line) {
            $this->text($x, $y + $i * $this->size * $leading, $line, $color);
        }
        return count($lines) * $this->size * $leading;
    }

    /** Split text into lines no wider than $maxWidth; long words are broken. */
    public function wrap(string $text, float $maxWidth): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $text) as $para) {
            $line = '';
            foreach (preg_split('/ +/u', trim($para)) as $word) {
                $try = $line === '' ? $word : "$line $word";
                if ($this->width($try) <= $maxWidth) {
                    $line = $try;
                    continue;
                }
                if ($line !== '') {
                    $out[] = $line;
                }
                $line = $word;
                while ($this->width($line) > $maxWidth && mb_strlen($line) > 1) {
                    $cut = mb_strlen($line) - 1;
                    while ($cut > 1 && $this->width(mb_substr($line, 0, $cut)) > $maxWidth) {
                        $cut--;
                    }
                    $out[] = mb_substr($line, 0, $cut);
                    $line = mb_substr($line, $cut);
                }
            }
            $out[] = $line;
        }
        return $out;
    }

    /** Shorten text with an ellipsis so it fits $maxWidth. */
    public function fit(string $text, float $maxWidth): string
    {
        if ($this->width($text) <= $maxWidth) {
            return $text;
        }
        while ($text !== '' && $this->width($text . '…') > $maxWidth) {
            $text = mb_substr($text, 0, -1);
        }
        return rtrim($text) . '…';
    }

    public function rect(float $x, float $y, float $w, float $h, ?string $fill = null, ?string $stroke = null, float $lineWidth = 0.75): void
    {
        $op = $fill && $stroke ? 'B' : ($fill ? 'f' : 'S');
        $this->out(sprintf('%s%s%.2F w %.2F %.2F %.2F %.2F re %s',
            $fill ? pdf_rgb($fill) . ' rg ' : '', $stroke ? pdf_rgb($stroke) . ' RG ' : '', $lineWidth, $x, $this->h - $y - $h, $w, $h, $op));
    }

    public function line(float $x1, float $y1, float $x2, float $y2, string $color = '#cccccc', float $lineWidth = 0.75): void
    {
        $this->out(sprintf('%s RG %.2F w %.2F %.2F m %.2F %.2F l S', pdf_rgb($color), $lineWidth, $x1, $this->h - $y1, $x2, $this->h - $y2));
    }

    /** Run $draw(Pdf, pageNumber, pageCount) on every page, for headers or footers that need the total. */
    public function eachPage(callable $draw): void
    {
        $total = count($this->pages);
        foreach (array_keys($this->pages) as $i) {
            $this->current = $i;
            $draw($this, $i + 1, $total);
        }
        $this->current = null;
    }

    private function out(string $op): void
    {
        if (!$this->pages) {
            $this->addPage();
        }
        $i = $this->current ?? count($this->pages) - 1;
        $this->pages[$i] .= $op . "\n";
    }


    /** The finished PDF file as a string. */
    public function output(): string
    {
        if (!$this->pages) {
            $this->addPage();
        }
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $fontsObj = 3;
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Title (' . pdf_escape(pdf_encode($this->title)) . ') /Producer (Paws, Beaks & Hooves clinic system) /CreationDate (D:' . date('YmdHis') . ') >>';
        $kids = [];
        $n = 6;
        foreach ($this->pages as $content) {
            $data = function_exists('gzcompress') ? gzcompress($content) : $content;
            $filter = function_exists('gzcompress') ? ' /Filter /FlateDecode' : '';
            $objects[$n] = '<< /Length ' . strlen($data) . $filter . " >>\nstream\n" . $data . "\nendstream";
            $objects[$n + 1] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 %d 0 R /F2 %d 0 R >> >> /Contents %d 0 R >>',
                $this->w, $this->h, $fontsObj, $fontsObj + 1, $n);
            $kids[] = ($n + 1) . ' 0 R';
            $n += 2;
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        ksort($objects);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size $count /Root 1 0 R /Info 5 0 R >>\nstartxref\n$xref\n%%EOF\n";
        return $pdf;
    }
}

/** UTF-8 to Windows-1252 for the built-in fonts. The peso sign is not in that set, so it becomes "PHP ". */
function pdf_encode(string $text): string
{
    $text = strtr($text, ['₱' => 'PHP ', '→' => '->', '←' => '<-', '−' => '-', '≥' => '>=', '≤' => '<=', "\u{00A0}" => ' ', "\u{2009}" => ' ', "\u{202F}" => ' ']);
    $prev = mb_substitute_character();
    mb_substitute_character(0x3F);
    $out = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    mb_substitute_character($prev);
    return preg_replace('/[\x00-\x1F]/', ' ', $out);
}

function pdf_escape(string $s): string
{
    return strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
}

function pdf_rgb(string $hex): string
{
    $hex = ltrim($hex, '#');
    return sprintf('%.3F %.3F %.3F', hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255);
}
