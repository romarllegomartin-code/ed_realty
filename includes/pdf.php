<?php
/**
 * Small self-contained PDF writer (no Composer or extra PHP extensions needed).
 * Units are points; (0,0) is the top-left corner of the page.
 */
class SimplePdf
{
    private array $pages = [];
    private int $page = -1;
    private ?array $image = null;
    public float $w;
    public float $h;

    private const REGULAR = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
    private const BOLD = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];

    public function __construct(float $width = 595.28, float $height = 841.89)
    {
        $this->w = $width;
        $this->h = $height;
    }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->page = count($this->pages) - 1;
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    public function setPage(int $index): void
    {
        $this->page = $index;
    }

    /** Converts UTF-8 to the Windows-1252 encoding used by standard PDF fonts. */
    private function encode(string $s): string
    {
        $s = str_replace(['₱', "\r", "\n", "\t"], ['PHP ', '', ' ', ' '], $s);
        if (function_exists('iconv')) {
            $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
            if ($out !== false) {
                return $out;
            }
        }
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        }
        return preg_replace('/[^\x20-\x7E]/', '?', $s);
    }

    private function widthOfEncoded(string $s, float $size, bool $bold): float
    {
        $table = $bold ? self::BOLD : self::REGULAR;
        $total = 0;
        for ($i = 0, $n = strlen($s); $i < $n; $i++) {
            $total += $table[ord($s[$i]) - 32] ?? 611;
        }
        return $total * $size / 1000;
    }

    public function textWidth(string $s, float $size, bool $bold = false): float
    {
        return $this->widthOfEncoded($this->encode($s), $size, $bold);
    }

    /** Splits text into lines that fit the given width (breaks long words too). */
    public function wrap(string $text, float $maxWidth, float $size, bool $bold = false): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) ?: [''] as $word) {
            $try = $line === '' ? $word : $line . ' ' . $word;
            if ($this->textWidth($try, $size, $bold) <= $maxWidth) {
                $line = $try;
                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
                $line = '';
            }
            foreach (preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
                if ($line !== '' && $this->textWidth($line . $char, $size, $bold) > $maxWidth) {
                    $lines[] = $line;
                    $line = '';
                }
                $line .= $char;
            }
        }
        $lines[] = $line;
        return $lines;
    }

    private function rgb(string $hex): string
    {
        return sprintf('%.3F %.3F %.3F', hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255);
    }

    public function text(float $x, float $y, string $s, float $size = 10, bool $bold = false, string $color = '1f2937', string $align = 'L'): void
    {
        $s = $this->encode($s);
        if ($align !== 'L') {
            $width = $this->widthOfEncoded($s, $size, $bold);
            $x -= $align === 'C' ? $width / 2 : $width;
        }
        $s = strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
        $this->pages[$this->page] .= sprintf("BT /%s %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET\n", $bold ? 'F2' : 'F1', $size, $this->rgb($color), $x, $this->h - $y, $s);
    }

    public function rect(float $x, float $y, float $w, float $h, string $fill): void
    {
        $this->pages[$this->page] .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", $this->rgb($fill), $x, $this->h - $y - $h, $w, $h);
    }

    public function line(float $x1, float $y1, float $x2, float $y2, string $color = 'd1d5db', float $width = 0.6): void
    {
        $this->pages[$this->page] .= sprintf("%.2F w %s RG %.2F %.2F m %.2F %.2F l S\n", $width, $this->rgb($color), $x1, $this->h - $y1, $x2, $this->h - $y2);
    }

    /** Draws one baseline (non-progressive) RGB JPEG, e.g. the company logo. */
    public function jpeg(string $path, float $x, float $y, float $width): void
    {
        $info = is_file($path) ? getimagesize($path) : false;
        if (!$info || $info[2] !== IMAGETYPE_JPEG) {
            return;
        }
        $this->image = ['data' => file_get_contents($path), 'w' => $info[0], 'h' => $info[1]];
        $height = $width * $info[1] / $info[0];
        $this->pages[$this->page] .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Im1 Do Q\n", $width, $height, $x, $this->h - $y - $height);
    }

    public function output(): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $next = 5;
        $xobject = '';
        if ($this->image) {
            $objects[$next] = "<< /Type /XObject /Subtype /Image /Width {$this->image['w']} /Height {$this->image['h']} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($this->image['data']) . " >>\nstream\n" . $this->image['data'] . "\nendstream";
            $xobject = " /XObject << /Im1 $next 0 R >>";
            $next++;
        }
        $kids = [];
        foreach ($this->pages as $content) {
            $objects[$next] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >>%s >> /Contents %d 0 R >>', $this->w, $this->h, $xobject, $next + 1);
            $objects[$next + 1] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "endstream";
            $kids[] = "$next 0 R";
            $next += 2;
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
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        return $pdf . "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
    }
}
