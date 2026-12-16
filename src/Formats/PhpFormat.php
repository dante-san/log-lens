<?php

namespace Laxmidhar\LogLens\Formats;

/**
 * PHP's own error log and PHP-FPM logs:
 * [23-Feb-2026 11:07:15 UTC] PHP Fatal error:  Uncaught RuntimeException: Boom in /var/www/app/a.php:12
 * [23-Feb-2026 11:07:15] WARNING: [pool www] child 12 said into stderr: "..."
 */
class PhpFormat extends AbstractFormat
{
    private const PATTERN = '~^\[(\d{2})-(\w{3})-(\d{4}) (\d{2}:\d{2}:\d{2})(?: [\w/+-]+)?\] (?:PHP )?(.*)$~';

    private const TYPE = '~^(Fatal error|Parse error|Recoverable fatal error|Catchable fatal error|Core error|Compile error|User error|Warning|Core warning|Compile warning|User warning|Notice|User notice|Deprecated|User deprecated|Strict Standards|ALERT|ERROR|WARNING|NOTICE|DEBUG|EMERG|CRIT):\s*(.*)$~s';

    public function name(): string
    {
        return 'php';
    }

    public function label(): string
    {
        return 'PHP error log';
    }

    public function start(string $line): ?array
    {
        if ($line === '' || $line[0] !== '[' || !preg_match(self::PATTERN, $line, $m)) {
            return null;
        }

        $message = $m[5];
        $level = 'info';
        if (preg_match(self::TYPE, $message, $t)) {
            $level = $this->typeLevel($t[1]);
        }

        return [
            'timestamp' => $m[3] . '-' . $this->month($m[2]) . '-' . $m[1] . ' ' . $m[4],
            'level' => $level,
            'message' => $message,
            'env' => '',
        ];
    }

    protected function exception(array $entry): ?array
    {
        $message = (string) $entry['message'];
        $type = 'Error';
        if (preg_match(self::TYPE, $message, $t)) {
            $type = $t[1];
            $message = $t[2];
        }

        if (preg_match('~^Uncaught ([\w\\\\]+): (.*) in (\S+?):(\d+)$~s', $message, $m)) {
            return ['class' => $m[1], 'code' => 0, 'message' => $m[2], 'file' => $m[3], 'line' => (int) $m[4]];
        }

        if (preg_match('~^(.*) in (\S+?)(?: on line |:)(\d+)$~s', $message, $m)) {
            return ['class' => ucfirst(strtolower($type)), 'code' => 0, 'message' => $m[1], 'file' => $m[2], 'line' => (int) $m[3]];
        }

        return null;
    }

    private function typeLevel(string $type): string
    {
        $type = strtolower($type);

        return match (true) {
            str_contains($type, 'fatal') || $type === 'parse error' || str_starts_with($type, 'core error')
                || $type === 'compile error' || $type === 'crit' => 'critical',
            $type === 'emerg' => 'emergency',
            $type === 'alert' => 'alert',
            str_contains($type, 'error') => 'error',
            str_contains($type, 'warning') => 'warning',
            str_contains($type, 'notice') || str_contains($type, 'deprecated') || $type === 'strict standards' => 'notice',
            $type === 'debug' => 'debug',
            default => 'error',
        };
    }
}
