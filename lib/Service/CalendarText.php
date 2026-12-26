<?php
declare(strict_types=1);
namespace OCA\Stammbaum\Service;

final class CalendarText
{
    public static function escape(string $value): string
    {
        return str_replace(
            ['\\', "\r\n", "\r", "\n", ';', ','],
            ['\\\\', '\\n', '\\n', '\\n', '\\;', '\\,'],
            $value,
        );
    }

    public static function fold(array $lines): string
    {
        $folded = [];
        foreach ($lines as $line) {
            $first = true;
            do {
                $part = mb_strcut($line, 0, $first ? 75 : 74, 'UTF-8');
                $folded[] = ($first ? '' : ' ') . $part;
                $line = substr($line, strlen($part));
                $first = false;
            } while ($line !== '');
        }
        return implode("\r\n", $folded) . "\r\n";
    }
}
