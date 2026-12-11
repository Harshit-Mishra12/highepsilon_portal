<?php

namespace HighEpsilon\Platform\Support;

use Symfony\Component\Process\Process;

final class Scanner
{
    /** Returns clean, rejected or scanner_unavailable. Fails closed; never logs scanner output or file contents. */
    public static function scan(string $absolutePath): string
    {
        if (! config('credentials.scanning', true)) {
            return 'clean';
        }
        $binary = config('credentials.scanner_binary');
        if (! $binary) {
            return 'scanner_unavailable';
        }
        $arguments = [$binary, '--no-summary'];
        if (config('credentials.scanner_database')) {
            $arguments[] = '--database='.config('credentials.scanner_database');
        }
        $process = new Process([...$arguments, '--', $absolutePath]);
        $process->setTimeout(60);
        $process->run();

        return match ($process->getExitCode()) {
            0 => 'clean', 1 => 'rejected', default => 'scanner_unavailable'
        };
    }
}
