<?php

namespace Laxmidhar\LogLens\Tests\Fixtures;

use Laxmidhar\LogLens\Formats\AbstractFormat;

/**
 * A made-up format for tests: "2026-03-01 10:00:00|ERROR|message".
 */
class PipeFormat extends AbstractFormat
{
    public function name(): string
    {
        return 'pipe';
    }

    public function label(): string
    {
        return 'Pipe';
    }

    public function start(string $line): ?array
    {
        $parts = explode('|', $line, 3);
        if (count($parts) !== 3 || !preg_match('/^\d{4}-\d{2}-\d{2} /', $parts[0])) {
            return null;
        }

        return ['timestamp' => $parts[0], 'level' => $this->level($parts[1]), 'message' => $parts[2]];
    }
}
