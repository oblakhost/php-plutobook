<?php

declare(strict_types=1);

namespace PdfBench;

/** Paths and endpoints shared by the engines, read from the environment `run` sets up. */
final class Env
{
    public function __construct(
        public readonly string $root,
        public readonly string $benchDir,
        public readonly string $workDir,
        public readonly string $fontDir,
        public readonly string $chromeBinary,
        public readonly string $gotenbergUrl,
        public readonly string $wkhtmltopdf,
        public readonly string $containerEngine,
    ) {
    }

    public static function fromEnvironment(string $workDir): self
    {
        $benchDir = dirname(__DIR__);
        $root = dirname($benchDir, 2);
        $get = static fn (string $name, string $default): string => (string) (getenv($name) ?: $default);

        return new self(
            root: $root,
            benchDir: $benchDir,
            workDir: $workDir,
            fontDir: $root . '/.local/bench/fonts',
            chromeBinary: $get('CHROME_BINARY', 'google-chrome'),
            gotenbergUrl: $get('PDF_BENCH_GOTENBERG_URL', 'http://127.0.0.1:3000'),
            wkhtmltopdf: $get('PDF_BENCH_WKHTMLTOPDF', 'wkhtmltopdf'),
            containerEngine: $get('PDF_BENCH_CONTAINER_ENGINE', 'docker'),
        );
    }

    /**
     * The command line that starts this checkout's PHP with only the given modules, as
     * bench/compare/setup built them for this PHP version.
     *
     * @param list<string> $modules
     * @return list<string>
     */
    public function php(array $modules): array
    {
        $command = [PHP_BINARY, '-n', '-d', 'memory_limit=1G', '-d', 'display_errors=stderr'];
        foreach ($modules as $module) {
            $file = $module === 'plutobook'
                ? sprintf('%s/build/extension/%s/nts/modules/plutobook.so', $this->root, PHP_VERSION)
                : sprintf('%s/.local/bench/%s/ext/%s.so', $this->root, PHP_VERSION, $module);
            array_push($command, '-d', "extension=$file");
        }

        return $command;
    }

    /** A writable directory for one engine's caches, profiles and temporary files. */
    public function scratch(string $name): string
    {
        $dir = $this->workDir . '/scratch/' . $name;
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create $dir");
        }

        return $dir;
    }
}
