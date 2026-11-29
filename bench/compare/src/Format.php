<?php

declare(strict_types=1);

namespace PdfBench;

/** Number and table formatting shared by RESULTS.md and the docs page. */
final class Format
{
    /** A layout score as a word and a percentage: matches from 95%, close from 50%, broken below. */
    public static function layout(?float $score): string
    {
        if ($score === null) {
            return '–';
        }
        $verdict = match (true) {
            $score >= 0.95 => 'matches',
            $score >= 0.5 => 'close',
            default => 'broken',
        };

        return sprintf('%s, %d%%', $verdict, (int) round($score * 100));
    }

    public static function percent(?float $share): string
    {
        return $share === null ? '–' : sprintf('%d%%', (int) round($share * 100));
    }

    public static function ms(float $ms): string
    {
        return match (true) {
            is_nan($ms) => '–',
            $ms >= 1000 => sprintf('%.2f s', $ms / 1000),
            $ms >= 100 => sprintf('%.0f ms', $ms),
            default => sprintf('%.1f ms', $ms),
        };
    }

    public static function bytes(?int $bytes): string
    {
        return match (true) {
            $bytes === null => '–',
            $bytes >= 1_000_000_000 => sprintf('%.2f GB', $bytes / 1e9),
            $bytes >= 1_000_000 => sprintf('%.0f MB', $bytes / 1e6),
            default => sprintf('%.0f KB', $bytes / 1e3),
        };
    }

    /**
     * Why an engine failed, fit to publish: its first line, without the log path, the process exit code
     * or the HTML and image data an engine may echo back.
     */
    public static function reason(string $error): string
    {
        $line = self::firstLine($error);
        $line = preg_replace('/\s*\(log: [^)]*\)\s*$/', '', $line) ?? $line;
        $line = preg_replace('/^(timed out|exit \d+): /', '', $line) ?? $line;
        $line = preg_replace('/:?\s*@?(<|&lt;|data:).*$/s', '', $line) ?? $line;

        return trim($line);
    }

    public static function firstLine(string $text): string
    {
        $line = trim((string) strtok($text, "\n"));

        return mb_strlen($line) > 200 ? mb_substr($line, 0, 200) . '…' : $line;
    }

    /** @param list<string> $cells */
    public static function row(array $cells): string
    {
        return '| ' . implode(' | ', array_map(static fn (string $c): string => str_replace('|', '\|', $c), $cells))
            . ' |';
    }

    /**
     * @param list<string> $cells
     * @param list<string> $alignments 'l' or 'r' per column
     */
    public static function header(array $cells, array $alignments): string
    {
        $rule = array_map(static fn (string $a): string => $a === 'r' ? '---:' : '---', $alignments);

        return self::row($cells) . "\n" . self::row($rule);
    }
}
