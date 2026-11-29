<?php

declare(strict_types=1);

namespace PdfBench;

/**
 * Runs every document through every engine in fresh child processes: `bench.php all`.
 *
 * @phpstan-import-type Measurement from Measure
 * @phpstan-import-type FidelityResult from Fidelity
 * @phpstan-import-type Results from Report
 * @phpstan-import-type EngineInfo from Report
 * @phpstan-import-type Row from Report
 * @phpstan-type ChildResult array{exit: int, stdout: string, start_ns: int|float, wall_ms: float, timed_out: bool}
 * @phpstan-type Score array{fidelity: FidelityResult|null, layout: float|null, error: string|null}
 */
final class Runner
{
    /** A child gets this long, plus two seconds per render, before its process group is killed. */
    private const TIMEOUT_SECONDS = 120;

    private ?bool $scopes = null;

    public function __construct(
        private readonly Env $env,
        private readonly int $runs,
        private readonly int $warmup,
        private readonly int $cold,
    ) {
    }

    /**
     * @param list<string> $onlyEngines engine ids to run, or all of them when empty
     * @param list<string> $onlyDocuments document ids to run, or all of them when empty
     * @return Results
     */
    public function all(array $onlyEngines, array $onlyDocuments = []): array
    {
        $engines = Registry::engines($this->env);
        foreach ($onlyEngines as $id) {
            isset($engines[$id]) || throw new UsageError("Unknown engine $id");
        }
        if ($onlyEngines !== []) {
            $engines = array_intersect_key($engines, array_flip($onlyEngines));
        }
        $documents = Documents::all($this->env, $onlyDocuments);
        $documents !== [] || throw new UsageError('No documents to render');
        $results = [
            'generated' => date(DATE_ATOM),
            'settings' => ['runs' => $this->runs, 'warmup' => $this->warmup, 'cold' => $this->cold],
            'environment' => Environment::describe($this->env),
            'engines' => array_values(array_map(fn (EngineSpec $spec): array => $this->info($spec), $engines)),
            'documents' => [],
        ];
        foreach ($documents as $documentId => $document) {
            fwrite(STDERR, "$documentId\n");
            $html = Documents::build($document, $this->env);
            $reference = $this->reference($documentId, $html, $document->page);
            $rows = [];
            foreach ($engines as $id => $spec) {
                if ($spec->documents === null || in_array($documentId, $spec->documents, true)) {
                    $rows[] = $this->engineOnDocument($spec, $documentId, $reference);
                }
            }
            $results['documents'][] = [
                'id' => $documentId,
                'title' => $document->title,
                'about' => $document->about,
                'pages' => Fidelity::pages($reference),
                'html_bytes' => strlen($html),
                'results' => $rows,
            ];
            $results['environment']['reference'] ??= self::referenceVersion($reference);
        }

        return $results;
    }

    /**
     * Text and layout checks for one PDF against its reference; a PDF the tools can't read becomes an error.
     *
     * @return Score
     */
    public static function score(string $pdf, string $reference): array
    {
        try {
            return [
                'fidelity' => Fidelity::check($pdf, $reference),
                'layout' => Fidelity::layout($pdf, $reference, 8),
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return ['fidelity' => null, 'layout' => null, 'error' => 'Checking its PDF failed: ' . $e->getMessage()];
        }
    }

    /**
     * The command for one child. It starts in its own process group, so a timeout can stop everything it
     * started, and loads only the PHP modules its engine needs. Warm children also get their own cgroup,
     * where they read the peak memory of PHP and everything it started.
     *
     * @param 'warm'|'cold' $mode
     * @return list<string>
     */
    public function command(EngineSpec $spec, string $mode, string $document = 'invoice'): array
    {
        $scoped = $mode === 'warm' && $this->scopesWork();
        $command = ['setsid'];
        if ($scoped) {
            array_push($command, 'systemd-run', '--user', '--scope', '--quiet', '--collect', '--');
        }
        array_push(
            $command,
            ...$this->env->php($spec->modules),
            ...[$this->env->benchDir . '/bench.php', 'measure', '--engine', $spec->id, '--document', $document,
                '--mode', $mode, '--runs', (string) $this->runs, '--warmup', (string) $this->warmup,
                '--out', $this->env->workDir],
        );
        if ($scoped) {
            $command[] = '--scoped';
        }

        return $command;
    }

    /**
     * Runs a command until it closes stdout and exits. On timeout, kills its whole process group, which
     * is the command's own when it starts with setsid.
     *
     * @param list<string> $command
     * @return ChildResult
     */
    public static function child(array $command, string $log, int $timeoutSeconds): array
    {
        $start = hrtime(true);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['file', $log, 'a']], $pipes);
        if ($process === false) {
            throw new \RuntimeException('Cannot start ' . $command[0]);
        }
        $stdout = '';
        $deadline = $start + $timeoutSeconds * 1_000_000_000;
        $timedOut = false;
        while (!feof($pipes[1])) {
            $remaining = intdiv(max(0, (int) ($deadline - hrtime(true))), 1000);
            $read = [$pipes[1]];
            $write = $except = null;
            if ($remaining === 0 || stream_select($read, $write, $except, 0, $remaining) === 0) {
                $timedOut = true;
                exec('kill -KILL -- -' . proc_get_status($process)['pid'] . ' 2>/dev/null');
                break;
            }
            $stdout .= (string) fread($pipes[1], 65536);
        }
        fclose($pipes[1]);
        $exit = proc_close($process);

        return [
            'exit' => $exit,
            'stdout' => $stdout,
            'start_ns' => $start,
            'wall_ms' => (hrtime(true) - $start) / 1e6,
            'timed_out' => $timedOut,
        ];
    }

    /** Which Chromium made the references, from the PDF's Creator, such as "HeadlessChrome/156.0.0.0". */
    private static function referenceVersion(string $reference): string
    {
        $info = (string) shell_exec('pdfinfo ' . escapeshellarg($reference) . ' 2>/dev/null');
        $chromium = preg_match('#HeadlessChrome/(\d+)#', $info, $match) === 1 ? "Chromium {$match[1]}" : 'Chromium';
        $image = (string) getenv('PDF_BENCH_GOTENBERG_IMAGE');
        $version = preg_match('/:(\d[\w.]*)$/', $image, $tag) === 1 ? " {$tag[1]}" : '';

        return "Gotenberg$version with $chromium";
    }

    /** The document as built, and its reference PDF from the pinned Gotenberg with the WHMCS options. */
    private function reference(string $document, string $html, PageSetup $page): string
    {
        $dir = $this->env->workDir;
        foreach (["$dir/documents", "$dir/references", "$dir/pdf/$document"] as $sub) {
            is_dir($sub) || mkdir($sub, 0777, true) || throw new \RuntimeException("Cannot create $sub");
        }
        file_put_contents("$dir/documents/$document.html", $html);
        $reference = "$dir/references/$document.pdf";
        file_put_contents($reference, (new Engines\Gotenberg($this->env->gotenbergUrl))->render($html, $page));

        return $reference;
    }

    /**
     * Measures one engine on one document, whose built HTML is already in the run folder.
     *
     * @return Row
     */
    public function engineOnDocument(EngineSpec $spec, string $document, string $reference): array
    {
        fwrite(STDERR, sprintf('  %-12s ', $spec->id));
        [$warm] = $this->measure($spec, 'warm', $document);
        $coldWall = [];
        $coldError = null;
        for ($i = 0; $warm['error'] === null && $i < $this->cold; $i++) {
            [$run, $wall] = $this->measure($spec, 'cold', $document);
            $coldError ??= $run['error'];
            if ($wall !== null) {
                $coldWall[] = $wall;
            }
        }
        $score = $warm['pdf'] === null
            ? ['fidelity' => null, 'layout' => null, 'error' => null]
            : self::score($warm['pdf'], $reference);
        $warm['error'] ??= $score['error'];
        fwrite(STDERR, $warm['error'] !== null ? strtok($warm['error'], "\n") . "\n" : sprintf(
            "warm %.1f ms, cold %.0f ms, layout %.3f, text %.3f\n",
            Stats::median($warm['times_ms']),
            Stats::median($coldWall),
            $score['layout'] ?? 0.0,
            $score['fidelity']['text'] ?? 0.0,
        ));

        return [
            'engine' => $spec->id,
            'warm' => $warm,
            'cold' => ['wall_ms' => $coldWall, 'error' => $coldError],
            'fidelity' => $score['fidelity'],
            'layout' => $score['layout'],
        ];
    }

    /** @return EngineInfo */
    private function info(EngineSpec $spec): array
    {
        return [
            'id' => $spec->id,
            'label' => $spec->label,
            'input' => $spec->input,
            'needs' => $spec->needs,
            'notes' => $spec->notes,
            'summary' => $spec->summary,
            'modules' => $spec->modules,
            'container' => $spec->container,
            'template_changes' => $spec->templateChanges,
            'documents' => $spec->documents,
            'boilerplate' => [
                'files' => $spec->files,
                'lines' => Boilerplate::lines(
                    array_map(fn (string $f): string => $this->env->benchDir . "/$f", $spec->files),
                ),
                'packages' => Boilerplate::packages($this->env->benchDir, $spec->packages),
            ],
        ];
    }

    /**
     * @param 'warm'|'cold' $mode
     * @return array{0: Measurement, 1: float|null} the child's measurement, and the time from starting it
     *     until its PDF was on disk, in ms
     */
    private function measure(EngineSpec $spec, string $mode, string $document): array
    {
        $log = $this->env->scratch('logs') . "/$document-{$spec->id}-$mode.log";
        $renders = $mode === 'warm' ? $this->runs + $this->warmup : 1;
        $child = self::child($this->command($spec, $mode, $document), $log, self::TIMEOUT_SECONDS + 2 * $renders);
        $lines = explode("\n", trim($child['stdout']));
        $decoded = json_decode((string) end($lines), true);
        if (!is_array($decoded)) {
            // An engine that ends the process itself, such as TCPDF's die(), prints its error to stdout.
            $said = Format::reason(html_entity_decode(strip_tags($child['stdout'])));
            $why = $child['timed_out'] ? 'timed out' : 'stopped without a PDF';
            fwrite(STDERR, "(log: $log) ");
            $decoded = ['engine' => $spec->id, 'mode' => $mode, 'times_ms' => [], 'rss_kib' => 0,
                'peak_kib' => null, 'container_kib' => null, 'pdf' => null, 'bytes' => 0, 'done_ns' => null,
                'error' => $said === '' ? $why : "$why: $said"];
        }
        /** @var Measurement $decoded */
        $toDisk = $decoded['done_ns'] === null ? null : ($decoded['done_ns'] - $child['start_ns']) / 1e6;

        return [$decoded, $toDisk];
    }

    private function scopesWork(): bool
    {
        if ($this->scopes === null) {
            exec('systemd-run --user --scope --quiet --collect -- true 2>/dev/null', $output, $code);
            $this->scopes = $code === 0;
        }

        return $this->scopes;
    }
}
