<?php

namespace App\Services;

use App\Models\BankSoal;
use App\Models\Question;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\Element\TextRun;

class BankSoalWordExporter
{
    /** @var string[] Temporary image files to clean up after docx is saved */
    private array $tempImages = [];

    /**
     * Generate a temporary .docx file for the given BankSoal and return ['path' => ..., 'filename' => ...].
     */
    public function generate(BankSoal $bankSoal): array
    {
        $this->tempImages = [];

        @set_time_limit(0);
        @ini_set('memory_limit', '512M');

        $bankSoal->loadMissing(['subject', 'guru', 'questions']);

        \PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(true);

        $phpWord = new PhpWord();
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(11);

        $section = $phpWord->addSection([
            'marginTop' => 1134,    // ~2cm
            'marginBottom' => 1134,
            'marginLeft' => 1134,
            'marginRight' => 1134,
        ]);

        // Header Dokumen
        $section->addText(
            $this->sanitizeXmlText('BANK SOAL: ' . strtoupper($bankSoal->name)),
            ['bold' => true, 'size' => 14],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 80]
        );

        $metaParts = [
            'Mata Pelajaran: ' . ($bankSoal->subject->name ?? '-'),
            'Kode: ' . ($bankSoal->code ?? '-'),
        ];
        if ($bankSoal->guru) {
            $metaParts[] = 'Guru: ' . $bankSoal->guru->name;
        }
        $metaParts[] = 'Jumlah Soal: ' . $bankSoal->questions->count();

        $section->addText(
            $this->sanitizeXmlText(implode(' | ', $metaParts)),
            ['size' => 10, 'color' => '555555'],
            ['alignment' => Jc::CENTER, 'spaceAfter' => 240]
        );

        $no = 1;
        foreach ($bankSoal->questions as $question) {
            $this->appendQuestion($section, $question, $no);
            $no++;
        }

        $tempDocx = tempnam(sys_get_temp_dir(), 'bank_soal_export_') . '.docx';

        try {
            $writer = IOFactory::createWriter($phpWord, 'Word2007');
            $writer->save($tempDocx);
        } finally {
            $this->cleanupTempImages();
        }

        $slug = Str::slug(($bankSoal->code ? $bankSoal->code . '_' : '') . $bankSoal->name, '_');
        if ($slug === '') {
            $slug = 'bank_soal_' . $bankSoal->id;
        }
        $filename = 'Soal_' . $slug . '.docx';

        return [
            'path' => $tempDocx,
            'filename' => $filename,
        ];
    }

    private function appendQuestion(Section $section, Question $question, int $no): void
    {
        $type = strtoupper(trim((string) ($question->type ?: 'PG')));
        if ($type === 'ESSAY') {
            $type = 'UR';
        }

        // Baris TIPE
        $section->addText(
            'TIPE: ' . $type,
            ['bold' => true, 'size' => 10, 'color' => '2B4C7E'],
            ['spaceBefore' => 120, 'spaceAfter' => 40]
        );

        // Baris Soal (S:X) ...)
        $this->addHtmlParagraphs($section, "S:{$no}) ", (string) $question->question_text, ['bold' => true]);

        // Level kognitif jika ada
        if (!empty($question->cognitive_level)) {
            $section->addText(
                $this->sanitizeXmlText('LEVEL: ' . trim((string) $question->cognitive_level)),
                ['italic' => true, 'size' => 10, 'color' => '555555'],
                ['spaceAfter' => 40]
            );
        }

        // Opsi & Kunci sesuai tipe soal
        if (in_array($type, ['PG', 'PGK', 'LS'], true)) {
            foreach (['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D', 'e' => 'E'] as $col => $letter) {
                $optVal = $question->{"option_{$col}"};
                if (!is_null($optVal) && trim(strip_tags((string) $optVal)) !== '' || str_contains((string) $optVal, '<img')) {
                    $this->addHtmlParagraphs($section, "{$letter}:) ", (string) $optVal, ['bold' => true]);
                }
            }

            $ansStr = $this->formatAnswer($type, $question->answer);
            if ($ansStr !== '') {
                $section->addText(
                    $this->sanitizeXmlText('JAWAB: ' . $ansStr),
                    ['bold' => true, 'color' => '198754'],
                    ['spaceAfter' => 80]
                );
            }
        } elseif ($type === 'MJ') {
            $opts = $this->decodeComplexOptions($question->complex_options);
            $lefts = $opts['left'] ?? [];
            $rights = $opts['right'] ?? [];
            $count = max(count($lefts), count($rights));
            for ($i = 0; $i < $count; $i++) {
                if (isset($lefts[$i])) {
                    $this->addHtmlParagraphs($section, 'KIRI:) ', (string) $lefts[$i], ['bold' => true]);
                }
                if (isset($rights[$i])) {
                    $this->addHtmlParagraphs($section, 'KANAN:) ', (string) $rights[$i], ['bold' => true]);
                }
            }
        } elseif ($type === 'MT') {
            $opts = $this->decodeComplexOptions($question->complex_options);
            $items = $opts['items'] ?? [];
            foreach ($items as $item) {
                $this->addHtmlParagraphs($section, 'ITEM:) ', (string) $item, ['bold' => true]);
            }
        } elseif (in_array($type, ['BS', 'ST', 'IS', 'UR'], true)) {
            $ansStr = $this->formatAnswer($type, $question->answer);
            if ($ansStr !== '') {
                $this->addHtmlParagraphs($section, 'JAWAB: ', $ansStr, ['bold' => true, 'color' => '198754']);
            }
        }

        $section->addTextBreak(1);
    }

    private function formatAnswer(string $type, $rawAnswer): string
    {
        if (is_null($rawAnswer)) {
            return '';
        }

        $str = trim((string) $rawAnswer);
        if ($str === '') {
            return '';
        }

        if ($type === 'PGK') {
            $decoded = json_decode($str, true);
            if (is_array($decoded)) {
                return implode(', ', array_map(fn($v) => strtoupper(trim((string) $v)), $decoded));
            }
            return strtoupper($str);
        }

        if ($type === 'BS') {
            $upper = strtoupper($str);
            if ($upper === 'A') {
                return 'BENAR';
            }
            if ($upper === 'B') {
                return 'SALAH';
            }
            return $upper;
        }

        if ($type === 'ST') {
            $upper = strtoupper($str);
            if ($upper === 'A') {
                return 'SETUJU';
            }
            if ($upper === 'B') {
                return 'TIDAK SETUJU';
            }
            return $upper;
        }

        if (in_array($type, ['PG', 'LS'], true)) {
            return strtoupper($str);
        }

        return $str;
    }

    private function decodeComplexOptions($raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Render HTML fragment (including bold/italic/underline/sub/sup/newlines/images) cleanly into PhpWord.
     */
    private function addHtmlParagraphs(Section $section, string $prefix, string $html, array $prefixStyle = []): void
    {
        $html = trim($html);
        if ($html === '') {
            $run = $section->addTextRun(['spaceAfter' => 60]);
            $run->addText($this->sanitizeXmlText($prefix), $prefixStyle);
            return;
        }

        $prevErrors = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>';
        $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prevErrors);

        $body = $dom->getElementsByTagName('body')->item(0);
        $textRun = $section->addTextRun(['spaceAfter' => 60]);
        $textRun->addText($this->sanitizeXmlText($prefix), $prefixStyle);

        if (!$body) {
            $textRun->addText($this->sanitizeXmlText(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            return;
        }

        $hasContent = false;
        $this->walkDomNode($body, $section, $textRun, [], $hasContent);
    }

    private function walkDomNode(\DOMNode $node, Section $section, TextRun &$textRun, array $style, bool &$hasContent): void
    {
        $blockTags = ['p', 'div', 'li', 'tr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote'];

        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $text = html_entity_decode($child->nodeValue, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $text = str_replace("\xC2\xA0", ' ', $text);
                $text = preg_replace('/[\r\n\t]+/', ' ', $text);
                $text = $this->sanitizeXmlText($text);

                if ($text !== '' && ($hasContent || trim($text) !== '')) {
                    if (!$hasContent) {
                        $text = ltrim($text);
                    }
                    if ($text !== '') {
                        $textRun->addText($text, $style);
                        $hasContent = true;
                    }
                }
                continue;
            }

            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }

            $tag = strtolower($child->nodeName);

            if ($tag === 'br') {
                $textRun->addTextBreak(1);
                continue;
            }

            if ($tag === 'img') {
                /** @var \DOMElement $child */
                $src = $child->getAttribute('src');
                $imgPath = $this->resolveImagePath($src);
                if ($imgPath !== null) {
                    $imgInfo = @getimagesize($imgPath);
                    if ($imgInfo !== false) {
                        $origW = $imgInfo[0] ?: 200;
                        // Convert px (~96dpi) to pt (~72dpi), cap at 340pt (~450px)
                        $widthPt = min(340, max(40, (int) round($origW * 0.75)));
                        try {
                            $textRun->addTextBreak(1);
                            $textRun->addImage($imgPath, ['width' => $widthPt]);
                            $textRun->addTextBreak(1);
                            $hasContent = true;
                        } catch (\Throwable $e) {
                            // Lewati gambar yang tidak didukung PhpWord tanpa menggagalkan export
                        }
                    }
                }
                continue;
            }

            if (in_array($tag, ['script', 'style'], true)) {
                continue;
            }

            $childStyle = $style;
            if (in_array($tag, ['b', 'strong'], true)) {
                $childStyle['bold'] = true;
            } elseif (in_array($tag, ['i', 'em'], true)) {
                $childStyle['italic'] = true;
            } elseif ($tag === 'u') {
                $childStyle['underline'] = 'single';
            } elseif ($tag === 'sup') {
                $childStyle['superScript'] = true;
            } elseif ($tag === 'sub') {
                $childStyle['subScript'] = true;
            }

            $isBlock = in_array($tag, $blockTags, true);
            if ($isBlock && $hasContent) {
                $textRun = $section->addTextRun(['spaceAfter' => 60]);
                $hasContent = false;
                if ($tag === 'li') {
                    $textRun->addText('• ', $childStyle);
                }
            } elseif ($tag === 'li' && !$hasContent) {
                $textRun->addText('• ', $childStyle);
            }

            $this->walkDomNode($child, $section, $textRun, $childStyle, $hasContent);
        }
    }

    /**
     * Resolve base64 data URI or local upload/storage path to a PhpWord-compatible image file path.
     */
    private function resolveImagePath(string $src): ?string
    {
        $src = trim($src);
        if ($src === '') {
            return null;
        }

        // 1. Base64 data URI
        if (preg_match('/^data:image\/([a-zA-Z0-9+.\-]+);base64,(.+)$/s', $src, $m)) {
            $ext = strtolower($m[1]);
            $binary = base64_decode($m[2], true);
            if ($binary === false || $binary === '') {
                return null;
            }

            if ($ext === 'jpeg') {
                $ext = 'jpg';
            }

            if ($ext === 'webp' && function_exists('imagecreatefromstring') && function_exists('imagepng')) {
                $im = @imagecreatefromstring($binary);
                if ($im !== false) {
                    $tmpPng = tempnam(sys_get_temp_dir(), 'soal_img_') . '.png';
                    imagepng($im, $tmpPng);
                    imagedestroy($im);
                    $this->tempImages[] = $tmpPng;
                    return $tmpPng;
                }
                return null;
            }

            if (!in_array($ext, ['png', 'jpg', 'gif'], true)) {
                return null;
            }

            $tmpFile = tempnam(sys_get_temp_dir(), 'soal_img_') . '.' . $ext;
            file_put_contents($tmpFile, $binary);
            $this->tempImages[] = $tmpFile;
            return $tmpFile;
        }

        // 2. Local file path or URL pointing to this app's public/uploads or public/storage
        $pathPart = parse_url($src, PHP_URL_PATH);
        if (!$pathPart) {
            return null;
        }
        $relPath = ltrim(urldecode($pathPart), '/');

        $candidates = [
            public_path($relPath),
            storage_path('app/public/' . preg_replace('#^storage/#', '', $relPath)),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                $info = @getimagesize($candidate);
                if ($info === false) {
                    continue;
                }
                // Convert WebP to PNG if needed
                if ($info[2] === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp') && function_exists('imagepng')) {
                    $im = @imagecreatefromwebp($candidate);
                    if ($im !== false) {
                        $tmpPng = tempnam(sys_get_temp_dir(), 'soal_img_') . '.png';
                        imagepng($im, $tmpPng);
                        imagedestroy($im);
                        $this->tempImages[] = $tmpPng;
                        return $tmpPng;
                    }
                    return null;
                }
                if (in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF], true)) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    private function sanitizeXmlText(string $text): string
    {
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
    }

    private function cleanupTempImages(): void
    {
        foreach ($this->tempImages as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempImages = [];
    }
}
