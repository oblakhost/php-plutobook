<?php

declare(strict_types=1);

namespace PdfBench;

/** The machine and the exact versions a run used, for the report. */
final class Environment
{
    /** @return array<string, string> */
    public static function describe(Env $env): array
    {
        $cpu = '';
        $cpuinfo = @file_get_contents('/proc/cpuinfo');
        if ($cpuinfo !== false && preg_match('/^model name\s*:\s*(.+)$/m', $cpuinfo, $match) === 1) {
            $cpu = trim($match[1]);
        }
        $versions = [
            'date' => date('Y-m-d'),
            'cpu' => sprintf('%s, %d threads', $cpu, (int) shell_exec('nproc')),
            'os' => php_uname('s') . ' ' . php_uname('r'),
            'load average at start' => explode(' ', (string) @file_get_contents('/proc/loadavg'))[0],
            'container engine' => basename($env->containerEngine),
            'php' => PHP_VERSION . (PHP_ZTS ? ' ZTS' : ' NTS') . ', no opcache',
            'plutobook' => sprintf(
                'extension %s built from this repository, PlutoBook %s',
                phpversion('plutobook'),
                self::plutobookLibrary(),
            ),
            'chrome' => self::firstLine([$env->chromeBinary, '--version']),
            'wkhtmltopdf' => self::firstLine([$env->wkhtmltopdf, '--version']),
            'gotenberg image' => (string) getenv('PDF_BENCH_GOTENBERG_IMAGE'),
            'gotenberg start' => self::milliseconds('PDF_BENCH_GOTENBERG_START_MS'),
            'container exec overhead' => self::milliseconds('PDF_BENCH_EXEC_OVERHEAD_MS'),
        ];
        foreach (self::lockedVersions($env->benchDir) as $name => $version) {
            $versions[$name] = $version;
        }

        return $versions;
    }

    private static function plutobookLibrary(): string
    {
        ob_start();
        (new \ReflectionExtension('plutobook'))->info();
        $info = (string) ob_get_clean();

        return preg_match('/Rendering library => (\S+)/', $info, $match) === 1 ? $match[1] : 'unknown';
    }

    /** @param list<string> $command */
    private static function firstLine(array $command): string
    {
        $output = [];
        exec(implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>/dev/null', $output);

        return trim($output[0] ?? 'not available');
    }

    private static function milliseconds(string $variable): string
    {
        $value = getenv($variable);

        return $value === false || $value === '' ? 'not measured' : "$value ms";
    }

    /** @return array<string, string> the direct requirements' locked versions */
    private static function lockedVersions(string $benchDir): array
    {
        $composer = json_decode((string) file_get_contents($benchDir . '/composer.json'), true);
        $lock = json_decode((string) file_get_contents($benchDir . '/composer.lock'), true);
        $direct = is_array($composer) && is_array($composer['require'] ?? null) ? $composer['require'] : [];
        $versions = [];
        foreach (is_array($lock) && is_array($lock['packages'] ?? null) ? $lock['packages'] : [] as $package) {
            if (
                is_array($package) && is_string($package['name'] ?? null) && is_string($package['version'] ?? null)
                && isset($direct[$package['name']])
            ) {
                $versions[$package['name']] = $package['version'];
            }
        }
        ksort($versions);

        return $versions;
    }
}
