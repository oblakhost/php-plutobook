<?php

declare(strict_types=1);

namespace PdfBench;

/**
 * What came out, compared with the reference PDF: page count, embedded fonts, text and layout.
 *
 * @phpstan-type FidelityResult array{
 *     pages: int,
 *     fonts: list<string>,
 *     text: float,
 *     missing: list<string>,
 *     words: float,
 *     missingWords: list<string>,
 * }
 */
final class Fidelity
{
    /**
     * Pages and fonts of $pdf, and how much of the reference's text it holds (see text() and words()).
     *
     * @return FidelityResult
     */
    public static function check(string $pdf, string $reference): array
    {
        $ours = self::extract($pdf);
        $theirs = self::extract($reference);
        [$text, $missing] = self::compare(self::characters($ours), self::characters($theirs));
        [$words, $missingWords] = self::compare(self::tokens($ours), self::tokens($theirs));

        return [
            'pages' => self::pages($pdf),
            'fonts' => self::fonts($pdf),
            'text' => $text,
            'missing' => $missing,
            'words' => $words,
            'missingWords' => $missingWords,
        ];
    }

    /**
     * The share of the reference's text that also appears in $pdf, from 0 to 1: its characters, as
     * pdftotext reads them, compared as a multiset with all whitespace left out. Dropped text and wrong
     * glyphs ("Ra?un" for "Račun") lower it; line wrapping and letter spacing, which pdftotext reads as
     * extra spaces, don't. Order doesn't count either, so 27,00 for 72,00 scores the same: see words().
     */
    public static function text(string $pdf, string $reference): float
    {
        return self::compare(self::characters(self::extract($pdf)), self::characters(self::extract($reference)))[0];
    }

    /**
     * The share of the reference's words that also appear in $pdf, from 0 to 1: the words pdftotext
     * separates at whitespace, compared as a multiset. Each word keeps its characters in order, so a
     * changed amount (27,00 for 72,00), a misspelled word or one split by stray spaces lowers it. Line
     * wrapping and the order of columns and blocks don't, and neither do hyphens, so a word hyphenated
     * at the end of a line matches it unbroken. Where text lands is the layout score's job.
     */
    public static function words(string $pdf, string $reference): float
    {
        return self::compare(self::tokens(self::extract($pdf)), self::tokens(self::extract($reference)))[0];
    }

    public static function pages(string $pdf): int
    {
        return preg_match('/^Pages:\s+(\d+)/m', self::run('pdfinfo', $pdf), $match) === 1 ? (int) $match[1] : 0;
    }

    private static function extract(string $pdf): string
    {
        return self::run('pdftotext', '-enc', 'UTF-8', $pdf, '-');
    }

    /** @return array<string, int> each character and how often it occurs, whitespace left out */
    private static function characters(string $text): array
    {
        $characters = preg_split('//u', preg_replace('/\s+/u', '', $text) ?? '', -1, PREG_SPLIT_NO_EMPTY);

        return array_count_values($characters === false ? [] : $characters);
    }

    /** @return array<string, int> each word and how often it occurs, without hyphens */
    private static function tokens(string $text): array
    {
        // Hyphen-minus, soft hyphen and hyphen: a line may end in any of them.
        $joined = preg_replace('/(?<=\w)[-\x{AD}\x{2010}]\n(?=\w)/u', '', $text) ?? $text;
        $words = preg_split('/\s+/u', preg_replace('/[-\x{AD}\x{2010}]/u', '', $joined) ?? '', -1, PREG_SPLIT_NO_EMPTY);

        return array_count_values($words === false ? [] : $words);
    }

    /**
     * @param array<string, int> $ours
     * @param array<string, int> $theirs
     * @return array{0: float, 1: list<string>} the share found, and up to 8 reference items that are short
     */
    private static function compare(array $ours, array $theirs): array
    {
        $total = array_sum($theirs);
        if ($total === 0) {
            return [array_sum($ours) === 0 ? 1.0 : 0.0, []];
        }
        $found = 0;
        $missing = [];
        foreach ($theirs as $character => $count) {
            $found += min($count, $ours[$character] ?? 0);
            if (($ours[$character] ?? 0) < $count && count($missing) < 8) {
                $missing[] = (string) $character;
            }
        }

        return [round($found / $total, 4), $missing];
    }

    /**
     * How closely the ink on the first pages lands where the reference has it, from 0 to 1.
     *
     * Both PDFs are rasterized in grey at 30 dpi. Ink is any pixel darker than 200 of 255. The score is
     * the F1 of the two ink sets, where a pixel matches if the other PDF has ink within one pixel
     * (about 0.85 mm). A missing or extra page counts as a page without ink.
     */
    public static function layout(string $pdf, string $reference, int $maxPages = 3): float
    {
        $ours = self::inkPages($pdf, $maxPages);
        $theirs = self::inkPages($reference, $maxPages);
        $matched = ['ours' => 0, 'theirs' => 0];
        $total = ['ours' => 0, 'theirs' => 0];
        for ($page = 0; $page < max(count($ours), count($theirs)); $page++) {
            $a = $ours[$page] ?? [];
            $b = $theirs[$page] ?? [];
            $total['ours'] += count($a);
            $total['theirs'] += count($b);
            $matched['ours'] += count(array_intersect_key($a, self::dilate($b)));
            $matched['theirs'] += count(array_intersect_key($b, self::dilate($a)));
        }
        return self::f1($matched['ours'], $total['ours'], $matched['theirs'], $total['theirs']);
    }

    /** The F1 score of two pixel sets, from the matched and total counts on each side. */
    public static function f1(int $matchedOurs, int $totalOurs, int $matchedTheirs, int $totalTheirs): float
    {
        if ($totalOurs === 0 && $totalTheirs === 0) {
            return 1.0;
        }
        $precision = $totalOurs === 0 ? 0.0 : $matchedOurs / $totalOurs;
        $recall = $totalTheirs === 0 ? 0.0 : $matchedTheirs / $totalTheirs;
        if ($precision + $recall <= 0) {
            return 0.0;
        }

        return round(2 * $precision * $recall / ($precision + $recall), 4);
    }

    /** @return list<array<int, true>> per page, the ink pixels keyed by y * 10000 + x */
    private static function inkPages(string $pdf, int $maxPages): array
    {
        $prefix = sys_get_temp_dir() . '/layout-' . bin2hex(random_bytes(6));
        self::run('pdftoppm', '-r', '30', '-gray', '-png', '-l', (string) $maxPages, $pdf, $prefix);
        $pages = [];
        $files = glob($prefix . '-*.png') ?: [];
        sort($files);
        foreach ($files as $file) {
            $image = imagecreatefrompng($file);
            unlink($file);
            if ($image === false) {
                throw new \RuntimeException("Cannot read $file");
            }
            imagepalettetotruecolor($image);
            $ink = [];
            for ($y = 0, $height = imagesy($image); $y < $height; $y++) {
                for ($x = 0, $width = imagesx($image); $x < $width; $x++) {
                    if ((imagecolorat($image, $x, $y) & 0xFF) < 200) {
                        $ink[$y * 10000 + $x] = true;
                    }
                }
            }
            $pages[] = $ink;
        }

        return $pages;
    }

    /**
     * @param array<int, true> $ink
     * @return array<int, true>
     */
    private static function dilate(array $ink): array
    {
        $near = [];
        foreach (array_keys($ink) as $key) {
            foreach ([-10000, 0, 10000] as $dy) {
                foreach ([-1, 0, 1] as $dx) {
                    $near[$key + $dy + $dx] = true;
                }
            }
        }

        return $near;
    }

    /** @return list<string> Base font names without subset prefixes, such as LiberationSans-Bold. */
    private static function fonts(string $pdf): array
    {
        $fonts = [];
        foreach (array_slice(explode("\n", self::run('pdffonts', $pdf)), 2) as $line) {
            $name = strtok($line, ' ');
            if ($name !== false) {
                $fonts[preg_replace('/^[A-Z]{6}\+/', '', $name) ?? $name] = true;
            }
        }
        $fonts = array_keys($fonts);
        sort($fonts);

        return $fonts;
    }

    private static function run(string ...$command): string
    {
        $output = [];
        exec(implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>/dev/null', $output, $code);
        if ($code !== 0) {
            throw new \RuntimeException(implode(' ', $command) . " failed with exit code $code");
        }

        return implode("\n", $output);
    }
}
