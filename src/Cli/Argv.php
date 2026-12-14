<?php

declare(strict_types=1);

namespace EnrolmentSync\Cli;

/**
 * Minimal argv parser: a leading command word, `--key value` / `--key=value` options
 * and boolean `--flag`s. Enough for the two required commands without a framework.
 */
final class Argv
{
    /**
     * @param array<string, string> $options
     * @param array<string, true>   $flags
     */
    private function __construct(
        public readonly string $command,
        public readonly array $options,
        public readonly array $flags,
    ) {
    }

    /** @param list<string> $argv */
    public static function parse(array $argv): self
    {
        array_shift($argv); // script name

        $command = '';
        $options = [];
        $flags = [];
        $positional = [];

        $valueOptions = ['file', 'format'];
        $count = count($argv);
        for ($i = 0; $i < $count; $i++) {
            $arg = $argv[$i];
            if (str_starts_with($arg, '--')) {
                $name = substr($arg, 2);
                if (str_contains($name, '=')) {
                    [$key, $value] = explode('=', $name, 2);
                    $options[$key] = $value;
                } elseif (in_array($name, $valueOptions, true)) {
                    $options[$name] = (string) ($argv[$i + 1] ?? '');
                    $i++;
                } else {
                    $flags[$name] = true;
                }
            } elseif ($command === '') {
                $command = $arg;
            } else {
                $positional[] = $arg;
            }
        }

        if ($command === '' && $positional !== []) {
            $command = array_shift($positional);
        }

        return new self($command, $options, $flags);
    }

    public function opt(string $key, ?string $default = null): ?string
    {
        return $this->options[$key] ?? $default;
    }

    public function has(string $flag): bool
    {
        return isset($this->flags[$flag]);
    }
}
