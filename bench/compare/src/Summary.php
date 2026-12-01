<?php

declare(strict_types=1);

namespace PdfBench;

/**
 * Per-engine figures across all documents, for the summary tables.
 *
 * @phpstan-import-type Results from Report
 * @phpstan-import-type Row from Report
 * @phpstan-import-type EngineInfo from Report
 * @phpstan-type EngineStats array{documents: int, matches: int, failed: int, warm: float, cold: float,
 *     text: float|null, words: float|null, memory_kib: int|null}
 */
final class Summary
{
    /**
     * Each engine's row for each document it rendered.
     *
     * @param Results $results
     * @return array<string, array<string, Row>> engine id => document id => row
     */
    public static function grid(array $results): array
    {
        $grid = [];
        foreach ($results['documents'] as $document) {
            foreach ($document['results'] as $row) {
                $grid[$row['engine']][$document['id']] = $row;
            }
        }

        return $grid;
    }

    /** @param Row $row */
    public static function failed(array $row): bool
    {
        return $row['warm']['error'] !== null || $row['warm']['times_ms'] === [];
    }

    /**
     * Medians across documents of each document's median, so one slow document doesn't dominate. Memory
     * is the largest peak of PHP and everything it started, plus the engine's container.
     *
     * @param array<string, Row> $rows document id => row
     * @return EngineStats
     */
    public static function stats(array $rows): array
    {
        $warm = $cold = $text = $words = [];
        $matches = $failed = 0;
        $memory = null;
        foreach ($rows as $row) {
            if (self::failed($row)) {
                $failed++;
                continue;
            }
            $warm[] = Stats::median($row['warm']['times_ms']);
            if ($row['cold']['wall_ms'] !== []) {
                $cold[] = Stats::median($row['cold']['wall_ms']);
            }
            if ($row['fidelity'] !== null) {
                $text[] = $row['fidelity']['text'];
                if (isset($row['fidelity']['words'])) {
                    $words[] = $row['fidelity']['words'];
                }
            }
            $matches += ($row['layout'] ?? 0.0) >= 0.95 ? 1 : 0;
            if ($row['warm']['peak_kib'] !== null) {
                $total = $row['warm']['peak_kib'] + ($row['warm']['container_kib'] ?? 0);
                $memory = max($memory ?? 0, $total);
            }
        }

        return [
            'documents' => count($rows),
            'matches' => $matches,
            'failed' => $failed,
            'warm' => Stats::median($warm),
            'cold' => Stats::median($cold),
            'text' => $text === [] ? null : min($text),
            'words' => $words === [] ? null : min($words),
            'memory_kib' => $memory,
        ];
    }

    /** @param EngineInfo $engine */
    public static function label(array $engine): string
    {
        return $engine['input'] === 'invoice' ? "{$engine['label']} *port*" : $engine['label'];
    }

    /** @param EngineInfo $engine */
    public static function code(array $engine): string
    {
        $changes = $engine['template_changes'];

        return $engine['boilerplate']['lines'] . ' lines' . ($changes === null ? '' : ", plus $changes");
    }
}
