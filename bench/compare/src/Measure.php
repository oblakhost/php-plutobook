<?php

declare(strict_types=1);

namespace PdfBench;

/**
 * Times one engine inside the current process. `bench.php measure` calls this in a fresh
 * child process, so engines never share memory, caches or a running browser.
 *
 * done_ns is hrtime(true) when the PDF was on disk, which compares across processes on one machine.
 *
 * @phpstan-import-type Invoice from InvoiceRenderer
 * @phpstan-type Measurement array{engine: string, mode: string, times_ms: list<float>, rss_kib: int,
 *     peak_kib: int|null, container_kib: int|null, pdf: string|null, bytes: int, done_ns: int|float|null,
 *     error: string|null}
 */
final class Measure
{
    /**
     * Warm mode renders $warmup times untimed, then $runs times timed. Cold mode renders once; the
     * parent times the process from its start to `done_ns`, the moment the PDF is on disk.
     *
     * With $scoped, the process runs in its own cgroup (systemd-run --scope), and peak_kib is that
     * cgroup's peak: this PHP process plus everything it started, such as Chrome.
     *
     * @param 'warm'|'cold' $mode
     * @param Invoice $invoice
     * @return Measurement
     */
    public static function run(
        EngineSpec $spec,
        Env $env,
        string $mode,
        int $runs,
        int $warmup,
        string $html,
        PageSetup $page,
        array $invoice,
        string $outDir,
        bool $scoped = false,
    ): array {
        $times = [];
        $path = null;
        $bytes = 0;
        $done = null;
        $error = null;
        try {
            $renderer = ($spec->make)();
            for ($i = 0; $i < $warmup; $i++) {
                self::render($renderer, $html, $page, $invoice);
            }
            $pdf = '';
            for ($i = 0; $i < $runs; $i++) {
                $start = hrtime(true);
                $pdf = self::render($renderer, $html, $page, $invoice);
                $times[] = (hrtime(true) - $start) / 1e6;
            }
            $path = $outDir . '/' . $spec->id . ($mode === 'cold' ? '-cold' : '') . '.pdf';
            if (file_put_contents($path, $pdf) !== strlen($pdf)) {
                throw new \RuntimeException("Cannot write $path");
            }
            $bytes = strlen($pdf);
            $done = hrtime(true);
            unset($renderer); // Closes a running browser, after the PDF is on disk.
        } catch (\Throwable $e) {
            $error = $e::class . ': ' . $e->getMessage();
        }

        return [
            'engine' => $spec->id,
            'mode' => $mode,
            'times_ms' => $times,
            'rss_kib' => self::maxRssKib(),
            'peak_kib' => $scoped ? self::cgroupPeakKib() : null,
            'container_kib' => $mode === 'warm' && $spec->container !== null
                ? self::containerPeakKib($env->containerEngine, $spec->container)
                : null,
            'pdf' => $path,
            'bytes' => $bytes,
            'done_ns' => $done,
            'error' => $error,
        ];
    }

    /** @param Invoice $invoice */
    private static function render(
        HtmlRenderer|InvoiceRenderer $renderer,
        string $html,
        PageSetup $page,
        array $invoice,
    ): string {
        return $renderer instanceof HtmlRenderer ? $renderer->render($html, $page) : $renderer->render($invoice);
    }

    /** Peak resident memory of this PHP process. */
    private static function maxRssKib(): int
    {
        $rss = (getrusage() ?: [])['ru_maxrss'] ?? 0;

        return is_int($rss) ? $rss : 0;
    }

    /** Peak memory of this process's own cgroup, which also holds every process it started. */
    private static function cgroupPeakKib(): ?int
    {
        $cgroup = @file_get_contents('/proc/self/cgroup');
        if ($cgroup === false || preg_match('/^0::(\S+)$/m', $cgroup, $match) !== 1) {
            return null;
        }
        $peak = @file_get_contents('/sys/fs/cgroup' . $match[1] . '/memory.peak');

        return $peak === false ? null : intdiv((int) $peak, 1024);
    }

    /** Peak memory of a container's cgroup since it started. */
    private static function containerPeakKib(string $engine, string $container): ?int
    {
        $command = sprintf(
            '%s exec %s cat /sys/fs/cgroup/memory.peak',
            escapeshellarg($engine),
            escapeshellarg($container),
        );
        $output = [];
        exec($command . ' 2>/dev/null', $output, $code);

        return $code === 0 && isset($output[0]) ? intdiv((int) $output[0], 1024) : null;
    }
}
