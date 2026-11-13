<?php

namespace App\Services\Dataset;

use RuntimeException;
use ZipArchive;

/**
 * Menyusun laporan Word (.docx) tanpa paket tambahan: cukup ekstensi PHP "zip".
 * Mendukung judul, paragraf, daftar poin, dan tabel. Halaman dibuat landscape supaya tabel lebar muat.
 */
final class WordReportBuilder
{
    /** @var array<int, string> */
    private array $body = [];

    public function title(string $text): self
    {
        $this->body[] = $this->paragraph($text, style: 'Title');

        return $this;
    }

    public function heading(string $text, int $level = 1): self
    {
        $this->body[] = $this->paragraph($text, style: $level <= 1 ? 'Heading1' : 'Heading2');

        return $this;
    }

    public function text(string $text, bool $bold = false, bool $italic = false, ?string $color = null): self
    {
        $this->body[] = $this->paragraph($text, bold: $bold, italic: $italic, color: $color);

        return $this;
    }

    /** Pasangan "label: nilai" dengan label tebal. */
    public function labeled(string $label, string $value): self
    {
        $this->body[] = '<w:p><w:pPr><w:spacing w:after="60"/></w:pPr>'
            .$this->run($label.': ', bold: true).$this->run($value).'</w:p>';

        return $this;
    }

    /** @param  array<int, string>  $items */
    public function bullets(array $items): self
    {
        foreach ($items as $item) {
            $this->body[] = '<w:p><w:pPr><w:spacing w:after="40"/><w:ind w:left="360" w:hanging="220"/></w:pPr>'
                .$this->run('• '.$item).'</w:p>';
        }

        return $this;
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     */
    public function table(array $headers, array $rows, int $fontHalfPoints = 18): self
    {
        $count = max(1, count($headers));
        $xml = '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>';
        foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $edge) {
            $xml .= '<w:'.$edge.' w:val="single" w:sz="4" w:space="0" w:color="BFC5D2"/>';
        }
        $xml .= '</w:tblBorders><w:tblLayout w:type="autofit"/><w:tblCellMar><w:left w:w="70" w:type="dxa"/><w:right w:w="70" w:type="dxa"/></w:tblCellMar></w:tblPr>';

        $xml .= '<w:tblGrid>'.str_repeat('<w:gridCol w:w="'.intdiv(14400, $count).'"/>', $count).'</w:tblGrid>';

        $xml .= '<w:tr><w:trPr><w:tblHeader/></w:trPr>';
        foreach ($headers as $header) {
            $xml .= $this->cell((string) $header, $fontHalfPoints, header: true);
        }
        $xml .= '</w:tr>';

        foreach ($rows as $row) {
            $xml .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
            $row = array_values($row);
            for ($i = 0; $i < $count; $i++) {
                $value = $row[$i] ?? '';
                $xml .= $this->cell(is_scalar($value) || $value === null ? (string) $value : '', $fontHalfPoints, right: is_int($value) || is_float($value));
            }
            $xml .= '</w:tr>';
        }

        $xml .= '</w:tbl>';
        $this->body[] = $xml;
        $this->body[] = '<w:p><w:pPr><w:spacing w:after="120"/></w:pPr></w:p>';

        return $this;
    }

    public function save(string $path): void
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekspor Word membutuhkan ekstensi PHP "zip". Aktifkan di php.ini (extension=zip).');
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Tidak dapat membuat berkas Word sementara.');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            .'<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            .'</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'</Relationships>');

        $zip->addFromString('word/_rels/document.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');

        $zip->addFromString('word/styles.xml', $this->styles());
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .implode('', $this->body)
            .'<w:sectPr><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/>'
            .'<w:pgMar w:top="1000" w:right="1000" w:bottom="1000" w:left="1000" w:header="500" w:footer="500" w:gutter="0"/></w:sectPr>'
            .'</w:body></w:document>');

        $zip->close();
    }

    private function paragraph(string $text, ?string $style = null, bool $bold = false, bool $italic = false, ?string $color = null): string
    {
        $props = '<w:pPr>'.($style ? '<w:pStyle w:val="'.$style.'"/>' : '<w:spacing w:after="100"/>').'</w:pPr>';

        return '<w:p>'.$props.$this->run($text, $bold, $italic, $color).'</w:p>';
    }

    private function run(string $text, bool $bold = false, bool $italic = false, ?string $color = null, ?int $size = null): string
    {
        $props = ($bold ? '<w:b/>' : '').($italic ? '<w:i/>' : '')
            .($color ? '<w:color w:val="'.$color.'"/>' : '')
            .($size ? '<w:sz w:val="'.$size.'"/><w:szCs w:val="'.$size.'"/>' : '');

        return '<w:r>'.($props !== '' ? '<w:rPr>'.$props.'</w:rPr>' : '').'<w:t xml:space="preserve">'.$this->escape($text).'</w:t></w:r>';
    }

    private function cell(string $text, int $size, bool $header = false, bool $right = false): string
    {
        $text = mb_strlen($text) > 200 ? mb_substr($text, 0, 197).'...' : $text;
        $props = '<w:tcPr>'.($header ? '<w:shd w:val="clear" w:color="auto" w:fill="EEF2FF"/>' : '').'</w:tcPr>';

        return '<w:tc>'.$props.'<w:p><w:pPr><w:spacing w:before="20" w:after="20"/>'.($right ? '<w:jc w:val="right"/>' : '').'</w:pPr>'
            .$this->run($text, bold: $header, size: $size).'</w:p></w:tc>';
    }

    /** Karakter kontrol yang dilarang XML dibuang; sisanya di-escape. */
    private function escape(string $text): string
    {
        $text = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '';

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:cs="Calibri"/><w:sz w:val="21"/><w:szCs w:val="21"/></w:rPr></w:rPrDefault></w:docDefaults>'
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:pPr><w:spacing w:after="120"/></w:pPr>'
            .'<w:rPr><w:b/><w:color w:val="0E1A2F"/><w:sz w:val="40"/><w:szCs w:val="40"/></w:rPr></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:spacing w:before="320" w:after="120"/></w:pPr>'
            .'<w:rPr><w:b/><w:color w:val="2748E0"/><w:sz w:val="30"/><w:szCs w:val="30"/></w:rPr></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:spacing w:before="200" w:after="80"/></w:pPr>'
            .'<w:rPr><w:b/><w:color w:val="0E1A2F"/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:style>'
            .'</w:styles>';
    }
}
